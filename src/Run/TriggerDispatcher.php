<?php

declare(strict_types=1);

/*
 * This file is part of lcoy/bot-platform.
 *
 * Copyright (c) 2026 Lcoy.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Lcoy\BotPlatform\Run;

use Illuminate\Contracts\Queue\Queue;
use Lcoy\BotPlatform\Bot\BotAccount;
use Lcoy\BotPlatform\Job\BotDrainJob;
use Lcoy\BotPlatform\Task\BotTaskType;

/**
 * 触发入队的统一路径：校验 → 原子占用 → 排入一个统一 Drain Job。
 *
 * 三种触发机制（cron / 事件 / 手动）收敛到这里，调用方只负责组装
 * context、生成 dedupe_key、决定结果如何呈现。
 *
 * 并发模型（单 worker 也能吃满并发）：
 *   - 这里只负责 claim 运行记录（并把完整 context 存入运行记录），然后
 *     排入一个 BotDrainJob；任务本身不再随队列 Job 载荷携带；
 *   - Drain Job 从数据库领取全部可执行运行，按机器人权重排序后交给
 *     共享子进程池（最多 dispatch.concurrency 个）并发执行，因此无论
 *     任务来自哪一次、哪一种触发，单 `php flarum queue:work` 都能并行。
 *
 * 入队失败时释放占用并抛回：占用被删掉，下一次触发可自然重新占用。
 */
class TriggerDispatcher
{
    public function __construct(
        private readonly RunManager $runs,
        private readonly Queue $queue,
    ) {
    }

    /**
     * 单条触发的便捷入口（等价于只含一条的 enqueueBatch）。
     *
     * @param array<string, mixed> $context   任务上下文（信封字段齐全）
     * @param array<string, mixed>|null $payload 运行记录里的触发摘要（诊断用）
     *
     * @throws \Throwable 入队失败时（占用已释放）
     */
    public function enqueue(
        BotTaskType $type,
        BotAccount $bot,
        array $context,
        string $dedupeKey,
        ?array $payload = null,
    ): DispatchResult {
        $results = $this->enqueueBatch([[
            'type' => $type,
            'bot' => $bot,
            'context' => $context,
            'dedupe_key' => $dedupeKey,
            'payload' => $payload,
        ]]);

        return $results[0];
    }

    /**
     * 批量触发：校验每条并 claim 运行记录，然后只排入一个 Drain Job。
     *
     * @param array<int, array{
     *     type: BotTaskType,
     *     bot: BotAccount,
     *     context: array<string, mixed>,
     *     dedupe_key: string,
     *     payload?: array<string, mixed>|null
     * }> $entries
     *
     * @return array<int, DispatchResult> 与 $entries 下标一一对应
     *
     * @throws \Throwable 入队失败时（本批已占用的记录全部释放）
     */
    public function enqueueBatch(array $entries): array
    {
        $results = [];
        /** @var array<int, array{run: TaskRun}> $claimed */
        $claimed = [];

        foreach ($entries as $index => $entry) {
            $type = $entry['type'];
            $bot = $entry['bot'];
            $context = $entry['context'];
            $dedupeKey = $entry['dedupe_key'];

            // 平台级约束：上下文只能是标量/嵌套标量数组（入库 JSON、跨进程传递）。
            if (! self::isScalarContext($context)) {
                $results[$index] = new DispatchResult(
                    DispatchResult::INVALID,
                    '任务上下文只能包含标量或嵌套标量数组（不允许对象/资源）。',
                );

                continue;
            }

            // 任务级校验：失败不占用，原因原样交还调用方。
            if ($error = $type->validateContext($context)) {
                $results[$index] = new DispatchResult(DispatchResult::INVALID, $error);

                continue;
            }

            // 完整执行上下文存入运行记录（仅标量/嵌套标量数组），供 Drain Job 重建。
            // 平台字段覆盖任务上下文同名键，避免 buildContext 偶然/恶意覆盖信封。
            $storedContext = array_merge($context, ['dedupe_key' => $dedupeKey]);

            // 原子占用：撞 dedupe_key 唯一索引 = 已被占用/执行过，幂等跳过。
            $run = $this->runs->claim(
                $type->getKey(),
                (int) $bot->user_id,
                $dedupeKey,
                $entry['payload'] ?? null,
                $storedContext,
            );

            if ($run === null) {
                $results[$index] = new DispatchResult(DispatchResult::DUPLICATE);

                continue;
            }

            $results[$index] = new DispatchResult(DispatchResult::QUEUED, null, $run);
            $claimed[$index] = ['run' => $run];
        }

        if ($claimed !== []) {
            $this->signalDrain($claimed);
        }

        return $results;
    }

    /**
     * 排入一个统一 Drain Job。
     *
     * 每次触发都可安全地排一个 Drain：Drain 按数据库状态领取任务，多余
     * 的 Drain 发现没有可执行记录会立即退出（幂等空转）。
     *
     * @param array<int, array{run: TaskRun}> $claimed
     */
    private function signalDrain(array $claimed): void
    {
        try {
            $this->queue->push(new BotDrainJob());
        } catch (\Throwable $e) {
            // 入队失败：本批已占用的记录全部释放，下一次触发可补跑。
            foreach ($claimed as $entry) {
                $this->runs->releaseClaim($entry['run'], '入队失败：'.$e->getMessage());
            }

            throw $e;
        }
    }

    /**
     * 校验上下文只含标量或嵌套标量数组（null 允许；非有限浮点拒绝）。
     */
    private static function isScalarContext(array $context): bool
    {
        foreach ($context as $value) {
            if (is_array($value)) {
                if (! self::isScalarContext($value)) {
                    return false;
                }

                continue;
            }

            if (is_float($value) && ! is_finite($value)) {
                return false;
            }

            if ($value !== null && ! is_scalar($value)) {
                return false;
            }
        }

        return true;
    }
}
