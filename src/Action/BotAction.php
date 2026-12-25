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

namespace Lcoy\BotPlatform\Action;

use Flarum\Api\Client;
use Flarum\User\User;
use Lcoy\BotPlatform\Contracts\ActionContext;
use Psr\Http\Message\ResponseInterface;

/**
 * 任务执行 API：以机器人账号身份执行论坛动作。
 *
 * 这是给**其他扩展**用的公共入口。所有动作都经由 Flarum 的
 * `Flarum\Api\Client` 发起内部 JSON:API 请求，并显式 `withActor($actor)`：
 *
 *  - 授权走原生 Gate/Policy（该 actor 无权即失败）；
 *  - 校验、事件（Posted/Started/Renamed/DiscussionWasLocked…）、格式化、
 *    通知、限流全部照常触发；
 *  - 不绕过任何 Flarum 机制。
 *
 * 覆盖范围（字段均已按 Flarum 2.1 源码核对）：
 *
 *  内容      reply / startDiscussion（支持带标签） / editPost /
 *            editDiscussionContent / deletePost / deleteDiscussion
 *  可见性    hidePost / hideDiscussion
 *  讨论状态  renameDiscussion / lockDiscussion / stickDiscussion
 *  标签      tagDiscussion / addTags / removeTags / discussionTags /
 *            listTags / searchTags / findTag / discussionsByTag
 *            （依赖 flarum/tags；未启用时调用会以 4xx 失败）
 *  互动      likePost（依赖 flarum/likes；未启用时调用会以 4xx 失败）
 *  私信      sendDirectMessage / startDialog / sendDialogMessage /
 *            listDialogs / findDialog / dialogMessages / markDialogRead
 *            （依赖 flarum/messages；未启用时调用会以 4xx 失败）
 *  私密讨论  startPrivateDiscussion / privateDiscussions / discussionRecipients /
 *            addPrivateRecipients / removePrivateRecipients / makeDiscussionPublic
 *            （依赖 fof/byobu；未启用时调用会以 4xx 失败）
 *  查询      get / findDiscussion / findPost / recentDiscussions /
 *            discussionPosts / findUser / searchUsers
 *  扩展动作  action（调用内置/第三方 BotActionHandler，见 Contracts 与 Extend\BotActions）
 *  兜底      request（任意 JSON:API 端点）
 */
class BotAction
{
    public function __construct(
        private readonly Client $client,
        private readonly BotActionRegistry $actions,
    ) {
    }

    // -- 内容 ---------------------------------------------------------------

    /**
     * 回复讨论。返回新建 post 资源。
     */
    public function reply(User $actor, int $discussionId, string $content): array
    {
        return $this->request($actor, 'POST', '/posts', [
            'data' => [
                'type' => 'posts',
                'attributes' => ['content' => $content],
                'relationships' => [
                    'discussion' => [
                        'data' => ['type' => 'discussions', 'id' => (string) $discussionId],
                    ],
                ],
            ],
        ]);
    }

    /**
     * 发起新讨论（首帖即 $content）。返回新建 discussion 资源。
     *
     * 依赖 flarum/tags 的站点通常对标签有数量要求（例如至少一个主标签 +
     * 一个副标签）。传入 $tagIds 即可在创建时带标签，避免“先发帖再打标签”
     * 被标签数量校验拦截。
     *
     * @param array $attributes 额外属性（标签请用 $tagIds，不要塞进这里）
     * @param array<int, int|string> $tagIds 标签 ID 或 slug
     */
    public function startDiscussion(
        User $actor,
        string $title,
        string $content,
        array $attributes = [],
        array $tagIds = [],
    ): array {
        $data = [
            'type' => 'discussions',
            'attributes' => ['title' => $title, 'content' => $content] + $attributes,
        ];

        if ($tagIds !== []) {
            $data['relationships'] = [
                'tags' => ['data' => $this->tagIdentifiers($actor, $tagIds)],
            ];
        }

        return $this->request($actor, 'POST', '/discussions', ['data' => $data]);
    }

    /**
     * 编辑帖子内容（需要 edit 权限；会触发 Revised 事件与编辑记录）。
     */
    public function editPost(User $actor, int $postId, string $content): array
    {
        return $this->update($actor, 'posts', $postId, ['content' => $content]);
    }

    /**
     * 编辑讨论的正文（= 首帖内容，对应"修改文章"场景）。
     *
     * 内部先经 GET /discussions/{id}?include=firstPost 定位首帖，
     * 再对它执行 editPost：机器人需要同时拥有「查看该讨论」与
     * 「编辑首帖」权限，缺一即失败并给出可读原因。
     *
     * @throws BotActionFailed 讨论不存在、不可见或无编辑权限时抛出
     */
    public function editDiscussionContent(User $actor, int $discussionId, string $content): array
    {
        $discussion = $this->findDiscussion($actor, $discussionId, ['firstPost']);

        $firstPostId = $discussion === null
            ? 0
            : (int) ($discussion['relationships']['firstPost']['data']['id'] ?? 0);

        if ($firstPostId === 0) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法编辑讨论 #%d：讨论不存在、不可见或没有首帖。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        return $this->editPost($actor, $firstPostId, $content);
    }

    /**
     * 删除讨论（需要 delete 权限；连同全部帖子一起删除，不可恢复）。
     */
    public function deleteDiscussion(User $actor, int $discussionId): array
    {
        return $this->request($actor, 'DELETE', '/discussions/'.$discussionId);
    }

    /**
     * 删除帖子（需要 delete 权限）。
     */
    public function deletePost(User $actor, int $postId): array
    {
        return $this->request($actor, 'DELETE', '/posts/'.$postId);
    }

    // -- 可见性 -------------------------------------------------------------

    /**
     * 隐藏 / 恢复帖子（需要 hide 权限）。
     */
    public function hidePost(User $actor, int $postId, bool $hidden = true): array
    {
        return $this->update($actor, 'posts', $postId, ['isHidden' => $hidden]);
    }

    /**
     * 隐藏 / 恢复讨论。
     */
    public function hideDiscussion(User $actor, int $discussionId, bool $hidden = true): array
    {
        return $this->update($actor, 'discussions', $discussionId, ['isHidden' => $hidden]);
    }

    // -- 讨论状态 -----------------------------------------------------------

    /**
     * 修改讨论标题（走 rename()，会派发 Renamed 事件并生成事件帖）。
     */
    public function renameDiscussion(User $actor, int $discussionId, string $title): array
    {
        return $this->update($actor, 'discussions', $discussionId, ['title' => $title]);
    }

    /**
     * 锁定 / 解锁讨论（依赖 flarum/lock；会生成锁定事件帖）。
     */
    public function lockDiscussion(User $actor, int $discussionId, bool $locked = true): array
    {
        return $this->update($actor, 'discussions', $discussionId, ['isLocked' => $locked]);
    }

    /**
     * 置顶 / 取消置顶（依赖 flarum/sticky）。
     */
    public function stickDiscussion(User $actor, int $discussionId, bool $sticky = true): array
    {
        return $this->update($actor, 'discussions', $discussionId, ['isSticky' => $sticky]);
    }

    // -- 标签（依赖 flarum/tags） -------------------------------------------

    /**
     * 设置讨论的标签集合（**全量替换**，不是追加）。依赖 flarum/tags。
     *
     * 传入完整目标集合；若只想增删个别标签，用 addTags / removeTags。
     * 标签 ID 或 slug 均可；结果仍须满足站点的标签数量限制与权限
     * （例如至少一个主标签 + 一个副标签，除非有 bypassTagCounts）。
     *
     * @param array<int, int|string> $tagIds 标签 ID 或 slug
     */
    public function tagDiscussion(User $actor, int $discussionId, array $tagIds): array
    {
        return $this->update($actor, 'discussions', $discussionId, [], [
            'tags' => ['data' => $this->tagIdentifiers($actor, $tagIds)],
        ]);
    }

    /**
     * 给讨论追加标签（保留现有标签）。依赖 flarum/tags。
     *
     * @param array<int, int|string> $tagIds 标签 ID 或 slug
     */
    public function addTags(User $actor, int $discussionId, array $tagIds): array
    {
        $current = $this->discussionTagIds($actor, $discussionId);

        return $this->tagDiscussion($actor, $discussionId, array_merge(
            $current,
            $this->resolveTagIds($actor, $tagIds),
        ));
    }

    /**
     * 从讨论移除指定标签（保留其余标签）。依赖 flarum/tags。
     *
     * 传入当前未挂载的标签无副作用；若移除后不满足站点最少标签数，
     * API 会返回校验错误。
     *
     * @param array<int, int|string> $tagIds 标签 ID 或 slug
     */
    public function removeTags(User $actor, int $discussionId, array $tagIds): array
    {
        $current = $this->discussionTagIds($actor, $discussionId);
        $remove = $this->resolveTagIds($actor, $tagIds);

        return $this->tagDiscussion($actor, $discussionId, array_values(array_diff($current, $remove)));
    }

    /**
     * 读取讨论当前的标签资源列表（依赖 flarum/tags）。
     *
     * 讨论不存在或机器人不可见时返回 null；无标签返回 []。
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function discussionTags(User $actor, int $discussionId): ?array
    {
        $payload = $this->findPayload($actor, '/discussions/'.$discussionId, ['include' => 'tags']);

        if ($payload === null) {
            return null;
        }

        $ids = $this->relationshipIds($payload['data']['relationships']['tags'] ?? null, 'tags');

        $byId = [];

        foreach ($payload['included'] ?? [] as $row) {
            if (is_array($row) && ($row['type'] ?? '') === 'tags' && isset($row['id'])) {
                $byId[(string) $row['id']] = $row;
            }
        }

        $tags = [];

        foreach ($ids as $id) {
            $tags[] = $byId[$id] ?? ['type' => 'tags', 'id' => $id];
        }

        return $tags;
    }

    /**
     * 列出机器人可见的标签（依赖 flarum/tags）。
     *
     * @param array<string, mixed> $queryParams 例如 ['filter' => ['q' => '公告'], 'page' => ['limit' => 50]]
     */
    public function listTags(User $actor, array $queryParams = []): array
    {
        return $this->get($actor, '/tags', $queryParams);
    }

    /**
     * 按关键词搜索标签（依赖 flarum/tags）。
     *
     * @param int $limit 1-50，超出会被收敛
     */
    public function searchTags(User $actor, string $query, int $limit = 20): array
    {
        return $this->get($actor, '/tags', [
            'filter' => ['q' => $query],
            'page' => ['limit' => max(1, min(50, $limit))],
        ]);
    }

    /**
     * 取单个标签（ID 或 slug 均可）；不存在或不可见时返回 null。
     */
    public function findTag(User $actor, int|string $tag): ?array
    {
        return $this->findOne($actor, '/tags/'.rawurlencode((string) $tag));
    }

    /**
     * 按标签筛选讨论（依赖 flarum/tags）。
     *
     * @param string $tagSlug 标签 slug；多个用逗号分隔（OR），前缀 - 表示排除
     * @param array<string, mixed> $queryParams 其他查询参数（filter/page/sort）
     */
    public function discussionsByTag(User $actor, string $tagSlug, array $queryParams = []): array
    {
        // 合并而非覆盖调用方传入的 filter（如 filter[q]），并防非数组脏值。
        $filter = is_array($queryParams['filter'] ?? null) ? $queryParams['filter'] : [];
        $filter['tag'] = $tagSlug;

        return $this->get($actor, '/discussions', ['filter' => $filter] + $queryParams);
    }

    // -- 互动 ---------------------------------------------------------------

    /**
     * 点赞 / 取消点赞（依赖 flarum/likes）。
     *
     * likes 没有独立端点：它在 Post 资源上暴露 write-only 的 `isLiked`。
     */
    public function likePost(User $actor, int $postId, bool $liked = true): array
    {
        return $this->update($actor, 'posts', $postId, ['isLiked' => $liked]);
    }

    // -- 私信（依赖 flarum/messages）----------------------------------------

    /**
     * 给单个用户发私信（一对一会话）。
     *
     * 两人之间已有直接会话时，flarum/messages 会复用该会话继续发消息
     * （不会重复开第二条会话），与前端撰写私信的行为一致。
     *
     * 权限：机器人须具备「发私信」权限（分组权限 `dialog.sendMessage`），
     * 且不能发给关闭了新会话的用户（除非机器人另有
     * `dialog.messageUsersWithoutPermission` 权限）。
     */
    public function sendDirectMessage(User $actor, int $userId, string $content): array
    {
        if ($userId <= 0) {
            throw new BotActionFailed('收件用户 ID 必须是正整数。');
        }

        if ($userId === (int) $actor->id) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」不能给自己发私信。',
                $this->actorLabel($actor),
            ));
        }

        return $this->createDialogMessage($actor, $content, [$userId]);
    }

    /**
     * 发起群聊会话（多个用户，可附带用户组）。
     *
     * 与单聊不同：**每次调用都会新建一个群聊**，即使成员完全相同（群聊
     * 是「关于某件事」的，同一批人可以有多个）。要续聊请用
     * {@see sendDialogMessage()} 传入已获得的会话 ID。
     *
     * 投递给用户组（$groupIds）还需站点开启用户组投递，且机器人具备
     * `dialog.messageGroups` 权限；按用户投递则只需 `dialog.sendMessage`。
     *
     * @param array<int, int|string> $userIds 收件用户 ID（机器人自己的 ID 会被自动忽略）
     * @param array<int, int|string> $groupIds 收件用户组 ID
     */
    public function startDialog(User $actor, array $userIds, string $content, array $groupIds = []): array
    {
        $users = $this->normalizeRecipientIds($userIds, (int) $actor->id);
        $groups = $this->normalizeRecipientIds($groupIds, 0);

        if ($users === [] && $groups === []) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法发起会话：至少需要一个有效的收件用户 ID（不能是机器人自己）或用户组 ID。',
                $this->actorLabel($actor),
            ));
        }

        return $this->createDialogMessage($actor, $content, $users, $groups);
    }

    /**
     * 往已有会话里发一条消息。
     *
     * 机器人必须是该会话成员且有发言权限（`sendMessage` 策略走原生
     * DialogPolicy：成员身份 + 发言权限，缺一以 4xx 失败）。
     */
    public function sendDialogMessage(User $actor, int $dialogId, string $content): array
    {
        return $this->request($actor, 'POST', '/dialog-messages', [
            'data' => [
                'type' => 'dialog-messages',
                'attributes' => ['content' => $content],
                'relationships' => [
                    'dialog' => [
                        'data' => ['type' => 'dialogs', 'id' => (string) $dialogId],
                    ],
                ],
            ],
        ]);
    }

    /**
     * 机器人的会话列表（默认按最近消息排序，仅返回自己是成员的会话）。
     *
     * @param array<string, mixed> $queryParams 例如 ['page' => ['limit' => 20], 'include' => 'users,lastMessage']
     */
    public function listDialogs(User $actor, array $queryParams = []): array
    {
        return $this->get($actor, '/dialogs', $queryParams);
    }

    /**
     * 取单个会话资源；不存在或机器人不是成员时返回 null（404 归一）。
     *
     * 常用字段：`id`、`attributes.lastMessageId`（末尾消息 ID，配合
     * {@see dialogMessages()} 增量拉取）、`relationships.users`。
     *
     * @param array<int, string> $include 例如 ['users', 'lastMessage']
     */
    public function findDialog(User $actor, int $dialogId, array $include = []): ?array
    {
        return $this->findOne($actor, '/dialogs/'.$dialogId, $include);
    }

    /**
     * 某会话的消息列表（`filter[dialog]` 已由平台填好；默认最新在前）。
     *
     * 每条消息含 `attributes.number`（会话内序号，从 1 递增）与
     * `attributes.contentHtml`，可用于判断"有没有新消息"。
     *
     * @param array<string, mixed> $queryParams 例如 ['page' => ['limit' => 20]]
     */
    public function dialogMessages(User $actor, int $dialogId, array $queryParams = []): array
    {
        $filter = is_array($queryParams['filter'] ?? null) ? $queryParams['filter'] : [];
        $filter['dialog'] = $dialogId;
        $queryParams['filter'] = $filter;

        return $this->get($actor, '/dialog-messages', $queryParams);
    }

    /**
     * 把会话标记为已读（截止到最新一条消息）。
     *
     * 机器人处理完积压私信后调用，避免其账号长期挂着未读计数；
     * 重复调用幂等（只前移，不会回退）。
     */
    public function markDialogRead(User $actor, int $dialogId): array
    {
        $dialog = $this->findDialog($actor, $dialogId);

        if ($dialog === null) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法标记会话 #%d 为已读：会话不存在或机器人不是成员。',
                $this->actorLabel($actor),
                $dialogId,
            ));
        }

        // API 只在值大于 0 时真正写入并派发 ReadDialog；没有消息时是一次无害的空更新。
        $lastMessageId = (int) ($dialog['attributes']['lastMessageId'] ?? 0);

        return $this->update($actor, 'dialogs', $dialogId, ['lastReadMessageId' => $lastMessageId]);
    }

    /**
     * 发起一条新私信 / 新会话（POST /dialog-messages）。
     *
     * flarum/messages 的「新建会话」不走 /dialogs 而是走 /dialog-messages：
     * 把收件人放在 attributes.users / attributes.groups 上，由资源在
     * 创建消息的同一事务里建会话（单个用户时复用已有直接会话）。
     *
     * @param array<int, int> $userIds
     * @param array<int, int> $groupIds
     */
    private function createDialogMessage(User $actor, string $content, array $userIds, array $groupIds = []): array
    {
        $attributes = ['content' => $content];

        if ($userIds !== []) {
            $attributes['users'] = array_map(static fn (int $id): array => ['id' => $id], $userIds);
        }

        if ($groupIds !== []) {
            $attributes['groups'] = array_map(static fn (int $id): array => ['id' => $id], $groupIds);
        }

        return $this->request($actor, 'POST', '/dialog-messages', [
            'data' => [
                'type' => 'dialog-messages',
                'attributes' => $attributes,
            ],
        ]);
    }

    /**
     * 把混杂的收件人 ID 列表收敛为去重后的正整数，并剔除指定 ID（通常是机器人自己）。
     *
     * @param array<int, mixed> $ids
     * @return array<int, int>
     */
    private function normalizeRecipientIds(array $ids, int $exclude): array
    {
        $out = [];

        foreach ($ids as $id) {
            // 只接受整数或纯数字字符串；"12abc" 之类脏值忽略，不截断成别的用户。
            if (is_int($id)) {
                $n = $id;
            } elseif (is_string($id) && ctype_digit(trim($id))) {
                $n = (int) trim($id);
            } else {
                continue;
            }

            if ($n > 0 && $n !== $exclude) {
                $out[] = $n;
            }
        }

        return array_values(array_unique($out));
    }

    // -- 私密讨论（依赖 fof/byobu，FoF Byōbu 的 private discussions）--------

    /**
     * 发起私密讨论（仅收件人可见的讨论）。依赖 fof/byobu。
     *
     * Byōbu 会把机器人自动加入收件人，因此还必须至少有一个**其他**收件
     * 用户或用户组——只填自己也形不成私密讨论，这里直接拒绝。
     *
     * 与公开讨论的差异：
     *  - 不需要标签（不传 tags；Byōbu 在存在收件人时会跳过标签数量校验）；
     *  - 权限：收件用户需要 `discussion.startPrivateDiscussionWithUsers`，
     *    收件用户组需要 `discussion.startPrivateDiscussionWithGroups`；
     *    超过 2 个用户收件人还需 `discussion.addMoreThanTwoUserRecipients`；
     *    收件人屏蔽私密讨论时还需 `discussion.startPrivateDiscussionWithBlockers`；
     *  - 私密讨论由 Byōbu 自动跳过审核（is_approved 置真）。
     *
     * @param array<int, int|string> $userIds 收件用户 ID（机器人自己的 ID 会被忽略）
     * @param array<int, int|string> $groupIds 收件用户组 ID
     */
    public function startPrivateDiscussion(
        User $actor,
        string $title,
        string $content,
        array $userIds = [],
        array $groupIds = [],
    ): array {
        $users = $this->normalizeRecipientIds($userIds, (int) $actor->id);
        $groups = $this->normalizeRecipientIds($groupIds, 0);

        if ($users === [] && $groups === []) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法发起私密讨论：至少需要一个其他收件用户或用户组 ID（本人由 Byōbu 自动加入）。',
                $this->actorLabel($actor),
            ));
        }

        $relationships = [];

        if ($users !== []) {
            $relationships['recipientUsers'] = [
                'data' => $this->recipientIdentifiers(array_map('strval', $users), 'users'),
            ];
        }

        if ($groups !== []) {
            $relationships['recipientGroups'] = [
                'data' => $this->recipientIdentifiers(array_map('strval', $groups), 'groups'),
            ];
        }

        return $this->request($actor, 'POST', '/discussions', [
            'data' => [
                'type' => 'discussions',
                'attributes' => ['title' => $title, 'content' => $content],
                'relationships' => $relationships,
            ],
        ]);
    }

    /**
     * 机器人能看到的私密讨论列表（仅自己是收件人的那些，按最近回复排序）。
     *
     * 依赖 fof/byobu：使用其 `filter[private]`（PrivacyFilter），只返回
     * 机器人作为收件人（直接或经用户组）的私密讨论。
     *
     * @param array<string, mixed> $queryParams 例如 ['page' => ['limit' => 20], 'include' => 'recipientUsers,recipientGroups']
     */
    public function privateDiscussions(User $actor, array $queryParams = []): array
    {
        $filter = is_array($queryParams['filter'] ?? null) ? $queryParams['filter'] : [];
        // Byōbu 的 PrivacyFilter 只要 filter[private] 存在即生效，值仅作布尔信号。
        $filter['private'] = $filter['private'] ?? '1';
        $queryParams['filter'] = $filter;

        return $this->get($actor, '/discussions', $queryParams);
    }

    /**
     * 读取私密讨论的当前收件人（用户与用户组 ID 列表）。依赖 fof/byobu。
     *
     * 讨论不存在或机器人不可见返回 null；Byōbu 未启用时响应缺少收件人
     * 关系，抛出可读的 BotActionFailed。
     *
     * @return array{users: array<int, string>, groups: array<int, string>}|null
     */
    public function discussionRecipients(User $actor, int $discussionId): ?array
    {
        $payload = $this->findPayload($actor, '/discussions/'.$discussionId, [
            'include' => 'recipientUsers,recipientGroups',
        ]);

        if ($payload === null) {
            return null;
        }

        $relationships = $payload['data']['relationships'] ?? [];

        if (! array_key_exists('recipientUsers', $relationships) || ! array_key_exists('recipientGroups', $relationships)) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法读取讨论 #%d 的收件人：响应缺少 recipientUsers/recipientGroups 关系（fof/byobu 未启用或不可用？）。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        return [
            'users' => $this->relationshipIds($relationships['recipientUsers'], 'users'),
            'groups' => $this->relationshipIds($relationships['recipientGroups'], 'groups'),
        ];
    }

    /**
     * 往私密讨论追加收件人（保留现有收件人）。依赖 fof/byobu。
     *
     * 需要机器人具备 `discussion.editUserRecipients`（加用户）/
     * `discussion.editGroupRecipients`（加用户组）权限；改动会在讨论里
     * 生成一条「收件人已修改」的系统帖并通知新收件人。
     *
     * @param array<int, int|string> $userIds
     * @param array<int, int|string> $groupIds
     */
    public function addPrivateRecipients(User $actor, int $discussionId, array $userIds = [], array $groupIds = []): array
    {
        return $this->changePrivateRecipients($actor, $discussionId, $userIds, $groupIds, true);
    }

    /**
     * 从私密讨论移除收件人（保留其余收件人）。依赖 fof/byobu。
     *
     * 机器人可以移除自己（Byōbu 允许成员自主退出，无需额外权限）；移除
     * 他人需要 `discussion.editUserRecipients` / `discussion.editGroupRecipients`。
     * 若移除后不再有任何收件人，Byōbu 会按自身设置隐藏该讨论。
     *
     * @param array<int, int|string> $userIds
     * @param array<int, int|string> $groupIds
     */
    public function removePrivateRecipients(User $actor, int $discussionId, array $userIds = [], array $groupIds = []): array
    {
        return $this->changePrivateRecipients($actor, $discussionId, $userIds, $groupIds, false);
    }

    /**
     * 把私密讨论转为公开讨论（清空全部收件人）。依赖 fof/byobu。
     *
     * 站点需开启 `fof-byobu.makePublic` 设置，且机器人具备
     * `discussion.makePublic` 权限，否则以 4xx 失败。
     *
     * 讨论转为公开后按标签对所有人可见；若站点对标签有数量要求（如至少
     * 一个主标签），可传入 $tagIds 在转为公开的同时设置标签（与 Byōbu
     * 前端在标签扩展启用时的行为一致）。
     *
     * @param array<int, int|string> $tagIds 标签 ID 或 slug（可选，依赖 flarum/tags）
     */
    public function makeDiscussionPublic(User $actor, int $discussionId, array $tagIds = []): array
    {
        if ($this->findDiscussion($actor, $discussionId) === null) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法将讨论 #%d 转为公开：讨论不存在或机器人不可见。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        // Byōbu 的转为公开逻辑挂在收件人关系保存上：必须先提交（清空的）
        // recipientUsers / recipientGroups 关系，否则 PersistRecipients 会
        // 直接跳过，attributes.public 不生效。
        $relationships = [
            'recipientUsers' => ['data' => []],
            'recipientGroups' => ['data' => []],
        ];

        if ($tagIds !== []) {
            $relationships['tags'] = ['data' => $this->tagIdentifiers($actor, $tagIds)];
        }

        // attributes.public 的值必须是讨论 ID（Screener::makingPublic 的约定）。
        return $this->update($actor, 'discussions', $discussionId, ['public' => $discussionId], $relationships);
    }

    /**
     * 增删私密讨论收件人的共用实现：先读当前收件人，计算目标集合，
     * 只提交发生变化的那一侧关系（未提交的一侧 Byōbu 保持原样）。
     *
     * @param array<int, int|string> $userIds
     * @param array<int, int|string> $groupIds
     */
    private function changePrivateRecipients(
        User $actor,
        int $discussionId,
        array $userIds,
        array $groupIds,
        bool $add,
    ): array {
        $users = $this->normalizeRecipientIds($userIds, 0);
        $groups = $this->normalizeRecipientIds($groupIds, 0);

        if ($users === [] && $groups === []) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法修改讨论 #%d 的收件人：至少传入一个有效的用户或用户组 ID。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        $current = $this->discussionRecipients($actor, $discussionId);

        if ($current === null) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法修改讨论 #%d 的收件人：讨论不存在或机器人不可见。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        $relationships = [];

        if ($users !== []) {
            $relationships['recipientUsers'] = [
                'data' => $this->recipientIdentifiers($this->mergeIds($current['users'], $users, $add), 'users'),
            ];
        }

        if ($groups !== []) {
            $relationships['recipientGroups'] = [
                'data' => $this->recipientIdentifiers($this->mergeIds($current['groups'], $groups, $add), 'groups'),
            ];
        }

        return $this->update($actor, 'discussions', $discussionId, [], $relationships);
    }

    /**
     * 计算增删后的 ID 集合（保持去重后的字符串数组）。
     *
     * @param array<int, string> $current
     * @param array<int, int> $changes
     * @return array<int, string>
     */
    private function mergeIds(array $current, array $changes, bool $add): array
    {
        $change = array_map('strval', $changes);

        $result = $add
            ? array_merge($current, $change)
            : array_diff($current, $change);

        return array_values(array_unique($result));
    }

    /**
     * @param array<int, string> $ids
     * @return array<int, array{type: string, id: string}>
     */
    private function recipientIdentifiers(array $ids, string $type): array
    {
        return array_map(static fn (string $id): array => ['type' => $type, 'id' => $id], $ids);
    }

    /**
     * 从 JSON:API 关系对象中提取指定类型的资源 ID 列表。
     *
     * @return array<int, string>
     */
    private function relationshipIds(mixed $relationship, string $type): array
    {
        $ids = [];

        foreach ((array) ($relationship['data'] ?? []) as $row) {
            if (is_array($row) && ($row['type'] ?? '') === $type && isset($row['id'])) {
                $ids[] = (string) $row['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    // -- 查询 ---------------------------------------------------------------

    /**
     * 以机器人可见范围读取任意 JSON:API 资源。
     */
    public function get(User $actor, string $path, array $queryParams = []): array
    {
        $path = '/'.ltrim($path, '/');
        $payload = $this->readPayload($actor, $path, $queryParams);

        if (! empty($payload['errors'])) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」读取 %s 失败：%s',
                $this->actorLabel($actor),
                $path,
                $this->describeErrors($payload['errors']),
            ));
        }

        return $payload;
    }

    /**
     * 取单个讨论；不存在或不可见时返回 null。
     *
     * @param array<int, string> $include 例如 ['user', 'tags']
     */
    public function findDiscussion(User $actor, int $discussionId, array $include = []): ?array
    {
        return $this->findOne($actor, '/discussions/'.$discussionId, $include);
    }

    /**
     * 取单个帖子；不存在或不可见时返回 null。
     *
     * @param array<int, string> $include 例如 ['user', 'discussion']
     */
    public function findPost(User $actor, int $postId, array $include = []): ?array
    {
        return $this->findOne($actor, '/posts/'.$postId, $include);
    }

    /**
     * 讨论列表（默认按最近回复排序）。
     *
     * @param array<string, mixed> $queryParams 例如 ['filter' => ['q' => '关键词'], 'page' => ['limit' => 10]]
     */
    public function recentDiscussions(User $actor, array $queryParams = []): array
    {
        return $this->get($actor, '/discussions', $queryParams);
    }

    /**
     * 某讨论下的帖子列表。
     */
    public function discussionPosts(User $actor, int $discussionId, array $queryParams = []): array
    {
        // 合并而非覆盖调用方传入的 filter（如 filter[near]、filter[q]）。
        $filter = is_array($queryParams['filter'] ?? null) ? $queryParams['filter'] : [];
        $filter['discussion'] = $discussionId;

        return $this->get($actor, '/posts', ['filter' => $filter] + $queryParams);
    }

    /**
     * 取单个用户（机器人可见范围内的公开字段；不可见返回 null）。
     *
     * 典型用途：迎新、@提及、按 ID 核对发帖人。
     */
    public function findUser(User $actor, int $userId): ?array
    {
        return $this->findOne($actor, '/users/'.$userId);
    }

    /**
     * 按关键词搜索用户（需要 searchUsers 权限，即「查看用户列表」）。
     *
     * @param int $limit 1-50，超出会被收敛
     */
    public function searchUsers(User $actor, string $query, int $limit = 10): array
    {
        return $this->get($actor, '/users', [
            'filter' => ['q' => $query],
            'page' => ['limit' => max(1, min(50, $limit))],
        ]);
    }

    // -- 扩展动作 -----------------------------------------------------------

    /**
     * 调用任意已注册的扩展动作（由 Extend\BotActions / BotActionHandler 提供）。
     *
     * 既包括平台内置 Provider（低优先级），也包括第三方扩展注册的动作；
     * 输入会按 describe()['input'] 校验并填充默认值，权限/审计规则统一。
     *
     * @param array<string, mixed> $input
     * @param ActionContext|null $context 任务内建议传 ActionContext::fromTaskContext($actor, $context)
     *
     * @throws BotActionFailed 未知动作、输入校验失败或动作执行失败
     * @throws \Lcoy\BotPlatform\Capability\CapabilityDenied 机器人缺少动作声明的能力
     */
    public function action(User $actor, string $name, array $input = [], ?ActionContext $context = null): mixed
    {
        return $this->actions->call($actor, $name, $input, $context);
    }

    // -- 兜底 ---------------------------------------------------------------

    /**
     * 以机器人身份调用任意 JSON:API 端点。
     *
     * @param string $method GET / POST / PATCH / DELETE
     * @param string $path 例如 '/posts'、'/discussions/1'
     * @param array $body JSON:API 文档（data / attributes / relationships）
     *
     * @throws BotActionFailed 失败时抛出，消息可直接展示给管理员
     */
    public function request(User $actor, string $method, string $path, array $body = []): array
    {
        $path = '/'.ltrim($path, '/');

        try {
            $response = $this->client
                ->withActor($this->cleanActor($actor))
                ->withBody($body)
                ->send(strtoupper($method), $path);
        } catch (\Throwable $e) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」执行 %s %s 失败：%s',
                $this->actorLabel($actor),
                strtoupper($method),
                $path,
                $e->getMessage(),
            ), 0, $e);
        }

        $payload = $this->decode($response);

        // 内部 API 对授权/校验失败会**返回** JSON:API errors，而不是抛异常。
        // 不转成异常的话任务会被标记为成功——明明是 403，运行记录却是绿的。
        if (! empty($payload['errors'])) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」执行 %s %s 被拒绝：%s',
                $this->actorLabel($actor),
                strtoupper($method),
                $path,
                $this->describeErrors($payload['errors']),
            ));
        }

        // 非 JSON:API 的失败响应（如 PHP 致命错误 HTML / 502 页面）没有 errors 字段，
        // 不能当作成功返回。
        $status = $response->getStatusCode();

        if ($status >= 400) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」执行 %s %s 失败：HTTP %d（响应不是有效的 JSON:API 错误体）。',
                $this->actorLabel($actor),
                strtoupper($method),
                $path,
                $status,
            ));
        }

        return $payload;
    }

    /**
     * PATCH 一个资源：只提交 type/id 与给定属性/关系。
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $relationships
     */
    private function update(User $actor, string $type, int $id, array $attributes = [], array $relationships = []): array
    {
        $data = ['type' => $type, 'id' => (string) $id];

        if ($attributes !== []) {
            $data['attributes'] = $attributes;
        }

        if ($relationships !== []) {
            $data['relationships'] = $relationships;
        }

        return $this->request($actor, 'PATCH', '/'.$type.'/'.$id, ['data' => $data]);
    }

    /**
     * 把标签 ID / slug 解析成 JSON:API 资源标识符列表。
     *
     * 纯数字按 ID 直接传递（存在性与权限交给 API 校验）；非数字先按
     * slug 查找，找不到时抛出可读错误。
     *
     * @param array<int, int|string> $tagIds
     * @return array<int, array{type: string, id: string}>
     */
    private function tagIdentifiers(User $actor, array $tagIds): array
    {
        return $this->recipientIdentifiers($this->resolveTagIds($actor, $tagIds), 'tags');
    }

    /**
     * @param array<int, int|string> $tagIds
     * @return array<int, string>
     */
    private function resolveTagIds(User $actor, array $tagIds): array
    {
        $ids = [];

        foreach ($tagIds as $tag) {
            $raw = trim((string) $tag);

            if ($raw === '') {
                continue;
            }

            if (ctype_digit($raw)) {
                $ids[] = $raw;

                continue;
            }

            $resolved = $this->findTag($actor, $raw);

            if ($resolved === null) {
                throw new BotActionFailed(sprintf(
                    '机器人「%s」找不到标签「%s」：标签不存在或不可见。',
                    $this->actorLabel($actor),
                    $raw,
                ));
            }

            $ids[] = (string) ($resolved['id'] ?? '');
        }

        $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));

        return $ids;
    }

    /**
     * 读取讨论当前挂载的标签 ID 列表（用于 addTags / removeTags 计算目标集合）。
     *
     * @return array<int, string>
     */
    private function discussionTagIds(User $actor, int $discussionId): array
    {
        $payload = $this->findPayload($actor, '/discussions/'.$discussionId, ['include' => 'tags']);

        if ($payload === null) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法修改讨论 #%d 的标签：讨论不存在或不可见。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        $relationship = $payload['data']['relationships']['tags'] ?? null;

        if (! is_array($relationship) || ! array_key_exists('data', $relationship)) {
            throw new BotActionFailed(sprintf(
                '机器人「%s」无法读取讨论 #%d 的当前标签：响应缺少 tags 关系（flarum/tags 未启用或不可用？）。',
                $this->actorLabel($actor),
                $discussionId,
            ));
        }

        return $this->relationshipIds($relationship, 'tags');
    }

    /**
     * 读取单个资源；404 归一为 null，其余错误照常抛出。
     *
     * @param array<int, string> $include
     */
    private function findOne(User $actor, string $path, array $include = []): ?array
    {
        $params = $include === [] ? [] : ['include' => implode(',', $include)];

        $payload = $this->findPayload($actor, $path, $params);

        return $payload['data'] ?? null;
    }

    /**
     * 读取单个资源的完整 JSON:API 文档（data + included）；404 归一为 null。
     *
     * 404 判定依据 JSON:API error 的 status 字段（而不是错误文本），
     * 错误文案变化不会影响语义。
     *
     * @param array<string, mixed> $queryParams
     * @return array<string, mixed>|null
     */
    private function findPayload(User $actor, string $path, array $queryParams = []): ?array
    {
        $payload = $this->readPayload($actor, $path, $queryParams);

        if (! empty($payload['errors'])) {
            if ($this->firstErrorStatus($payload['errors']) === 404) {
                return null;
            }

            throw new BotActionFailed(sprintf(
                '机器人「%s」读取 %s 被拒绝：%s',
                $this->actorLabel($actor),
                $path,
                $this->describeErrors($payload['errors']),
            ));
        }

        return $payload;
    }

    /**
     * 以机器人身份发一次内部 GET 请求并解码 JSON:API 响应（不解释 errors）。
     *
     * @param array<string, mixed> $queryParams
     * @return array<string, mixed>
     */
    private function readPayload(User $actor, string $path, array $queryParams = []): array
    {
        $path = '/'.ltrim($path, '/');

        try {
            $response = $this->client
                ->withActor($this->cleanActor($actor))
                ->withQueryParams($queryParams)
                ->send('GET', $path);
        } catch (\Throwable $e) {
            // 与 request() 一致：传输/管线异常也统一转成 BotActionFailed，
            // 调用方只需要处理一种异常。
            throw new BotActionFailed(sprintf(
                '机器人「%s」读取 %s 失败：%s',
                $this->actorLabel($actor),
                $path,
                $e->getMessage(),
            ), 0, $e);
        }

        $payload = $this->decode($response);
        $status = $response->getStatusCode();

        if ($status >= 400 && empty($payload['errors'])) {
            // 非 JSON:API 错误体（HTML 错误页等）：不能静默当作空结果/404。
            throw new BotActionFailed(sprintf(
                '机器人「%s」读取 %s 失败：HTTP %d（响应不是有效的 JSON:API 错误体）。',
                $this->actorLabel($actor),
                $path,
                $status,
            ));
        }

        return $payload;
    }

    /**
     * @param array<int, array<string, mixed>> $errors
     */
    private function firstErrorStatus(array $errors): int
    {
        return (int) ($errors[0]['status'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $raw = (string) $response->getBody();
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * 错误消息里的机器人称呼：用户名优先，缺省回落 #ID。
     */
    private function actorLabel(User $actor): string
    {
        return (string) ($actor->username ?? ('#'.$actor->id));
    }

    /**
     * 每轮内部 API 请求使用的 actor 干净副本。
     *
     * 某些扩展会在序列化 User 时把计算字段写进模型属性（例如 fof/upload
     * 的 fof-upload-upload_count_*、其他扩展的 *_count）。若直接复用调用方
     * 的 actor 实例，这些脏属性会残留在实例上，并在同一 actor 参与的下一次
     * 保存操作里被当作数据库列写回（实测：Byōbu 创建仅含用户组的私密讨论
     * 时会把 actor 自动加入收件人并保存该模型 → 500 Unknown column）。
     *
     * 克隆一份并把当前属性视为原始值（syncOriginal）：请求内产生的计算
     * 字段不会进入 UPDATE，调用方拿到的 actor 也始终保持干净。
     */
    private function cleanActor(User $actor): User
    {
        $copy = clone $actor;
        $copy->syncOriginal();

        return $copy;
    }

    /**
     * 把 JSON:API 错误数组压成一行可读文本（进入运行记录的 error 列）。
     *
     * @param array<int, array<string, mixed>> $errors
     */
    private function describeErrors(array $errors): string
    {
        $parts = [];

        foreach ($errors as $error) {
            $status = (string) ($error['status'] ?? '');
            $detail = (string) ($error['detail'] ?? '');
            $title = (string) ($error['title'] ?? '');

            $message = $detail !== '' ? $detail : $title;
            $parts[] = trim(($status !== '' ? '['.$status.'] ' : '').$message);
        }

        return $parts === [] ? '未知错误' : implode('；', $parts);
    }
}
