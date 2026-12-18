<?php

// Safe defaults until the configured log level is loaded below.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/functions.php';

// Global error/exception handlers honour the configured level.
set_exception_handler(function (\Throwable $e) {
    \App\Core\Logger::error('FATAL: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    http_response_code(500);
    if (file_exists(__DIR__ . '/Views/errors/500.php')) {
        require __DIR__ . '/Views/errors/500.php';
    } else {
        echo 'An unexpected error occurred.';
    }
    exit;
});
set_error_handler(function ($severity, $message, $file, $line) {
    // error_reporting() reflects both the configured level and @ suppression.
    if ((error_reporting() & $severity) === 0) {
        return true;
    }
    \App\Core\Logger::log(
        \App\Core\Logger::levelForPhpSeverity($severity),
        "PHP Error [{$severity}]: {$message} in {$file}:{$line}"
    );
    return true; // Handled here so PHP does not log the same error twice.
});

loadEnvFile(__DIR__ . '/../.env');

// Apply Settings -> Logging before handling any requests.
\App\Core\Logger::apply();

// HA ingress support: prepend ingress path to all absolute URLs in output
$ingressPath = ingress_prefix();
if ($ingressPath !== '') {
    ob_start(function ($buffer) use ($ingressPath) {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                $contentType = trim(substr($header, strlen('Content-Type:')));
                if ($contentType !== '' && stripos($contentType, 'text/html') === false) {
                    return $buffer;
                }
                break;
            }
        }
        // href/action/src/srcset
        $buffer = preg_replace(
            '/((?:href|action|src|srcset)\s*=\s*["\'])\/(?![\/\s])/i',
            '$1' . $ingressPath . '/',
            $buffer
        );
        // CSS url(/...) and JS fetch("/...")
        $buffer = preg_replace(
            '/(url\(\s*["\']?)\/(?![\/\s])/i',
            '$1' . $ingressPath . '/',
            $buffer
        );
        return $buffer;
    });
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

// Per-request nonce for inline scripts/styles; views read it via csp_nonce().
$GLOBALS['turtle_csp_nonce'] = base64_encode(random_bytes(16));

// Security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
// All assets are self-hosted; inline scripts/styles carry a per-request nonce.
// Alpine's standard build still needs 'unsafe-eval' for x-for/x-bind expressions.
$nonce = "'nonce-" . $GLOBALS['turtle_csp_nonce'] . "'";
header("Content-Security-Policy: default-src 'self'; script-src 'self' {$nonce} 'unsafe-eval'; style-src 'self' {$nonce}; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self';");

// Session idle timeout (1 hour)
$sessionTimeout = 3600;
if (isset($_SESSION['_last_activity']) && (time() - $_SESSION['_last_activity']) > $sessionTimeout) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['_last_activity'] = time();

// Redirect root
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($requestUri === '/' || $requestUri === '/index.php') {
    if (\App\Core\Auth::instance()->check()) {
        redirect('/home');
    } else {
        // Anonymous visitors land on the public property listings; staff and
        // tenants still go straight to their dashboard above.
        redirect('/listings');
    }
}

// Keep the current user marked as online for the messenger overlay.
// XHR polling must not refresh presence — only page loads and the explicit
// activity heartbeat do, so "online" expires after a period of inactivity.
$isXhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
$presenceAuth = \App\Core\Auth::instance();
$presenceUserId = $presenceAuth->isImpersonating() ? $presenceAuth->impersonatorId() : $presenceAuth->id();
if ($presenceAuth->check() && !$isXhr && $presenceUserId !== null) {
    try {
        // While viewing as somebody else, keep the real admin's presence fresh.
        // Never mark the viewed account online for the admin's activity.
        \App\Core\Database::execute(
            "INSERT INTO user_presence (user_id, last_seen) VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE last_seen = NOW()",
            [$presenceUserId]
        );
    } catch (\Throwable $e) {
        // Presence table may not exist until migrations run.
    }
}

// Set timezone from settings (cached 5 min)
try {
    $tzVal = getCachedSetting('timezone', 300);
    if ($tzVal) {
        date_default_timezone_set($tzVal);
    }
} catch (\Throwable $e) {
}

// Process scheduled move-outs (limit: once per hour) — atomic via conditional update to prevent double-processing
try {
    $lastCheck = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_moveout_check'");
    $lastTs = $lastCheck['value'] ?? '';
    $now = date('Y-m-d H:i:s');
    if (!$lastTs || (strtotime($now) - strtotime($lastTs)) > 3600) {
        // Atomic claim: only one concurrent request succeeds in updating the timestamp
        $claimed = \App\Core\Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('last_moveout_check', ?) ON DUPLICATE KEY UPDATE `value` = IF(TIMESTAMPDIFF(SECOND, `value`, ?) > 3600 OR `value` = '', ?, `value`)",
            [$now, $now, $now]
        );
        // Re-check if we actually claimed the slot (rowCount >0 and value now equals $now)
        $current = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_moveout_check'");
        if (($current['value'] ?? '') !== $now) {
            // Another request already claimed this window — skip processing
        } else {
            // Self-heal tenancy links: an archived tenant account must never
            // keep a property marked as occupied. This catches rows archived
            // through older code paths or manual edits where moved_out_at was
            // left NULL.
            try {
                \App\Core\Database::execute(
                    "UPDATE property_tenant pt
                     JOIN users u ON u.id = pt.tenant_id
                     SET pt.moved_out_at = NOW(), pt.updated_at = NOW()
                     WHERE u.archived_at IS NOT NULL AND pt.moved_out_at IS NULL"
                );
            } catch (\Throwable $e) {
                \App\Core\Logger::error('Tenancy link reconciliation failed: ' . $e->getMessage());
            }

            $expired = \App\Core\Database::fetchAll(
                "SELECT pt.*, u.role, u.secondary_roles FROM property_tenant pt
                 JOIN users u ON u.id = pt.tenant_id
                 WHERE pt.move_out_date IS NOT NULL 
                 AND pt.move_out_date <= CURDATE() 
                 AND pt.moved_out_at IS NULL"
            );
            foreach ($expired as $pt) {
                $batch = bin2hex(random_bytes(16));
                $keepAccountActive = !is_tenant_only_user([
                    'role' => (string)($pt['role'] ?? 'tenant'),
                    'secondary_roles' => $pt['secondary_roles'] ?? '',
                ]);
                \App\Core\Database::execute(
                    "UPDATE property_tenant SET moved_out_at = NOW(), archived_batch = ?, updated_at = NOW() WHERE id = ? AND moved_out_at IS NULL",
                    [$batch, $pt['id']]
                );
                if (!$keepAccountActive) {
                    \App\Core\Database::execute(
                        "UPDATE users SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL",
                        [$pt['tenant_id']]
                    );
                }
                \App\Core\Database::execute(
                    "UPDATE leases SET archived_at = NOW(), archived_batch = ? WHERE tenant_id = ? AND archived_at IS NULL",
                    [$batch, $pt['tenant_id']]
                );
                \App\Core\Database::execute(
                    "UPDATE payments SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND property_tenant_id = ? AND archived_at IS NULL",
                    [$batch, $pt['property_id'], $pt['id']]
                );
                // If main tenant, cascade to secondary tenants
                if (!empty($pt['is_main_tenant'])) {
                    $secondaries = \App\Core\Database::fetchAll(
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
                        \App\Core\Database::execute("UPDATE property_tenant SET moved_out_at = NOW(), archived_batch = ?, updated_at = NOW() WHERE id = ? AND moved_out_at IS NULL", [$batch, $s['id']]);
                        if (!$keepSecondaryActive) {
                            \App\Core\Database::execute("UPDATE users SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL", [$s['tenant_id']]);
                        }
                        \App\Core\Database::execute("UPDATE leases SET archived_at = NOW(), archived_batch = ? WHERE tenant_id = ? AND archived_at IS NULL", [$batch, $s['tenant_id']]);
                        \App\Core\Database::execute("UPDATE payments SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND property_tenant_id = ? AND archived_at IS NULL", [$batch, $pt['property_id'], $s['id']]);
                    }
                }
            }

            // Activity-log retention. These rows can contain names, email
            // addresses and IP addresses, so the admin-configurable window is
            // enforced here on the same hourly schedule.
            try {
                $retentionRow = \App\Core\Database::fetch(
                    "SELECT `value` FROM settings WHERE `key` = 'activity_log_retention_days'"
                );
                $retentionDays = (int)($retentionRow['value'] ?? 365);
                if ($retentionDays > 0) {
                    \App\Core\Database::execute(
                        "DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL {$retentionDays} DAY)"
                    );
                }
            } catch (\Throwable $e) {
                \App\Core\Logger::error('Activity log retention cleanup failed: ' . $e->getMessage());
            }
        }
    }
} catch (\Throwable $e) {
    \App\Core\Logger::error('Scheduled move-out check failed: ' . $e->getMessage());
}

// Preventive maintenance reminders (14/7/0 days before next scheduled service, once per hour)
try {
    $lastPmCheck = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_pm_reminder_check'");
    $lastPmTs = $lastPmCheck['value'] ?? '';
    $pmNow = date('Y-m-d H:i:s');
    $skipPmThrottle = getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1';
    if ($skipPmThrottle || !$lastPmTs || (strtotime($pmNow) - strtotime($lastPmTs)) > 3600) {
        if ($skipPmThrottle) {
            \App\Core\Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('last_pm_reminder_check', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$pmNow, $pmNow]
            );
            $currentPm = ['value' => $pmNow];
        } else {
            \App\Core\Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('last_pm_reminder_check', ?) ON DUPLICATE KEY UPDATE `value` = IF(TIMESTAMPDIFF(SECOND, `value`, ?) > 3600 OR `value` = '', ?, `value`)",
                [$pmNow, $pmNow, $pmNow]
            );
            $currentPm = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_pm_reminder_check'");
        }
        if (($currentPm['value'] ?? '') === $pmNow) {
            $today = new \DateTime('today');
            $items = \App\Core\Database::fetchAll(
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
                        $inserted = \App\Core\Database::execute(
                            "INSERT IGNORE INTO preventive_maintenance_notification_log
                                (pm_item_id, user_id, channel, reminder_offset_days, due_date, sent_at)
                             VALUES (?, ?, 'inapp', ?, ?, NOW())",
                            [$pmId, $uid, $daysUntil, $dueDate]
                        );
                    } catch (\Throwable $e) {
                        $inserted = 0;
                    }
                    if ($inserted > 0) {
                        notifyInApp($uid, $event, $dataText, $event, $recipient['qualifying_role']);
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
                        $inserted = \App\Core\Database::execute(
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
                        \App\Core\Mailer::sendTemplate(
                            $email,
                            $subject,
                            __('Hello :name,', ['name' => (string)$recipient['name']]),
                            $body,
                            site_url() . '/preventive-maintenance/' . $pmId,
                            __('View Preventive Maintenance')
                        );
                    }
                }
            }
        }
    }
} catch (\Throwable $e) {
    \App\Core\Logger::error('Preventive maintenance reminder check failed: ' . $e->getMessage());
}

// Boot check: redirect to setup if no admin or landlord user exists
$needsSetup = !setup_is_complete();
if (
    $needsSetup
    && !str_starts_with($requestUri, '/setup')
    && $requestUri !== '/oauth/google/callback'
) {
    redirect('/setup');
}

// Accounts created with a temporary password must rotate it before using the
// app. The login redirect alone is not enough: users can navigate directly to
// any other route and keep using the temporary credentials indefinitely.
$forceChangePath = $requestUri;
$prefix = ingress_prefix();
if ($prefix !== '' && str_starts_with($forceChangePath, $prefix)) {
    $forceChangePath = substr($forceChangePath, strlen($prefix)) ?: '/';
}
$forceChangePath = rtrim($forceChangePath, '/') ?: '/';
if (
    \App\Core\Auth::instance()->check()
    && !\App\Core\Auth::instance()->isImpersonating()
    && \App\Core\Auth::instance()->mustChangePassword()
    && !in_array($forceChangePath, ['/password/change', '/logout'], true)
) {
    redirect('/password/change');
}

// Anonymous usage telemetry (opt-out, default ON): at most 1 ping/day to
// PostHog Cloud capture API (public write-only key). Fail-silent, short
// timeout — never breaks requests.
// Skipped during setup wizard (no install_id yet) and for guest/public routes
// is fine to run — payload contains no PII or business data.
if (!$needsSetup) {
    try {
        \App\Core\Telemetry::maybeSend();
    } catch (\Throwable $e) {
        \App\Core\Logger::error('Telemetry hook failed: ' . $e->getMessage());
    }
}

$router = new \App\Core\Router();

// Setup (no middleware — boot check handles redirects)
$router->get('/setup', 'SetupController@create');
$router->post('/setup', 'SetupController@store');
$router->post('/setup/restore', 'SetupController@restore');

// Auth routes
$router->get('/login', 'AuthController@login', ['guest']);
$router->post('/login', 'AuthController@loginPost', ['guest']);
$router->post('/logout', 'AuthController@logout', ['auth']);
$router->get('/onboarding', 'AuthController@onboarding', ['guest']);
$router->post('/onboarding', 'AuthController@onboardingPost', ['guest']);
$router->get('/forgot-password', 'AuthController@forgotPassword', ['guest']);
$router->post('/forgot-password', 'AuthController@forgotPasswordPost', ['guest']);
$router->get('/reset-password/{token}', 'AuthController@resetPassword', ['guest']);
$router->post('/reset-password', 'AuthController@resetPasswordPost', ['guest']);
$router->get('/password/change', 'AuthController@changePassword', ['auth']);
$router->post('/password/change', 'AuthController@changePasswordPost', ['auth']);

// Admin-only "View As" (impersonation)
$router->get('/view-as', 'ImpersonationController@index', ['auth', 'role:admin']);
$router->post('/view-as/start/{id}', 'ImpersonationController@start', ['auth', 'role:admin']);
$router->post('/view-as/stop', 'ImpersonationController@stop', ['auth']);

// Home
$router->get('/home', 'HomeController@index', ['auth', 'perm:home.access']);

// Public property listings and visitor chats (no authentication required)
$router->get('/listings', 'ListingsController@index');
$router->get('/privacy-policy', 'SitePolicyController@privacy');
$router->post('/listings/{id}/chat', 'ListingsController@startChat');
$router->get('/listings/chat/{token}', 'ListingsController@chat');
$router->get('/listings/chat/{token}/messages', 'ListingsController@chatMessages');
$router->post('/listings/chat/{token}/send', 'ListingsController@chatSend');
$router->post('/listings/conversation/email-link', 'ListingsController@emailConversationLink');
$router->get('/listings/conversations/{hubToken}/chat/{chatId}', 'ListingsController@openChatFromHub');
$router->get('/listings/conversations/{hubToken}', 'ListingsController@guestHub');
$router->get('/listings/{id}/photos/{photoId}', 'ListingsController@servePhoto');

// Staff inbox for visitor chats
$router->get('/guest-chats', 'GuestChatController@index', ['auth', 'perm:guest_chats.access']);
$router->get('/guest-chats/{id}', 'GuestChatController@show', ['auth', 'perm:guest_chats.access']);
$router->get('/guest-chats/{id}/messages', 'GuestChatController@messages', ['auth', 'perm:guest_chats.access']);
$router->post('/guest-chats/{id}/reply', 'GuestChatController@reply', ['auth', 'perm:guest_chats.access']);
$router->post('/guest-chats/{id}/archive', 'GuestChatController@archive', ['auth', 'perm:guest_chats.archive']);
$router->post('/guest-chats/{id}/restore', 'GuestChatController@restore', ['auth', 'perm:guest_chats.restore']);
$router->post('/guest-chats/{id}/delete', 'GuestChatController@delete', ['auth', 'perm:guest_chats.delete']);
$router->post('/guest-chats/{chatId}/messages/{messageId}/delete', 'GuestChatController@deleteMessage', ['auth', 'perm:guest_chats.delete']);

// Resources
$router->get('/resources', 'ResourceController@index', ['auth', 'perm:resources.access']);
$router->get('/resources/create', 'ResourceController@create', ['auth', 'perm:resources.create']);
$router->post('/resources', 'ResourceController@store', ['auth', 'perm:resources.create']);
$router->get('/resources/{id}/download', 'ResourceController@download', ['auth', 'perm:resources.access']);
$router->get('/resources/{id}/raw', 'ResourceController@raw', ['auth', 'perm:resources.access']);
$router->get('/resources/{id}/view', 'ResourceController@view', ['auth', 'perm:resources.access']);
$router->get('/resources/{id}/edit', 'ResourceController@edit', ['auth', 'perm:resources.edit']);
$router->post('/resources/{id}/update', 'ResourceController@update', ['auth', 'perm:resources.edit']);
$router->post('/resources/{id}/delete', 'ResourceController@destroy', ['auth', 'perm:resources.delete']);

// Do Not Rent List (staff-only)
$router->get('/do-not-rent', 'DoNotRentController@index', ['auth', 'perm:dnr.access']);
$router->get('/do-not-rent/create', 'DoNotRentController@create', ['auth', 'perm:dnr.create']);
$router->post('/do-not-rent', 'DoNotRentController@store', ['auth', 'perm:dnr.create']);
$router->get('/do-not-rent/{id}/edit', 'DoNotRentController@edit', ['auth', 'perm:dnr.edit']);
$router->post('/do-not-rent/{id}/update', 'DoNotRentController@update', ['auth', 'perm:dnr.edit']);
$router->post('/do-not-rent/{id}/delete', 'DoNotRentController@destroy', ['auth', 'perm:dnr.delete']);
$router->get('/do-not-rent/{id}/view', 'DoNotRentController@view', ['auth', 'perm:dnr.view_id']);
$router->get('/do-not-rent/{id}/download', 'DoNotRentController@download', ['auth', 'perm:dnr.view_id']);
$router->get('/do-not-rent/{id}/comment', 'DoNotRentController@comment', ['auth', 'perm:dnr.view_comments']);

// Calendar
$router->get('/calendar', 'CalendarController@index', ['auth', 'perm:calendar.access']);
$router->get('/calendar/events', 'CalendarController@events', ['auth', 'perm:calendar.access']);

// Preventive Maintenance
$router->get('/preventive-maintenance', 'PreventiveMaintenanceController@index', ['auth', 'perm:preventive_maintenance.access']);
$router->get('/preventive-maintenance/create', 'PreventiveMaintenanceController@create', ['auth', 'perm:preventive_maintenance.create']);
$router->post('/preventive-maintenance', 'PreventiveMaintenanceController@store', ['auth', 'perm:preventive_maintenance.create']);
$router->get('/preventive-maintenance/{id}', 'PreventiveMaintenanceController@show', ['auth', 'perm:preventive_maintenance.access']);
$router->get('/preventive-maintenance/{id}/edit', 'PreventiveMaintenanceController@edit', ['auth', 'perm:preventive_maintenance.edit']);
$router->post('/preventive-maintenance/{id}/update', 'PreventiveMaintenanceController@update', ['auth', 'perm:preventive_maintenance.edit']);
$router->post('/preventive-maintenance/{id}/log-service', 'PreventiveMaintenanceController@logService', ['auth', 'perm:preventive_maintenance.service_update']);
$router->post('/preventive-maintenance/{id}/delete', 'PreventiveMaintenanceController@archive', ['auth', 'perm:preventive_maintenance.archive']);
$router->post('/preventive-maintenance/{id}/restore', 'PreventiveMaintenanceController@restore', ['auth', 'perm:preventive_maintenance.restore']);
$router->post('/preventive-maintenance/{id}/hard-delete', 'PreventiveMaintenanceController@destroy', ['auth', 'perm:preventive_maintenance.delete']);

// Staff
$router->get('/staff', 'StaffController@index', ['auth', 'perm:staff.access']);
$router->get('/staff/create', 'StaffController@create', ['auth', 'perm:staff.create']);
$router->post('/staff', 'StaffController@store', ['auth', 'perm:staff.create']);
$router->get('/staff/{id}', 'StaffController@show', ['auth', 'perm:staff.access']);
$router->get('/staff/{id}/edit', 'StaffController@edit', ['auth', 'perm:staff.edit']);
$router->post('/staff/{id}/update', 'StaffController@update', ['auth', 'perm:staff.edit']);
$router->post('/staff/{id}/delete', 'StaffController@destroy', ['auth', 'perm:staff.archive']);
$router->post('/staff/{id}/archive-resolve', 'StaffController@archiveWithResolution', ['auth', 'perm:staff.archive']);
$router->post('/staff/{id}/restore', 'StaffController@restore', ['auth', 'perm:staff.restore']);
$router->post('/staff/{id}/hard-delete', 'StaffController@hardDelete', ['auth', 'perm:staff.delete']);

// Rent
$router->get('/rent', 'RentController@index', ['auth', 'perm:rents.access']);
$router->get('/properties/{id}/rent', 'RentController@show', ['auth', 'perm:rents.access']);
$router->post('/properties/{id}/rent', 'RentController@store', ['auth', 'perm:rents.payments.create']);
$router->post('/payments/{id}/edit', 'RentController@update', ['auth', 'perm:rents.payments.edit']);
$router->post('/payments/{id}/archive', 'RentController@archive', ['auth', 'perm:rents.payments.archive']);
$router->post('/payments/{id}/restore', 'RentController@restore', ['auth', 'perm:rents.payments.restore']);
$router->post('/payments/{id}/delete', 'RentController@destroy', ['auth', 'role:admin']);
$router->post('/properties/{id}/rent/periods/exempt', 'RentController@exempt', ['auth', 'perm:rents.access']);
$router->post('/properties/{id}/rent/periods/unexempt', 'RentController@unexempt', ['auth', 'perm:rents.access']);

// Properties
$router->get('/properties', 'PropertyController@index', ['auth', 'perm:properties.access']);
$router->get('/properties/create', 'PropertyController@create', ['auth', 'perm:properties.create']);
$router->post('/properties', 'PropertyController@store', ['auth', 'perm:properties.create']);
$router->get('/properties/{id}', 'PropertyController@show', ['auth', 'perm:properties.access']);
$router->get('/properties/{id}/edit', 'PropertyController@edit', ['auth', 'perm:properties.edit']);
$router->post('/properties/{id}/update', 'PropertyController@update', ['auth', 'perm:properties.edit']);
$router->post('/properties/{id}/listed', 'PropertyController@toggleListed', ['auth', 'perm:properties.edit']);
$router->post('/properties/{id}/delete', 'PropertyController@destroy', ['auth', 'perm:properties.archive']);
$router->post('/properties/{id}/hard-delete', 'PropertyController@hardDelete', ['auth', 'perm:properties.delete']);
$router->post('/properties/{id}/restore', 'PropertyController@restore', ['auth', 'perm:properties.restore']);
$router->post('/properties/{id}/photos', 'PropertyController@uploadPhoto', ['auth', 'perm:photos.create']);
$router->post('/properties/{id}/photos/{photoId}/main', 'PropertyController@setMainPhoto', ['auth', 'perm:photos.edit']);
$router->post('/properties/{id}/photos/reorder', 'PropertyController@reorderPhotos', ['auth', 'perm:photos.edit']);
$router->post('/properties/{id}/photos/{photoId}/delete', 'PropertyController@deletePhoto', ['auth', 'perm:photos.delete']);
$router->get('/properties/{id}/photos/{photoId}', 'PropertyController@servePhoto', ['auth', 'perm:properties.access']);
$router->get('/properties/{id}/photos/{photoId}/download', 'PropertyController@downloadPhoto', ['auth', 'perm:photos.download']);

// Tenants
$router->get('/tenants', 'TenantController@index', ['auth', 'perm:tenants.access']);
$router->get('/tenants/create', 'TenantController@create', ['auth', 'perm:tenants.create']);
$router->post('/tenants', 'TenantController@store', ['auth', 'perm:tenants.create']);
$router->get('/tenants/{id}', 'TenantController@show', ['auth', 'perm:tenants.access']);
$router->get('/tenants/{id}/edit', 'TenantController@edit', ['auth', 'perm:tenants.edit']);
$router->post('/tenants/{id}/update', 'TenantController@update', ['auth', 'perm:tenants.edit']);
$router->post('/tenants/{id}/move-out', 'TenantController@moveOut', ['auth', 'perm:tenants.archive']);
$router->post('/tenants/{id}/restore', 'TenantController@restore', ['auth', 'perm:tenants.restore']);
$router->post('/tenants/{id}/delete', 'TenantController@destroy', ['auth', 'perm:tenants.delete']);

// Leases
$router->get('/leases', 'LeaseController@index', ['auth', 'perm:leases.access']);
$router->get('/leases/create', 'LeaseController@create', ['auth', 'perm:leases.create']);
$router->post('/leases', 'LeaseController@store', ['auth', 'perm:leases.create']);
$router->get('/leases/{id}', 'LeaseController@show', ['auth', 'perm:leases.access']);
$router->post('/leases/{id}/delete', 'LeaseController@destroy', ['auth', 'perm:leases.archive']);
$router->post('/leases/{id}/restore', 'LeaseController@restore', ['auth', 'perm:leases.restore']);
$router->post('/leases/{id}/hard-delete', 'LeaseController@hardDelete', ['auth', 'perm:leases.delete']);

// Tickets
$router->get('/tickets', 'TicketController@index', ['auth', 'perm:tickets.access']);
$router->get('/tickets/create', 'TicketController@create', ['auth', 'perm:tickets.create']);
$router->post('/tickets', 'TicketController@store', ['auth', 'perm:tickets.create']);
$router->get('/tickets/{id}', 'TicketController@show', ['auth', 'perm:tickets.access']);
$router->post('/tickets/{id}/assign', 'TicketController@assign', ['auth', 'perm:tickets.assign']);
$router->post('/tickets/{id}/status', 'TicketController@status', ['auth', 'perm:tickets.update_status']);
$router->post('/tickets/{id}/restore', 'TicketController@restore', ['auth', 'perm:tickets.restore']);
$router->get('/tickets/{id}/restore-conflict', 'TicketController@restoreConflict', ['auth', 'perm:tickets.restore']);
$router->post('/tickets/{id}/restore-resolve', 'TicketController@restoreResolve', ['auth', 'perm:tickets.restore']);
$router->post('/tickets/{id}/delete', 'TicketController@archive', ['auth', 'perm:tickets.archive']);
$router->post('/tickets/{id}/hard-delete', 'TicketController@delete', ['auth', 'perm:tickets.delete']);
$router->post('/tickets/{id}/comment', 'TicketController@comment', ['auth', 'perm:tickets.comment']);
$router->post('/tickets/{id}/photos', 'TicketController@uploadPhotos', ['auth', 'perm:tickets.upload_photos']);
$router->get('/tickets/{ticketId}/files/{fileId}/download', 'TicketController@downloadFile', ['auth', 'perm:tickets.download_photos']);

// Documents
$router->get('/documents/{id}', 'DocumentController@show', ['auth', 'perm:leases.access']);
$router->get('/documents/{id}/view', 'DocumentController@view', ['auth', 'perm:leases.access']);
$router->get('/documents/{id}/download', 'DocumentController@download', ['auth', 'perm:documents.download']);
$router->post('/documents/{id}/delete', 'DocumentController@destroy', ['auth', 'perm:leases.delete']);
$router->post('/documents/{id}/restore', 'DocumentController@restore', ['auth', 'perm:leases.restore']);
$router->post('/documents/{id}/hard-delete', 'DocumentController@hardDelete', ['auth', 'perm:leases.delete']);

// Messaging
$router->get('/messages/users', 'MessageController@users', ['auth']);
$router->get('/messages/thread', 'MessageController@thread', ['auth']);
$router->get('/messages/group-thread', 'MessageController@groupThread', ['auth']);
$router->get('/messages/unread', 'MessageController@unread', ['auth']);
$router->post('/messages/send', 'MessageController@send', ['auth']);
$router->post('/messages/group-send', 'MessageController@groupSend', ['auth']);
$router->post('/messages/heartbeat', 'MessageController@heartbeat', ['auth']);

// Notifications
$router->get('/notifications/unread', 'NotificationController@unread', ['auth']);
$router->get('/notifications/list', 'NotificationController@list', ['auth']);
$router->get('/notifications', 'NotificationController@index', ['auth']);
$router->post('/notifications/read-all', 'NotificationController@readAll', ['auth']);
$router->post('/notifications/{id}/read', 'NotificationController@read', ['auth']);

// AI Assistant
$router->get('/ai-assistant', 'AiAssistantController@index', ['auth', 'perm:ai_assistant.access']);
$router->post('/ai-assistant/chat', 'AiAssistantController@chat', ['auth', 'perm:ai_assistant.access']);
$router->get('/ai-assistant/conversations/{id}', 'AiAssistantController@getConversation', ['auth', 'perm:ai_assistant.access']);
$router->post('/ai-assistant/conversations', 'AiAssistantController@createConversation', ['auth', 'perm:ai_assistant.access']);
$router->post('/ai-assistant/conversations/{id}/chat', 'AiAssistantController@conversationChat', ['auth', 'perm:ai_assistant.access']);
$router->post('/ai-assistant/conversations/{id}/rename', 'AiAssistantController@renameConversation', ['auth', 'perm:ai_assistant.access']);
$router->post('/ai-assistant/conversations/{id}/delete', 'AiAssistantController@deleteConversation', ['auth', 'perm:ai_assistant.access']);

// Tenancy Applications (public)
$router->get('/applications/create', 'ApplicationController@create', ['guest']);
$router->post('/applications', 'ApplicationController@store', ['guest']);
$router->get('/applications/thank-you', 'ApplicationController@thankYou', ['guest']);

// Tenancy Applications (auth)
$router->get('/applications', 'ApplicationController@index', ['auth', 'perm:applications.view']);
$router->get('/applications/{id}', 'ApplicationController@show', ['auth', 'perm:applications.view']);
$router->post('/applications/{id}/notes', 'ApplicationController@updateNotes', ['auth', 'perm:applications.edit']);
$router->post('/applications/{id}/status', 'ApplicationController@updateStatus', ['auth', 'perm:applications.edit']);
$router->get('/applications/{id}/convert', 'ApplicationController@convert', ['auth', 'perm:applications.edit']);
$router->post('/applications/{id}/convert', 'ApplicationController@processConvert', ['auth', 'perm:applications.edit']);
$router->post('/applications/{id}/archive', 'ApplicationController@archive', ['auth', 'perm:applications.archive']);
$router->post('/applications/{id}/restore', 'ApplicationController@restore', ['auth', 'perm:applications.restore']);
$router->post('/applications/{id}/delete', 'ApplicationController@delete', ['auth', 'perm:applications.delete']);
$router->get('/applications/{id}/photo/{key}', 'ApplicationController@servePhoto', ['auth', 'perm:applications.view']);

// Profile
$router->get('/profile', 'ProfileController@edit', ['auth']);
$router->get('/users/{id}/avatar', 'ProfileController@avatar', ['auth']);
$router->post('/profile', 'ProfileController@update', ['auth']);

// Settings (admin only)
$router->get('/settings', 'SettingsController@index', ['auth', 'role:admin']);
$router->post('/settings/reset', 'SettingsController@reset', ['auth', 'role:admin']);
$router->post('/settings/general', 'SettingsController@saveGeneral', ['auth', 'role:admin']);
$router->post('/settings/ai-assistant', 'SettingsController@saveAiAssistant', ['auth', 'role:admin']);
$router->post('/settings/ai-assistant/models', 'SettingsController@aiModels', ['auth', 'role:admin']);
$router->post('/settings/mail', 'SettingsController@saveMail', ['auth', 'role:admin']);
$router->post('/settings/test-mail', 'SettingsController@testMail', ['auth', 'role:admin']);

// Gmail OAuth2 (XOAUTH2) for SMTP
$router->get('/oauth/google/connect', 'OAuthController@googleConnect', ['auth', 'role:admin']);
$router->get('/oauth/google/callback', 'OAuthController@googleCallback');
$router->post('/oauth/google/disconnect', 'OAuthController@googleDisconnect', ['auth', 'role:admin']);
$router->post('/setup/google/connect', 'OAuthController@googleConnectFromSetup');
$router->post('/setup/google/disconnect', 'OAuthController@googleDisconnectFromSetup');
$router->post('/settings/update-channel', 'SettingsController@setUpdateChannel', ['auth', 'role:admin']);
$router->post('/settings/telemetry', 'SettingsController@saveTelemetry', ['auth', 'role:admin']);
$router->post('/settings/permissions', 'SettingsController@savePermissions', ['auth', 'role:admin']);
$router->post('/settings/notifications', 'SettingsController@saveNotifications', ['auth', 'role:admin']);
$router->post('/settings/inapp-notifications', 'SettingsController@saveInAppNotifications', ['auth', 'role:admin']);
$router->post('/settings/messenger', 'SettingsController@saveMessenger', ['auth', 'role:admin']);
$router->post('/settings/messenger/messages/{id}/delete', 'SettingsController@deleteMessengerMessage', ['auth', 'role:admin']);
$router->post('/settings/messenger/history/clear', 'SettingsController@clearMessengerHistory', ['auth', 'role:admin']);
$router->post('/settings/messenger/presence/reset', 'SettingsController@resetMessengerPresence', ['auth', 'role:admin']);
$router->get('/settings/messenger/thread', 'SettingsController@messengerThread', ['auth', 'role:admin']);
$router->get('/settings/messenger/conversations', 'SettingsController@messengerConversations', ['auth', 'role:admin']);
$router->get('/settings/guest-chats/thread', 'SettingsController@guestChatThread', ['auth', 'role:admin']);
$router->get('/settings/guest-chats/conversations', 'SettingsController@guestChatConversations', ['auth', 'role:admin']);
$router->post('/settings/logging', 'SettingsController@saveLogging', ['auth', 'role:admin']);
$router->post('/settings/site-policies', 'SettingsController@saveSitePolicies', ['auth', 'role:admin']);
$router->post('/settings/applications', 'ApplicationController@saveSettings', ['auth', 'role:admin']);
$router->post('/settings/logs/download/{type}', 'SettingsController@downloadLogs', ['auth', 'role:admin']);
$router->post('/settings/backup', 'SettingsController@exportBackup', ['auth', 'role:admin']);
$router->post('/settings/restore', 'SettingsController@importRestore', ['auth', 'role:admin']);

// Updates API (admin only)
$router->post('/updates/check', 'UpdateController@check', ['auth', 'role:admin']);
$router->post('/updates/apply', 'UpdateController@apply', ['auth', 'role:admin']);
$router->get('/updates/progress', 'UpdateController@progress', ['auth', 'role:admin']);

try {
    $override = $_POST['_method'] ?? '';
    $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    if ($override !== '' && in_array(strtoupper($override), $allowedMethods, true)) {
        $method = strtoupper($override);
    } else {
        $method = $_SERVER['REQUEST_METHOD'];
    }
    $uri = $_SERVER['REQUEST_URI'];
    $router->dispatch($method, $uri);
} catch (\Throwable $e) {
    \App\Core\Logger::error('Route dispatch failed: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    http_response_code(500);
    require base_path('www/Views/errors/500.php');
}
