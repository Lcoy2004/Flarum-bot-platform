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
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 旧的独立面板地址 /admin/bot-platform 的兼容重定向。
 *
 * 面板已经内嵌进 admin SPA 的扩展设置页（`?tab=panel`），不再单开
 * 页面；保留该地址只是为了让旧书签与文档链接继续可用。
 */
class PanelRedirectController implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        return new RedirectResponse('/admin#/extension/lcoy-bot-platform?tab=panel');
    }
}
