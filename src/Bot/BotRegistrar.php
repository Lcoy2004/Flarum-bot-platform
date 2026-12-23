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

namespace Lcoy\BotPlatform\Bot;

use Flarum\User\User;

/**
 * 机器人账号的注册与注销（唯一入口）。
 *
 * 此前面板（PanelActionController）与账号 API（AccountsController）各自
 * 实现了一套注册逻辑，防线不一致：API 端点既不拒绝管理员账号，也不
 * 自动入组。收敛到这里后，任何入口注册的机器人都经过同一防线：
 *
 *   - 必须是已存在的普通用户（管理员账号一律拒绝——管理员绕过全部
 *     策略，会让能力检查形同虚设）；
 *   - 不允许重复注册；
 *   - 注册即自动加入 Bot 分组，注销即退组（避免残留分组权限）。
 */
class BotRegistrar
{
    public function __construct(
        private readonly BotAccountService $bots,
        private readonly BotGroupService $groups,
    ) {
    }

    /**
     * 注册一个机器人账号。
     *
     * @return array{0: BotAccount|null, 1: string|null}
     *         成功返回 [账号, null]；失败返回 [null, 可读原因]。
     */
    public function register(int $userId): array
    {
        if ($userId <= 0) {
            return [null, '请填写有效的用户 ID。'];
        }

        $user = User::find($userId);

        if ($user === null) {
            return [null, sprintf('用户 #%d 不存在。', $userId)];
        }

        // 机器人绝不应是管理员：管理员绕过所有 Gate/Policy。
        if ($user->isAdmin()) {
            return [null, '管理员账号不能注册为机器人（会绕过全部授权检查）。'];
        }

        if (BotAccount::query()->where('user_id', $userId)->exists()) {
            return [null, sprintf('用户 #%d 已经是机器人账号。', $userId)];
        }

        $account = $this->bots->upsert($userId, true, null, null);

        // 全自动：新机器人立即加入 Bot 分组，管理员只需按任务要求授权一次。
        $this->groups->addUser($userId);

        return [$account, null];
    }

    /**
     * 注销一个机器人账号：删除接管声明并退出 Bot 分组。
     *
     * @return string|null 成功返回 null；账号不存在时返回可读原因。
     */
    public function deregister(int $userId): ?string
    {
        $account = BotAccount::query()->where('user_id', $userId)->first();

        if ($account === null) {
            return sprintf('用户 #%d 不是已注册的机器人账号。', $userId);
        }

        $account->delete();
        $this->bots->flush();

        // 与注册对称：退组避免“已不是机器人却仍具备机器人能力”。
        $this->groups->removeUser($userId);

        return null;
    }
}
