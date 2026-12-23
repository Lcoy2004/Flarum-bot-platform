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
use Flarum\Settings\SettingsRepositoryInterface;
use Lcoy\BotPlatform\Job\BotDrainJob;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST /api/bot-platform/settings：读写本扩展设置（tick 开关/频率、
 * 记录保留期、清扫阈值、机器人事件防级联开关）。
 *
 * 平台设置的键是封闭集合（白名单）：管理员只能改这几个键，不开放
 * 任意 settings 键写入。
 */
class SettingsController implements RequestHandlerInterface
{
    /** @var array<string> 平台自有设置键（唯一可经本端点修改的集合） */
    private const SETTING_KEYS = [
        'lcoy-bot-platform.tick.enabled',
        'lcoy-bot-platform.tick.frequency',
        'lcoy-bot-platform.runs.retention_days',
        'lcoy-bot-platform.stale.minutes',
        'lcoy-bot-platform.events.ignore_bot_actors',
        BotDrainJob::BATCH_SIZE_KEY,
        BotDrainJob::CONCURRENCY_KEY,
    ];

    /** @var array<string> 布尔语义的键（其余按整数/字符串处理） */
    private const BOOLEAN_KEYS = [
        'lcoy-bot-platform.tick.enabled',
        'lcoy-bot-platform.events.ignore_bot_actors',
    ];

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $body = (array) $request->getParsedBody();

        $updates = [];

        foreach (self::SETTING_KEYS as $key) {
            if (array_key_exists($key, $body)) {
                $updates[$key] = $body[$key];
            }
        }

        $errors = $this->validate($updates);

        if ($errors !== []) {
            return Json::respond(['error' => implode(' ', $errors), 'keys' => $errors], 422);
        }

        foreach ($updates as $key => $value) {
            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $this->settings->set($key, (bool) $value);

                continue;
            }

            if ($key === 'lcoy-bot-platform.tick.frequency') {
                $this->settings->set($key, (string) $value);

                continue;
            }

            // 其余都是正整数键（上限已在 validate() 校验，这里只兜底收敛下限）。
            $this->settings->set($key, max(1, (int) $value));
        }

        // 回显全部平台设置的当前值，方便调用方核对。
        $current = [];

        foreach (self::SETTING_KEYS as $key) {
            $current[$key] = $this->settings->get($key);
        }

        return Json::respond(['settings' => $current]);
    }

    /**
     * @param array<string, mixed> $updates
     * @return array<string, string> 键 => 错误信息
     */
    private function validate(array $updates): array
    {
        $errors = [];

        if (array_key_exists('lcoy-bot-platform.tick.frequency', $updates)) {
            $frequency = (string) $updates['lcoy-bot-platform.tick.frequency'];

            if (! in_array($frequency, ['minute', '5min', '10min', '15min', '30min', 'hour'], true)) {
                $errors['lcoy-bot-platform.tick.frequency'] = '频率只支持 minute/5min/10min/15min/30min/hour。';
            }
        }

        foreach (['lcoy-bot-platform.runs.retention_days', 'lcoy-bot-platform.stale.minutes'] as $key) {
            if (array_key_exists($key, $updates) && (int) $updates[$key] < 1) {
                $errors[$key] = '必须是不小于 1 的整数。';
            }
        }

        // 并发与批量：范围与 BotDrainJob 的常量保持一致。
        $ranges = [
            BotDrainJob::BATCH_SIZE_KEY => [
                BotDrainJob::BATCH_SIZE_MIN,
                BotDrainJob::BATCH_SIZE_MAX,
            ],
            BotDrainJob::CONCURRENCY_KEY => [
                BotDrainJob::CONCURRENCY_MIN,
                BotDrainJob::CONCURRENCY_MAX,
            ],
        ];

        foreach ($ranges as $key => [$min, $max]) {
            if (! array_key_exists($key, $updates)) {
                continue;
            }

            $value = (int) $updates[$key];

            if ($value < $min || $value > $max) {
                $errors[$key] = sprintf('必须是 %d..%d 的整数。', $min, $max);
            }
        }

        return $errors;
    }
}
