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
            $candidate = [
                'id' => (int)$row['id'],
                'role' => (string)($row['role'] ?? ''),
                'secondary_roles' => $row['secondary_roles'] ?? '',
            ];
            if ($sender && !Access::canMessage($candidate, $sender)) {
                continue;
            }
            $displayRole = highest_role($candidate) ?? (string)($row['role'] ?? '');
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
            foreach (array_reverse($this->staffGroupEntries($sender)) as $entry) {
                array_unshift($users, $entry);
            }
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

        $beforeId = max(0, (int)($_GET['before_id'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? ($beforeId > 0 ? 15 : 200))));
        $where = "WHERE ((m.sender_id = ? AND m.recipient_id = ?) OR (m.sender_id = ? AND m.recipient_id = ?))";
        $params = [$me, $other, $other, $me];
        if ($beforeId > 0) {
            $where .= " AND m.id < ?";
            $params[] = $beforeId;
        }

        $rows = Database::fetchAll(
            "SELECT m.*, u.name as sender_name
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             $where
             ORDER BY m.id DESC
             LIMIT " . ($limit + 1),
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
                'id' => (int)$row['id'],
                'mine' => (int)$row['sender_id'] === $me,
                'sender_name' => $row['sender_name'],
                'body' => $row['body'],
                'time' => display_time($row['created_at']),
                'read_at' => !empty($row['read_at']) ? display_time($row['read_at']) : null,
            ];
        }

        echo json_encode([
            'user' => ['id' => (int)$recipient['id'], 'name' => $recipient['name']],
            'messages' => $messages,
            'has_more' => $hasMore,
            'oldest_id' => $messages ? (int)$messages[0]['id'] : 0,
        ]);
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

        if ($body === '' || mb_strlen($body) > 5000) {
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
        if (!$this->isOnline($recipientId)) {
            $snippet = mb_strlen($body) > 120 ? mb_substr($body, 0, 117) . '...' : $body;
            notifyInApp($recipientId, 'new_message', $sender['name'] . ': ' . $snippet, 'message');
            $emailAllowed = false;
            foreach (effective_roles($recipientUser) as $role) {
                if (\shouldNotifyEmail('new_message', $role)) {
                    $emailAllowed = true;
                    break;
                }
            }
            if (!empty($recipient['email']) && $emailAllowed) {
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
        $groupKey = $this->resolveGroupKey((string)($_GET['group'] ?? ''), $actor);
        if ($groupKey === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation not found.']);
            return;
        }

        $me = (int)$actor['id'];
        $beforeId = max(0, (int)($_GET['before_id'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? ($beforeId > 0 ? 15 : 200))));
        $where = "WHERE gm.group_key = ?";
        $params = [$groupKey];
        if ($beforeId > 0) {
            $where .= " AND gm.id < ?";
            $params[] = $beforeId;
        }
        $rows = Database::fetchAll(
            "SELECT gm.*, u.name as sender_name
             FROM group_messages gm
             JOIN users u ON u.id = gm.sender_id
             $where
             ORDER BY gm.id DESC
             LIMIT " . ($limit + 1),
            $params
        );
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }
        $rows = array_reverse($rows);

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

        if ($beforeId === 0 && $maxId > 0) {
            $this->markGroupRead($groupKey, $me, $maxId);
        }

        echo json_encode([
            'group' => [
                'key' => $groupKey,
                'name' => $this->groupName($groupKey),
            ],
            'messages' => $messages,
            'has_more' => $hasMore,
            'oldest_id' => $messages ? (int)$messages[0]['id'] : 0,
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

        $groupKey = $this->resolveGroupKey((string)($_POST['group'] ?? ''), $actor);
        if ($groupKey === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation not found.']);
            return;
        }

        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > 5000) {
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
        // Only offline group recipients get a persisted notification record/email.
        $snippet = mb_strlen($body) > 120 ? mb_substr($body, 0, 117) . '...' : $body;
        $groupName = $this->groupName($groupKey);
        $staffUsers = $this->staffGroupMembers($groupKey);
        foreach ($staffUsers as $recipient) {
            $recipientId = (int)($recipient['id'] ?? 0);
            if ($recipientId <= 0 || $recipientId === $me) {
                continue;
            }
            $recipientUser = [
                'id' => $recipientId,
                'role' => (string)($recipient['role'] ?? ''),
                'secondary_roles' => $recipient['secondary_roles'] ?? '',
            ];
            if (!\is_staff_access_user($recipientUser)) {
                continue;
            }
            if (!$this->isOnline($recipientId)) {
                notifyInApp($recipientId, 'new_message', $actor['name'] . ' (' . $groupName . '): ' . $snippet, 'message');
                $emailAllowed = false;
                foreach (\effective_roles($recipientUser) as $role) {
                    if (\shouldNotifyEmail('new_message', $role)) {
                        $emailAllowed = true;
                        break;
                    }
                }
                if (!empty($recipient['email']) && $emailAllowed) {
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

    /** @return array<int, array<string,mixed>> */
    private function staffGroupEntries(array $actor): array
    {
        $landlords = $this->visibleLandlordsForGroups($actor);
        $entries = [];
        foreach ($landlords as $landlord) {
            $landlordId = (int)($landlord['id']);
            $name = trim((string)$landlord['name']);
            if ($landlordId <= 0 || $name === '') {
                continue;
            }
            $groupKey = 'staff_landlord_' . $landlordId;
            $entries[] = [
                'kind' => 'group',
                'group_key' => $groupKey,
                'id' => 'group:' . $groupKey,
                'name' => __('Staff') . ' (' . $name . ')',
                'members' => $this->staffGroupMemberNames($groupKey),
                'role_key' => '_group',
                'role' => __('Groups'),
                'avatar_url' => '',
                'initials' => 'ST',
                'online' => true,
                'last_seen_ts' => null,
                'last_seen' => null,
                'unread' => $this->groupUnreadCount($groupKey, (int)($actor['id'] ?? 0)),
            ];
        }
        return $entries;
    }

    /** @return array<int, array{id:int,name:string}> */
    private function visibleLandlordsForGroups(array $actor): array
    {
        $actorId = (int)($actor['id'] ?? 0);
        if (\is_admin_user($actor) || \has_role($actor, 'maintenance')) {
            return Database::fetchAll(
                "SELECT id, name FROM users
                 WHERE archived_at IS NULL
                   AND (role = 'landlord' OR FIND_IN_SET('landlord', REPLACE(COALESCE(secondary_roles, ''), ' ', '')) > 0)
                 ORDER BY name"
            );
        }
        if (\has_role($actor, 'landlord')) {
            $row = Database::fetch("SELECT id, name FROM users WHERE id = ? AND archived_at IS NULL", [$actorId]);
            return $row ? [$row] : [];
        }
        if (\has_role($actor, 'property_manager')) {
            return Database::fetchAll(
                "SELECT DISTINCT u.id, u.name
                 FROM properties p
                 JOIN users u ON u.id = p.landlord_id
                 WHERE p.property_manager_id = ?
                   AND p.archived_at IS NULL
                   AND u.archived_at IS NULL
                 ORDER BY u.name",
                [$actorId]
            );
        }
        return [];
    }

    private function resolveGroupKey(string $group, ?array $actor = null): ?string
    {
        $group = trim($group);
        $actor = $actor ?? (Auth::instance()->user() ?? []);
        if ($group === 'staff') {
            return \is_admin_user($actor) ? 'staff' : null;
        }
        if (preg_match('/^staff_landlord_(\d+)$/', $group, $m) !== 1) {
            return null;
        }
        $landlordId = (int)$m[1];
        if ($landlordId <= 0) {
            return null;
        }
        return $this->canAccessStaffGroup($landlordId, $actor) ? $group : null;
    }

    private function canAccessStaffGroup(int $landlordId, array $actor): bool
    {
        $actorId = (int)($actor['id'] ?? 0);
        if ($actorId <= 0) {
            return false;
        }
        $landlord = Database::fetch(
            "SELECT id, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL",
            [$landlordId]
        );
        if (!$landlord || !\has_role($landlord, 'landlord')) {
            return false;
        }
        if (\is_admin_user($actor) || \has_role($actor, 'maintenance')) {
            return true;
        }
        if (\has_role($actor, 'landlord')) {
            return $actorId === $landlordId;
        }
        if (\has_role($actor, 'property_manager')) {
            return Access::managesForLandlord($actorId, $landlordId);
        }
        return false;
    }

    /** @return array<int,string> */
    private function staffGroupMemberNames(string $groupKey): array
    {
        $members = [];
        foreach ($this->staffGroupMembers($groupKey) as $row) {
            $name = trim((string)($row['name'] ?? ''));
            if ($name !== '') {
                $members[] = $name;
            }
        }
        return $members;
    }

    /** @return array<int, array<string,mixed>> */
    private function staffGroupMembers(string $groupKey): array
    {
        if ($groupKey === 'staff') {
            return Database::fetchAll(
                "SELECT id, name, email, role, secondary_roles FROM users WHERE archived_at IS NULL ORDER BY name"
            );
        }
        if (preg_match('/^staff_landlord_(\d+)$/', $groupKey, $m) !== 1) {
            return [];
        }
        $landlordId = (int)$m[1];
        $landlord = Database::fetch(
            "SELECT id, name, email, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL",
            [$landlordId]
        );
        if (!$landlord || !\has_role($landlord, 'landlord')) {
            return [];
        }

        $rows = Database::fetchAll(
            "SELECT DISTINCT u.id, u.name, u.email, u.role, u.secondary_roles
             FROM users u
             WHERE u.archived_at IS NULL
               AND (
                   u.id = ?
                   OR (u.role = 'maintenance' OR FIND_IN_SET('maintenance', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0)
                   OR u.role = 'admin'
                   OR (u.role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0)
               )
             ORDER BY u.name",
            [$landlordId]
        );

        $members = [];
        foreach ($rows as $row) {
            $user = [
                'id' => (int)($row['id'] ?? 0),
                'role' => (string)($row['role'] ?? ''),
                'secondary_roles' => $row['secondary_roles'] ?? '',
            ];
            if (\is_admin_user($user) || \has_role($user, 'maintenance') || (int)$user['id'] === $landlordId) {
                $members[] = $row;
                continue;
            }
            if (\has_role($user, 'property_manager') && Access::managesForLandlord((int)$user['id'], $landlordId)) {
                $members[] = $row;
            }
        }
        return $members;
    }

    private function groupName(string $groupKey): string
    {
        if ($groupKey === 'staff') {
            return __('Staff');
        }
        if (preg_match('/^staff_landlord_(\d+)$/', $groupKey, $m) === 1) {
            $landlord = Database::fetch("SELECT name FROM users WHERE id = ? AND archived_at IS NULL", [(int)$m[1]]);
            $name = trim((string)($landlord['name'] ?? ''));
            if ($name !== '') {
                return __('Staff') . ' (' . $name . ')';
            }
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
