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

namespace Lcoy\BotPlatform\Admin;

use Carbon\Carbon;
use Flarum\Http\RequestUtil;
use Lcoy\BotPlatform\Bot\BotAccount;
use Lcoy\BotPlatform\Bot\BotAccountService;
use Lcoy\BotPlatform\Run\DispatchResult;
use Lcoy\BotPlatform\Run\TriggerDispatcher;
use Lcoy\BotPlatform\Task\TaskTypeRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST /api/bot-platform/run —— 手动触发一次任务实例。
 *
 * 存在的意义：扩展作者注册任务后不必等 cron 边界就能验证端到端链路。
 * 与调度触发完全同构：同样占用 dedupe_key、同样入队、同样在 worker 里
 * 做能力检查与执行，因此验证结果对 cron 场景有效。
 *
 * 去重键带时间戳与随机后缀：重复点击会各生成一次运行（便于连续调试），
 * 而不会与 cron / 事件实例互相吞掉。
 */
class ManualRunController implements RequestHandlerInterface
{
    public function __construct(
        private readonly TaskTypeRegistry $registry,
        private readonly BotAccountService $bots,
        private readonly TriggerDispatcher $dispatcher,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $body = (array) $request->getParsedBody();
        $taskKey = (string) ($body['taskKey'] ?? '');
        $userId = (int) ($body['userId'] ?? 0);

        $type = $this->registry->get($taskKey);

        if ($type === null) {
            return Json::respond(['ok' => false, 'error' => sprintf('未知任务类型：%s', $taskKey)], 422);
        }

        $bots = $this->targets($taskKey, $userId);

        if ($bots === []) {
            return Json::respond([
                'ok' => false,
                'error' => $userId > 0
                    ? '该机器人不存在，或未启用此任务。'
                    : '没有任何启用的机器人订阅了此任务。',
            ], 422);
        }

        $occurrence = Carbon::now()->format('Y-m-d H:i:s');
        $queued = [];
        $skipped = [];
        $entries = [];
        $userIds = [];

        foreach ($bots as $bot) {
            $context = [
                'task_key' => $type->getKey(),
                'bot_user_id' => (int) $bot->user_id,
                'occurrence' => $occurrence,
                'trigger' => 'manual',
                'config' => $bot->taskConfig($type->getKey()),
                'persona' => $bot->persona,
            ];

            // 带随机后缀：手动触发是有意的重复执行，不应被上一轮的去重键挡住。
            $dedupeKey = implode('|', [
                $type->getKey(),
                (int) $bot->user_id,
                'manual',
                $occurrence,
                bin2hex(random_bytes(4)),
            ]);

            $entries[] = [
                'type' => $type,
                'bot' => $bot,
                'context' => $context,
                'dedupe_key' => $dedupeKey,
                'payload' => [
                    'trigger' => 'manual',
                    'occurrence' => $occurrence,
                ],
            ];
            $userIds[] = (int) $bot->user_id;
        }

        try {
            // 多个目标机器人合并排入一个统一 Drain Job，由 Drain 内部并发执行。
            $results = $this->dispatcher->enqueueBatch($entries);
        } catch (\Throwable $e) {
            return Json::respond(['ok' => false, 'error' => '入队失败：'.$e->getMessage()], 500);
        }

        foreach ($results as $index => $result) {
            if ($result->queued()) {
                $queued[] = ['userId' => $userIds[$index], 'runId' => (int) $result->run->id];

                continue;
            }

            $skipped[] = [
                'userId' => $userIds[$index],
                'reason' => $result->status === DispatchResult::INVALID
                    ? (string) $result->reason
                    : '去重键冲突，请重试。',
            ];
        }

        return Json::respond([
            'ok' => $queued !== [],
            'queued' => $queued,
            'skipped' => $skipped,
        ]);
    }

    /**
     * 目标机器人：指定 userId 时只跑那一个；否则对全部订阅者跑。
     *
     * @return array<int, BotAccount>
     */
    private function targets(string $taskKey, int $userId): array
    {
        if ($userId > 0) {
            $account = BotAccount::query()
                ->where('user_id', $userId)
                ->where('is_enabled', true)
                ->first();

            return $account !== null && $account->taskEnabled($taskKey) ? [$account] : [];
        }

        return array_values(array_filter(
            $this->bots->enabledAccounts()->all(),
            static fn (BotAccount $bot): bool => $bot->taskEnabled($taskKey),
        ));
    }
}
