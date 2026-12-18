<?php
$messengerStrings = [
    'messages' => __('Messages'),
    'online' => __('Online'),
    'offline' => __('Offline'),
    'lastSeen' => __('Last Seen:'),
    'never' => __('Never'),
    'noUsers' => __('No other users available.'),
    'selectUser' => __('Select a user to start a conversation.'),
    'noMessages' => __('No messages yet.'),
    'typeMessage' => __('Type a message...'),
    'send' => __('Send'),
    'close' => __('Close'),
    'sendFailed' => __('Unable to send message.'),
    'loadFailed' => __('Unable to load messages.'),
    'you' => __('You'),
    'resize' => __('Resize panel'),
    'groupConversation' => __('Group conversation'),
    'delivered' => __('Delivered'),
    'read' => __('Read'),
    'readBy' => __('Read by'),
];
?>
<input type="hidden" id="messenger-csrf" value="<?= csrf_token() ?>">

<div id="messenger-panel"
     x-data='messenger(<?= json_encode($messengerStrings, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
     x-cloak
     class="fixed inset-y-0 right-0 z-50 w-full sm:w-[26rem] bg-white shadow-2xl border-l border-gray-200 dark:bg-slate-900 dark:border-slate-700 flex flex-col"
     x-show="open"
    >
    <div class="hidden sm:block absolute left-0 top-0 bottom-0 w-2 cursor-col-resize z-10 hover:bg-blue-500"
         @mousedown="startResize($event)" :title="strings.resize"></div>
    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-slate-700">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-white" x-text="strings.messages"></h2>
        <button type="button" @click="open = false" class="text-gray-500 hover:text-gray-800 dark:hover:text-white" :aria-label="strings.close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <div class="flex-1 min-h-0 flex">
        <div class="w-1/3 border-r border-gray-200 dark:border-slate-700 overflow-y-auto">
            <template x-if="users.length === 0">
                <p class="p-4 text-sm text-gray-500" x-text="strings.noUsers"></p>
            </template>
            <template x-for="group in groupedUsers()" :key="group.key">
                <div>
                    <div class="px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 bg-gray-50 dark:text-gray-400 dark:bg-slate-800/80 border-b border-gray-100 dark:border-slate-800 sticky top-0 z-[1]"
                         x-text="group.label"></div>
                    <template x-for="user in group.users" :key="user.id">
                        <button type="button" @click="selectUser(user)" :data-testid="user.kind === 'group' ? 'messenger-group' : 'messenger-user'"
                                class="w-full text-left px-3 py-3 border-b border-gray-100 dark:border-slate-800 hover:bg-gray-50 dark:hover:bg-slate-800"
                                :class="userClass(user)">
                            <div class="flex items-center space-x-2">
                                <img x-show="user.avatar_url" :src="assetUrl(user.avatar_url)" :alt="user.name" class="w-8 h-8 rounded-full object-cover flex-shrink-0 border border-gray-200">
                                <div x-show="!user.avatar_url" class="w-8 h-8 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-medium flex-shrink-0" x-text="user.initials"></div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-medium text-gray-800 dark:text-white break-words leading-tight min-w-0" x-text="user.name" :title="user.name"></span>
                                        <span x-show="user.unread > 0" class="ml-1 bg-red-500 text-white text-xs rounded-full px-1.5 py-0.5" x-text="user.unread"></span>
                                    </div>
                                    <div class="flex items-center mt-1">
                                        <template x-if="user.kind === 'group'">
                                            <span class="text-xs text-gray-500" x-text="strings.groupConversation"></span>
                                        </template>
                                        <template x-if="user.kind !== 'group'">
                                            <div class="flex items-center">
                                                <span class="w-2 h-2 rounded-full mr-1" :class="user.online ? 'bg-green-500' : 'bg-gray-400'"></span>
                                                <span class="text-xs text-gray-500" x-text="lastSeenLabel(user)"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </button>
                    </template>
                </div>
            </template>
        </div>

        <div class="w-2/3 flex flex-col min-h-0">
            <template x-if="!selected">
                <div class="flex-1 flex items-center justify-center p-4 text-center text-sm text-gray-500" x-text="strings.selectUser"></div>
            </template>

            <template x-if="selected">
                <div class="flex-1 min-h-0 flex flex-col">
                    <div class="px-3 py-2 border-b border-gray-200 dark:border-slate-700 flex items-center space-x-2">
                        <img x-show="selected.avatar_url" :src="assetUrl(selected.avatar_url)" :alt="selected.name" class="w-7 h-7 rounded-full object-cover flex-shrink-0">
                        <div x-show="!selected.avatar_url" class="w-7 h-7 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-medium flex-shrink-0" x-text="selected.initials"></div>
                        <span x-show="!selected.kind" class="w-2 h-2 rounded-full" :class="selected.online ? 'bg-green-500' : 'bg-gray-400'"></span>
                        <span class="text-sm font-medium text-gray-800 dark:text-white break-words min-w-0" x-text="threadTitle(selected)" :title="threadTitle(selected)"></span>
                    </div>

                    <div class="flex-1 min-h-0 overflow-y-auto p-3 space-y-2" x-ref="thread" @scroll="if($refs.thread && $refs.thread.scrollTop < 40) loadOlderMessages()">
                        <template x-if="messages.length === 0">
                            <p class="text-sm text-gray-500 text-center" x-text="strings.noMessages"></p>
                        </template>
                        <template x-for="message in messages" :key="message.id">
                            <div class="flex" :class="message.mine ? 'justify-end' : 'justify-start'">
                                <div class="max-w-[85%] rounded-lg px-3 py-2 text-sm"
                                     :class="message.mine ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-800 dark:bg-slate-800 dark:text-slate-200'">
                                    <p x-show="!message.mine && selected && selected.kind === 'group'" class="text-xs font-semibold mb-1 opacity-80" x-text="message.sender_name"></p>
                                    <p class="whitespace-pre-wrap break-words" x-text="message.body"></p>
                                    <p class="text-xs mt-1 opacity-70" x-text="message.time"></p>
                                    <p x-show="message.mine && message.id === lastMineMessageId()" class="text-[11px] mt-1 opacity-70" x-text="receiptText(message)"></p>
                                </div>
                            </div>
                        </template>
                    </div>

                    <form class="p-3 border-t border-gray-200 dark:border-slate-700 flex items-end space-x-2 shrink-0" @submit.prevent="send()">
                        <textarea x-ref="composer" x-model="text" rows="1" :placeholder="strings.typeMessage"
                                  @input="autogrow($event.target)"
                                  @keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); send(); }"
                                  class="flex-1 min-w-0 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-blue-500 dark:bg-slate-800 dark:border-slate-600 dark:text-white resize-none overflow-hidden max-h-40"></textarea>
                        <button type="submit" class="shrink-0 whitespace-nowrap bg-blue-600 text-white px-3 py-2 rounded-lg text-sm hover:bg-blue-700" x-text="strings.send"></button>
                    </form>
                </div>
            </template>
        </div>
    </div>
</div>

<script nonce="<?= h(csp_nonce()) ?>">
function messenger(strings) {
    const url = (path) => (window.baseUrl || '') + path;
    const csrf = () => document.getElementById('messenger-csrf').value;
    const xhrHeaders = () => ({ 'X-Requested-With': 'XMLHttpRequest' });

    function playSound() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.setValueAtTime(0.0001, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.2, ctx.currentTime + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.25);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.26);
            osc.onended = () => ctx.close();
        } catch (e) {}
    }

    return {
        strings: strings,
        open: false,
        users: [],
        selected: null,
        messages: [],
        threadHasMore: false,
        threadOldestId: null,
        text: '',
        unread: 0,
        lastUnread: 0,
        lastActivity: Date.now(),
        lastHeartbeat: 0,
        refreshingThread: false,
        panelWidth: (() => {
            const saved = parseInt(localStorage.getItem('turtle.messengerWidth')
                || localStorage.getItem('turtle.panelWidth')
                || localStorage.getItem('turtle.messengerWidthLegacy'), 10);
            if (isNaN(saved) || saved === 384) return 416;
            return saved;
        })(),
        applyPanelWidth() {
            // $el is the resize handle when called from startResize(), so target
            // the panel explicitly instead of relying on Alpine's current node.
            const panel = document.getElementById('messenger-panel');
            if (!panel) return;
            panel.style.width = window.innerWidth < 640 ? '' : this.panelWidth + 'px';
        },
        hasAvatar(user) { return !!(user && user.avatar_url); },
        avatarSrc(user) { return this.assetUrl((user && user.avatar_url) || '/assets/logo-icon.svg'); },
        onlineClass(user) { return user.online ? 'bg-green-500' : 'bg-gray-400'; },
        selectedOnlineClass() { return this.selected && this.selected.online ? 'bg-green-500' : 'bg-gray-400'; },
        userClass(user) {
            return this.selected && this.selected.id === user.id ? 'bg-blue-50 dark:bg-slate-800' : '';
        },
        assetUrl(path) {
            return (window.baseUrl || '') + path;
        },
        lastSeenLabel(user) {
            return user.online ? this.strings.online : this.strings.lastSeen + ' ' + (user.last_seen || this.strings.never);
        },
        groupedUsers() {
            const groups = [];
            let current = null;
            for (const user of this.users) {
                const key = user.role_key || user.role || '';
                if (!current || current.key !== key) {
                    current = { key: key, label: user.role || key, users: [] };
                    groups.push(current);
                }
                current.users.push(user);
            }
            return groups;
        },
        startResize(event) {
            event.preventDefault();
            const startX = event.clientX;
            const startWidth = this.panelWidth;
            const onMove = (moveEvent) => {
                const next = startWidth + (startX - moveEvent.clientX);
                this.panelWidth = Math.max(320, Math.min(window.innerWidth * 0.8, Math.round(next)));
                this.applyPanelWidth();
            };
            const onUp = () => {
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                localStorage.setItem('turtle.messengerWidth', String(this.panelWidth));
            };
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        },
        init() {
            this.applyPanelWidth();
            // Resolve the Alpine reactive proxy at call time: init() receives
            // the raw data object, whose mutations are not rendered.
            const proxy = () => Alpine.$data(document.getElementById('messenger-panel'));
            window.addEventListener('messenger:toggle', () => {
                const data = proxy();
                if (!data) return;
                data.open = !data.open;
                if (data.open) {
                    const notifications = document.getElementById('notifications-panel');
                    if (notifications && Alpine.$data(notifications)) {
                        Alpine.$data(notifications).open = false;
                    }
                    data.poll(true);
                }
            });
            window.addEventListener('notifications:toggle', () => {
                const data = proxy();
                if (data) data.open = false;
            });
            setTimeout(() => {
                const data = proxy();
                if (!data) return;
                data.loadUsers();
                data.poll();
                ['mousemove', 'keydown', 'click'].forEach(function (eventName) {
                    document.addEventListener(eventName, function () {
                        const current = proxy();
                        if (current) current.lastActivity = Date.now();
                    }, { passive: true });
                });
                this.timer = setInterval(() => {
                    const current = proxy();
                    if (current) current.poll();
                }, 5000);
                this.threadTimer = setInterval(() => {
                    const current = proxy();
                    if (current && current.open && current.selected) current.refreshThread({ silent: true });
                }, 1500);
                this.heartbeatTimer = setInterval(() => {
                    const current = proxy();
                    if (current) current.sendHeartbeat();
                }, 30000);
            }, 0);
        },
        async sendHeartbeat() {
            if (Date.now() - this.lastActivity > 30000) return;
            if (Date.now() - this.lastHeartbeat < 30000) return;
            try {
                const data = new URLSearchParams();
                data.append('_csrf', csrf());
                const res = await fetch(url('/messages/heartbeat'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: Object.assign(xhrHeaders(), { 'Content-Type': 'application/x-www-form-urlencoded' }),
                    body: data.toString()
                });
                if (res.ok) this.lastHeartbeat = Date.now();
            } catch (e) {}
        },
        badge(id, count) {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = count > 99 ? '99+' : String(count);
            el.style.display = count > 0 ? (id === 'message-badge' ? 'flex' : 'flex') : 'none';
        },
        async poll(forceThread = false) {
            try {
                const res = await fetch(url('/messages/unread'), { credentials: 'same-origin', headers: xhrHeaders() });
                if (!res.ok) return;
                const data = await res.json();
                this.unread = data.messages || 0;
                this.badge('message-badge', this.unread);
                this.badge('notification-badge', data.notifications || 0);
                if (this.unread > this.lastUnread && this.lastUnread !== 0) playSound();
                this.lastUnread = this.unread;
                await this.loadUsers();
                if (this.open && this.selected) {
                    await this.refreshThread({ silent: true });
                }
            } catch (e) {}
        },
        async loadUsers() {
            try {
                const res = await fetch(url('/messages/users'), { credentials: 'same-origin', headers: xhrHeaders() });
                if (!res.ok) return;
                this.users = await res.json();
                if (this.selected) {
                    const fresh = this.users.find(u => u.id === this.selected.id);
                    if (fresh) this.selected = fresh;
                }
            } catch (e) {}
        },
        isGroup(item) {
            return !!(item && item.kind === 'group');
        },
        threadTitle(item) {
            if (!item) return '';
            if (this.isGroup(item) && Array.isArray(item.members) && item.members.length > 0) {
                return item.name + ' (' + item.members.join(', ') + ')';
            }
            return item.name || '';
        },
        lastMineMessageId() {
            for (let i = this.messages.length - 1; i >= 0; i--) {
                if (this.messages[i] && this.messages[i].mine) return this.messages[i].id;
            }
            return null;
        },
        receiptText(message) {
            if (!message || !message.mine) return '';
            if (this.isGroup(this.selected)) {
                const names = Array.isArray(message.read_by) ? message.read_by : [];
                return names.length ? (this.strings.readBy + ' ' + names.join(', ')) : this.strings.delivered;
            }
            return message.read_at ? this.strings.read : this.strings.delivered;
        },
        async refreshThread(options = {}) {
            if (!this.selected || this.refreshingThread) return;
            this.refreshingThread = true;
            try {
                let endpoint = url('/messages/thread') + '?user_id=' + encodeURIComponent(this.selected.id);
                if (this.isGroup(this.selected)) {
                    endpoint = url('/messages/group-thread') + '?group=' + encodeURIComponent(this.selected.group_key || this.selected.id);
                }
                if (options.beforeId) {
                    endpoint += '&before_id=' + encodeURIComponent(options.beforeId) + '&limit=15';
                } else if (options.limit) {
                    endpoint += '&limit=' + encodeURIComponent(options.limit);
                }
                const res = await fetch(endpoint, { credentials: 'same-origin', headers: xhrHeaders() });
                if (!res.ok) throw new Error('failed');
                const data = await res.json();
                const incoming = data.messages || [];
                if (options.beforeId) {
                    const prev = this.$refs.thread ? this.$refs.thread.scrollHeight : 0;
                    this.messages = incoming.concat(this.messages || []);
                    this.threadHasMore = !!data.has_more;
                    this.threadOldestId = data.oldest_id || this.threadOldestId || null;
                    this.$nextTick(() => { if (this.$refs.thread) this.$refs.thread.scrollTop = this.$refs.thread.scrollHeight - prev; });
                } else {
                    const grew = incoming.length > this.messages.length;
                    this.messages = incoming;
                    this.selected.unread = 0;
                    this.threadHasMore = !!data.has_more;
                    this.threadOldestId = data.oldest_id || (incoming[0] ? incoming[0].id : null);
                    if (grew || options.initial) {
                        this.$nextTick(() => { if (this.$refs.thread) this.$refs.thread.scrollTop = this.$refs.thread.scrollHeight; });
                    }
                }
            } catch (e) {
                if (!options.silent) {
                    alert(this.strings.loadFailed);
                }
            } finally {
                this.refreshingThread = false;
            }
        },
        async loadOlderMessages() {
            if (!this.selected || this.refreshingThread || !this.threadHasMore || !this.threadOldestId) return;
            await this.refreshThread({ beforeId: this.threadOldestId, silent: true });
        },
        autogrow(el) {
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 160) + 'px';
            el.style.overflowY = el.scrollHeight > 160 ? 'auto' : 'hidden';
        },
        async selectUser(user) {
            this.selected = user;
            this.messages = [];
            this.threadHasMore = false;
            this.threadOldestId = null;
            this.$nextTick(() => {
                if (this.$refs.composer) {
                    this.$refs.composer.style.height = 'auto';
                    this.$refs.composer.style.overflowY = 'hidden';
                }
            });
            await this.refreshThread({ limit: 15, initial: true });
            await this.poll();
        },
        async send() {
            const body = this.text.trim();
            if (!body || !this.selected) return;
            try {
                const data = new URLSearchParams();
                data.append('_csrf', csrf());
                data.append('body', body);
                let endpoint = url('/messages/send');
                if (this.isGroup(this.selected)) {
                    endpoint = url('/messages/group-send');
                    data.append('group', this.selected.group_key || this.selected.id);
                } else {
                    data.append('recipient_id', this.selected.id);
                }
                const res = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: Object.assign(xhrHeaders(), { 'Content-Type': 'application/x-www-form-urlencoded' }),
                    body: data.toString()
                });
                const result = await res.json();
                if (!res.ok || !result.success) throw new Error(result.error || 'failed');
                this.messages.push(result.message);
                this.text = '';
                this.$nextTick(() => {
                    if (this.$refs.thread) this.$refs.thread.scrollTop = this.$refs.thread.scrollHeight;
                    if (this.$refs.composer) {
                        this.$refs.composer.style.height = 'auto';
                        this.$refs.composer.style.overflowY = 'hidden';
                    }
                });
            } catch (e) {
                alert(e && e.message && e.message !== 'failed' ? e.message : this.strings.sendFailed);
            }
        }
    };
}
</script>
