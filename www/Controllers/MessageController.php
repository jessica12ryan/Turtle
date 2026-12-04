<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;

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
        $notifications = Database::fetch(
            "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND read_at IS NULL AND (type IS NULL OR type != 'message')",
            [$me]
        )['count'] ?? 0;

        echo json_encode([
            'messages' => (int)$messages,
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

        if ($body === '' || mb_strlen($body) > 2000) {
            http_response_code(400);
            echo json_encode(['error' => 'Message cannot be empty or too long.']);
            return;
        }

        if ($recipientId === 0 || $recipientId === $me) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid recipient.']);
            return;
        }

        $recipient = Database::fetch("SELECT id, name, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL", [$recipientId]);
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
        // Only offline recipients get a persisted notification record.
        $recipientRole = highest_role($recipientUser) ?? (string)($recipient['role'] ?? '');
        if (!$this->isOnline($recipientId) && shouldNotifyInApp('new_message', $recipientRole)) {
            $snippet = mb_strlen($body) > 120 ? mb_substr($body, 0, 117) . '...' : $body;
            Database::execute(
                "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, 'message', ?, NOW())",
                [$recipientId, $sender['name'] . ': ' . $snippet]
            );
            log_activity('notifications.sent', "Message notification sent to user #{$recipientId}");
        }

        echo json_encode([
            'success' => true,
            'message' => [
                'id' => $id,
                'mine' => true,
                'sender_name' => $sender['name'],
                'body' => $body,
                'time' => display_time($saved['created_at'] ?? date('Y-m-d H:i:s')),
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
