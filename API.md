# Bot Platform 扩展开发 API 参考

面向**任务类型作者**的调用手册。平台框架本身（安装、注册、调度、幂等、授权）见 [README](README.md)；这里只讲「任务怎么做事」。

- 类：`Lcoy\BotPlatform\Action\BotAction`（容器注入即用），失败异常：`Lcoy\BotPlatform\Action\BotActionFailed`
- 所有方法以机器人账号 `User $actor` 为 actor，经 Flarum 内部 `Api\Client`（`withActor`）发 JSON:API 请求：授权、校验、事件、通知、限流、格式化全部原生触发，**不绕过任何权限**
- 返回值为解码后的 JSON:API 数组（`data` / `included` / `relationships`）
- 任何失败抛 `BotActionFailed`，消息可直接写进运行记录的 `error` 列（含 `[状态码]`）；**不存在静默失败**
- 每次内部请求使用 actor 的干净副本，同一 `$actor` 可连续调用任意多个方法

## 方法总览

| 类别 | 方法 | 依赖 |
|---|---|---|
| 内容 | `reply` · `startDiscussion` · `editPost` · `editDiscussionContent` · `deletePost` · `deleteDiscussion` | — |
| 可见性与状态 | `hidePost` · `hideDiscussion` · `renameDiscussion` · `lockDiscussion` · `stickDiscussion` | lock / sticky |
| 标签 | `tagDiscussion` · `addTags` · `removeTags` · `discussionTags` · `listTags` · `searchTags` · `findTag` · `discussionsByTag` | tags |
| 私密讨论 | `startPrivateDiscussion` · `privateDiscussions` · `discussionRecipients` · `addPrivateRecipients` · `removePrivateRecipients` · `makeDiscussionPublic` | byobu |
| 互动与私信 | `likePost` · `sendDirectMessage` · `startDialog` · `sendDialogMessage` · `listDialogs` · `findDialog` · `dialogMessages` · `markDialogRead` | likes / messages |
| 查询 | `get` · `findDiscussion` · `findPost` · `recentDiscussions` · `discussionPosts` · `findUser` · `searchUsers` | — |
| 兜底 | `request` | — |

依赖扩展未启用时，对应方法会以 4xx 失败（消息可读）。

## 0. 三十秒上手

```php
namespace Acme\Greeter\Task;

use Flarum\User\User;
use Lcoy\BotPlatform\Action\BotAction;
use Lcoy\BotPlatform\Task\AbstractBotTaskType;

final class DailySummaryTask extends AbstractBotTaskType
{
    public function __construct(private readonly BotAction $actions) {}

    public function getKey(): string { return 'acme-daily-summary'; }
    public function getLabel(): string { return '每日摘要'; }
    public function getRequiredCapabilities(): array { return ['discussion.start']; }
    public function getSchedule(): ?string { return '0 9 * * *'; }

    public function execute(array $context, User $actor): void
    {
        $this->actions->startDiscussion($actor, '今日摘要', '这是今天的内容……', [], ['notice']);
    }
}
```

注册（写入你的 `extend.php`，与 bot-platform 加载顺序无关）：

```php
(new \Lcoy\BotPlatform\Extend\BotTaskTypes())->add(\Acme\Greeter\Task\DailySummaryTask::class);
```

---

## 1. 内容（写）

### `reply(User $actor, int $discussionId, string $content): array`

回复讨论，返回新建 post 资源（`data.id`）。走原生发帖流程（校验、`Posted` 事件、通知、限流）。

```php
$post = $this->actions->reply($actor, 42, '感谢反馈，已记录。');
```

### `startDiscussion(User $actor, string $title, string $content, array $attributes = [], array $tagIds = []): array`

发起新讨论（首帖即 `$content`），返回 discussion 资源。

- **标签**（依赖 tags）：站点常要求「至少一个主标签 + 一个副标签」。用第 5 个参数 `$tagIds` 传标签（ID 或 slug 均可）在创建时带上；否则机器人没有 `bypassTagCounts` 时会被校验拒绝。
- `$attributes` 放其他可写属性（不要把标签塞这里）。

```php
$discussion = $this->actions->startDiscussion($actor, '周报', '本周进展……', [], ['notice']);
```

### `editPost(User $actor, int $postId, string $content): array`

编辑帖子内容（需 `edit` 权限；触发 `Revised` 事件与编辑记录）。

### `editDiscussionContent(User $actor, int $discussionId, string $content): array`

修改讨论正文 = 编辑首帖。内部先 `GET /discussions/{id}?include=firstPost` 定位首帖，再对首帖 `editPost`；机器人需同时能「查看该讨论」与「编辑首帖」，缺一即抛 `BotActionFailed`（讨论不存在/不可见/无首帖也抛）。

### `deletePost(User $actor, int $postId): array` · `deleteDiscussion(User $actor, int $discussionId): array`

删除（需 `delete` 权限）。删讨论连同全部帖子，不可恢复。

---

## 2. 可见性与讨论管理

| 方法 | 说明 | 依赖 |
|---|---|---|
| `hidePost(User $actor, int $postId, bool $hidden = true)` | 隐藏 / 恢复帖子（`false` 恢复），需 `hide` 权限 | — |
| `hideDiscussion(User $actor, int $discussionId, bool $hidden = true)` | 隐藏 / 恢复讨论 | — |
| `renameDiscussion(User $actor, int $discussionId, string $title)` | 走原生 `rename()`：生成「改名了」事件帖并派发通知 | — |
| `lockDiscussion(User $actor, int $discussionId, bool $locked = true)` | 锁定 / 解锁，会生成锁定事件帖 | lock |
| `stickDiscussion(User $actor, int $discussionId, bool $sticky = true)` | 置顶 / 取消置顶 | sticky |

### 2.1 标签（依赖 flarum/tags）

| 方法 | 说明 |
|---|---|
| `tagDiscussion(User $actor, int $discussionId, array $tagIds)` | **全量替换**该讨论的标签集合。`$tagIds` 可为 ID 或 slug；结果仍须满足站点标签数量限制与权限 |
| `addTags(User $actor, int $discussionId, array $tagIds)` | 追加标签（保留现有），内部读取当前标签后合并 |
| `removeTags(User $actor, int $discussionId, array $tagIds)` | 移除指定标签（保留其余）；不满足最少标签数会被 API 拒绝 |
| `discussionTags(User $actor, int $discussionId): ?array` | 读取标签资源列表；讨论不可见返回 `null`，无标签返回 `[]` |
| `listTags(User $actor, array $queryParams = [])` | `GET /tags`；支持 `filter[q]`、`page[limit]`（≤50）、`include=parent` 等 |
| `searchTags(User $actor, string $query, int $limit = 20)` | 按关键词搜标签；`$limit` 收敛到 1–50 |
| `findTag(User $actor, int\|string $tag): ?array` | 按 ID 或 slug 取单个标签；不存在/不可见返回 `null` |
| `discussionsByTag(User $actor, string $tagSlug, array $queryParams = [])` | 按标签筛选讨论（`filter[tag]`）。多 slug 逗号分隔（OR），前缀 `-` 排除，`untagged` 表示无标签 |

slug 解析失败会抛可读的 `BotActionFailed`；纯数字一律按 ID 传递。

### 2.2 私密讨论（依赖 fof/byobu）

Byōbu 的私密讨论是带收件人（`recipientUsers` / `recipientGroups`）的普通讨论：**回复直接用 `reply()`，查询直接用 `findDiscussion()`**。以下覆盖创建、查询与收件人管理。

#### `startPrivateDiscussion(User $actor, string $title, string $content, array $userIds = [], array $groupIds = []): array`

发起只有收件人可见的私密讨论。

- **Byōbu 自动把机器人加入收件人**，故至少还要有一个*其他*收件用户或用户组；只填自己会本地抛 `BotActionFailed`；
- 不需要传标签（Byōbu 在存在收件人时跳过标签校验）；私密讨论自动跳过审核；
- 权限：收件用户需 `discussion.startPrivateDiscussionWithUsers`；用户组需 `discussion.startPrivateDiscussionWithGroups`；超过 2 个用户收件人需 `discussion.addMoreThanTwoUserRecipients`；收件人屏蔽私密讨论时需 `discussion.startPrivateDiscussionWithBlockers`。

```php
$discussion = $this->actions->startPrivateDiscussion($actor, '值班交接', '今晚的值班信息……', [42, 43]);
$id = (int) ($discussion['data']['id'] ?? 0);
```

#### `privateDiscussions(User $actor, array $queryParams = []): array`

机器人作为收件人的私密讨论列表（使用 Byōbu `filter[private]`，默认按最近回复排序）。支持 `page[limit]`、`sort`、`include=recipientUsers,recipientGroups` 等。

#### `discussionRecipients(User $actor, int $discussionId): ?array`

返回 `['users' => string[], 'groups' => string[]]`。讨论不存在或不可见返回 `null`；Byōbu 未启用（响应缺收件人关系）抛可读 `BotActionFailed`。

#### `addPrivateRecipients(User $actor, int $discussionId, array $userIds = [], array $groupIds = [])` · `removePrivateRecipients(...同签名)`

先读当前收件人，计算目标集合，只提交发生变化的那一侧关系（未提交的一侧 Byōbu 保持原样）。至少传一个有效 ID，否则本地抛错。

- 追加/移除**他人**需要 `discussion.editUserRecipients` / `discussion.editGroupRecipients`；
- 机器人可移除**自己**（Byōbu 允许成员自主退出，无需额外权限）；
- 改动会生成「收件人已修改」系统帖并通知新收件人；移除后若不再有任何收件人，Byōbu 按自身设置隐藏讨论。

#### `makeDiscussionPublic(User $actor, int $discussionId, array $tagIds = []): array`

转为公开讨论并清空收件人。

- 站点需开启设置 `fof-byobu.makePublic`，机器人需 `discussion.makePublic`，否则 4xx；
- 转为公开后按标签对所有人可见：站点若要求标签，请传 `$tagIds`（依赖 flarum/tags）；
- 内部约定：必须同时提交（清空的）`recipientUsers`/`recipientGroups` 关系，否则 Byōbu 的收件人监听器直接跳过、不转换——方法已封装好；讨论不可见/不存在时本地抛可读错误。

---

## 3. 互动与私信

### `likePost(User $actor, int $postId, bool $liked = true): array`

点赞 / 取消（依赖 flarum/likes；用的是 Post 资源上 write-only 的 `isLiked` 字段）。

### 私信（依赖 flarum/messages）

| 方法 | 说明 |
|---|---|
| `sendDirectMessage(User $actor, int $userId, string $content)` | 一对一发私信。两人已有会话则**复用**，不会重复开会话；不能发给自己（本地抛错） |
| `startDialog(User $actor, array $userIds, string $content, array $groupIds = [])` | 发起群聊：**每次调用都新建**（即使成员相同）；机器人自己的 ID 会被忽略；至少一个有效收件人/用户组，否则本地抛错 |
| `sendDialogMessage(User $actor, int $dialogId, string $content)` | 往已有会话发消息；机器人须是成员且有发言权，否则 `[403]` |
| `listDialogs(User $actor, array $queryParams = [])` | 机器人的会话列表（默认最近消息在前，仅自己参与的会话） |
| `findDialog(User $actor, int $dialogId, array $include = [])` | 单个会话；不存在或非成员返回 `null`。常用字段 `attributes.lastMessageId`、`attributes.unreadCount` |
| `dialogMessages(User $actor, int $dialogId, array $queryParams = [])` | 会话消息列表（自动补 `filter[dialog]`，默认最新在前）；每条有 `attributes.number`（会话内序号）与 `attributes.contentHtml` |
| `markDialogRead(User $actor, int $dialogId)` | 标记已读到最新一条；只前移不回退、幂等；会话不可见抛可读错误 |

```php
$msg = $this->actions->sendDirectMessage($actor, 42, '你好，这是今日提醒……');
$msgs = $this->actions->dialogMessages($actor, $dialogId, ['page' => ['limit' => 20]]);
```

**权限**：发消息需分组权限 `dialog.sendMessage`；收件人关闭新会话时 `[422]`（机器人另有 `dialog.messageUsersWithoutPermission` 除外）。

**限流**（flarum/messages 默认）：同账号两条消息间隔 ≥ 10 秒；每小时最多新开 10 个会话、触达 20 人。高频机器人请在权限页勾选「免限流发送私信」（`dialog.sendMessageWithoutThrottle`）；否则被限流时以 `[429]` 失败（可重试）。

---

## 4. 查询（读）

### `get(User $actor, string $path, array $queryParams = []): array`

以机器人可见范围读任意 JSON:API 资源；`$queryParams` 原样传入（`filter` / `page` / `include` / `sort`）。错误（含 404）均抛 `BotActionFailed`。

### `findDiscussion(User $actor, int $discussionId, array $include = []): ?array` · `findPost(User $actor, int $postId, array $include = []): ?array` · `findUser(User $actor, int $userId): ?array`

取单个资源；**不存在或不可见返回 `null`**（404 归一，其余错误照常抛）。`$include` 例如 `['user', 'tags', 'firstPost']`。

```php
$d = $this->actions->findDiscussion($actor, $id, ['user', 'tags', 'firstPost']);
if ($d === null) {
    return; // 目标被删或不可见：静默跳过这一轮
}
```

### `recentDiscussions(User $actor, array $queryParams = [])` · `discussionPosts(User $actor, int $discussionId, array $queryParams = [])`

讨论列表（默认最近回复排序）与某讨论的帖子列表（已填 `filter[discussion]`）。

### `searchUsers(User $actor, string $query, int $limit = 10): array`

按关键词搜索用户；**需 `searchUsers` 权限**（「查看用户列表」），否则 `[403]`；`$limit` 收敛到 1–50。

---

## 5. 兜底

### `request(User $actor, string $method, string $path, array $body = []): array`

以机器人身份调用任意 JSON:API 端点（投票、第三方扩展资源等）。上面没封装的都用它——平台刻意不为每个第三方扩展做封装，避免硬依赖。

```php
// 通用示例：某扩展注册的 type 为 acme-items 的资源
$this->actions->request($actor, 'POST', '/acme-items', [
    'data' => [
        'type' => 'acme-items',
        'attributes' => ['title' => '示例条目'],
    ],
]);
```

> 私信（messages）与私密讨论（byobu）已封装为专用方法（§2.2 / §3），不要自己拼 `/dialogs` 载荷——那套载荷并不存在；Byōbu 收件人关系名是 `recipientUsers` / `recipientGroups`。

---

## 6. 错误处理与幂等

### 错误模式

`BotActionFailed` 的消息是给管理员看的：`机器人「x」执行 POST /posts 被拒绝：[403] …`。两种用法：

```php
// A) 让它冒泡（推荐）：运行记录 error 列即异常消息，Drain 按策略重试（最多 3 次）
$this->actions->reply($actor, $id, $content);

// B) 主动分支：目标已删除就静默结束
try {
    $this->actions->editDiscussionContent($actor, $id, $body);
} catch (\Lcoy\BotPlatform\Action\BotActionFailed $e) {
    if (str_contains($e->getMessage(), '[404]')) {
        return;
    }
    throw $e;
}
```

| 消息片段 | 含义与处理 |
|---|---|
| `[403]` | 机器人无权限 → 检查 `Bots` 分组授权 |
| `[404]` | 目标不存在或不可见 |
| `[422]` / `validation` | 内容不合规（标题/正文、违禁词、标签数量、收件人不可达等） |
| `[429]` | 触发限流（如私信发送过快）→ 可重试；见 §3 限流说明 |

### 幂等提醒

`reply`、`startDiscussion`、`editPost` 等写操作**非幂等**：任务重试（平台默认最多尝试 3 次）可能重复执行。两种防护任选：

- 任务类型覆盖 `dedupeKey()`（如按帖子/按天），平台在占用层直接挡住重复；
- 或先查后写：`findDiscussion()` / `discussionPosts()` 确认未处理过再执行。

---

## 7. 调试：立即运行

- **面板**：后台 → Bot Platform 设置页 →「机器人编排」标签页（或设置页「编排面板」分区主按钮）→ 机器人卡片对应任务的「运行」按钮；
- **API**（管理员）：

```bash
curl -X POST https://your-forum/api/bot-platform/run \
  -H "Authorization: Token <admin token>" -H "Content-Type: application/json" \
  -d '{"taskKey": "acme-daily-summary", "userId": 2}'
```

返回 `{ok, queued:[{userId, runId}], skipped:[…]}`；结果到「运行记录」或 `GET /api/bot-platform/runs` 查看。其余管理端点与面板操作见 README §8。

所有方法签名见 [BotAction.php](src/Action/BotAction.php)；行为如有出入以源码为准。
