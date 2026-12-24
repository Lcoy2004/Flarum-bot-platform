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

use Flarum\Http\RequestUtil;
use Lcoy\BotPlatform\Bot\BotAccount;
use Lcoy\BotPlatform\Bot\BotAccountService;
use Lcoy\BotPlatform\Bot\BotRegistrar;
use Lcoy\BotPlatform\Task\TaskTypeRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 编排面板的全部写操作（单一入口 + action 字段）。
 *
 * 每个 action 只改自己那一小块状态（任务编排 / 启停 / 人格 / 增删），
 * 避免整表覆盖造成并发写丢失。所有入参都做白名单与存在性校验。
 *
 * 机器人账号的注册/注销经 BotRegistrar（与账号 API 同一防线：拒绝
 * 管理员、自动入组/退组）。
 *
 * 认证与 CSRF 由 admin 应用的中间件保证（RequireAdministrateAbility +
 * CheckCsrfToken），这里再 assertAdmin 一次作为纵深防御。
 */
class PanelActionController implements RequestHandlerInterface
{
    public function __construct(
        private readonly BotAccountService $bots,
        private readonly BotRegistrar $registrar,
        private readonly TaskTypeRegistry $registry,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $body = (array) $request->getParsedBody();
        $action = (string) ($body['action'] ?? '');

        if (! in_array($action, ['add', 'remove', 'toggle', 'persona', 'priority', 'assign'], true)) {
            return Json::respond(['ok' => false, 'error' => '未知操作：'.$action], 422);
        }

        // 严格解析正整数：避免 "7abc" 这类脏值被 (int) 截断后误改其他机器人；
        // filter_var 会把布尔 true 转成 1，布尔值单独拒绝。
        $rawUserId = $body['userId'] ?? null;
        $userId = is_bool($rawUserId)
            ? false
            : filter_var($rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($userId === false) {
            return Json::respond(['ok' => false, 'error' => '缺少有效的 userId。'], 422);
        }

        return match ($action) {
            'add' => $this->add($userId),
            'remove' => $this->remove($userId),
            'toggle' => $this->toggle($userId, $body['isEnabled'] ?? null),
            'persona' => $this->persona($userId, $body['persona'] ?? ''),
            'priority' => $this->priority($userId, $body['priority'] ?? null),
            'assign' => $this->assign($userId, $body['tasks'] ?? []),
            default => Json::respond(['ok' => false, 'error' => '未知操作：'.$action], 422),
        };
    }

    private function add(int $userId): ResponseInterface
    {
        [$account, $error] = $this->registrar->register($userId);

        if ($account === null) {
            return Json::respond(['ok' => false, 'error' => $error], 422);
        }

        return Json::respond([
            'ok' => true,
            'account' => [
                'userId' => (int) $account->user_id,
                'username' => (string) ($account->user->username ?? ('#'.$account->user_id)),
                'isEnabled' => (bool) $account->is_enabled,
                'priority' => $account->weight(),
                'persona' => '',
                'tasks' => [],
            ],
        ]);
    }

    private function remove(int $userId): ResponseInterface
    {
        if ($error = $this->registrar->deregister($userId)) {
            return Json::respond(['ok' => false, 'error' => $error], 404);
        }

        return Json::respond(['ok' => true]);
    }

    private function toggle(int $userId, mixed $rawEnabled): ResponseInterface
    {
        // 严格布尔解析：PHP 的 (bool) "false" 是 true，脏值会反转启停语义。
        $enabled = filter_var($rawEnabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($enabled === null) {
            return Json::respond(['ok' => false, 'error' => 'isEnabled 必须是布尔值（true/false）。'], 422);
        }

        $account = BotAccount::query()->where('user_id', $userId)->first();

        if ($account === null) {
            return Json::respond(['ok' => false, 'error' => '该机器人账号不存在。'], 404);
        }

        $account->is_enabled = $enabled;
        $account->save();
        $this->bots->flush();

        return Json::respond(['ok' => true, 'isEnabled' => (bool) $account->is_enabled]);
    }

    private function persona(int $userId, mixed $persona): ResponseInterface
    {
        if (! is_string($persona)) {
            return Json::respond(['ok' => false, 'error' => 'persona 必须是字符串。'], 422);
        }

        $account = BotAccount::query()->where('user_id', $userId)->first();

        if ($account === null) {
            return Json::respond(['ok' => false, 'error' => '该机器人账号不存在。'], 404);
        }

        $account->persona = $persona === '' ? null : $persona;
        $account->save();
        $this->bots->flush();

        return Json::respond(['ok' => true]);
    }

    private function priority(int $userId, mixed $rawPriority): ResponseInterface
    {
        $priority = is_bool($rawPriority) ? false : filter_var($rawPriority, FILTER_VALIDATE_INT);

        if ($priority === false || $priority < BotAccount::WEIGHT_MIN || $priority > BotAccount::WEIGHT_MAX) {
            return Json::respond(['ok' => false, 'error' => sprintf('权重必须是 %d..%d 的整数。', BotAccount::WEIGHT_MIN, BotAccount::WEIGHT_MAX)], 422);
        }

        $account = $this->bots->setPriority($userId, $priority);

        if ($account === null) {
            return Json::respond(['ok' => false, 'error' => '该机器人账号不存在。'], 404);
        }

        return Json::respond(['ok' => true, 'priority' => $account->weight()]);
    }

    /**
     * 保存拖拽结果：tasks 为有序数组 [{key, config}]，顺序即启用顺序。
     */
    private function assign(int $userId, mixed $tasks): ResponseInterface
    {
        if (! is_array($tasks)) {
            return Json::respond(['ok' => false, 'error' => 'tasks 必须是数组。'], 422);
        }

        $known = array_keys($this->registry->all());
        $seen = [];

        foreach ($tasks as $task) {
            $key = is_array($task) ? (string) ($task['key'] ?? '') : '';

            if ($key === '') {
                return Json::respond(['ok' => false, 'error' => '任务项缺少 key。'], 422);
            }

            // 白名单：只接受注册表里存在的任务 key，防止写入任意键。
            if (! in_array($key, $known, true)) {
                return Json::respond(['ok' => false, 'error' => sprintf('未知任务类型：%s', $key)], 422);
            }

            // 同一任务在同一机器人上只能出现一次（去重键依赖这一点）。
            if (isset($seen[$key])) {
                return Json::respond(['ok' => false, 'error' => sprintf('任务 %s 重复出现。', $key)], 422);
            }

            $seen[$key] = true;
        }

        $account = $this->bots->saveAssignments($userId, $tasks);

        if ($account === null) {
            return Json::respond(['ok' => false, 'error' => '该机器人账号不存在。'], 404);
        }

        return Json::respond(['ok' => true, 'tasks' => array_keys((array) $account->task_config)]);
    }
}
