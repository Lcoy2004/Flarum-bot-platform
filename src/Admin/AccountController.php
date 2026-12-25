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
use Lcoy\BotPlatform\Bot\BotRegistrar;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * DELETE /api/bot-platform/accounts/{userId}：注销一个机器人账号。
 *
 * 路由参数是**用户 ID**（与其他端点及管理面板一致）。只移除平台接管
 * 声明并退出 Bot 分组，不影响该用户本身。
 */
class AccountController implements RequestHandlerInterface
{
    public function __construct(
        private readonly BotRegistrar $registrar,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $userId = (int) $request->getAttribute('userId');

        if ($error = $this->registrar->deregister($userId)) {
            return Json::respond(['error' => $error], 404);
        }

        return Json::respond(['deleted' => $userId]);
    }
}
