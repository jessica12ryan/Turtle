<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold mb-4"><?= __('Messenger Settings') ?></h2>
    <form method="POST" action="/settings/messenger">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <label class="flex items-center space-x-3">
            <input type="checkbox" name="messaging_enabled" value="1" <?= ($messagingEnabled ?? true) ? 'checked' : '' ?>
                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
            <span class="text-sm font-medium text-gray-700"><?= __('Allow Messaging') ?></span>
        </label>
        <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Tenants cannot message other tenants.') ?></p>
        <div class="mt-4 ml-7">
            <button type="submit" class="bg-blue-600 text-white px-3 py-2 rounded-lg text-sm hover:bg-blue-700"><?= __('Save') ?></button>
        </div>
    </form>
    <?php if (!empty($messengerUsersPagination)): ?>
        <?php $pagination = $messengerUsersPagination; ?>
        <?php include base_path('www/Views/partials/pagination.php'); ?>
    <?php endif; ?>
</div>

<div class="bg-white rounded-lg shadow mt-6">
    <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-gray-800"><?= __('Chat History') ?></h2>
        <form method="GET" action="/settings" class="flex items-center space-x-2">
            <input type="hidden" name="tab" value="messenger">
            <input type="text" name="q" value="<?= h($messageSearch ?? '') ?>" placeholder="<?= __('Search messages') ?>"
                   class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="bg-blue-600 text-white px-3 py-2 rounded-lg text-sm hover:bg-blue-700"><?= __('Search') ?></button>
        </form>
    </div>

    <div class="flex min-h-[24rem]">
        <div id="messenger-conv-list" class="w-1/3 border-r border-gray-200 overflow-y-auto max-h-[32rem]" data-next-offset="<?= (int)($convNextOffset ?? 0) ?>" data-has-more="<?= !empty($convHasMore) ? '1' : '0' ?>" data-q="<?= h($messageSearch ?? '') ?>" data-selected="<?= h($selectedConversation ?? '') ?>">
            <?php if (empty($conversations)): ?>
                <p class="p-4 text-sm text-gray-500"><?= __('No conversations found.') ?></p>
            <?php else: ?>
                <?php foreach ($conversations as $conversation): ?>
                    <a href="/settings?tab=messenger&conversation=<?= urlencode($conversation['key']) ?><?= !empty($messageSearch) ? '&q=' . urlencode($messageSearch) : '' ?>"
                       class="messenger-conv-item block px-4 py-3 border-b border-gray-100 hover:bg-gray-50 <?= $conversation['key'] === ($selectedConversation ?? '') ? 'bg-blue-50' : '' ?>">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-800 truncate"><?= h($conversation['name']) ?></span>
                            <span class="text-xs text-gray-400 ml-2 whitespace-nowrap"><?= (int)$conversation['count'] ?></span>
                        </div>
                        <p class="text-xs text-gray-500 truncate mt-1"><?= h($conversation['last_body']) ?></p>
                        <p class="text-xs text-gray-400 mt-1"><?= display_time($conversation['last_at']) ?></p>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
            <div id="messenger-conv-loading" class="hidden p-3 text-xs text-gray-500 text-center"><?= __('Loading more...') ?></div>
        </div>

        <div class="w-2/3 flex flex-col min-h-0 max-h-[32rem]">
            <?php if (empty($threadMessages) && empty($selectedConversation)): ?>
                <div class="flex-1 flex items-center justify-center p-6 text-sm text-gray-500">
                    <?= __('Select a conversation to view its messages.') ?>
                </div>
            <?php else: ?>
                <div id="messenger-thread-loading" class="hidden px-4 py-2 text-xs text-gray-500 text-center border-b border-gray-100"><?= __('Loading older messages...') ?></div>
                <div id="messenger-thread" class="flex-1 overflow-y-auto p-4 space-y-3" data-conversation="<?= h($selectedConversation ?? '') ?>" data-oldest-id="<?= (int)($threadOldestId ?? 0) ?>" data-has-more="<?= !empty($threadHasMore) ? '1' : '0' ?>" data-q="<?= h($messageSearch ?? '') ?>">
                    <?php if (empty($threadMessages)): ?>
                        <div class="p-2 text-sm text-gray-500"><?= __('No messages found.') ?></div>
                    <?php else: ?>
                        <?php foreach ($threadMessages as $message): ?>
                            <div class="border border-gray-200 rounded-lg p-3" data-message-id="<?= (int)$message['id'] ?>">
                                <div class="flex items-center justify-between mb-1 gap-3">
                                    <span class="text-sm font-medium text-blue-700"><?= h($message['sender_name']) ?> → <?= h($message['recipient_name']) ?></span>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <span class="text-xs text-gray-400"><?= display_time($message['created_at']) ?></span>
                                        <form method="POST" action="/settings/messenger/messages/<?= (int)$message['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this message? This cannot be undone.') ?>">
                                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="q" value="<?= h($messageSearch ?? '') ?>">
                                            <input type="hidden" name="conversation" value="<?= h($selectedConversation ?? '') ?>">
                                            <input type="hidden" name="source" value="<?= h($message['source'] ?? 'dm') ?>">
                                            <button type="submit" class="text-xs text-red-700 hover:text-red-800"><?= __('Delete') ?></button>
                                        </form>
                                    </div>
                                </div>
                                <p class="text-sm text-gray-700 whitespace-pre-wrap break-words"><?= h($message['body']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="bg-white rounded-lg shadow mt-6 p-6">
    <h2 class="text-lg font-semibold mb-4"><?= __('User Messenger Management') ?></h2>
    <p class="text-sm text-gray-500 mb-4"><?= __('Manage messenger data for a specific user. Clearing chat history removes all direct messages and staff group messages sent by that user.') ?></p>

    <form method="POST" action="/settings/messenger/history/clear">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[16rem]">
                <label for="messenger-user-id" class="block text-sm font-medium text-gray-700 mb-1"><?= __('User') ?></label>
                <select id="messenger-user-id" name="user_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    <option value=""><?= __('Select a user...') ?></option>
                    <?php foreach (($messengerUsers ?? []) as $messengerUser): ?>
                        <?php
                            $lastSeen = !empty($messengerUser['last_seen']) ? display_time($messengerUser['last_seen']) : __('Never');
                            $archived = !empty($messengerUser['archived_at']) ? ' (' . __('Archived') . ')' : '';
                            $label = $messengerUser['name'] . ' <' . $messengerUser['email'] . '>' . $archived . ' — ' . __('Last Seen:') . ' ' . $lastSeen;
                        ?>
                        <option value="<?= (int)$messengerUser['id'] ?>"><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="bg-red-600 text-white px-3 py-2 rounded-lg text-sm hover:bg-red-700" data-confirm="<?= __('Delete all chat history for this user? This cannot be undone.') ?>"><?= __('Clear Chat History') ?></button>
            <button type="submit" formaction="/settings/messenger/presence/reset" class="bg-gray-700 text-white px-3 py-2 rounded-lg text-sm hover:bg-gray-800" data-confirm="<?= __("Reset this user's last seen status to Never?") ?>"><?= __('Reset Last Seen') ?></button>
        </div>
    </form>
    <?php if (!empty($messengerUsersPagination)): ?>
        <?php $pagination = $messengerUsersPagination; ?>
        <?php include base_path('www/Views/partials/pagination.php'); ?>
    <?php endif; ?>
</div>
<script nonce="<?= h(csp_nonce()) ?>">
(function() {
    function esc(s){ return String(s ?? '').replace(/[&<>"']/g, function(c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); }
    var thread = document.getElementById('messenger-thread');
    var convList = document.getElementById('messenger-conv-list');
    var threadLoading = document.getElementById('messenger-thread-loading');
    var convLoading = document.getElementById('messenger-conv-loading');
    var loadingThread = false, loadingConv = false;

    function renderThreadMessage(m) {
        var html = '<div class="border border-gray-200 rounded-lg p-3" data-message-id="'+Number(m.id)+'">'
            + '<div class="flex items-center justify-between mb-1 gap-3">'
            + '<span class="text-sm font-medium text-blue-700">'+esc(m.sender_name)+' → '+esc(m.recipient_name)+'</span>'
            + '<div class="flex items-center gap-3 shrink-0"><span class="text-xs text-gray-400">'+esc(m.time || '')+'</span>'
            + '<form method="POST" action="/settings/messenger/messages/'+Number(m.id)+'/delete" class="inline" data-confirm="'+esc(<?= json_encode(__('Delete this message? This cannot be undone.'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>)+'">'
            + '<input type="hidden" name="_csrf" value="'+esc(<?= json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>)+'">'
            + '<input type="hidden" name="q" value="'+esc(thread ? thread.dataset.q : '')+'">'
            + '<input type="hidden" name="conversation" value="'+esc(thread ? thread.dataset.conversation : '')+'">'
            + '<input type="hidden" name="source" value="'+esc(m.source || 'dm')+'">'
            + '<button type="submit" class="text-xs text-red-700 hover:text-red-800">'+esc(<?= json_encode(__('Delete'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>)+'</button></form></div></div>'
            + '<p class="text-sm text-gray-700 whitespace-pre-wrap break-words">'+esc(m.body)+'</p></div>';
        return html;
    }

    if (thread) {
        thread.scrollTop = thread.scrollHeight;
        thread.addEventListener('scroll', async function() {
            if (loadingThread) return;
            if (thread.dataset.hasMore !== '1') return;
            if (thread.scrollTop > 40) return;
            loadingThread = true;
            if (threadLoading) threadLoading.classList.remove('hidden');
            var prevHeight = thread.scrollHeight;
            try {
                var url = '/settings/messenger/thread?conversation=' + encodeURIComponent(thread.dataset.conversation || '') + '&before_id=' + encodeURIComponent(thread.dataset.oldestId || '0') + '&limit=15';
                var res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var data = await res.json();
                var msgs = (data && data.messages) || [];
                if (msgs.length) {
                    var html = msgs.map(renderThreadMessage).join('');
                    thread.insertAdjacentHTML('afterbegin', html);
                    thread.dataset.oldestId = String(data.oldest_id || thread.dataset.oldestId || '0');
                    thread.scrollTop = thread.scrollHeight - prevHeight;
                }
                thread.dataset.hasMore = data && data.has_more ? '1' : '0';
            } catch (e) {}
            loadingThread = false;
            if (threadLoading) threadLoading.classList.add('hidden');
        });
    }

    function renderConvItem(item) {
        var q = convList ? (convList.dataset.q || '') : '';
        var selected = convList ? (convList.dataset.selected || '') : '';
        var href = '/settings?tab=messenger&conversation=' + encodeURIComponent(item.key) + (q ? '&q=' + encodeURIComponent(q) : '');
        var cls = 'messenger-conv-item block px-4 py-3 border-b border-gray-100 hover:bg-gray-50' + (item.key === selected ? ' bg-blue-50' : '');
        return '<a href="'+href+'" class="'+cls+'">'
            + '<div class="flex items-center justify-between"><span class="text-sm font-medium text-gray-800 truncate">'+esc(item.name)+'</span><span class="text-xs text-gray-400 ml-2 whitespace-nowrap">'+Number(item.count||0)+'</span></div>'
            + '<p class="text-xs text-gray-500 truncate mt-1">'+esc(item.last_body || '')+'</p>'
            + '<p class="text-xs text-gray-400 mt-1">'+esc(item.last_at_display || '')+'</p></a>';
    }

    if (convList) {
        convList.addEventListener('scroll', async function() {
            if (loadingConv) return;
            if (convList.dataset.hasMore !== '1') return;
            if (convList.scrollTop + convList.clientHeight < convList.scrollHeight - 40) return;
            loadingConv = true;
            if (convLoading) convLoading.classList.remove('hidden');
            try {
                var url = '/settings/messenger/conversations?offset=' + encodeURIComponent(convList.dataset.nextOffset || '0') + '&limit=20&q=' + encodeURIComponent(convList.dataset.q || '');
                var res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var data = await res.json();
                var items = (data && data.items) || [];
                if (items.length) {
                    convLoading.insertAdjacentHTML('beforebegin', items.map(renderConvItem).join(''));
                }
                convList.dataset.nextOffset = String(data.next_offset || convList.dataset.nextOffset || '0');
                convList.dataset.hasMore = data && data.has_more ? '1' : '0';
            } catch (e) {}
            loadingConv = false;
            if (convLoading) convLoading.classList.add('hidden');
        });
    }
})();
</script>
