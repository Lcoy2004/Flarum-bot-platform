<style>
    /*
     * 面板以片段形式内嵌在 admin SPA 的扩展页面里（不单开页面）。
     * 所有样式都以 .BpRoot / .Bp* 为作用域，绝不污染 Flarum 后台自身
     * 的 :root、body、* 或 .Button 等全局样式。
     */
    .BpRoot {
        --bp-bg: var(--body-bg, #ffffff);
        --bp-panel: var(--control-bg, #f4f6f8);
        --bp-text: var(--text-color, #333333);
        --bp-muted: var(--muted-color, #7a8594);
        --bp-primary: var(--primary-color, #4a90d9);
        --bp-border: rgba(0, 0, 0, .12);
        --bp-radius: var(--border-radius, 6px);
        --bp-danger: #d9534f;
        --bp-ok: #3c9d5d;

        color: var(--bp-text);
        font-family: system-ui, -apple-system, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
        font-size: 14px;
        line-height: 1.5;
    }

    @media (prefers-color-scheme: dark) {
        .BpRoot { --bp-border: rgba(255, 255, 255, .14); }
    }

    .BpRoot, .BpRoot * { box-sizing: border-box; }

    .BpWrap { max-width: 1280px; margin: 0 auto; }

    /* -- 页头 ---------------------------------------------------------- */
    .BpHeader {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }

    .BpHeader h1 { margin: 0 0 4px; font-size: 22px; font-weight: 700; }
    .BpSub { margin: 0; color: var(--bp-muted); max-width: 720px; }

        /* -- 状态条 -------------------------------------------------------- */
        .BpStatus {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 22px;
            padding: 12px 16px;
            margin-bottom: 20px;
            background: var(--bp-panel);
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
        }

        .BpStatusItem { display: flex; align-items: baseline; gap: 6px; }
        .BpStatusItem b { font-weight: 600; }
        .BpStatusItem span { color: var(--bp-muted); }
        .BpDot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
        .BpDot--on { background: var(--bp-ok); }
        .BpDot--off { background: var(--bp-danger); }

        /* -- 两栏布局 ------------------------------------------------------ */
        .BpGrid {
            display: grid;
            grid-template-columns: minmax(260px, 340px) minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .BpGrid { grid-template-columns: 1fr; }
        }

        .BpPanel {
            background: var(--bp-panel);
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            padding: 16px;
        }

        .BpPanel h2 { margin: 0 0 4px; font-size: 15px; font-weight: 700; }
        .BpHint { margin: 0 0 12px; color: var(--bp-muted); font-size: 12.5px; }

        /* -- 任务池 -------------------------------------------------------- */
        .BpPoolList { display: flex; flex-direction: column; gap: 8px; min-height: 56px; }
        .BpPoolList.BpDropActive { outline: 2px dashed var(--bp-primary); outline-offset: 4px; border-radius: var(--bp-radius); }

        .BpTask {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 10px;
            background: var(--bp-bg);
            border: 1px solid var(--bp-border);
            border-left: 3px solid var(--bp-primary);
            border-radius: var(--bp-radius);
            cursor: grab;
            user-select: none;
        }

        .BpTask:active { cursor: grabbing; }
        .BpTask.BpDragging { opacity: .45; }
        .BpTaskBody { min-width: 0; flex: 1; }
        .BpTaskName { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .BpTaskMeta { display: block; color: var(--bp-muted); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .BpTaskBadge {
            flex: none;
            font-size: 11px;
            padding: 1px 7px;
            border-radius: 999px;
            background: var(--bp-panel);
            border: 1px solid var(--bp-border);
            color: var(--bp-muted);
            white-space: nowrap;
        }

        /* -- 任务来源 / 操作 / 配置表单 -------------------------------------- */
        .BpSummary { font-weight: 400; font-size: 12px; color: var(--bp-muted); margin-left: 6px; }

        .BpTaskSource {
            display: block;
            margin-top: 2px;
            font-size: 11.5px;
            color: var(--bp-muted);
            opacity: .85;
        }

        .BpTaskWrap { display: flex; flex-direction: column; gap: 6px; }

        .BpTaskActions { display: flex; align-items: center; gap: 2px; flex: none; }

        .BpTaskAction {
            border: 1px solid var(--bp-border);
            background: var(--bp-bg);
            color: var(--bp-muted);
            font: inherit;
            font-size: 12px;
            padding: 3px 8px;
            border-radius: var(--bp-radius);
            cursor: pointer;
        }

        .BpTaskAction:hover { color: var(--bp-primary); border-color: var(--bp-primary); }

        /* 任务类型已不在注册表中：扩展被禁用或移除，需要用视觉警告提醒。 */
        .BpTask--missing { border-left-color: var(--bp-danger); }

        .BpConfig {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 10px 12px;
            margin-left: 10px;
            background: var(--bp-panel);
            border: 1px dashed var(--bp-border);
            border-radius: var(--bp-radius);
        }

        .BpField { display: flex; flex-direction: column; gap: 4px; }
        .BpFieldLabel { font-size: 12px; color: var(--bp-muted); }

        .BpFieldInput {
            padding: 6px 8px;
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            color: inherit;
            font: inherit;
            font-size: 13px;
        }

        .BpField input[type="checkbox"] { width: 16px; height: 16px; }

        /* -- 「+」点击添加（无拖拽环境下的等价操作） ------------------------ */
        .BpTask { flex-wrap: wrap; }

        .BpTaskAdd {
            margin-left: 4px;
            font-size: 14px;
            line-height: 1;
            padding: 3px 7px;
        }

        .BpPicker {
            flex-basis: 100%;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin-top: 6px;
            padding-top: 8px;
            border-top: 1px dashed var(--bp-border);
        }

        .BpPickerTitle { font-size: 12px; color: var(--bp-muted); }
        .BpPickerEmpty { font-size: 12px; color: var(--bp-muted); }

        .BpPickerItem {
            border: 1px solid var(--bp-border);
            background: var(--bp-bg);
            color: inherit;
            font: inherit;
            font-size: 12px;
            padding: 3px 9px;
            border-radius: 999px;
            cursor: pointer;
        }

        .BpPickerItem:hover:not([disabled]) { border-color: var(--bp-primary); color: var(--bp-primary); }
        .BpPickerItem[disabled] { opacity: .5; cursor: not-allowed; }

        .BpTask--assigned { border-left-color: var(--bp-ok); }

        /* -- 机器人卡片 ---------------------------------------------------- */
        .BpAddRow { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 16px; }
        .BpAddRow input {
            width: 140px;
            padding: 7px 10px;
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            color: inherit;
        }

        .BpBot {
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            margin-bottom: 14px;
            background: var(--bp-panel);
            overflow: hidden;
        }

        .BpBotHead {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border-bottom: 1px solid var(--bp-border);
            flex-wrap: wrap;
        }

        .BpBotName { font-weight: 700; font-size: 15px; }
        .BpBotName small { font-weight: 400; color: var(--bp-muted); margin-left: 4px; }
        .BpBotHead .BpSpacer { flex: 1; }

        .BpSwitch { display: inline-flex; align-items: center; gap: 6px; color: var(--bp-muted); font-size: 13px; cursor: pointer; }
        .BpSwitch input { accent-color: var(--bp-primary); }

        .BpPriority {
            width: 76px;
            padding: 4px 6px;
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            color: inherit;
            font: inherit;
            font-size: 12px;
        }

        .BpBotBody { padding: 12px 14px 14px; }
        .BpPersonaInput {
            width: 100%;
            padding: 8px 10px;
            margin-bottom: 12px;
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            color: inherit;
            font: inherit;
        }

        .BpDrop {
            min-height: 76px;
            padding: 10px;
            border: 2px dashed var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            transition: border-color .12s, background .12s;
        }

        .BpDrop.BpDropActive { border-color: var(--bp-primary); background: color-mix(in srgb, var(--bp-primary) 7%, transparent); }
        .BpDropTasks { display: flex; flex-direction: column; gap: 8px; }

        .BpDropEmpty { color: var(--bp-muted); font-size: 12.5px; padding: 4px 2px; }
        .BpInsert {
            height: 3px;
            border-radius: 3px;
            background: var(--bp-primary);
            margin: -4px 0;
        }

        .BpTaskRemove {
            flex: none;
            border: 0;
            background: transparent;
            color: var(--bp-muted);
            font-size: 16px;
            line-height: 1;
            cursor: pointer;
            padding: 4px 6px;
            border-radius: var(--bp-radius);
        }

        .BpTaskRemove:hover { color: var(--bp-danger); background: var(--bp-panel); }

        /* -- 运行记录 ------------------------------------------------------ */
        .BpRuns { margin-top: 24px; }

        .BpRunsBar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
        .BpRunsBar .BpFieldInput { width: auto; min-width: 130px; padding: 5px 8px; }
        .BpRunsPager { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
        .BpRunsPager .BpButton { padding: 4px 10px; font-size: 12.5px; }

        .BpTable { width: 100%; border-collapse: collapse; font-size: 13px; }
        .BpTable th, .BpTable td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--bp-border); vertical-align: top; }
        .BpTable th { color: var(--bp-muted); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; }
        .BpTable td.BpErr { color: var(--bp-danger); word-break: break-word; max-width: 520px; }

        .BpBadge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600; }
        .BpBadge--success { color: var(--bp-ok); background: color-mix(in srgb, var(--bp-ok) 14%, transparent); }
        .BpBadge--failed { color: var(--bp-danger); background: color-mix(in srgb, var(--bp-danger) 14%, transparent); }
        .BpBadge--pending, .BpBadge--running { color: #c08b1e; background: rgba(192, 139, 30, .14); }
        .BpBadge--skipped { color: var(--bp-muted); background: var(--bp-panel); }

        .BpEmpty { color: var(--bp-muted); font-size: 13px; padding: 8px 2px; }

        /* -- 按钮与提示 ---------------------------------------------------- */
        /* 不使用 Flarum 的 .Button 类名，避免内嵌后与后台自身按钮样式互相覆盖。 */
        .BpButton {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border: 1px solid var(--bp-border);
            border-radius: var(--bp-radius);
            background: var(--bp-bg);
            color: inherit;
            font: inherit;
            text-decoration: none;
            cursor: pointer;
        }

        .BpButton:hover { border-color: var(--bp-primary); }
        .BpButton--primary { background: var(--bp-primary); border-color: var(--bp-primary); color: #fff; }
        .BpButton--danger { color: var(--bp-danger); border-color: color-mix(in srgb, var(--bp-danger) 45%, transparent); }
        .BpButton--danger:hover { background: color-mix(in srgb, var(--bp-danger) 10%, transparent); }
        .BpButton[disabled] { opacity: .55; cursor: not-allowed; }

        .BpToast {
            position: fixed;
            right: 20px;
            bottom: 20px;
            max-width: 380px;
            padding: 10px 14px;
            border-radius: var(--bp-radius);
            background: #2f3540;
            color: #fff;
            font-size: 13px;
            opacity: 0;
            transform: translateY(8px);
            transition: opacity .18s, transform .18s;
            pointer-events: none;
            z-index: 1000;
        }

        .BpToast.BpToast--show { opacity: 1; transform: translateY(0); }
        .BpToast.BpToast--error { background: var(--bp-danger); }
        .BpToast.BpToast--ok { background: var(--bp-ok); }

        .BpSaving { color: var(--bp-muted); font-size: 12px; }
    </style>
<div class="BpRoot">
<div class="BpWrap">
    <header class="BpHeader">
        <div>
            <h1>机器人编排</h1>
            <p class="BpSub">
                把「任务池」里的任务拖到机器人卡片上即启用；卡片内上下拖动调整顺序；拖回任务池或点 × 禁用。
                「+」按钮提供免拖拽的等价操作，触摸屏与键盘同样可用。
                任务池由已启用扩展注册，无需重启即实时出现在这里。
            </p>
        </div>
    </header>

    <div class="BpStatus">
        <div class="BpStatusItem">
            <span class="BpDot {{ $settings['tickEnabled'] ? 'BpDot--on' : 'BpDot--off' }}"></span>
            <span>调度心跳</span>
            <b>{{ $settings['tickEnabled'] ? '已启用' : '已停用' }}</b>
        </div>
        <div class="BpStatusItem">
            <span>频率</span>
            <b>{{ $settings['tickFrequency'] }}</b>
        </div>
        <div class="BpStatusItem">
            <span>Bot 分组</span>
            <b>{{ $settings['groupName'] ?: '自动创建中…' }}</b>
        </div>
        <div class="BpStatusItem">
            <span>运行记录保留</span>
            <b>{{ $settings['retentionDays'] }} 天</b>
        </div>
        <div class="BpStatusItem">
            <span>卡死清扫阈值</span>
            <b>{{ $settings['staleMinutes'] }} 分钟</b>
        </div>
        <div class="BpStatusItem">
            <span>并发 / 吞吐</span>
            <b>{{ $settings['concurrency'] }} 并发 · 每波 {{ $settings['batchSize'] }}</b>
        </div>
        <div class="BpStatusItem">
            <span>忽略机器人自触发</span>
            <b>{{ $settings['ignoreBotActors'] ? '是' : '否' }}</b>
        </div>
        <div class="BpStatusItem">
            <span>近 24h 运行</span>
            <b>{{ $stats['runs']['last24h']['total'] }} 次 · 成功 {{ $stats['runs']['last24h']['success'] }} · 失败 {{ $stats['runs']['last24h']['failed'] }}</b>
        </div>
        <div class="BpStatusItem">
            <span>近 7 天成功率</span>
            <b>{{ $stats['successRate7d'] !== null ? $stats['successRate7d'].'%' : '—' }}</b>
        </div>
    </div>

    <div class="BpGrid">
        <section class="BpPanel">
            <h2>任务池 <span class="BpSummary" id="bp-pool-summary"></span></h2>
            <p class="BpHint">
                其他扩展通过 <code>BotTaskTypes</code> 注册的任务会自动出现在这里——
                看到卡片就说明该扩展已成功加载。卡片右侧的「+」可免拖拽添加。
            </p>
            <div class="BpPoolList" id="bp-pool"></div>
            <div class="BpEmpty" id="bp-pool-empty" hidden>暂无已注册任务。</div>
        </section>

        <section>
            <div class="BpPanel" style="margin-bottom: 16px;">
                <h2>机器人账号</h2>
                <p class="BpHint">
                    机器人必须是普通用户（管理员账号会被拒绝）。添加后自动加入 Bot 分组，无需手动建组；再按任务要求为该分组授予权限即可。
                </p>
                <div class="BpAddRow">
                    <input id="bp-add-user" type="number" min="1" placeholder="用户 ID">
                    <button class="BpButton BpButton--primary" id="bp-add-btn">添加机器人</button>
                    <span class="BpSaving" id="bp-saving"></span>
                </div>
            </div>

            <div id="bp-bots"></div>
            <div class="BpEmpty" id="bp-bots-empty" hidden>还没有机器人账号，先在上方输入用户 ID 添加。</div>
        </section>
    </div>

    <section class="BpPanel BpRuns">
        <h2>运行记录</h2>
        <p class="BpHint">由队列 worker 实际执行的结果，失败原因直读；可按任务 / 状态 / 机器人筛选翻页。「运行」按钮入队后会自动刷新。</p>
        <div class="BpRunsBar">
            <select id="bp-run-task" class="BpFieldInput">
                <option value="">全部任务</option>
                @foreach ($tasks as $task)
                    <option value="{{ $task['key'] }}">{{ $task['label'] }}（{{ $task['key'] }}）</option>
                @endforeach
            </select>
            <select id="bp-run-status" class="BpFieldInput">
                <option value="">全部状态</option>
                @foreach (\Lcoy\BotPlatform\Run\TaskRun::STATUSES as $status)
                    <option value="{{ $status }}">{{ $status }}</option>
                @endforeach
            </select>
            <select id="bp-run-bot" class="BpFieldInput">
                <option value="">全部机器人</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account['userId'] }}">{{ $account['username'] }} #{{ $account['userId'] }}</option>
                @endforeach
            </select>
            <button class="BpButton" id="bp-run-refresh" type="button">刷新</button>
            <span class="BpSaving" id="bp-run-meta"></span>
        </div>
        <div id="bp-run-host">
            <div class="BpEmpty">加载中…</div>
        </div>
        <div class="BpRunsPager" id="bp-run-pager" hidden>
            <button class="BpButton" id="bp-run-prev" type="button">上一页</button>
            <span id="bp-run-page" class="BpSaving"></span>
            <button class="BpButton" id="bp-run-next" type="button">下一页</button>
        </div>
    </section>
</div>

<div class="BpToast" id="bp-toast"></div>

<script>
    window.__BP__ = {
        csrf: @json($csrfToken),
        tasks: @json($tasks),
        accounts: @json($accounts),
        endpoint: @json('/admin/bot-platform/panel'),
        runEndpoint: @json('/api/bot-platform/run'),
        runsEndpoint: @json('/api/bot-platform/runs'),
    };
</script>
<script>
    (function () {
        'use strict';

        var BP = window.__BP__;
        var state = {
            accounts: BP.accounts.map(function (a) {
                return {
                    userId: a.userId,
                    username: a.username,
                    isEnabled: a.isEnabled,
                    priority: a.priority || 50,
                    persona: a.persona,
                    tasks: a.tasks.map(function (t) { return { key: t.key, config: t.config || {} }; })
                };
            })
        };

        var taskMap = {};
        BP.tasks.forEach(function (t) { taskMap[t.key] = t; });

        var drag = null;         // { key, fromUserId }
        var saveTimers = {};
        // 任务配置面板的展开状态：`<userId>|<taskKey>` -> bool。
        // 每次重渲染都会重建 DOM，展开态必须存在状态里才不会自己收起。
        var expanded = {};
        // 「+」点击添加时的目标任务 key（null 表示没有展开选择器）。
        var pickerKey = null;

        // -- 工具 ---------------------------------------------------------

        function toast(message, kind) {
            var el = document.getElementById('bp-toast');
            // 内嵌在 admin SPA 里：切换标签页后面板 DOM 可能已卸载。
            if (!el) return;
            el.textContent = message;
            el.className = 'BpToast BpToast--show' + (kind ? ' BpToast--' + kind : '');
            clearTimeout(toast._t);
            toast._t = setTimeout(function () {
                el.className = 'BpToast';
            }, 2600);
        }

        function el(tag, className, text) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function post(payload) {
            return postTo(BP.endpoint, payload);
        }

        /** 统一的写请求：admin 面板与 API 路由共用 CSRF 头。 */
        function postTo(url, payload) {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': BP.csrf,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (json) {
                    if (!res.ok || json.ok !== true) {
                        throw new Error(json.error || ('HTTP ' + res.status));
                    }
                    return json;
                });
            });
        }

        /** 立即运行一次（入队，不等 cron）；便于扩展作者验证任务。 */
        function runTask(account, key) {
            // 先落库尚未保存的拖拽/配置改动，否则后端可能仍看不到刚挂上的任务。
            flushSave(account)
                .then(function () {
                    return postTo(BP.runEndpoint, { taskKey: key, userId: account.userId });
                })
                .then(function (json) {
                    var run = (json.queued && json.queued[0]) || null;
                    toast(run
                        ? '已入队（运行 #' + run.runId + '），正在刷新运行记录'
                        : '未入队：' + JSON.stringify(json.skipped || []), run ? 'ok' : 'error');
                    if (run) loadRuns(runsState.page);
                })
                .catch(function (err) {
                    toast('触发失败：' + err.message, 'error');
                });
        }

        function findAccount(userId) {
            for (var i = 0; i < state.accounts.length; i++) {
                if (state.accounts[i].userId === userId) return state.accounts[i];
            }
            return null;
        }

        function taskMeta(task) {
            var bits = [];
            if (task.schedule) bits.push('cron ' + task.schedule);
            if (task.events && task.events.length) bits.push('事件 ' + task.events.length + ' 个');
            if (task.capabilities && task.capabilities.length) bits.push('需要 ' + task.capabilities.join(', '));
            return bits.join(' · ');
        }

        /** 任务来源扩展（用于回答「扩展是否成功加载」）。 */
        function taskSource(task) {
            return (task.source && task.source.title) || '未知来源';
        }

        function hasSchema(task) {
            return !!(task.schema && Object.keys(task.schema).length);
        }

        function assignedCount(key) {
            return state.accounts.filter(function (a) {
                return a.tasks.some(function (t) { return t.key === key; });
            }).length;
        }

        /** 任务池统计：任务数 + 来源扩展数。 */
        function renderPoolSummary() {
            var elSum = document.getElementById('bp-pool-summary');
            if (!elSum) return;

            var extensions = {};
            BP.tasks.forEach(function (t) {
                var id = (t.source && t.source.id) || taskSource(t);
                extensions[id] = true;
            });

            var extCount = Object.keys(extensions).length;

            elSum.textContent = BP.tasks.length === 0
                ? ''
                : '已加载 ' + BP.tasks.length + ' 个任务 · 来自 ' + extCount + ' 个扩展';
        }

        // -- 渲染 ---------------------------------------------------------

        function renderPool() {
            var pool = document.getElementById('bp-pool');
            pool.innerHTML = '';

            BP.tasks.forEach(function (task) {
                var card = el('div', 'BpTask BpTask--pool');
                card.draggable = true;
                card.dataset.key = task.key;

                var body = el('div', 'BpTaskBody');
                body.appendChild(el('span', 'BpTaskName', task.label));
                body.appendChild(el('span', 'BpTaskMeta', taskMeta(task) || '无调度声明'));
                // 来源扩展：一眼确认该扩展是否成功加载。
                body.appendChild(el('span', 'BpTaskSource', '来自 ' + taskSource(task)));

                var count = assignedCount(task.key);
                var badge = el('span', 'BpTaskBadge', count > 0 ? '已分配 ' + count : '未分配');

                // 拖拽是首选，但触摸屏、键盘与自动化环境无法触发 HTML5 DnD，
                // 因此提供等价的「+ 点击添加」入口。
                var addBtn = el('button', 'BpTaskAction BpTaskAdd', '+');
                addBtn.type = 'button';
                addBtn.title = '添加到机器人（不拖拽也可用）';
                addBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    pickerKey = pickerKey === task.key ? null : task.key;
                    renderPool();
                });

                card.appendChild(body);
                card.appendChild(badge);
                card.appendChild(addBtn);

                if (pickerKey === task.key) {
                    card.appendChild(renderPicker(task));
                }

                card.addEventListener('dragstart', function (ev) {
                    drag = { key: task.key, fromUserId: 0 };
                    card.classList.add('BpDragging');
                    ev.dataTransfer.effectAllowed = 'copy';
                    ev.dataTransfer.setData('text/plain', task.key);
                });

                card.addEventListener('dragend', function () {
                    card.classList.remove('BpDragging');
                });

                pool.appendChild(card);
            });

            document.getElementById('bp-pool-empty').hidden = BP.tasks.length > 0;
            renderPoolSummary();
        }

        /** 「+」展开的机器人选择器：点击即可分配，不依赖拖拽。 */
        function renderPicker(task) {
            var box = el('div', 'BpPicker');
            box.appendChild(el('span', 'BpPickerTitle', '添加到：'));

            if (state.accounts.length === 0) {
                box.appendChild(el('span', 'BpPickerEmpty', '还没有机器人账号，先在上方添加。'));
                return box;
            }

            state.accounts.forEach(function (acc) {
                var taken = acc.tasks.some(function (t) { return t.key === task.key; });

                var btn = el('button', 'BpPickerItem', acc.username + ' #' + acc.userId + (taken ? ' ✓' : ''));
                btn.type = 'button';
                btn.disabled = taken;
                btn.title = taken ? '该机器人已启用此任务' : '添加到该机器人';

                btn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    pickerKey = null;
                    attachTask(acc, task.key, acc.tasks.length);
                });

                box.appendChild(btn);
            });

            return box;
        }

        function renderBots() {
            var host = document.getElementById('bp-bots');
            host.innerHTML = '';

            state.accounts.forEach(function (account) {
                host.appendChild(renderBot(account));
            });

            document.getElementById('bp-bots-empty').hidden = state.accounts.length > 0;
        }

        function renderBot(account) {
            var card = el('article', 'BpBot');

            // 头部：名称 / 启停 / 移除
            var head = el('div', 'BpBotHead');
            var name = el('span', 'BpBotName', account.username);
            name.appendChild(el('small', '', '#' + account.userId));

            var spacer = el('span', 'BpSpacer');

            // 调度权重 1..100：Drain 每波按此降序领取运行，权重大者
            // 优先占用并发槽位，同权重保持触发顺序。
            var priority = document.createElement('input');
            priority.type = 'number';
            priority.min = '1';
            priority.max = '100';
            priority.step = '1';
            priority.className = 'BpPriority';
            priority.title = '调度权重 1-100，越大越先启动（默认 50）';
            priority.value = String(account.priority || 50);
            priority.addEventListener('change', function () {
                var next = Math.min(100, Math.max(1, parseInt(priority.value, 10) || 50));
                priority.value = String(next);

                if (next === (account.priority || 50)) return;

                post({ action: 'priority', userId: account.userId, priority: next })
                    .then(function () {
                        account.priority = next;
                        toast('权重已保存', 'ok');
                    })
                    .catch(function (err) {
                        priority.value = String(account.priority || 50);
                        toast('保存失败：' + err.message, 'error');
                    });
            });

            var switchLabel = el('label', 'BpSwitch');
            var toggle = document.createElement('input');
            toggle.type = 'checkbox';
            toggle.checked = account.isEnabled;
            toggle.addEventListener('change', function () {
                var next = toggle.checked;
                post({ action: 'toggle', userId: account.userId, isEnabled: next })
                    .then(function () {
                        account.isEnabled = next;
                        toast(next ? '已启用该机器人' : '已停用该机器人', 'ok');
                    })
                    .catch(function (err) {
                        toggle.checked = !next;
                        toast('保存失败：' + err.message, 'error');
                    });
            });
            switchLabel.appendChild(toggle);
            switchLabel.appendChild(document.createTextNode('启用'));

            var remove = el('button', 'BpButton BpButton--danger', '移除');
            remove.type = 'button';
            remove.addEventListener('click', function () {
                if (!confirm('确定移除机器人「' + account.username + '」？\n只删除平台接管声明，不会删除该用户。')) return;

                remove.disabled = true;
                post({ action: 'remove', userId: account.userId })
                    .then(function () { window.location.reload(); })
                    .catch(function (err) {
                        remove.disabled = false;
                        toast('移除失败：' + err.message, 'error');
                    });
            });

            head.appendChild(name);
            head.appendChild(priority);
            head.appendChild(spacer);
            head.appendChild(switchLabel);
            head.appendChild(remove);

            // 主体：人格 + 拖放区
            var body = el('div', 'BpBotBody');

            var persona = document.createElement('input');
            persona.className = 'BpPersonaInput';
            persona.type = 'text';
            persona.placeholder = '人格 / 备注（任务可读取，可为空）';
            persona.value = account.persona || '';
            persona.addEventListener('change', function () {
                var value = persona.value;
                post({ action: 'persona', userId: account.userId, persona: value })
                    .then(function () {
                        account.persona = value;
                        toast('人格已保存', 'ok');
                    })
                    .catch(function (err) { toast('保存失败：' + err.message, 'error'); });
            });

            var drop = el('div', 'BpDrop');
            drop.dataset.userId = String(account.userId);

            var list = el('div', 'BpDropTasks');

            if (account.tasks.length === 0) {
                list.appendChild(el('div', 'BpDropEmpty', '把任务从左侧拖到这里即启用'));
            }

            account.tasks.forEach(function (task, index) {
                list.appendChild(renderAssigned(account, task, index));
            });

            drop.appendChild(list);

            // 拖拽进入（池 → 机器人，任务排序）
            drop.addEventListener('dragover', function (ev) {
                if (!drag) return;
                ev.preventDefault();
                ev.dataTransfer.dropEffect = drag.fromUserId === 0 ? 'copy' : 'move';
                drop.classList.add('BpDropActive');

                highlightInsert(drop, list, ev.clientY);
            });

            drop.addEventListener('dragleave', function (ev) {
                if (ev.target === drop) {
                    drop.classList.remove('BpDropActive');
                    clearInsert(list);
                }
            });

            drop.addEventListener('drop', function (ev) {
                ev.preventDefault();
                drop.classList.remove('BpDropActive');

                var index = insertIndex(list, ev.clientY);
                clearInsert(list);

                if (!drag) return;

                var payload = drag;
                drag = null;

                if (payload.fromUserId === account.userId) {
                    moveWithin(account, payload.key, index);
                } else if (payload.fromUserId === 0) {
                    attachTask(account, payload.key, index);
                } else {
                    moveAcross(payload.fromUserId, account, payload.key, index);
                }
            });

            body.appendChild(persona);
            body.appendChild(drop);

            card.appendChild(head);
            card.appendChild(body);

            return card;
        }

        function renderAssigned(account, task, index) {
            var def = taskMap[task.key];
            var openKey = account.userId + '|' + task.key;

            var wrap = el('div', 'BpTaskWrap');

            var card = el('div', 'BpTask BpTask--assigned' + (def ? '' : ' BpTask--missing'));
            card.draggable = true;
            card.dataset.key = task.key;

            var body = el('div', 'BpTaskBody');
            body.appendChild(el('span', 'BpTaskName', def ? def.label : task.key + '（未注册）'));
            body.appendChild(el('span', 'BpTaskMeta', def ? (taskMeta(def) || '无调度声明') : '提供该任务的扩展可能已被禁用或移除'));
            body.appendChild(el('span', 'BpTaskSource', def ? '来自 ' + taskSource(def) : '来源未知'));

            var actions = el('div', 'BpTaskActions');

            // 立即运行：入队一次真实执行，便于扩展作者验证。
            if (def) {
                var runBtn = el('button', 'BpTaskAction', '运行');
                runBtn.type = 'button';
                runBtn.title = '立即运行一次（入队，不等 cron）';
                runBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    runTask(account, task.key);
                });
                actions.appendChild(runBtn);
            }

            // 配置：仅当任务声明了 configSchema 时才出现。
            if (def && hasSchema(def)) {
                var configBtn = el('button', 'BpTaskAction', expanded[openKey] ? '收起' : '配置');
                configBtn.type = 'button';
                configBtn.title = '编辑该机器人的任务配置';
                configBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    expanded[openKey] = !expanded[openKey];
                    renderBots();
                });
                actions.appendChild(configBtn);
            }

            var remove = el('button', 'BpTaskRemove', '×');
            remove.type = 'button';
            remove.title = '禁用该任务';
            remove.addEventListener('click', function (ev) {
                ev.stopPropagation();
                detachTask(account, task.key);
            });
            actions.appendChild(remove);

            card.appendChild(body);
            card.appendChild(actions);

            card.addEventListener('dragstart', function (ev) {
                drag = { key: task.key, fromUserId: account.userId };
                card.classList.add('BpDragging');
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', task.key);
            });

            card.addEventListener('dragend', function () {
                card.classList.remove('BpDragging');
            });

            wrap.appendChild(card);

            if (def && hasSchema(def) && expanded[openKey]) {
                wrap.appendChild(renderConfigForm(account, task, def));
            }

            return wrap;
        }

        /**
         * 按任务的 getConfigSchema() 生成配置表单。
         *
         * 支持 string / number / boolean / select（带 options）/ textarea；
         * 未声明的字段不会出现，因此扩展升级 schema 后界面自动跟随。
         */
        function renderConfigForm(account, task, def) {
            var wrap = el('div', 'BpConfig');
            var schema = def.schema || {};
            task.config = task.config || {};

            Object.keys(schema).forEach(function (name) {
                var field = schema[name] || {};
                var type = field.type || 'string';

                var row = el('label', 'BpField');
                var label = el('span', 'BpFieldLabel', (field.description || name) + (field.required ? ' *' : ''));
                row.appendChild(label);

                var input;

                if (type === 'boolean') {
                    input = document.createElement('input');
                    input.type = 'checkbox';
                    // 未显式保存过时按 schema 的 default 展示，别把默认 true 画成未勾选。
                    input.checked = task.config[name] != null ? !!task.config[name] : !!field.default;
                } else if (type === 'number') {
                    input = document.createElement('input');
                    input.type = 'number';
                    input.value = task.config[name] != null ? task.config[name] : (field.default != null ? field.default : '');
                } else if (field.options && typeof field.options === 'object') {
                    input = document.createElement('select');
                    Object.keys(field.options).forEach(function (optValue) {
                        var opt = document.createElement('option');
                        opt.value = optValue;
                        opt.textContent = field.options[optValue];
                        input.appendChild(opt);
                    });
                    input.value = task.config[name] != null ? task.config[name] : (field.default != null ? field.default : '');
                } else if (type === 'textarea') {
                    input = document.createElement('textarea');
                    input.rows = 3;
                    input.value = task.config[name] != null ? task.config[name] : (field.default != null ? field.default : '');
                } else {
                    input = document.createElement('input');
                    input.type = 'text';
                    input.value = task.config[name] != null ? task.config[name] : (field.default != null ? field.default : '');
                    input.placeholder = field.default != null ? String(field.default) : '';
                }

                input.className = 'BpFieldInput';
                input.addEventListener('change', function () {
                    task.config[name] = type === 'boolean'
                        ? input.checked
                        : (type === 'number' ? (input.value === '' ? null : Number(input.value)) : input.value);

                    persist(account);
                });

                row.appendChild(input);
                wrap.appendChild(row);
            });

            return wrap;
        }

        // -- 插入位置指示 --------------------------------------------------

        function insertIndex(list, clientY) {
            var items = Array.prototype.slice.call(list.querySelectorAll('.BpTask'));
            for (var i = 0; i < items.length; i++) {
                var rect = items[i].getBoundingClientRect();
                if (clientY < rect.top + rect.height / 2) return i;
            }
            return items.length;
        }

        function clearInsert(list) {
            Array.prototype.slice.call(list.querySelectorAll('.BpInsert')).forEach(function (n) { n.remove(); });
        }

        function highlightInsert(drop, list, clientY) {
            clearInsert(list);

            var items = Array.prototype.slice.call(list.querySelectorAll('.BpTask'));
            var index = insertIndex(list, clientY);

            var line = el('div', 'BpInsert');
            if (index >= items.length) {
                list.appendChild(line);
            } else {
                list.insertBefore(line, items[index]);
            }
        }

        // -- 状态变更与保存 ------------------------------------------------

        function attachTask(account, key, index) {
            var exists = account.tasks.some(function (t) { return t.key === key; });
            if (exists) {
                toast('该机器人已启用此任务', 'error');
                return;
            }
            if (!taskMap[key]) return;

            account.tasks.splice(Math.min(index, account.tasks.length), 0, { key: key, config: {} });
            renderBots();
            renderPool();
            persist(account);
        }

        function detachTask(account, key) {
            account.tasks = account.tasks.filter(function (t) { return t.key !== key; });
            renderBots();
            renderPool();
            persist(account);
        }

        function moveWithin(account, key, index) {
            var from = -1;
            account.tasks.forEach(function (t, i) { if (t.key === key) from = i; });
            if (from < 0) return;

            var item = account.tasks.splice(from, 1)[0];

            // 移除自身后，目标下标需要按原位置修正。
            if (index > from) index -= 1;

            account.tasks.splice(Math.min(index, account.tasks.length), 0, item);
            renderBots();
            persist(account);
        }

        function moveAcross(fromUserId, toAccount, key, index) {
            var fromAccount = findAccount(fromUserId);
            if (!fromAccount || fromAccount === toAccount) return;

            // 目标已启用同一任务：保持两边原状，否则会从源机器人上被静默移除。
            if (toAccount.tasks.some(function (t) { return t.key === key; })) {
                toast('目标机器人已启用此任务', 'error');
                return;
            }

            var item = null;
            fromAccount.tasks = fromAccount.tasks.filter(function (t) {
                if (t.key === key) { item = t; return false; }
                return true;
            });

            if (!item) return;

            toAccount.tasks.splice(Math.min(index, toAccount.tasks.length), 0, item);

            renderBots();
            renderPool();
            persist(fromAccount);
            persist(toAccount);
        }

        /**
         * 保存该机器人的任务编排（顺序即启用顺序）。同一机器人的连续操作
         * 合并为一次请求，避免拖动过程中产生大量写请求。
         */
        /** 真正发出一次 assign 保存；saving 节点可能因切换标签页脱离文档，访问前判空。 */
        function saveAssignments(account, saving) {
            return post({
                action: 'assign',
                userId: account.userId,
                tasks: account.tasks.map(function (t) { return { key: t.key, config: t.config || {} }; })
            }).then(function () {
                if (saving) saving.textContent = '已保存';
                setTimeout(function () {
                    if (saving && saving.textContent === '已保存') saving.textContent = '';
                }, 1800);
            }).catch(function (err) {
                if (saving) saving.textContent = '';
                toast('保存失败：' + err.message + '（刷新页面可恢复）', 'error');
                throw err;
            });
        }

        function persist(account) {
            clearTimeout(saveTimers[account.userId]);

            var saving = document.getElementById('bp-saving');
            if (saving) saving.textContent = '保存中…';

            saveTimers[account.userId] = setTimeout(function () {
                delete saveTimers[account.userId];
                // 即使标签页已切换到别处也照常保存，不静默丢弃改动；DOM 更新由判空保护。
                saveAssignments(account, saving).catch(function () {});
            }, 180);
        }

        /** 若有尚未落库的延迟保存，立即发出；无待保存则立即 resolve。 */
        function flushSave(account) {
            if (!saveTimers[account.userId]) return Promise.resolve();

            clearTimeout(saveTimers[account.userId]);
            delete saveTimers[account.userId];

            var saving = document.getElementById('bp-saving');
            if (saving) saving.textContent = '保存中…';

            return saveAssignments(account, saving);
        }

        // -- 池的拖放区（把任务拖回池 = 禁用） ------------------------------

        var poolHost = document.getElementById('bp-pool');

        poolHost.addEventListener('dragover', function (ev) {
            if (!drag || drag.fromUserId === 0) return;
            ev.preventDefault();
            ev.dataTransfer.dropEffect = 'move';
            poolHost.classList.add('BpDropActive');
        });

        poolHost.addEventListener('dragleave', function (ev) {
            if (ev.target === poolHost) poolHost.classList.remove('BpDropActive');
        });

        poolHost.addEventListener('drop', function (ev) {
            if (!drag || drag.fromUserId === 0) return;
            ev.preventDefault();
            poolHost.classList.remove('BpDropActive');

            var payload = drag;
            drag = null;

            var account = findAccount(payload.fromUserId);
            if (account) detachTask(account, payload.key);
        });

        // -- 添加机器人 ----------------------------------------------------

        document.getElementById('bp-add-btn').addEventListener('click', function () {
            var input = document.getElementById('bp-add-user');
            // 严格整数：避免 "12.5" 被 parseInt 截断后误加 12 号用户。
            var userId = Number(input.value);

            if (!Number.isInteger(userId) || userId < 1) {
                toast('请输入有效的用户 ID', 'error');
                return;
            }

            var btn = this;
            btn.disabled = true;

            post({ action: 'add', userId: userId })
                .then(function () { window.location.reload(); })
                .catch(function (err) {
                    btn.disabled = false;
                    toast('添加失败：' + err.message, 'error');
                });
        });

        document.getElementById('bp-add-user').addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') document.getElementById('bp-add-btn').click();
        });

        // -- 运行记录浏览器（筛选 / 分页 / 刷新） ----------------------------

        var runsState = { page: 1, pageCount: 1, loading: false, pending: 0 };

        /**
         * 经 /api/bot-platform/runs 拉取运行记录（admin 会话鉴权，GET 无需 CSRF）。
         * 「运行」按钮入队成功后会带当前页码重取，验证链路不用手点刷新。
         * 加载中再次触发（快速连点筛选/翻页）不丢弃：记下最后一次请求，
         * 当前请求结束后自动补发，界面始终落到管理员最新想看的页。
         */
        function loadRuns(page) {
            if (runsState.loading) {
                runsState.pending = page || 1;

                return;
            }

            runsState.loading = true;

            var meta = document.getElementById('bp-run-meta');
            meta.textContent = '加载中…';

            var params = new URLSearchParams();
            params.set('page', String(page || 1));
            var task = document.getElementById('bp-run-task').value;
            var status = document.getElementById('bp-run-status').value;
            var bot = document.getElementById('bp-run-bot').value;
            if (task) params.set('task', task);
            if (status) params.set('status', status);
            if (bot) params.set('bot', bot);

            fetch(BP.runsEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(function (res) {
                return res.json().then(function (json) { return { ok: res.ok, json: json }; });
            }).then(function (outcome) {
                runsState.loading = false;
                meta.textContent = '';

                if (!outcome.ok) {
                    throw new Error(outcome.json.error || 'HTTP 错误');
                }

                renderRuns(outcome.json);
                rerunPending();
            }).catch(function (err) {
                runsState.loading = false;
                meta.textContent = '';
                toast('运行记录加载失败：' + err.message, 'error');
                rerunPending();
            });
        }

        function rerunPending() {
            if (!runsState.pending) return;

            var next = runsState.pending;
            runsState.pending = 0;
            loadRuns(next);
        }

        function renderRuns(data) {
            runsState.page = data.page;
            runsState.pageCount = data.pageCount;

            var host = document.getElementById('bp-run-host');
            host.innerHTML = '';

            if (!data.rows || !data.rows.length) {
                host.appendChild(el('div', 'BpEmpty', '暂无符合条件的运行记录。'));
            } else {
                var table = el('table', 'BpTable');
                var thead = el('thead');
                var headRow = el('tr');
                ['ID', '任务', '机器人', '状态', '尝试', '时间', '错误'].forEach(function (name) {
                    headRow.appendChild(el('th', '', name));
                });
                thead.appendChild(headRow);
                table.appendChild(thead);

                var tbody = el('tbody');
                data.rows.forEach(function (row) {
                    var tr = el('tr');
                    tr.appendChild(el('td', '', String(row.id)));
                    tr.appendChild(el('td', '', row.taskKey));
                    tr.appendChild(el('td', '', '#' + row.botUserId));
                    var statusCell = el('td');
                    statusCell.appendChild(el('span', 'BpBadge BpBadge--' + row.status, row.status));
                    tr.appendChild(statusCell);
                    tr.appendChild(el('td', '', String(row.attempts)));
                    tr.appendChild(el('td', '', row.finishedAt || row.startedAt || row.claimedAt || '—'));
                    var errCell = el('td', 'BpErr', row.error || '—');
                    tr.appendChild(errCell);
                    tbody.appendChild(tr);
                });
                table.appendChild(tbody);
                host.appendChild(table);
            }

            var pager = document.getElementById('bp-run-pager');
            pager.hidden = data.pageCount <= 1;
            document.getElementById('bp-run-page').textContent = '第 ' + data.page + ' / ' + data.pageCount + ' 页 · 共 ' + data.total + ' 条';
            document.getElementById('bp-run-prev').disabled = data.page <= 1;
            document.getElementById('bp-run-next').disabled = data.page >= data.pageCount;
        }

        ['bp-run-task', 'bp-run-status', 'bp-run-bot'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', function () { loadRuns(1); });
        });
        document.getElementById('bp-run-refresh').addEventListener('click', function () { loadRuns(runsState.page); });
        document.getElementById('bp-run-prev').addEventListener('click', function () {
            if (runsState.page > 1) loadRuns(runsState.page - 1);
        });
        document.getElementById('bp-run-next').addEventListener('click', function () {
            if (runsState.page < runsState.pageCount) loadRuns(runsState.page + 1);
        });

        // -- 启动 ----------------------------------------------------------

        renderPool();
        renderBots();
        loadRuns(1);
    })();
</script>
</div>
</div>
