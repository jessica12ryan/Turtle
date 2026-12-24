<?php
$returnTo = '/settings?tab=guest_chats';
if (!empty($selectedGuestChat)) {
    $returnTo .= '&conversation=' . rawurlencode((string) $selectedGuestChat);
}
if (!empty($guestChatSearch)) {
    $returnTo .= '&q=' . rawurlencode((string) $guestChatSearch);
}
?>
<div class="bg-white rounded-lg shadow" data-testid="guest-chat-history">
    <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-gray-800"><?= __('Guest Chat History') ?></h2>
        <form method="GET" action="/settings" class="flex items-center space-x-2">
            <input type="hidden" name="tab" value="guest_chats">
            <input type="text" name="q" value="<?= h($guestChatSearch ?? '') ?>" placeholder="<?= __('Search guest messages') ?>"
                   class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="bg-blue-600 text-white px-3 py-2 rounded-lg text-sm hover:bg-blue-700"><?= __('Search') ?></button>
        </form>
    </div>

    <div class="flex min-h-[24rem]">
        <div id="guestchat-conv-list" class="w-1/3 border-r border-gray-200 overflow-y-auto max-h-[32rem]" data-next-offset="<?= (int)($guestChatConvNextOffset ?? 0) ?>" data-has-more="<?= !empty($guestChatConvHasMore) ? '1' : '0' ?>" data-q="<?= h($guestChatSearch ?? '') ?>" data-selected="<?= h($selectedGuestChat ?? '') ?>">
            <?php if (empty($guestChatGroups)): ?>
                <p class="p-4 text-sm text-gray-500"><?= __('No conversations found.') ?></p>
            <?php else: ?>
                <?php foreach ($guestChatGroups as $group): ?>
                    <div class="border-b border-gray-100" data-testid="guest-chat-email-group">
                        <div class="px-4 py-2 bg-gray-50 border-b border-gray-100">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-gray-700 truncate" title="<?= h($group['email']) ?>"><?= h($group['email']) ?></span>
                                <span class="text-[11px] text-gray-400 whitespace-nowrap"><?= (int) $group['count'] ?></span>
                            </div>
                        </div>
                        <?php foreach (($group['chats'] ?? []) as $conversation): ?>
                            <a href="/settings?tab=guest_chats&conversation=<?= urlencode($conversation['key']) ?><?= !empty($guestChatSearch) ? '&q=' . urlencode($guestChatSearch) : '' ?>"
                               data-testid="guest-chat-conversation"
                               class="block px-4 py-3 border-b border-gray-100 last:border-b-0 hover:bg-gray-50 <?= $conversation['key'] === ($selectedGuestChat ?? '') ? 'bg-blue-50' : '' ?>">
                                <div class="flex items-center justify-between">
                                    <span class="text-sm font-medium text-gray-800 truncate"><?= h($conversation['property']) ?></span>
                                    <span class="text-xs text-gray-400 ml-2 whitespace-nowrap"><?= (int) $conversation['count'] ?></span>
                                </div>
                                <p class="text-xs text-gray-500 truncate mt-1"><?= h($conversation['guest_name']) ?></p>
                                <p class="text-xs text-gray-500 truncate mt-1"><?= h($conversation['last_body']) ?></p>
                                <p class="text-xs text-gray-400 mt-1">
                                    <?= h(display_time($conversation['last_at'])) ?>
                                    <?php if (!empty($conversation['archived'])): ?>
                                        <span class="ml-1 text-orange-600"><?= __('Archived') ?></span>
                                    <?php endif; ?>
                                </p>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="w-2/3 flex flex-col min-h-0 max-h-[32rem]">
            <?php if (empty($guestChatThread) || empty($selectedGuestConversation)): ?>
                <div class="flex-1 flex items-center justify-center p-6 text-sm text-gray-500">
                    <?= __('Select a conversation to view its messages.') ?>
                </div>
            <?php else: ?>
                <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3 bg-white">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-800 truncate"><?= h($selectedGuestConversation['name']) ?></div>
                        <div class="text-xs text-gray-500 truncate"><?= h($selectedGuestConversation['email']) ?></div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <a href="/guest-chats/<?= (int) $selectedGuestConversation['chat_id'] ?>" class="text-xs border border-gray-300 text-gray-700 px-2 py-1 rounded hover:bg-gray-50"><?= __('Open') ?></a>
                        <?php if (empty($selectedGuestConversation['archived']) && can('guest_chats.archive')): ?>
                            <form method="POST" action="/guest-chats/<?= (int) $selectedGuestConversation['chat_id'] ?>/archive" data-confirm="<?= h(__('Archive this conversation? The guest will no longer be able to access it.')) ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                                <button type="submit" class="text-xs border border-orange-500 text-orange-600 px-2 py-1 rounded hover:bg-orange-50"><?= __('Archive') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if (!empty($selectedGuestConversation['archived']) && can('guest_chats.restore')): ?>
                            <form method="POST" action="/guest-chats/<?= (int) $selectedGuestConversation['chat_id'] ?>/restore">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                                <button type="submit" class="text-xs border border-orange-500 text-orange-600 px-2 py-1 rounded hover:bg-orange-50"><?= __('Restore') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if (can('guest_chats.delete')): ?>
                            <form method="POST" action="/guest-chats/<?= (int) $selectedGuestConversation['chat_id'] ?>/delete" data-confirm="<?= h(__('Permanently delete this conversation and all its messages? This cannot be undone.')) ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <input type="hidden" name="return_to" value="<?= h('/settings?tab=guest_chats' . (!empty($guestChatSearch) ? '&q=' . rawurlencode((string)$guestChatSearch) : '')) ?>">
                                <button type="submit" class="text-xs bg-red-600 text-white px-2 py-1 rounded hover:bg-red-700"><?= __('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <div id="guestchat-thread-loading" class="hidden px-4 py-2 text-xs text-gray-500 text-center border-b border-gray-100"><?= __('Loading older messages...') ?></div>
                <div id="guestchat-thread" class="flex-1 overflow-y-auto p-4 space-y-3" data-testid="guest-chat-thread" data-conversation="<?= h($selectedGuestChat ?? '') ?>" data-oldest-id="<?= (int)($guestChatThreadOldestId ?? 0) ?>" data-has-more="<?= !empty($guestChatThreadHasMore) ? '1' : '0' ?>">
                    <?php foreach ($guestChatThread as $message): ?>
                        <div class="flex <?= $message['from_staff'] ? 'justify-end' : 'justify-start' ?>">
                            <div class="max-w-[80%] rounded-lg px-4 py-2 <?= $message['from_staff'] ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-800 dark:bg-slate-700 dark:text-slate-100' ?>">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="text-[11px] mb-1 opacity-80"><?= h($message['sender_name']) ?></div>
                                    <?php if (can('guest_chats.delete')): ?>
                                        <form method="POST" action="/guest-chats/<?= (int) $message['chat_id'] ?>/messages/<?= (int) $message['id'] ?>/delete" data-confirm="<?= h(__('Delete this message? This cannot be undone.')) ?>">
                                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                                            <button type="submit" class="text-[10px] underline opacity-80 hover:opacity-100"><?= __('Delete') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <div class="whitespace-pre-wrap break-words text-sm"><?= h($message['body']) ?></div>
                                <div class="text-[10px] mt-1 opacity-70"><?= h(display_time($message['created_at'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div id="guestchat-conv-loading" class="hidden p-3 text-xs text-gray-500 text-center"><?= __('Loading more...') ?></div>
        </div>
    </div>
</div>
<div class="bg-white rounded-lg shadow mt-6">
    <div class="px-6 py-4 border-b border-gray-200">
        <h2 class="text-lg font-semibold text-gray-800"><?= __('Blocked Email Addresses') ?></h2>
        <p class="text-sm text-gray-500 mt-1"><?= __('Block guest chat and contact form messages from matching email addresses. Use * as a wildcard (for example *@*.test or *@somedomain.com).') ?></p>
    </div>
    <div class="p-6 space-y-4">
        <form method="POST" action="/settings/guest-chats/blocklist" class="flex flex-col sm:flex-row gap-3">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="add">
            <input type="text" name="pattern" value="" placeholder="<?= h(__('e.g. *@example.com')) ?>"
                   class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700"><?= __('Add') ?></button>
        </form>

        <?php if (empty($guestChatBlockedEmails)): ?>
            <p class="text-sm text-gray-500"><?= __('No blocked email patterns.') ?></p>
        <?php else: ?>
            <div class="divide-y divide-gray-200 border border-gray-200 rounded-lg">
                <?php foreach (($guestChatBlockedEmails ?? []) as $index => $pattern): ?>
                    <div class="p-3 flex flex-col sm:flex-row sm:items-center gap-3">
                        <form method="POST" action="/settings/guest-chats/blocklist" class="flex-1 flex flex-col sm:flex-row gap-2">
                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="index" value="<?= (int)$index ?>">
                            <input type="text" name="pattern" value="<?= h((string)$pattern) ?>"
                                   class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                            <button type="submit" class="text-sm px-3 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50"><?= __('Save') ?></button>
                        </form>
                        <form method="POST" action="/settings/guest-chats/blocklist" data-confirm="<?= h(__('Remove this blocked email pattern?')) ?>">
                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="index" value="<?= (int)$index ?>">
                            <button type="submit" class="text-sm px-3 py-2 rounded-lg bg-red-600 text-white hover:bg-red-700"><?= __('Remove') ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>


<script nonce="<?= h(csp_nonce()) ?>">
(function(){
    function esc(s){ return String(s ?? '').replace(/[&<>"']/g, function(c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); }
    var thread=document.getElementById('guestchat-thread');
    var convList=document.getElementById('guestchat-conv-list');
    var tLoading=document.getElementById('guestchat-thread-loading');
    var cLoading=document.getElementById('guestchat-conv-loading');
    var loadingT=false, loadingC=false;
    function renderMsg(m){
        var side = m.from_staff ? 'justify-end' : 'justify-start';
        var bubble = m.from_staff ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-800 dark:bg-slate-700 dark:text-slate-100';
        return '<div class="flex '+side+'"><div class="max-w-[80%] rounded-lg px-4 py-2 '+bubble+'">'
            + '<div class="flex items-start justify-between gap-3"><div class="text-[11px] mb-1 opacity-80">'+esc(m.sender_name)+'</div></div>'
            + '<div class="whitespace-pre-wrap break-words text-sm">'+esc(m.body)+'</div>'
            + '<div class="text-[10px] mt-1 opacity-70">'+esc(m.time || '')+'</div></div></div>';
    }
    if (thread) {
        thread.scrollTop = thread.scrollHeight;
        thread.addEventListener('scroll', async function(){
            if (loadingT || thread.dataset.hasMore !== '1' || thread.scrollTop > 40) return;
            loadingT=true; if(tLoading) tLoading.classList.remove('hidden');
            var prev=thread.scrollHeight;
            try {
                var res = await fetch('/settings/guest-chats/thread?conversation='+encodeURIComponent(thread.dataset.conversation||'')+'&before_id='+encodeURIComponent(thread.dataset.oldestId||'0')+'&limit=15', {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
                var data = await res.json();
                var msgs=(data&&data.messages)||[];
                if(msgs.length){ thread.insertAdjacentHTML('afterbegin', msgs.map(renderMsg).join('')); thread.dataset.oldestId=String(data.oldest_id||thread.dataset.oldestId||'0'); thread.scrollTop = thread.scrollHeight - prev; }
                thread.dataset.hasMore = data && data.has_more ? '1':'0';
            } catch(e) {}
            loadingT=false; if(tLoading) tLoading.classList.add('hidden');
        });
    }
    function renderConv(item){
        var q = convList ? (convList.dataset.q||'') : '';
        var selected = convList ? (convList.dataset.selected||'') : '';
        var href = '/settings?tab=guest_chats&conversation=' + encodeURIComponent(item.key) + (q ? '&q='+encodeURIComponent(q) : '');
        var cls = 'block px-4 py-3 border-b border-gray-100 last:border-b-0 hover:bg-gray-50 ' + (item.key===selected ? 'bg-blue-50':'');
        var archived = item.archived ? '<span class="ml-1 text-orange-600">'+esc(<?= json_encode(__('Archived'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>)+'</span>' : '';
        return '<a href="'+href+'" data-testid="guest-chat-conversation" class="'+cls+'">'
            + '<div class="flex items-center justify-between"><span class="text-sm font-medium text-gray-800 truncate">'+esc(item.property||item.name||'')+'</span><span class="text-xs text-gray-400 ml-2 whitespace-nowrap">'+Number(item.count||0)+'</span></div>'
            + '<p class="text-xs text-gray-500 truncate mt-1">'+esc(item.guest_name||'')+'</p>'
            + '<p class="text-xs text-gray-500 truncate mt-1">'+esc(item.last_body||'')+'</p>'
            + '<p class="text-xs text-gray-400 mt-1">'+esc(item.last_at_display||'')+' '+archived+'</p></a>';
    }
    function renderGroup(group){
        var html = '<div class="border-b border-gray-100" data-testid="guest-chat-email-group"><div class="px-4 py-2 bg-gray-50 border-b border-gray-100"><div class="flex items-center justify-between gap-2"><span class="text-xs font-semibold text-gray-700 truncate" title="'+esc(group.email||'')+'">'+esc(group.email||'')+'</span><span class="text-[11px] text-gray-400 whitespace-nowrap">'+Number(group.count||0)+'</span></div></div>';
        (group.chats||[]).forEach(function(c){ html += renderConv(c); });
        html += '</div>';
        return html;
    }
    if (convList) {
        convList.addEventListener('scroll', async function(){
            if (loadingC || convList.dataset.hasMore !== '1') return;
            if (convList.scrollTop + convList.clientHeight < convList.scrollHeight - 40) return;
            loadingC=true; if(cLoading) cLoading.classList.remove('hidden');
            try {
                var res = await fetch('/settings/guest-chats/conversations?offset='+encodeURIComponent(convList.dataset.nextOffset||'0')+'&limit=20&q='+encodeURIComponent(convList.dataset.q||''), {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
                var data = await res.json();
                var groups=(data&&data.groups)||[];
                if(groups.length){ cLoading.insertAdjacentHTML('beforebegin', groups.map(renderGroup).join('')); }
                convList.dataset.nextOffset = String(data.next_offset || convList.dataset.nextOffset || '0');
                convList.dataset.hasMore = data && data.has_more ? '1':'0';
            } catch(e) {}
            loadingC=false; if(cLoading) cLoading.classList.add('hidden');
        });
    }
})();
</script>
