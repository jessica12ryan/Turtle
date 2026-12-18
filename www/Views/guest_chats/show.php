<div class="mb-6 flex items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800 dark:text-slate-100"><?= __('Conversation') ?></h1>
        <p class="text-sm text-gray-500 mt-1 dark:text-slate-400">
            <?= __('About') ?>: <?= h($chat['property_name']) ?> &middot; <?= h($chat['guest_name']) ?> (<?= h($chat['guest_email']) ?>)
        </p>
    </div>
    <a href="/guest-chats" class="text-sm text-blue-600 hover:underline dark:text-blue-400"><?= __('Back to Guest Chats') ?></a>
</div>

<?php if (!empty($chat['archived_at'])): ?>
    <div class="mb-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700 dark:bg-red-900/20 dark:border-red-800 dark:text-red-200">
        <?= __('This conversation is archived and no longer available to the guest. Restore it to re-enable their access.') ?>
    </div>
<?php endif; ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <?php if (empty($chat['archived_at']) && can('guest_chats.archive')): ?>
        <form method="POST" action="/guest-chats/<?= (int) $chat['id'] ?>/archive"
              data-confirm="<?= h(__('Archive this conversation? The guest will no longer be able to access it.')) ?>">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <button type="submit" data-testid="guest-chat-archive" class="border border-orange-500 text-orange-600 px-4 py-2 rounded-lg text-sm font-medium hover:bg-orange-50 dark:hover:bg-slate-700"><?= __('Archive') ?></button>
        </form>
    <?php endif; ?>
    <?php if (!empty($chat['archived_at']) && can('guest_chats.restore')): ?>
        <form method="POST" action="/guest-chats/<?= (int) $chat['id'] ?>/restore">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <button type="submit" data-testid="guest-chat-restore" class="border border-orange-500 text-orange-600 px-4 py-2 rounded-lg text-sm font-medium hover:bg-orange-50 dark:hover:bg-slate-700"><?= __('Restore') ?></button>
        </form>
    <?php endif; ?>
    <?php if (can('guest_chats.delete')): ?>
        <form method="POST" action="/guest-chats/<?= (int) $chat['id'] ?>/delete"
              data-confirm="<?= h(__('Permanently delete this conversation and all its messages? This cannot be undone.')) ?>">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <button type="submit" data-testid="guest-chat-delete" class="bg-red-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-red-700"><?= __('Delete') ?></button>
        </form>
    <?php endif; ?>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden max-w-4xl dark:bg-slate-800">
    <div id="guest-chat-messages" class="p-5 space-y-3 max-h-[55vh] overflow-y-auto" data-has-more="<?= !empty($messagesHasMore) ? '1' : '0' ?>" data-oldest-id="<?= (int)($messagesOldestId ?? 0) ?>">
        <?php foreach ($messages as $message): ?>
            <div class="flex <?= $message['mine'] ? 'justify-end' : 'justify-start' ?>" data-message-id="<?= (int) $message['id'] ?>">
                <div class="max-w-[80%] rounded-lg px-4 py-2 <?= $message['mine'] ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-800 dark:bg-slate-700 dark:text-slate-100' ?>">
                    <div class="whitespace-pre-wrap break-words text-sm"><?= h($message['body']) ?></div>
                    <div class="flex items-center justify-between gap-3 mt-1">
                        <div class="text-[10px] opacity-70"><?= h($message['time']) ?></div>
                        <?php if (can('guest_chats.delete')): ?>
                            <form method="POST" action="/guest-chats/<?= (int) $chat['id'] ?>/messages/<?= (int) $message['id'] ?>/delete" data-confirm="<?= h(__('Delete this message? This cannot be undone.')) ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <input type="hidden" name="return_to" value="<?= h('/guest-chats/' . (int) $chat['id']) ?>">
                                <button type="submit" class="text-[10px] underline opacity-80 hover:opacity-100"><?= __('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (empty($chat['archived_at'])): ?>
        <form id="guest-chat-reply-form" method="POST" action="/guest-chats/<?= (int) $chat['id'] ?>/reply" class="border-t border-gray-200 p-4 flex items-end gap-2 dark:border-slate-700">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <textarea id="guest-chat-reply-body" name="body" rows="1" required maxlength="2000" data-autogrow placeholder="<?= __('Type a message...') ?>" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 resize-none overflow-hidden"></textarea>
            <button type="submit" data-testid="guest-reply" class="bg-blue-600 text-white px-5 py-2 rounded-lg font-medium hover:bg-blue-700"><?= __('Reply') ?></button>
        </form>
    <?php endif; ?>
</div>

<script nonce="<?= h(csp_nonce()) ?>">
(function () {
    const chatId = <?= (int) $chat['id'] ?>;
    const canDelete = <?= can('guest_chats.delete') ? 'true' : 'false' ?>;
    const csrf = <?= json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const deleteLabel = <?= json_encode(__('Delete'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const deleteConfirm = <?= json_encode(__('Delete this message? This cannot be undone.'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const sendError = <?= json_encode(__('Unable to send message.'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const sendingLabel = <?= json_encode(__('Sending...'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const replyLabel = <?= json_encode(__('Reply'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    const url = (path) => (window.baseUrl || '') + path;
    const list = document.getElementById('guest-chat-messages');
    const form = document.getElementById('guest-chat-reply-form');
    const body = form ? document.getElementById('guest-chat-reply-body') : null;
    let sending = false;

    function scrollToBottom() {
        list.scrollTop = list.scrollHeight;
    }
    let loadingOlder = false;
    function renderMessageNode(message) {
            const wrap = document.createElement('div');
            wrap.className = 'flex ' + (message.mine ? 'justify-end' : 'justify-start');
            wrap.setAttribute('data-message-id', String(message.id));
            const bubble = document.createElement('div');
            bubble.className = 'max-w-[80%] rounded-lg px-4 py-2 ' + (message.mine ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-800 dark:bg-slate-700 dark:text-slate-100');
            const text = document.createElement('div');
            text.className = 'whitespace-pre-wrap break-words text-sm';
            text.textContent = message.body;
            const meta = document.createElement('div');
            meta.className = 'flex items-center justify-between gap-3 mt-1';
            const time = document.createElement('div');
            time.className = 'text-[10px] opacity-70';
            time.textContent = message.time;
            meta.appendChild(time);
            if (canDelete) {
                const delForm = document.createElement('form');
                delForm.method = 'POST';
                delForm.action = url('/guest-chats/' + chatId + '/messages/' + message.id + '/delete');
                const csrfInput = document.createElement('input'); csrfInput.type='hidden'; csrfInput.name='_csrf'; csrfInput.value=csrf;
                const returnInput = document.createElement('input'); returnInput.type='hidden'; returnInput.name='return_to'; returnInput.value=url('/guest-chats/' + chatId);
                const btn = document.createElement('button'); btn.type='submit'; btn.className='text-[10px] underline opacity-80 hover:opacity-100'; btn.textContent=deleteLabel;
                delForm.appendChild(csrfInput); delForm.appendChild(returnInput); delForm.appendChild(btn);
                delForm.addEventListener('submit', function (ev) { if (!confirm(deleteConfirm)) ev.preventDefault(); });
                meta.appendChild(delForm);
            }
            bubble.appendChild(text); bubble.appendChild(meta); wrap.appendChild(bubble);
            return wrap;
    }
    function render(messages) {
        list.textContent = '';
        messages.forEach(function (message) { list.appendChild(renderMessageNode(message)); });
        scrollToBottom();
    }
    async function poll() {
        try {
            const res = await fetch(url('/guest-chats/' + chatId + '/messages'), {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (res.ok) {
                const data = await res.json();
                if (data.messages) render(data.messages);
                if (typeof data.has_more !== 'undefined') list.dataset.hasMore = data.has_more ? '1' : '0';
                if (typeof data.oldest_id !== 'undefined') list.dataset.oldestId = String(data.oldest_id || 0);
            }
        } catch (e) {}
    }
    async function loadOlder() {
        if (loadingOlder || list.dataset.hasMore !== '1') return;
        const beforeId = list.dataset.oldestId || '0';
        if (!beforeId || beforeId === '0') return;
        loadingOlder = true;
        const prevHeight = list.scrollHeight;
        try {
            const res = await fetch(url('/guest-chats/' + chatId + '/messages?before_id=' + encodeURIComponent(beforeId) + '&limit=15'), {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (res.ok) {
                const data = await res.json();
                const msgs = data.messages || [];
                if (msgs.length) {
                    const frag = document.createDocumentFragment();
                    msgs.forEach(function (m) { frag.appendChild(renderMessageNode(m)); });
                    list.insertBefore(frag, list.firstChild);
                    list.scrollTop = list.scrollHeight - prevHeight;
                    list.dataset.oldestId = String(data.oldest_id || list.dataset.oldestId || '0');
                }
                list.dataset.hasMore = data.has_more ? '1' : '0';
            }
        } catch (e) {}
        loadingOlder = false;
    }
    list.addEventListener('scroll', function () {
        if (list.scrollTop < 40) loadOlder();
    });

    if (form && body) {
        const submitBtn = form.querySelector('button[type="submit"]');
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const message = body.value.trim();
            if (!message || sending) return;
            sending = true;
            if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = sendingLabel; }
            const data = new URLSearchParams();
            data.append('_csrf', csrf);
            data.append('body', message);
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
                    body: data.toString()
                });
                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    alert(payload.error || sendError);
                    return;
                }
                body.value = '';
                if (window.resetAutoGrow) window.resetAutoGrow(body);
                if (payload.messages) render(payload.messages);
                else await poll();
            } catch (e) {
                alert(sendError);
            } finally {
                sending = false;
                if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = replyLabel; }
                body.focus();
            }
        });
    }

    scrollToBottom();
    setInterval(poll, 5000);
})();
</script>
