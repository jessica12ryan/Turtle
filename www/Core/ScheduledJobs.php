<?php

namespace App\Core;

/**
 * Scheduled maintenance jobs.
 *
 * Automatic retention is archive-only except notifications, which are deleted
 * by policy. Jobs are idempotent and safe to run from a worker loop or CLI.
 */
final class ScheduledJobs
{
    /** Fixed notification retention policy (automatic only). */
    private const NOTIFICATION_READ_DAYS = 90;
    private const NOTIFICATION_ANY_DAYS = 365;

    public static function runDue(bool $force = false): void
    {
        self::runLeaseMoveOuts($force);
        self::runPreventiveMaintenanceReminders($force);
        self::runRetention($force);
        self::runAutoUpdates($force);
    }

    public static function runLeaseMoveOuts(bool $force = false): void
    {
        try {
            $lastCheck = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_moveout_check'");
            $lastCheckTime = $lastCheck['value'] ?? '';
            $now = date('Y-m-d H:i:s');

            if (!$force && $lastCheckTime && (strtotime($now) - strtotime($lastCheckTime)) <= 3600) {
                return;
            }

            // Atomic claim: only the runner that wins the timestamp advance performs the work.
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('last_moveout_check', ?)
                 ON DUPLICATE KEY UPDATE `value` = IF(TIMESTAMPDIFF(SECOND, `value`, ?) > 3600 OR `value` = '', ?, `value`)",
                [$now, $now, $now]
            );
            $current = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_moveout_check'");
            if (($current['value'] ?? '') !== $now) {
                return;
            }

            $today = date('Y-m-d');
            $expired = Database::fetchAll(
                "SELECT pt.*, u.role, u.secondary_roles FROM property_tenant pt
                 JOIN users u ON u.id = pt.tenant_id
                 WHERE pt.move_out_date IS NOT NULL AND pt.move_out_date <= ? AND pt.moved_out_at IS NULL",
                [$today]
            );
            foreach ($expired as $pt) {
                $batch = bin2hex(random_bytes(16));
                $keepTenantActive = !is_tenant_only_user([
                    'role' => (string)($pt['role'] ?? 'tenant'),
                    'secondary_roles' => $pt['secondary_roles'] ?? '',
                ]);

                Database::execute(
                    "UPDATE property_tenant SET moved_out_at = NOW(), archived_batch = ?, updated_at = NOW() WHERE id = ? AND moved_out_at IS NULL",
                    [$batch, $pt['id']]
                );
                if (!$keepTenantActive) {
                    Database::execute(
                        "UPDATE users SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL",
                        [$pt['tenant_id']]
                    );
                }
                Database::execute(
                    "UPDATE leases SET archived_at = NOW(), archived_batch = ? WHERE tenant_id = ? AND archived_at IS NULL",
                    [$batch, $pt['tenant_id']]
                );
                Database::execute(
                    "UPDATE payments SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND property_tenant_id = ? AND archived_at IS NULL",
                    [$batch, $pt['property_id'], $pt['id']]
                );
                // If main tenant, cascade to secondary tenants
                if (!empty($pt['is_main_tenant'])) {
                    $secondaries = Database::fetchAll(
                        "SELECT pt2.id, pt2.tenant_id, u2.role, u2.secondary_roles FROM property_tenant pt2
                         JOIN users u2 ON u2.id = pt2.tenant_id
                         WHERE pt2.property_id = ? AND pt2.tenant_id != ? AND pt2.moved_out_at IS NULL",
                        [$pt['property_id'], $pt['tenant_id']]
                    );
                    foreach ($secondaries as $s) {
                        $keepSecondaryActive = !is_tenant_only_user([
                            'role' => (string)($s['role'] ?? 'tenant'),
                            'secondary_roles' => $s['secondary_roles'] ?? '',
                        ]);
                        Database::execute("UPDATE property_tenant SET moved_out_at = NOW(), archived_batch = ?, updated_at = NOW() WHERE id = ? AND moved_out_at IS NULL", [$batch, $s['id']]);
                        if (!$keepSecondaryActive) {
                            Database::execute("UPDATE users SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL", [$s['tenant_id']]);
                        }
                        Database::execute("UPDATE leases SET archived_at = NOW(), archived_batch = ? WHERE tenant_id = ? AND archived_at IS NULL", [$batch, $s['tenant_id']]);
                        Database::execute("UPDATE payments SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND property_tenant_id = ? AND archived_at IS NULL", [$batch, $pt['property_id'], $s['id']]);
                    }
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Scheduled move-out check failed: ' . $e->getMessage());
        }
    }

    public static function runPreventiveMaintenanceReminders(bool $force = false): void
    {
        try {
            $lastPmCheck = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_pm_reminder_check'");
            $lastPmTs = $lastPmCheck['value'] ?? '';
            $pmNow = date('Y-m-d H:i:s');
            $skipThrottle = $force || getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1';
            if (!$skipThrottle && $lastPmTs && (strtotime($pmNow) - strtotime($lastPmTs)) <= 3600) {
                return;
            }

            if ($skipThrottle) {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('last_pm_reminder_check', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$pmNow, $pmNow]
                );
                $currentPm = ['value' => $pmNow];
            } else {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('last_pm_reminder_check', ?)
                     ON DUPLICATE KEY UPDATE `value` = IF(TIMESTAMPDIFF(SECOND, `value`, ?) > 3600 OR `value` = '', ?, `value`)",
                    [$pmNow, $pmNow, $pmNow]
                );
                $currentPm = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_pm_reminder_check'");
            }
            if (($currentPm['value'] ?? '') !== $pmNow) {
                return;
            }

            $today = new \DateTime('today');
            $items = Database::fetchAll(
                "SELECT pm.id, pm.property_id, pm.title, pm.next_service_date, pm.description,
                        p.name AS property_name
                 FROM preventive_maintenance_items pm
                 JOIN properties p ON p.id = pm.property_id
                 WHERE pm.archived_at IS NULL
                   AND p.archived_at IS NULL
                   AND pm.next_service_date IS NOT NULL"
            );
            foreach ($items as $pmItem) {
                $dueDate = (string)($pmItem['next_service_date'] ?? '');
                if ($dueDate === '') {
                    continue;
                }
                try {
                    $due = new \DateTime($dueDate);
                } catch (\Throwable $e) {
                    continue;
                }
                $daysUntil = (int)$today->diff($due)->format('%r%a');
                if (!in_array($daysUntil, [14, 7, 0], true)) {
                    continue;
                }
                $event = 'preventive_maintenance_scheduled';
                $propertyId = (int)$pmItem['property_id'];
                $pmId = (int)$pmItem['id'];
                $title = (string)$pmItem['title'];
                $propertyName = (string)($pmItem['property_name'] ?? '');
                $whenText = $daysUntil === 0 ? __('today') : ($daysUntil === 7 ? __('in 7 days') : __('in 14 days'));
                $dataText = __('Preventive maintenance ":item" (:property) is scheduled :when (:date).', [
                    'item' => $title,
                    'property' => $propertyName,
                    'when' => $whenText,
                    'date' => $dueDate,
                ]);

                $recipients = preventiveMaintenanceRecipients($propertyId, $event, 'inapp');
                foreach ($recipients as $recipient) {
                    $uid = (int)$recipient['id'];
                    $inserted = 0;
                    try {
                        $inserted = Database::execute(
                            "INSERT IGNORE INTO preventive_maintenance_notification_log
                                (pm_item_id, user_id, channel, reminder_offset_days, due_date, sent_at)
                             VALUES (?, ?, 'inapp', ?, ?, NOW())",
                            [$pmId, $uid, $daysUntil, $dueDate]
                        );
                    } catch (\Throwable $e) {
                        $inserted = 0;
                    }
                    if ($inserted > 0) {
                        $sent = notifyInAppResolved($recipient, $event, $dataText, $event);
                        if (!$sent) {
                            try {
                                Database::execute(
                                    "DELETE FROM preventive_maintenance_notification_log
                                     WHERE pm_item_id = ? AND user_id = ? AND channel = 'inapp' AND reminder_offset_days = ? AND due_date = ?",
                                    [$pmId, $uid, $daysUntil, $dueDate]
                                );
                            } catch (\Throwable $e) {
                                // Keep dedupe row if cleanup fails; better to risk skip than duplicate.
                            }
                        }
                    }
                }

                $emailRecipients = preventiveMaintenanceRecipients($propertyId, $event, 'email');
                foreach ($emailRecipients as $recipient) {
                    $uid = (int)$recipient['id'];
                    $email = (string)$recipient['email'];
                    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }
                    $inserted = 0;
                    try {
                        $inserted = Database::execute(
                            "INSERT IGNORE INTO preventive_maintenance_notification_log
                                (pm_item_id, user_id, channel, reminder_offset_days, due_date, sent_at)
                             VALUES (?, ?, 'email', ?, ?, NOW())",
                            [$pmId, $uid, $daysUntil, $dueDate]
                        );
                    } catch (\Throwable $e) {
                        $inserted = 0;
                    }
                    if ($inserted > 0) {
                        $subject = __('Preventive Maintenance Scheduled: :item', ['item' => $title]);
                        $body = __('":item" at :property is scheduled :when (service date: :date).', [
                            'item' => $title,
                            'property' => $propertyName,
                            'when' => $whenText,
                            'date' => $dueDate,
                        ]);
                        $sent = Mailer::sendTemplate(
                            $email,
                            $subject,
                            __('Hello :name,', ['name' => (string)$recipient['name']]),
                            $body,
                            site_url() . '/preventive-maintenance/' . $pmId,
                            __('View Preventive Maintenance')
                        );
                        if (!$sent) {
                            try {
                                Database::execute(
                                    "DELETE FROM preventive_maintenance_notification_log
                                     WHERE pm_item_id = ? AND user_id = ? AND channel = 'email' AND reminder_offset_days = ? AND due_date = ?",
                                    [$pmId, $uid, $daysUntil, $dueDate]
                                );
                            } catch (\Throwable $e) {
                                // Keep dedupe row if cleanup fails; better to risk skip than duplicate.
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Preventive maintenance reminder check failed: ' . $e->getMessage());
        }
    }

    public static function runAutoUpdates(bool $force = false): void
    {
        try {
            if (is_home_assistant_addon()) {
                return;
            }

            \App\Controllers\UpdateController::finalizeActiveUpdateIfComplete();

            $enabledRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_enabled'");
            // Default off unless explicitly enabled/saved (setup writes explicit defaults for new installs).
            $autoUpdateEnabled = is_array($enabledRow) && array_key_exists('value', $enabledRow)
                ? ((string)$enabledRow['value'] === '1')
                : false;
            if (!$autoUpdateEnabled) {
                return;
            }

            if (\App\Controllers\UpdateController::isUpdateRunning()) {
                return;
            }

            if (!$force && !self::claimHourlyJob('last_auto_update_check', 900)) {
                return;
            }

            $freqRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_frequency'");
            $frequency = (string)($freqRow['value'] ?? 'weekly');
            if (!in_array($frequency, ['immediately', 'weekly', 'biweekly', 'monthly'], true)) {
                $frequency = 'weekly';
            }

            $dayRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_day'");
            $day = strtolower((string)($dayRow['value'] ?? 'sunday'));
            $allowedDays = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
            if (!in_array($day, $allowedDays, true)) {
                $day = 'sunday';
            }

            $tzName = 'UTC';
            try {
                $tzRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'timezone'");
                $tzCandidate = (string)($tzRow['value'] ?? '');
                if ($tzCandidate !== '' && in_array($tzCandidate, \DateTimeZone::listIdentifiers(), true)) {
                    $tzName = $tzCandidate;
                }
            } catch (\Throwable $e) {
                $tzName = 'UTC';
            }
            $tz = new \DateTimeZone($tzName);
            $now = new \DateTimeImmutable('now', $tz);

            $lastRunRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_last_scheduled_at'");
            $lastRunAt = (string)($lastRunRow['value'] ?? '');
            $lastRunTs = $lastRunAt !== '' ? strtotime($lastRunAt . ' UTC') : false;

            $due = false;
            if ($frequency === 'immediately') {
                $due = true;
            } else {
                $today = strtolower($now->format('l'));
                $sameLocalDay = false;
                if ($lastRunTs !== false) {
                    $lastRunLocal = (new \DateTimeImmutable('@' . $lastRunTs))->setTimezone($tz)->format('Y-m-d');
                    $sameLocalDay = $lastRunLocal === $now->format('Y-m-d');
                }
                if ($today === $day && !$sameLocalDay) {
                    if ($frequency === 'weekly') {
                        $due = true;
                    } elseif ($frequency === 'biweekly') {
                        $due = $lastRunTs === false || ($now->getTimestamp() - $lastRunTs) >= (14 * 86400);
                    } elseif ($frequency === 'monthly') {
                        $due = $lastRunTs === false || ($now->getTimestamp() - $lastRunTs) >= (28 * 86400);
                    }
                }
            }

            if (!$due) {
                return;
            }

            // Check for updates (persists result). Uses existing channel-aware logic.
            $checker = new \App\Controllers\UpdateController();
            $result = $checker->refresh();
            if (!empty($result['error'])) {
                \App\Controllers\UpdateController::recordAutoUpdateAttempt('Check failed: ' . (string)$result['error']);
                return;
            }

            $available = !empty($result['update_available']);
            if (!$available) {
                Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('auto_update_last_scheduled_at', ?) ON DUPLICATE KEY UPDATE `value` = ?", [gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
                \App\Controllers\UpdateController::recordAutoUpdateAttempt('No update available');
                return;
            }

            $started = \App\Controllers\UpdateController::startBackgroundUpdate('auto');
            if (!empty($started['error'])) {
                \App\Controllers\UpdateController::recordAutoUpdateAttempt('Start failed: ' . (string)$started['error']);
                return;
            }

            Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('auto_update_last_scheduled_at', ?) ON DUPLICATE KEY UPDATE `value` = ?", [gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
            \App\Controllers\UpdateController::recordAutoUpdateAttempt('Update started (id ' . (string)($started['update_id'] ?? '') . ')');
        } catch (\Throwable $e) {
            Logger::error('Automatic update check failed: ' . $e->getMessage());
            try {
                \App\Controllers\UpdateController::recordAutoUpdateAttempt('Error: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }
    }

    public static function runRetention(bool $force = false): void
    {
        if (!$force && !self::claimHourlyJob('last_retention_check')) {
            return;
        }

        // Activity logs: archive only (never delete, never wipe columns).
        try {
            $days = self::retentionDays('activity_log_retention_days', 365);
            if ($days > 0) {
                Database::execute(
                    "UPDATE activity_logs
                     SET archived_at = COALESCE(archived_at, NOW())
                     WHERE archived_at IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)"
                );
            }
        } catch (\Throwable $e) {
            Logger::error('Activity log retention archive failed: ' . $e->getMessage());
        }

        // Guest chats: automatic archive only. retention_archived_at prevents
        // re-archiving chats that were manually restored.
        try {
            $days = self::retentionDays('guest_chat_retention_days', 365);
            if ($days > 0) {
                Database::execute(
                    "UPDATE guest_chats
                     SET archived_at = NOW(), retention_archived_at = NOW(), updated_at = NOW()
                     WHERE archived_at IS NULL
                       AND retention_archived_at IS NULL
                       AND last_activity < DATE_SUB(NOW(), INTERVAL {$days} DAY)"
                );
            }
        } catch (\Throwable $e) {
            Logger::error('Guest chat retention archive failed: ' . $e->getMessage());
        }

        // Tickets: archive only, and only after they have been closed for the configured duration.
        try {
            $days = self::retentionDays('ticket_retention_days', 30);
            if ($days > 0) {
                Database::execute(
                    "UPDATE tickets
                     SET archived_at = COALESCE(archived_at, NOW()), updated_at = NOW()
                     WHERE archived_at IS NULL
                       AND status = 'closed'
                       AND closed_at IS NOT NULL
                       AND closed_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)"
                );
            }
        } catch (\Throwable $e) {
            Logger::error('Ticket retention archive failed: ' . $e->getMessage());
        }

        // Notifications: automatic retention may delete (only automatic exception).
        try {
            $readDays = self::NOTIFICATION_READ_DAYS;
            $anyDays = self::NOTIFICATION_ANY_DAYS;
            Database::execute(
                "DELETE FROM notifications
                 WHERE (read_at IS NOT NULL AND read_at < DATE_SUB(NOW(), INTERVAL {$readDays} DAY))
                    OR created_at < DATE_SUB(NOW(), INTERVAL {$anyDays} DAY)"
            );
        } catch (\Throwable $e) {
            Logger::error('Notification retention cleanup failed: ' . $e->getMessage());
        }
    }

    private static function retentionDays(string $key, int $default): int
    {
        $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$key]);
        $raw = $row['value'] ?? null;
        if ($raw === null || $raw === '') {
            return $default;
        }
        $days = (int)$raw;
        if ($days < 0) {
            return $default;
        }
        return $days;
    }

    /**
     * Claim an hourly job slot atomically. Returns true only for the runner
     * that advanced the timestamp.
     */
    private static function claimHourlyJob(string $settingKey, int $seconds = 3600): bool
    {
        $now = date('Y-m-d H:i:s');
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = IF(TIMESTAMPDIFF(SECOND, `value`, ?) > ? OR `value` = '' OR `value` IS NULL, ?, `value`)",
            [$settingKey, $now, $now, $seconds, $now]
        );
        $current = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$settingKey]);
        return ($current['value'] ?? '') === $now;
    }
}
