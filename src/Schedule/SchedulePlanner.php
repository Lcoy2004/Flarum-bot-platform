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

namespace Lcoy\BotPlatform\Schedule;

use Carbon\CarbonInterface;
use Cron\CronExpression;
use Lcoy\BotPlatform\Bot\BotAccount;
use Lcoy\BotPlatform\Task\BotTaskType;
use Lcoy\BotPlatform\Task\TaskTypeRegistry;
use Psr\Log\LoggerInterface;

/**
 * cron 触发计划器（纯逻辑，可离线测试）。
 *
 * 判定规则：对每个 cron 任务类型 × 每个「启用了该任务」的机器人，找出
 * 落在 (lastTick, now] 窗口内的最后一次到期实例。正常单分钟 tick 时
 * 窗口内至多一个实例；tick 被延迟或停机后恢复时也只补跑最新一次，
 * 不会向队列倾倒积压任务。占用/入队由调用方完成。
 *
 * @phpstan-type ScheduledTrigger array{
 *     type: BotTaskType,
 *     bot: BotAccount,
 *     occurrence: string,
 *     context: array<string, mixed>,
 * }
 */
class SchedulePlanner
{
    public function __construct(private readonly ?LoggerInterface $log = null)
    {
    }

    /**
     * @param array<BotAccount> $bots
     * @param string $timezone 时区名（如 "UTC"）：CronExpression 只接受字符串时区。
     * @return ScheduledTrigger[]
     */
    public function plan(
        TaskTypeRegistry $registry,
        array $bots,
        CarbonInterface $lastTick,
        CarbonInterface $now,
        string $timezone,
    ): array {
        if ($bots === []) {
            return [];
        }

        $triggers = [];

        foreach ($registry->scheduled() as $type) {
            // 先按机器人筛选再算 cron：任务没被任何机器人启用时，连
            // cron 解析都省掉。
            $subscribed = array_values(array_filter(
                $bots,
                static fn (BotAccount $bot): bool => $bot->taskEnabled($type->getKey()),
            ));

            if ($subscribed === []) {
                continue;
            }

            // 扩展写错 cron 表达式只跳过该任务，不让整个 tick（所有任务）每分钟崩一次。
            try {
                $cron = new CronExpression((string) $type->getSchedule());
                $occurrence = $this->latestOccurrence($cron, $lastTick, $now, $timezone);
            } catch (\Throwable $e) {
                $this->log?->warning(sprintf(
                    '[bot-platform] 任务类型 "%s" 的 cron 表达式无效，已跳过：%s',
                    $type->getKey(),
                    $e->getMessage(),
                ));

                continue;
            }

            if ($occurrence === null) {
                continue;
            }

            foreach ($subscribed as $bot) {
                $triggers[] = [
                    'type' => $type,
                    'bot' => $bot,
                    'occurrence' => $occurrence,
                    'context' => $this->context($type, $bot, $occurrence),
                ];
            }
        }

        return $triggers;
    }

    /**
     * (lastTick, now] 内最后一次到期时刻（Y-m-d H:i）或 null。
     *
     * 直接取「不晚于 now 的最近一次实例」（getPreviousRunDate，含当分钟），
     * 它若严格晚于 lastTick 即窗口内最后一次到期，否则窗口内没有任何到期。
     * 停机一天后恢复也只算一次（O(1)），不会逐分钟推进循环。
     */
    private function latestOccurrence(
        CronExpression $cron,
        CarbonInterface $lastTick,
        CarbonInterface $now,
        string $timezone,
    ): ?string {
        $latest = $cron->getPreviousRunDate($now, 0, true, $timezone);

        // 返回的是 UTC/指定时区的 DateTime；格式化为分钟精度后与旧行为一致。
        return $latest > $lastTick ? $latest->format('Y-m-d H:i') : null;
    }

    /**
     * 组装 cron 触发的上下文（信封字段中的 run_id/dedupe_key 由
     * 调用方在占用后补上）。
     *
     * @return array<string, mixed>
     */
    private function context(BotTaskType $type, BotAccount $bot, string $occurrence): array
    {
        return [
            'task_key' => $type->getKey(),
            'bot_user_id' => (int) $bot->user_id,
            'occurrence' => $occurrence,
            'trigger' => 'cron',
            'config' => $bot->taskConfig($type->getKey()),
            'persona' => $bot->persona,
        ];
    }
}
