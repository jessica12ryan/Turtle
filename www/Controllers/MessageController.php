<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;

class MessageController
{
    public function users(): void
    {
        header('Content-Type: application/json');
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }
        $me = Auth::instance()->id();
        $cutoff = time() - PRESENCE_TIMEOUT_SECONDS;
        $presenceSeconds = PRESENCE_TIMEOUT_SECONDS;
        $sender = Auth::instance()->user();
        $tenantFilter = '';
        $filterParams = [];

        if ($sender && is_tenant_only_user($sender)) {
            $managerIds = Access::propertyManagersForTenant((int)$me);
            $landlordIds = Access::landlordsForTenant((int)$me);
            $maintenanceIds = Access::maintenanceIdsForTenant((int)$me);
            $adminIds = Access::adminIds();
            $allowedIds = array_values(array_unique(array_merge(
                $managerIds,
                $landlordIds,
                $maintenanceIds,
                $adminIds
            )));
            $allowedIds = array_values(array_filter($allowedIds, fn ($id) => (int)$id !== (int)$me));
            if ($allowedIds === []) {
                echo json_encode([]);
                return;
            }
            $tenantFilter = ' AND u.id IN (' . implode(',', array_fill(0, count($allowedIds), '?')) . ')';
            $filterParams = $allowedIds;
        } elseif (
            $sender
            && !\is_admin_user($sender)
            && in_array('property_manager', \effective_roles($sender), true)
        ) {
            $managedTenants = Access::managedTenantIds((int)$me);
            $tenantFilter = $managedTenants === []
                ? " AND u.role != 'tenant'"
                : " AND (u.role != 'tenant' OR u.id IN (" . implode(',', array_fill(0, count($managedTenants), '?')) . '))';
            $filterParams = $managedTenants;
        }

        $params = array_merge([$me, $me], $filterParams);

        try {
            $rows = Database::fetchAll(
                "SELECT u.id, u.name, u.role, u.secondary_roles, u.avatar_path, p.last_seen,
                        (SELECT COUNT(*) FROM messages m
                         WHERE m.sender_id = u.id AND m.recipient_id = ? AND m.read_at IS NULL) AS unread
                 FROM users u
                 LEFT JOIN user_presence p ON p.user_id = u.id
                 WHERE u.archived_at IS NULL AND u.id != ?{$tenantFilter}
                 ORDER BY (p.last_seen >= DATE_SUB(NOW(), INTERVAL {$presenceSeconds} SECOND)) DESC, u.name",
                $params
            );
        } catch (\Throwable $e) {
            try {
                $rows = Database::fetchAll(
                    "SELECT u.id, u.name, u.role, u.secondary_roles, p.last_seen,
                            (SELECT COUNT(*) FROM messages m
                             WHERE m.sender_id = u.id AND m.recipient_id = ? AND m.read_at IS NULL) AS unread
                     FROM users u
                     LEFT JOIN user_presence p ON p.user_id = u.id
                     WHERE u.archived_at IS NULL AND u.id != ?{$tenantFilter}
                     ORDER BY (p.last_seen >= DATE_SUB(NOW(), INTERVAL {$presenceSeconds} SECOND)) DESC, u.name",
                    $params
                );
            } catch (\Throwable $e2) {
                echo json_encode([]);
                return;
            }
        }

        $users = [];
        foreach ($rows as $row) {
            $displayRole = highest_role([
                'role' => (string)($row['role'] ?? ''),
                'secondary_roles' => $row['secondary_roles'] ?? '',
            ]) ?? (string)($row['role'] ?? '');
            $seenAt = db_timestamp_epoch($row['last_seen'] ?? null);
            $isOnline = $seenAt !== null && $seenAt >= $cutoff;
            $users[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'role_key' => $displayRole,
                'role' => __(ucwords(str_replace('_', ' ', $displayRole))),
                'avatar_url' => avatar_url(['id' => $row['id'], 'avatar_path' => $row['avatar_path'] ?? null]) ?? '',
                'initials' => initials_for($row['name']),
                'online' => $isOnline,
                'last_seen_ts' => $seenAt,
                'last_seen' => !empty($row['last_seen']) ? display_time($row['last_seen']) : null,
                'unread' => (int)$row['unread'],
            ];
        }

        usort($users, static function (array $a, array $b): int {
            $rankA = role_rank((string)$a['role_key']);
            $rankB = role_rank((string)$b['role_key']);
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            $onlineA = !empty($a['online']) ? 1 : 0;
            $onlineB = !empty($b['online']) ? 1 : 0;
            if ($onlineA !== $onlineB) {
                return $onlineB <=> $onlineA;
            }

            $seenA = $a['last_seen_ts'] ?? null;
            $seenB = $b['last_seen_ts'] ?? null;
            $hasSeenA = $seenA !== null ? 1 : 0;
            $hasSeenB = $seenB !== null ? 1 : 0;
            if ($hasSeenA !== $hasSeenB) {
                return $hasSeenB <=> $hasSeenA;
            }
            if ($hasSeenA === 1 && $seenA !== $seenB) {
                return $seenB <=> $seenA;
            }

            return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });

        if ($sender && \is_staff_access_user($sender)) {
            array_unshift($users, $this->staffGroupEntry((int)$me));
        }

        echo json_encode($users);
    }

    public function thread(): void
    {
        header('Content-Type: application/json');
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }
        $me = (int)Auth::instance()->id();
        $other = (int)($_GET['user_id'] ?? 0);

        if ($other === 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid user.']);
            return;
        }

        $recipient = Database::fetch("SELECT id, name, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL", [$other]);
        if (!$recipient) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found.']);
            return;
        }

        $sender = Auth::instance()->user();
        $recipientUser = [
            'id' => (int)$recipient['id'],
            'role' => (string)($recipient['role'] ?? ''),
            'secondary_roles' => $recipient['secondary_roles'] ?? '',
        ];
        if (!$sender || !Access::canMessage($recipientUser, $sender)) {
            http_response_code(403);
            echo json_encode(['error' => 'You cannot message this user.']);
            return;
        }

        Database::execute(
            "UPDATE messages SET read_at = NOW() WHERE sender_id = ? AND recipient_id = ? AND read_at IS NULL",
            [$other, $me]
        );

        $rows = Database::fetchAll(
            "SELECT m.*, u.name as sender_name
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE (m.sender_id = ? AND m.recipient_id = ?) OR (m.sender_id = ? AND m.recipient_id = ?)
             ORDER BY m.created_at ASC
             LIMIT 200",
            [$me, $other, $other, $me]
        );

        $messages = [];
        foreach ($rows as $row) {
            $messages[] = [
                'id' => (int)$row['id'],
                'mine' => (int)$row['sender_id'] === $me,
                'sender_name' => $row['sender_name'],
                'body' => $row['body'],
                'time' => display_time($row['created_at']),
                'read_at' => !empty($row['read_at']) ? display_time($row['read_at']) : null,
            ];
        }

        echo json_encode(['user' => ['id' => (int)$recipient['id'], 'name' => $recipient['name']], 'messages' => $messages]);
    }

    public function unread(): void
    {
        header('Content-Type: application/json');
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }
        $me = Auth::instance()->id();

        $messages = Database::fetch(
            "SELECT COUNT(*) as count FROM messages WHERE recipient_id = ? AND read_at IS NULL",
            [$me]
        )['count'] ?? 0;

        $actor = Auth::instance()->user();
        $groupUnread = 0;
        if ($actor && \is_staff_access_user($actor)) {
            $groupUnread = $this->groupUnreadCount('staff', (int)$me);
        }

        $notifications = Database::fetch(
            "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND read_at IS NULL AND (type IS NULL OR type != 'message')",
            [$me]
        )['count'] ?? 0;

        echo json_encode([
            'messages' => (int)$messages + $groupUnread,
            'notifications' => (int)$notifications,
        ]);
    }

    public function send(): void
    {
        header('Content-Type: application/json');
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid form token.']);
            return;
        }
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }

        $me = (int)Auth::instance()->id();
        $recipientId = (int)($_POST['recipient_id'] ?? 0);
        $body = trim((string)($_POST['body'] ?? ''));
        $sender = Auth::instance()->user();

        if ($body === '' || ($sender && \is_tenant_only_user($sender) && mb_strlen($body) > 2000)) {
            http_response_code(400);
            echo json_encode(['error' => 'Message cannot be empty or too long.']);
            return;
        }

        if ($recipientId === 0 || $recipientId === $me) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid recipient.']);
            return;
        }

        $recipient = Database::fetch("SELECT id, name, email, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL", [$recipientId]);
        if (!$recipient) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found.']);
            return;
        }

        $recipientUser = [
            'id' => (int)$recipient['id'],
            'role' => (string)($recipient['role'] ?? ''),
            'secondary_roles' => $recipient['secondary_roles'] ?? '',
        ];
        if (!$sender || !Access::canMessage($recipientUser, $sender)) {
            http_response_code(403);
            echo json_encode(['error' => 'You cannot message this user.']);
            return;
        }

        // Rate limit: at most 10 messages per 30 seconds per sender.
        $recent = Database::fetch(
            "SELECT COUNT(*) as cnt FROM messages WHERE sender_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND)",
            [$me]
        );
        if ($recent && (int)$recent['cnt'] >= 10) {
            http_response_code(429);
            echo json_encode(['error' => 'Message limit reached. Please wait a moment.']);
            return;
        }

        $id = Database::insert(
            "INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())",
            [$me, $recipientId, $body]
        );
        $saved = Database::fetch("SELECT created_at FROM messages WHERE id = ?", [$id]);

        // Online recipients are notified by the messenger overlay (badge + sound).
        // Only offline recipients get a persisted notification record/email.
        $recipientRole = highest_role($recipientUser) ?? (string)($recipient['role'] ?? '');
        if (!$this->isOnline($recipientId)) {
            $snippet = mb_strlen($body) > 120 ? mb_substr($body, 0, 117) . '...' : $body;
            if (shouldNotifyInApp('new_message', $recipientRole)) {
                Database::execute(
                    "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, 'message', ?, NOW())",
                    [$recipientId, $sender['name'] . ': ' . $snippet]
                );
                log_activity('notifications.sent', "Message notification sent to user #{$recipientId}");
            }
            if (!empty($recipient['email']) && \shouldNotifyEmail('new_message', $recipientRole)) {
                Mailer::sendTemplate(
                    (string)$recipient['email'],
                    'New Message from ' . $sender['name'],
                    'Hello ' . h((string)($recipient['name'] ?? '')),
                    h($sender['name']) . ' sent you a message.<br><br>' . nl2br(h($snippet)),
                    \site_url() . '/home',
                    'Open Turtle'
                );
            }
        }

        echo json_encode([
            'success' => true,
            'message' => [
                'id' => $id,
                'mine' => true,
                'sender_name' => $sender['name'],
                'body' => $body,
                'time' => display_time($saved['created_at'] ?? date('Y-m-d H:i:s')),
                'read_at' => null,
            ],
        ]);
    }

    public function heartbeat(): void
    {
        header('Content-Type: application/json');
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid form token.']);
            return;
        }
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }

        $auth = Auth::instance();
        // While viewing as another account, keep the real actor's presence
        // fresh instead of marking the viewed tenant as online.
        $presenceUserId = $auth->realId();
        if ($presenceUserId !== null) {
            Database::execute(
                "INSERT INTO user_presence (user_id, last_seen) VALUES (?, NOW())
                 ON DUPLICATE KEY UPDATE last_seen = NOW()",
                [$presenceUserId]
            );
        }

        echo json_encode(['success' => true]);
    }

    public function groupThread(): void
    {
        header('Content-Type: application/json');
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }
        $actor = Auth::instance()->user();
        if (!$actor || !\is_staff_access_user($actor)) {
            http_response_code(403);
            echo json_encode(['error' => 'You cannot access this conversation.']);
            return;
        }
        $groupKey = $this->resolveGroupKey((string)($_GET['group'] ?? ''));
        if ($groupKey === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation not found.']);
            return;
        }

        $me = (int)$actor['id'];
        $rows = Database::fetchAll(
            "SELECT gm.*, u.name as sender_name
             FROM group_messages gm
             JOIN users u ON u.id = gm.sender_id
             WHERE gm.group_key = ?
             ORDER BY gm.created_at ASC
             LIMIT 200",
            [$groupKey]
        );

        $readers = [];
        try {
            $markerRows = Database::fetchAll(
                "SELECT r.user_id, r.last_read_message_id, u.name
                 FROM group_message_reads r
                 JOIN users u ON u.id = r.user_id
                 WHERE r.group_key = ?",
                [$groupKey]
            );
            foreach ($markerRows as $marker) {
                $readers[] = [
                    'user_id' => (int)($marker['user_id'] ?? 0),
                    'name' => (string)($marker['name'] ?? ''),
                    'last_read_message_id' => (int)($marker['last_read_message_id'] ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            $readers = [];
        }

        $maxId = 0;
        $messages = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if ($id > $maxId) {
                $maxId = $id;
            }
            $mine = (int)$row['sender_id'] === $me;
            $readBy = [];
            if ($mine) {
                foreach ($readers as $reader) {
                    if ($reader['user_id'] !== $me && $reader['last_read_message_id'] >= $id && $reader['name'] !== '') {
                        $readBy[] = $reader['name'];
                    }
                }
            }
            $messages[] = [
                'id' => $id,
                'mine' => $mine,
                'sender_name' => $row['sender_name'],
                'body' => $row['body'],
                'time' => display_time($row['created_at']),
                'read_by' => $readBy,
            ];
        }

        if ($maxId > 0) {
            $this->markGroupRead($groupKey, $me, $maxId);
        }

        echo json_encode([
            'group' => [
                'key' => $groupKey,
                'name' => $this->groupName($groupKey),
            ],
            'messages' => $messages,
        ]);
    }

    public function groupSend(): void
    {
        header('Content-Type: application/json');
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid form token.']);
            return;
        }
        if (!messaging_enabled()) {
            http_response_code(403);
            echo json_encode(['error' => 'Messaging is disabled.']);
            return;
        }

        $actor = Auth::instance()->user();
        if (!$actor || !\is_staff_access_user($actor)) {
            http_response_code(403);
            echo json_encode(['error' => 'You cannot access this conversation.']);
            return;
        }

        $groupKey = $this->resolveGroupKey((string)($_POST['group'] ?? ''));
        if ($groupKey === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation not found.']);
            return;
        }

        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Message cannot be empty or too long.']);
            return;
        }

        $me = (int)$actor['id'];
        $recent = Database::fetch(
            "SELECT COUNT(*) as cnt FROM group_messages WHERE sender_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND)",
            [$me]
        );
        if ($recent && (int)$recent['cnt'] >= 10) {
            http_response_code(429);
            echo json_encode(['error' => 'Message limit reached. Please wait a moment.']);
            return;
        }

        $id = Database::insert(
            "INSERT INTO group_messages (group_key, sender_id, body, created_at) VALUES (?, ?, ?, NOW())",
            [$groupKey, $me, $body]
        );
        $saved = Database::fetch("SELECT created_at FROM group_messages WHERE id = ?", [$id]);
        $this->markGroupRead($groupKey, $me, (int)$id);

        // Online recipients are notified by the messenger overlay (badge + sound).
        // Only offline staff recipients get a persisted notification record/email.
        $snippet = mb_strlen($body) > 120 ? mb_substr($body, 0, 117) . '...' : $body;
        $groupName = $this->groupName($groupKey);
        $staffUsers = Database::fetchAll(
            "SELECT id, name, email, role, secondary_roles FROM users WHERE archived_at IS NULL AND id != ?",
            [$me]
        );
        foreach ($staffUsers as $recipient) {
            if (!\is_staff_access_user($recipient)) {
                continue;
            }
            $recipientId = (int)$recipient['id'];
            $recipientRole = \highest_role($recipient) ?? (string)($recipient['role'] ?? '');
            if (!$this->isOnline($recipientId)) {
                if (\shouldNotifyInApp('new_message', $recipientRole)) {
                    Database::execute(
                        "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, 'message', ?, NOW())",
                        [$recipientId, $actor['name'] . ' (' . $groupName . '): ' . $snippet]
                    );
                }
                if (!empty($recipient['email']) && \shouldNotifyEmail('new_message', $recipientRole)) {
                    Mailer::sendTemplate(
                        (string)$recipient['email'],
                        'New ' . $groupName . ' group message from ' . $actor['name'],
                        'Hello ' . h((string)($recipient['name'] ?? '')),
                        h($actor['name']) . ' posted a message in the ' . h($groupName) . ' group.<br><br>' . nl2br(h($snippet)),
                        \site_url() . '/home',
                        'Open Turtle'
                    );
                }
            }
        }

        echo json_encode([
            'success' => true,
            'message' => [
                'id' => (int)$id,
                'mine' => true,
                'sender_name' => $actor['name'],
                'body' => $body,
                'time' => display_time($saved['created_at'] ?? date('Y-m-d H:i:s')),
                'read_by' => [],
            ],
        ]);
    }

    private function staffGroupEntry(int $userId): array
    {
        $unread = $this->groupUnreadCount('staff', $userId);
        $members = [];
        try {
            $rows = Database::fetchAll(
                "SELECT name, role, secondary_roles FROM users WHERE archived_at IS NULL ORDER BY name"
            );
            foreach ($rows as $row) {
                $user = [
                    'role' => (string)($row['role'] ?? ''),
                    'secondary_roles' => $row['secondary_roles'] ?? '',
                ];
                if (\is_staff_access_user($user)) {
                    $name = trim((string)($row['name'] ?? ''));
                    if ($name !== '') {
                        $members[] = $name;
                    }
                }
            }
        } catch (\Throwable $e) {
            $members = [];
        }

        return [
            'kind' => 'group',
            'group_key' => 'staff',
            'id' => 'group:staff',
            'name' => __('Staff'),
            'members' => $members,
            'role_key' => '_group',
            'role' => __('Groups'),
            'avatar_url' => '',
            'initials' => 'ST',
            'online' => true,
            'last_seen_ts' => null,
            'last_seen' => null,
            'unread' => $unread,
        ];
    }

    private function resolveGroupKey(string $group): ?string
    {
        $group = trim($group);
        if ($group === 'staff') {
            return 'staff';
        }
        return null;
    }

    private function groupName(string $groupKey): string
    {
        if ($groupKey === 'staff') {
            return __('Staff');
        }
        return $groupKey;
    }

    private function markGroupRead(string $groupKey, int $userId, int $messageId): void
    {
        try {
            Database::execute(
                "INSERT INTO group_message_reads (group_key, user_id, last_read_message_id, updated_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, ?), updated_at = NOW()",
                [$groupKey, $userId, $messageId, $messageId]
            );
        } catch (\Throwable $e) {
            // Group tables may not exist before migration.
        }
    }

    private function groupUnreadCount(string $groupKey, int $userId): int
    {
        try {
            $row = Database::fetch(
                "SELECT COUNT(*) AS count
                 FROM group_messages gm
                 LEFT JOIN group_message_reads r ON r.group_key = gm.group_key AND r.user_id = ?
                 WHERE gm.group_key = ?
                   AND gm.sender_id != ?
                   AND gm.id > COALESCE(r.last_read_message_id, 0)",
                [$userId, $groupKey, $userId]
            );
            return (int)($row['count'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function isOnline(int $userId): bool
    {
        $presenceSeconds = PRESENCE_TIMEOUT_SECONDS;
        $row = Database::fetch(
            "SELECT user_id FROM user_presence
             WHERE user_id = ? AND last_seen >= DATE_SUB(NOW(), INTERVAL {$presenceSeconds} SECOND)",
            [$userId]
        );
        return $row !== null;
    }
}
