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

namespace Lcoy\BotPlatform\Task;

use Closure;

/**
 * 任务类型注册表。
 *
 * 平台所有触发机制（调度 tick、事件监听）只通过本注册表发现任务，
 * 不依赖任何具体实现——外部扩展经 Extend\BotTaskTypes 注册的任务
 * 与内置任务完全同权。类名由服务提供者从容器绑定
 * 'lcoy.bot-platform.task-classes' 传入，实例惰性构造、单例缓存，
 * getKey() 冲突时立即抛错（启动期快速失败）。
 *
 * @phpstan-type Factory Closure(class-string<BotTaskType>): BotTaskType
 */
class TaskTypeRegistry
{
    /** @var array<string, BotTaskType> key => 实例（按 getKey() 索引） */
    private array $instances = [];

    /** @var array<class-string<BotTaskType>> */
    private array $classes;

    /** @param array<class-string<BotTaskType>> $classes */
    public function __construct(
        array $classes,
        private readonly Closure $factory,
    ) {
        $this->classes = array_values(array_unique($classes));
    }

    /**
     * 注册表中的全部任务类型（构造一次后缓存）。
     *
     * @return BotTaskType[] key => BotTaskType
     */
    public function all(): array
    {
        if ($this->instances === [] && $this->classes !== []) {
            $this->instantiate();
        }

        return $this->instances;
    }

    /**
     * 只含 cron 触发（getSchedule() 非 null）的类型。
     *
     * @return BotTaskType[]
     */
    public function scheduled(): array
    {
        return array_filter($this->all(), static fn (BotTaskType $type): bool => $type->getSchedule() !== null);
    }

    /**
     * 声明订阅指定事件类的类型集合。
     *
     * @param class-string $eventClass
     * @return BotTaskType[]
     */
    public function forEvent(string $eventClass): array
    {
        return array_filter(
            $this->all(),
            static fn (BotTaskType $type): bool => in_array($eventClass, $type->getEvents(), true)
        );
    }

    public function get(string $key): ?BotTaskType
    {
        $this->all();

        return $this->instances[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * 是否至少有一个任务类型（tick 的快速短路条件）。
     */
    public function isEmpty(): bool
    {
        return $this->classes === [];
    }

    private function instantiate(): void
    {
        foreach ($this->classes as $class) {
            $type = ($this->factory)($class);

            $key = $type->getKey();

            if (isset($this->instances[$key])) {
                throw new \RuntimeException(sprintf(
                    '[bot-platform] 任务类型 key 冲突："%s" 同时被 %s 与 %s 注册。',
                    $key,
                    get_class($this->instances[$key]),
                    $class,
                ));
            }

            $this->instances[$key] = $type;
        }
    }
}
