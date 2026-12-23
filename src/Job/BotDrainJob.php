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

namespace Lcoy\BotPlatform\Job;

use Flarum\Queue\AbstractJob;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\Queue;
use Lcoy\BotPlatform\Bot\BotAccount;
use Lcoy\BotPlatform\Run\RunManager;
use Lcoy\BotPlatform\Run\TaskExecutor;
use Lcoy\BotPlatform\Run\TaskPoolRunner;
use Lcoy\BotPlatform\Run\TaskRun;

/**
 * 统一 Drain Job：所有触发（cron/事件/手动）只负责 claim 运行记录并排入本
 * Job；本 Job 从数据库领取「待执行/可重试」的运行，交给共享并发池执行。
 *
 * 为什么这样设计：单个 `php flarum queue:work` 一次只处理一个 Job。如果把
 * 每次触发的任务拆成多个小 Job，多来源的任务（尤其是单机器人事件）会被
 * 单 worker 串行化。Drain Job 把「任务从队列 Job 中解耦出来」——谁触发
 * 不重要，worker 每跑一次 Drain 都会把所有可执行运行一起抓出来，按机器人
 * 权重排序后以最多 `dispatch.concurrency` 个子进程并发执行，因此单 worker
 * 也能稳定吃满并发；处理完一波回到库里取下一波，直到队列清空或时间预算
 * 用尽（此时再排一个 Drain 接续）。
 *
 * 重试：每条运行记录自带 attempts。Drain 在派发前先 markRunning（attempts+1，
 * 即使子进程启动失败也可计数），执行失败保持可重试状态由下一波重试；
 * 子进程异常/超时由 TaskPoolRunner 记为本次尝试失败。attempts 达到
 * MAX_ATTEMPTS 时由 Drain 落为终态 failed（保留最后一次可读错误）。
 */
class BotDrainJob extends AbstractJob
{
    use RefreshesWorkerCaches;

    public const BATCH_SIZE_KEY = 'lcoy-bot-platform.dispatch.batch_size';

    public const BATCH_SIZE_DEFAULT = 20;

    public const BATCH_SIZE_MIN = 1;

    public const BATCH_SIZE_MAX = 200;

    public const CONCURRENCY_KEY = 'lcoy-bot-platform.dispatch.concurrency';

    public const CONCURRENCY_DEFAULT = 4;

    public const CONCURRENCY_MIN = 1;

    public const CONCURRENCY_MAX = 16;

    /** 单个任务的最大尝试次数（含首次）。 */
    public const MAX_ATTEMPTS = 3;

    /** 单次 Drain 的时间预算（秒）：留出余量避免撞上 Job 的 1800 秒超时。 */
    private const TIME_BUDGET = 1500;

    public int $tries = 3;

    public int $timeout = 1800;

    public function handle(Container $container): void
    {
        $this->forgetStaleCaches($container);

        $settings = $container->make(SettingsRepositoryInterface::class);
        $batchSize = max(
            self::BATCH_SIZE_MIN,
            min(self::BATCH_SIZE_MAX, (int) $settings->get(self::BATCH_SIZE_KEY, self::BATCH_SIZE_DEFAULT)),
        );
        $concurrency = max(
            self::CONCURRENCY_MIN,
            min(self::CONCURRENCY_MAX, (int) $settings->get(self::CONCURRENCY_KEY, self::CONCURRENCY_DEFAULT)),
        );

        $runs = $container->make(RunManager::class);
        $executor = $container->make(TaskExecutor::class);
        $deadline = microtime(true) + self::TIME_BUDGET;

        while (microtime(true) < $deadline) {
            $items = $this->nextItems($runs, $batchSize);

            if ($items === []) {
                return;
            }

            if (count($items) === 1) {
                // 只有一个任务：在当前进程内联执行，省去子进程启动开销。
                $executor->run($items[0], (int) $items[0]['attempt']);
            } else {
                $container->make(TaskPoolRunner::class)->run($items, $concurrency);
            }

            $this->finalizeExhausted($runs, $items);
        }

        // 时间预算用尽仍有积压：再排一个 Drain 接续处理。
        if ($this->hasExecutable()) {
            $container->make(Queue::class)->push(new self());
        }
    }

    /**
     * 领取下一波可执行运行（按机器人权重降序、同权重按 id 升序）。
     *
     * 顺手处理 attempts 已达上限的残留记录（例如子进程在最后一次尝试中
     * 崩溃）：直接落终态，不再派发。若这一批全是此类记录，继续取下一批。
     *
     * @return array<int, array<string, mixed>>
     */
    private function nextItems(RunManager $runs, int $batchSize): array
    {
        while (true) {
            $rows = TaskRun::query()
                ->leftJoin(
                    BotAccount::TABLE,
                    BotAccount::TABLE.'.user_id',
                    '=',
                    TaskRun::TABLE.'.bot_user_id',
                )
                ->whereIn(TaskRun::TABLE.'.status', [TaskRun::STATUS_PENDING, TaskRun::STATUS_RUNNING])
                ->orderByDesc(BotAccount::TABLE.'.priority')
                ->orderBy(TaskRun::TABLE.'.id')
                ->limit($batchSize)
                ->get([TaskRun::TABLE.'.*']);

            if ($rows->isEmpty()) {
                return [];
            }

            $items = [];

            foreach ($rows as $run) {
                /** @var TaskRun $run */
                $attempt = (int) $run->attempts + 1;

                if ($attempt > self::MAX_ATTEMPTS) {
                    $runs->markFailed($run, $this->exhaustedReason($run));
                    continue;
                }

                // 先在父进程记账：即使子进程启动失败/被杀，attempts 与 started_at 也已落库。
                $runs->markRunning($run, $attempt);

                $context = is_array($run->context) ? $run->context : [];

                $items[] = [
                    'task_key' => (string) $run->task_key,
                    'bot_user_id' => (int) $run->bot_user_id,
                    'run_id' => (int) $run->id,
                    'attempt' => $attempt,
                    'context' => $context + [
                        'run_id' => (int) $run->id,
                        'dedupe_key' => (string) $run->dedupe_key,
                    ],
                ];
            }

            if ($items !== []) {
                return $items;
            }

            // 本批全是被判为重试耗尽的记录：继续查下一批，直到没有可执行记录。
        }
    }

    /**
     * 本波执行结束后，把 attempts 已用尽且仍未终态的记录落为 failed。
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function finalizeExhausted(RunManager $runs, array $items): void
    {
        foreach ($items as $item) {
            $run = TaskRun::find((int) ($item['run_id'] ?? 0));

            if ($run === null || $run->isFinal() || (int) $run->attempts < self::MAX_ATTEMPTS) {
                continue;
            }

            $runs->markFailed($run, $this->exhaustedReason($run));
        }
    }

    private function exhaustedReason(TaskRun $run): string
    {
        $error = $run->error;

        return is_string($error) && $error !== ''
            ? $error
            : sprintf('任务连续尝试 %d 次仍未成功，已标记为失败。', self::MAX_ATTEMPTS);
    }

    private function hasExecutable(): bool
    {
        return TaskRun::query()
            ->whereIn('status', [TaskRun::STATUS_PENDING, TaskRun::STATUS_RUNNING])
            ->exists();
    }
}
