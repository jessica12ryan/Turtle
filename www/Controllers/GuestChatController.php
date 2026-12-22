<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\GuestChat;
use App\Core\View;

/**
 * Staff-side inbox for conversations started by visitors on the public
 * listings page. Access is scoped to the properties a staff member manages.
 */
class GuestChatController
{
    private function safeReturnTo(string $fallback): string
    {
        $candidate = trim((string) ($_POST['return_to'] ?? ''));
        if ($candidate === '') {
            return $fallback;
        }
        // Allow only internal app paths to settings/guest-chats to avoid open redirects.
        if (!str_starts_with($candidate, '/settings?tab=guest_chats') && !str_starts_with($candidate, '/guest-chats')) {
            return $fallback;
        }
        if (str_contains($candidate, "\n") || str_contains($candidate, "\r")) {
            return $fallback;
        }
        return $candidate;
    }

    /** @return array<int, array<string, mixed>> */
    private function scopedChats(bool $showArchived = false): array
    {
        return GuestChat::scopedChats(Auth::instance()->user(), $showArchived);
    }

    /**
     * Group conversations by the guest's email address, most recently active
     * guest first. Each group keeps its own property conversations in order.
     *
     * @return array<int, array<string, mixed>>
     */
    private function groupedChats(bool $showArchived = false): array
    {
        $groups = [];
        foreach ($this->scopedChats($showArchived) as $chat) {
            $email = strtolower((string) ($chat['guest_email'] ?? ''));
            if (!isset($groups[$email])) {
                $groups[$email] = [
                    'guest_email' => (string) $chat['guest_email'],
                    'unread' => 0,
                    'last_activity' => (string) $chat['last_activity'],
                    'chats' => [],
                ];
            }
            $groups[$email]['unread'] += (int) $chat['unread'];
            if (strcmp((string) $chat['last_activity'], (string) $groups[$email]['last_activity']) > 0) {
                $groups[$email]['last_activity'] = (string) $chat['last_activity'];
            }
            $groups[$email]['chats'][] = $chat;
        }
        usort(
            $groups,
            static fn(array $a, array $b): int => strcmp((string) $b['last_activity'], (string) $a['last_activity'])
        );
        return $groups;
    }

    /** @return array<string, mixed>|null */
    private function findScoped(int $id): ?array
    {
        $chat = GuestChat::findById($id);
        if ($chat === null) {
            return null;
        }
        Access::require(Access::staffProperty((int) $chat['property_id']));
        return $chat;
    }

    public function index(): void
    {
        $canSeeArchived = can('guest_chats.archive') || can('guest_chats.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $groups = $this->groupedChats($showArchived);
        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($groups), '/guest-chats', ['show_archived' => $showArchived ? '1' : '']);
        $groups = array_slice($groups, $pagination['offset'], $pagination['perPage']);
        $view = new View();
        $view->layout('layouts/main', ['title' => __('Guest Chats')]);
        $view->render('guest_chats/index', [
            'groups' => $groups,
            'showArchived' => $showArchived,
            'pagination' => $pagination,
        ]);
    }

    public function show(int $id): void
    {
        $chat = $this->findScoped($id);
        $canSeeArchived = can('guest_chats.archive') || can('guest_chats.restore');
        if ($chat === null || (!empty($chat['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        $this->markGuestMessagesRead($id);

        $thread = $this->messagesFor($id, 15, 0);
        $view = new View();
        $view->layout('layouts/main', ['title' => __('Guest Chats')]);
        $view->render('guest_chats/show', [
            'chat' => $chat,
            'messages' => $thread['messages'],
            'messagesHasMore' => $thread['has_more'],
            'messagesOldestId' => $thread['oldest_id'],
        ]);
    }

    public function messages(int $id): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');

        $chat = $this->findScoped($id);
        $canSeeArchived = can('guest_chats.archive') || can('guest_chats.restore');
        if ($chat === null || (!empty($chat['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation not found.']);
            return;
        }
        $this->markGuestMessagesRead($id);
        $beforeId = max(0, (int)($_GET['before_id'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? ($beforeId > 0 ? 15 : 200))));
        $result = $this->messagesFor($id, $limit, $beforeId);
        echo json_encode(['messages' => $result['messages'], 'has_more' => $result['has_more'], 'oldest_id' => $result['oldest_id']]);
    }

    public function reply(int $id): void
    {
        $wantsJson = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

        $jsonError = static function (string $message, int $status = 400) use ($wantsJson): void {
            if ($wantsJson) {
                http_response_code($status);
                header('Content-Type: application/json');
                header('Cache-Control: no-store');
                echo json_encode(['ok' => false, 'error' => $message]);
                return;
            }
            flash('error', $message);
        };

        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            $jsonError(__('Invalid form token. Please try again.'), 403);
            if (!$wantsJson) {
                redirect('/guest-chats/' . $id);
            }
            return;
        }
        $chat = $this->findScoped($id);
        if ($chat === null) {
            if ($wantsJson) {
                http_response_code(404);
                header('Content-Type: application/json');
                header('Cache-Control: no-store');
                echo json_encode(['ok' => false, 'error' => __('Conversation not found.')]);
                return;
            }
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        if (!empty($chat['archived_at'])) {
            $jsonError(__('This conversation is archived. Restore it before replying.'), 409);
            if (!$wantsJson) {
                redirect('/guest-chats/' . $id);
            }
            return;
        }

        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > 2000) {
            $jsonError(__('Message cannot be empty or too long.'), 422);
            if (!$wantsJson) {
                redirect('/guest-chats/' . $id);
            }
            return;
        }

        Database::insert(
            "INSERT INTO guest_chat_messages (chat_id, sender_type, sender_id, body, created_at)
             VALUES (?, 'staff', ?, ?, NOW())",
            [$id, Auth::instance()->id(), $body]
        );
        Database::execute("UPDATE guest_chats SET last_activity = NOW(), updated_at = NOW() WHERE id = ?", [$id]);

        // The guest never stores the raw token, so issue a fresh direct link
        // for this email. Earlier links stay valid.
        $token = GuestChat::issueToken($id);
        GuestChat::emailStaffReply($chat, $body, $token);

        log_activity('guest_chat.replied', "Staff replied to visitor chat #{$id}");

        if ($wantsJson) {
            $this->markGuestMessagesRead($id);
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            $result = $this->messagesFor($id);
            echo json_encode([
                'ok' => true,
                'messages' => $result['messages'],
                'has_more' => $result['has_more'],
                'oldest_id' => $result['oldest_id'],
            ]);
            return;
        }

        flash('success', __('Reply sent.'));
        redirect('/guest-chats/' . $id);
    }

    public function archive(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $chat = $this->findScoped($id);
        if ($chat === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        if (!empty($chat['archived_at'])) {
            redirect($this->safeReturnTo('/guest-chats'));
        }
        Database::execute(
            "UPDATE guest_chats SET archived_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$id]
        );
        log_activity('guest_chat.archived', "Visitor chat #{$id} archived");
        flash('success', __('Guest chat archived successfully.'));
        redirect($this->safeReturnTo('/guest-chats'));
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $chat = $this->findScoped($id);
        if ($chat === null || empty($chat['archived_at'])) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Database::execute(
            "UPDATE guest_chats SET archived_at = NULL, updated_at = NOW() WHERE id = ?",
            [$id]
        );
        log_activity('guest_chat.restored', "Visitor chat #{$id} restored");
        flash('success', __('Guest chat restored successfully.'));
        redirect($this->safeReturnTo('/guest-chats/' . $id));
    }

    public function delete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $chat = $this->findScoped($id);
        if ($chat === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        // guest_chat_messages and guest_chat_tokens cascade from the chat.
        Database::execute("DELETE FROM guest_chats WHERE id = ?", [$id]);
        log_activity('guest_chat.deleted', "Visitor chat #{$id} deleted");
        flash('success', __('Guest chat deleted successfully.'));
        redirect($this->safeReturnTo('/guest-chats'));
    }

    public function deleteMessage(int $chatId, int $messageId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $chat = $this->findScoped($chatId);
        if ($chat === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $message = Database::fetch(
            "SELECT id FROM guest_chat_messages WHERE id = ? AND chat_id = ?",
            [$messageId, $chatId]
        );
        if ($message === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        Database::execute("DELETE FROM guest_chat_messages WHERE id = ? AND chat_id = ?", [$messageId, $chatId]);

        $last = Database::fetch(
            "SELECT created_at FROM guest_chat_messages WHERE chat_id = ? ORDER BY id DESC LIMIT 1",
            [$chatId]
        );
        if ($last !== null && !empty($last['created_at'])) {
            Database::execute("UPDATE guest_chats SET last_activity = ?, updated_at = NOW() WHERE id = ?", [$last['created_at'], $chatId]);
        } else {
            Database::execute("UPDATE guest_chats SET last_activity = COALESCE(created_at, NOW()), updated_at = NOW() WHERE id = ?", [$chatId]);
        }

        log_activity('guest_chat.message_deleted', "Deleted message #{$messageId} from visitor chat #{$chatId}");
        flash('success', __('Message deleted successfully.'));
        redirect($this->safeReturnTo('/guest-chats/' . $chatId));
    }

    private function markGuestMessagesRead(int $chatId): void
    {
        Database::execute(
            "UPDATE guest_chat_messages SET read_at = NOW()
             WHERE chat_id = ? AND sender_type = 'guest' AND read_at IS NULL",
            [$chatId]
        );
    }

    /** @return array{messages: array<int,array<string,mixed>>, has_more: bool, oldest_id: int} */
    private function messagesFor(int $chatId, int $limit = 200, int $beforeId = 0): array
    {
        $limit = max(1, min(50, $limit));
        $beforeId = max(0, $beforeId);
        $where = "WHERE chat_id = ?";
        $params = [$chatId];
        if ($beforeId > 0) {
            $where .= " AND id < ?";
            $params[] = $beforeId;
        }
        $rows = Database::fetchAll(
            "SELECT id, sender_type, body, created_at FROM guest_chat_messages
             $where ORDER BY id DESC LIMIT " . ($limit + 1),
            $params
        );
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }
        $rows = array_reverse($rows);
        $messages = [];
        foreach ($rows as $row) {
            $messages[] = [
                'id' => (int) $row['id'],
                'mine' => $row['sender_type'] === 'staff',
                'body' => $row['body'],
                'time' => display_time($row['created_at']),
            ];
        }
        $oldest = $messages ? (int)$messages[0]['id'] : 0;
        return ['messages' => $messages, 'has_more' => $hasMore, 'oldest_id' => $oldest];
    }
}
