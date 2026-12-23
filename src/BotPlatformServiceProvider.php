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

namespace Lcoy\BotPlatform;

use Flarum\Foundation\AbstractServiceProvider;
use Illuminate\Contracts\Container\Container;
use Lcoy\BotPlatform\Action\BotAction;
use Lcoy\BotPlatform\Bot\BotAccountService;
use Lcoy\BotPlatform\Bot\BotGroupService;
use Lcoy\BotPlatform\Bot\BotRegistrar;
use Lcoy\BotPlatform\Capability\CapabilityGuard;
use Lcoy\BotPlatform\Run\RunManager;
use Lcoy\BotPlatform\Run\RunStats;
use Lcoy\BotPlatform\Run\TriggerDispatcher;
use Lcoy\BotPlatform\Task\TaskSourceResolver;
use Lcoy\BotPlatform\Task\TaskTypeRegistry;

/**
 * 平台容器绑定。
 *
 * 唯一的关键约定：'lcoy.bot-platform.task-classes' 是任务类型类名的数组
 * 绑定，其他扩展的 BotTaskTypes Extender 通过 Container::extend() 向其
 * 追加类名。Laravel 的 extend() 对尚未注册的绑定只会延迟记录、注册后再
 * 应用，因此扩展加载顺序（无论 bot-platform 先后）都不影响注册结果。
 */
class BotPlatformServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        // 任务类型类名清单。默认为空数组：核心不内置任何具体业务任务，
        // NoopTask 只在 extend.php 中通过 BotTaskTypes 注册（可禁用）。
        $this->container->singleton('lcoy.bot-platform.task-classes', fn (): array => []);

        $this->container->singleton(TaskTypeRegistry::class, function (Container $container): TaskTypeRegistry {
            /** @var array<class-string> $classes */
            $classes = $container->make('lcoy.bot-platform.task-classes');

            return new TaskTypeRegistry(
                /** @phpstan-ignore-next-line */
                $classes,
                fn (string $class) => $container->make($class)
            );
        });

        $this->container->singleton(BotAccountService::class);
        $this->container->singleton(BotGroupService::class);
        $this->container->singleton(BotRegistrar::class);
        $this->container->singleton(BotAction::class);
        $this->container->singleton(TaskSourceResolver::class);
        $this->container->singleton(RunManager::class);
        $this->container->singleton(TriggerDispatcher::class);
        $this->container->singleton(RunStats::class);
        $this->container->singleton(CapabilityGuard::class);
    }
}
