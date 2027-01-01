<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Tenancy;
use App\Core\RentLedger;

class HomeController
{
    public function index(): void
    {
        $auth = Auth::instance();
        $user = $auth->user();
        $role = highest_role($user) ?? $user['role'];
        $isAdmin = is_admin_user($user);
        $isTenantOnly = is_tenant_only_user($user);
        $rebuildRequired = false;
        $rebuildRequested = false;
        $autoUpdatesDisabled = false;
        if ($isAdmin && !is_home_assistant_addon()) {
            try {
                $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_requires_rebuild'");
                $rebuildRequired = ($row['value'] ?? '0') === '1';
            } catch (\Throwable $e) {
                $rebuildRequired = false;
            }
            $rebuildRequested = is_file(base_path('storage/rebuild.request')) || is_file(base_path('storage/rebuild.request.running'));
            try {
                $autoRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_enabled'");
                $autoUpdatesDisabled = (($autoRow['value'] ?? '0') !== '1');
            } catch (\Throwable $e) {
                $autoUpdatesDisabled = false;
            }
        }

        // Tenant widgets are populated for anyone with the tenant role. A
        // tenant who also has staff roles keeps both dashboards.
        $properties = [];
        $openTickets = [];
        $leases = [];
        $rentInfo = [];

        if (is_tenant_user($user)) {
            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN property_tenant pt ON pt.property_id = p.id 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$auth->id()]
            );

            $openTickets = Database::fetchAll(
                "SELECT t.*, p.name as property_name, u.name as tenant_name FROM tickets t 
                 JOIN properties p ON p.id = t.property_id 
                 JOIN users u ON u.id = t.tenant_id 
                 WHERE t.property_id IN (SELECT property_id FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL) 
                 AND t.archived_at IS NULL 
                 AND t.status IN ('open', 'in_progress', 'awaiting_parts', 'awaiting_contractor', 'awaiting_tenant')
                 ORDER BY t.created_at DESC LIMIT 10",
                [$auth->id()]
            );

            $allTickets = Database::fetch(
                "SELECT COUNT(*) as cnt FROM tickets 
                 WHERE property_id IN (SELECT property_id FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL) 
                 AND archived_at IS NULL AND status != 'closed'",
                [$auth->id()]
            );

            $leases = Database::fetchAll(
                "SELECT l.*, p.name as property_name FROM leases l 
                 JOIN property_tenant pt ON pt.property_id = l.property_id 
                 JOIN properties p ON p.id = l.property_id 
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND l.archived_at IS NULL 
                 ORDER BY l.created_at DESC LIMIT 5",
                [$auth->id()]
            );

            // Rent info for tenant home page
            $tenantProperties = Database::fetchAll(
                "SELECT p.id, p.name, p.rent_amount, p.rent_due_day, pt.id as property_tenant_id
                 FROM properties p
                 JOIN property_tenant pt ON pt.property_id = p.id
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$auth->id()]
            );
            $rentInfo = [];
            foreach ($tenantProperties as $tp) {
                $periodStatus = RentLedger::status((int) $tp['id'], $tp);
                $lastPayment = Database::fetch(
                    "SELECT payment_date, amount
                     FROM payments
                     WHERE property_tenant_id = ?
                       AND archived_at IS NULL
                       AND is_security_deposit = 0
                     ORDER BY payment_date DESC, id DESC
                     LIMIT 1",
                    [$tp['property_tenant_id']]
                );
                $tp['paid_amount'] = $periodStatus['paid_amount'];
                $tp['status'] = $periodStatus['status'];
                $tp['period_label'] = $periodStatus['label'];
                $tp['last_payment_date'] = $lastPayment['payment_date'] ?? null;
                $tp['last_payment_amount'] = $lastPayment['amount'] ?? null;
                $rentInfo[] = $tp;
            }

            if ($isTenantOnly) {
                $stats = [];
                $stats['properties'] = count($properties);
                $stats['tickets'] = $allTickets['cnt'] ?? 0;
                $stats['leases'] = count($leases);
                $stats['open_tickets'] = count($openTickets);

                $alerts = [];
                $recentTickets = [];

                $unpaidRentProperties = count(array_filter(
                    $rentInfo,
                    static fn(array $r): bool => in_array($r['status'] ?? null, ['unpaid', 'partial'], true)
                ));
                if ($unpaidRentProperties > 0) {
                    $key = $unpaidRentProperties > 1
                        ? '%d properties have unpaid rent.'
                        : '%d property has unpaid rent.';
                    $unpaidRentAlert = ['msg' => sprintf(__($key), $unpaidRentProperties)];
                    if (can('rents.access')) {
                        $unpaidRentAlert['link'] = '/rent';
                    }
                    $alerts['warning'][] = $unpaidRentAlert;
                }

                $view = new View();
                $view->layout('layouts/main', ['title' => 'Home']);
                $view->render('home/index', compact('alerts', 'stats', 'role', 'properties', 'openTickets', 'leases', 'recentTickets', 'rentInfo', 'rebuildRequired', 'rebuildRequested', 'autoUpdatesDisabled'));
                return;
            }
        }

        $alerts = [];
        $recentTickets = [];

        // Telemetry opt-in nudge: the tenant branch returns above, so every
        // role reaching here is staff. Link to Settings only for admins.
        if (!\App\Core\Telemetry::isEnabled()) {
            $alerts['critical'][] = [
                'msg' => $isAdmin
                    ? 'Sharing telemetry data is turned off. Turn it on to help with development.'
                    : 'Sharing telemetry data is turned off. Ask your admin to turn it on to help with development.',
            ] + ($isAdmin ? ['link' => '/settings?tab=updates'] : []);
        }

        if ($isAdmin) {
            $adminCount = Database::fetch("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin' AND archived_at IS NULL");
            if (!$adminCount || $adminCount['cnt'] === 0) {
                $alerts['critical'][] = ['msg' => 'No admin account exists. Create one to maintain system access.', 'link' => '/setup'];
            }

            $diskFree = @disk_free_space(base_path('storage'));
            $diskTotal = @disk_total_space(base_path('storage'));
            if (is_numeric($diskFree) && is_numeric($diskTotal) && (float) $diskTotal > 0) {
                $pctFree = ((float) $diskFree / (float) $diskTotal) * 100;
                if ($pctFree < 25) {
                    $msg = sprintf(
                        __('Disk space is low: %s free (%s of %s).'),
                        number_format($pctFree, 0) . '%',
                        self::formatBytes((float) $diskFree),
                        self::formatBytes((float) $diskTotal)
                    );
                    $alerts[$pctFree < 10 ? 'critical' : 'warning'][] = ['msg' => $msg];
                }
            }

            $channel = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
            $channel = $channel['value'] ?? 'stable';

            // Refresh at most every few hours when an admin views the
            // dashboard; ordinary page loads only read the stored result.
            if (\App\Controllers\UpdateController::claimUpdateCheck(time())) {
                try {
                    (new \App\Controllers\UpdateController())->refresh();
                } catch (\Throwable $e) {
                    \App\Core\Logger::warning('Automatic update check failed: ' . $e->getMessage());
                }
            }

            // Use the result of the last check (manual or periodic).
            $latestFromGit = trim((string)(Database::fetch("SELECT `value` FROM settings WHERE `key` = 'latest_version'")['value'] ?? ''));
            $current = current_app_version();
            if ($latestFromGit !== '') {
                if ($channel === 'development') {
                    // app_version is a tag while latest_version is a commit
                    // hash here, so compare the persisted check result instead.
                    $updateAvailable = trim((string)(Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_available'")['value'] ?? ''));
                    if (has_available_update(['update_available' => $updateAvailable])) {
                        $alerts['warning'][] = ['msg' => 'Development update (' . $latestFromGit . ') is available.', 'link' => '/settings?tab=updates'];
                    }
                } elseif (version_compare($latestFromGit, $current, '>')) {
                    $alerts['warning'][] = ['msg' => 'Update v' . $latestFromGit . ' is available.', 'link' => '/settings?tab=updates'];
                }
            }

            $landlordCount = Database::fetch("SELECT COUNT(*) as cnt FROM users WHERE role = 'landlord' AND archived_at IS NULL");
            if (!$landlordCount || $landlordCount['cnt'] === 0) {
                $alerts['critical'][] = ['msg' => 'No landlord account exists. Create one to manage properties.', 'link' => '/staff/create'];
            }

            $archivedProperties = Database::fetch("SELECT COUNT(*) as cnt FROM properties WHERE archived_at IS NOT NULL");
            if ($archivedProperties && $archivedProperties['cnt'] > 0) {
                $alerts['warning'][] = ['msg' => $archivedProperties['cnt'] . ' archived propert' . ($archivedProperties['cnt'] > 1 ? 'ies' : 'y') . ' exist. Consider permanent cleanup.', 'link' => '/properties'];
            }

            // Read the cached NTP result; the dashboard never performs the
            // network check itself (that happens from Settings -> General).
            $ntpStatus = trim((string)(Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_ntp_status'")['value'] ?? ''));
            $ntpCheck = trim((string)(Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_ntp_check'")['value'] ?? ''));
            if ($ntpStatus !== '' && $ntpStatus !== 'unreachable' && (int)$ntpStatus > 60) {
                $alerts['warning'][] = ['msg' => 'System time differs from NTP by ' . (int)$ntpStatus . ' seconds. Consider syncing your server clock.', 'link' => '/settings?tab=general'];
            } elseif ($ntpStatus === 'unreachable' && $ntpCheck !== '' && (time() - strtotime($ntpCheck)) < 86400) {
                $alerts['warning'][] = ['msg' => 'Cannot reach NTP server for time sync. Check your NTP server setting or network connectivity.', 'link' => '/settings?tab=general'];
            }
        }

        $accessiblePropertyIds = accessible_property_ids($user);
        $propertyIdList = implode(',', $accessiblePropertyIds) ?: '0';
        $accessiblePropertyCount = count($accessiblePropertyIds);

        if (($isAdmin || has_role($user, 'landlord')) && !has_role($user, 'property_manager')) {
            $staffScopeSql = '';
            $staffScopeParams = [];
            if (!$isAdmin) {
                $companyIds = user_company_ids((int)$user['id']);
                $scopeClauses = [];
                if ($companyIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
                    $scopeClauses[] = "EXISTS (SELECT 1 FROM company_user cu WHERE cu.user_id = users.id AND cu.company_id IN ({$placeholders}))";
                    $staffScopeParams = array_merge($staffScopeParams, $companyIds);
                }
                $scopeClauses[] = "EXISTS (SELECT 1 FROM properties p WHERE p.property_manager_id = users.id AND p.id IN ({$propertyIdList}) AND p.archived_at IS NULL)";
                $staffScopeSql = ' AND (' . implode(' OR ', $scopeClauses) . ')';
            }
            $propertyManagerCount = Database::fetch(
                "SELECT COUNT(*) as cnt FROM users
                 WHERE archived_at IS NULL
                   AND (role = 'property_manager'
                        OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles,''), ' ', ''))){$staffScopeSql}",
                $staffScopeParams
            );
            $hasPropertyManager = $propertyManagerCount && (int)$propertyManagerCount['cnt'] > 0;

            $show = !$hasPropertyManager;
            if ($show) {
                $severity = 'critical';
                if ($isAdmin) {
                    $severity = 'warning';
                    if (has_role($user, 'landlord')) {
                        $otherLandlords = Database::fetch(
                            "SELECT COUNT(*) as cnt FROM users WHERE role = 'landlord' AND archived_at IS NULL AND id != ?",
                            [(int)$user['id']]
                        );
                        if (!$otherLandlords || (int)$otherLandlords['cnt'] === 0) {
                            $severity = 'critical';
                        }
                    }
                }

                $noPropertyManagerAlert = ['msg' => 'No property managers exist. Invite property managers or assign yourself one as a secondary role.'];
                if (can('staff.create')) {
                    $noPropertyManagerAlert['links'] = [['label' => __('View Staff'), 'href' => '/staff']];
                }
                $alerts[$severity][] = $noPropertyManagerAlert;
            }
        }

        if ($accessiblePropertyCount === 0) {
            $isPmOrMaintenance = has_role($user, 'property_manager') || has_role($user, 'maintenance');
            $noPropertiesAlert = [
                'msg' => $isPmOrMaintenance
                    ? 'No properties exist. Ask the landlord to add properties.'
                    : 'No properties exist. Create one to get started.',
            ];
            if (!$isPmOrMaintenance && can('properties.create')) {
                $noPropertiesAlert['link'] = '/properties/create';
            }
            $alerts[$isAdmin ? 'warning' : 'critical'][] = $noPropertiesAlert;
        } else {
            $noTenantProps = Database::fetch(
                "SELECT COUNT(*) as cnt FROM properties p WHERE p.id IN ({$propertyIdList}) AND p.archived_at IS NULL AND NOT " . Tenancy::hasTenantSql('p')
            );
            if ($noTenantProps && $noTenantProps['cnt'] > 0) {
                $count = (int)$noTenantProps['cnt'];
                $key = $count > 1 ? '%d properties have no tenants.' : '%d property has no tenants.';
                $links = [];
                if (can('tenants.create')) {
                    $links[] = ['label' => __('Add Tenant'), 'href' => '/tenants/create'];
                }
                if (can('applications.view')) {
                    $links[] = ['label' => __('View Applications'), 'href' => '/applications'];
                }
                if (can('guest_chats.access')) {
                    $links[] = ['label' => __('View Guest Chats'), 'href' => '/guest-chats'];
                }
                $noTenantAlert = ['msg' => sprintf(__($key), $count)];
                if ($links !== []) {
                    $noTenantAlert['links'] = $links;
                }
                $alerts['warning'][] = $noTenantAlert;
            }
        }

        $isMaintenanceOnly = has_role($user, 'maintenance')
            && !is_admin_user($user)
            && !has_role($user, 'landlord')
            && !is_property_manager_user($user)
            && !is_tenant_user($user);

        $openTicketCount = Database::fetch(
            "SELECT COUNT(*) as cnt FROM tickets
             WHERE property_id IN ({$propertyIdList})
               AND status IN ('open','in_progress','awaiting_parts','awaiting_contractor','awaiting_tenant')
               AND archived_at IS NULL"
        );
        if ($openTicketCount && $openTicketCount['cnt'] > 5) {
            $openTicketsAlert = ['msg' => $openTicketCount['cnt'] . ' open tickets need attention.'];
            if (can('tickets.access')) {
                $openTicketsAlert['link'] = '/tickets';
            }
            $alerts['warning'][] = $openTicketsAlert;
        }
        if (!$isMaintenanceOnly) {
            $unpaidRentPropertyIds = [];

            if ($accessiblePropertyIds !== []) {
                $rentPropertyRows = Database::fetchAll(
                    "SELECT id, rent_amount, rent_due_day
                     FROM properties
                     WHERE id IN ({$propertyIdList}) AND archived_at IS NULL AND rent_amount > 0"
                );
                foreach ($rentPropertyRows as $rentProperty) {
                    $status = RentLedger::status((int)$rentProperty['id'], $rentProperty);
                    if (in_array($status['status'] ?? null, ['unpaid', 'partial'], true)) {
                        $unpaidRentPropertyIds[(int)$rentProperty['id']] = true;
                    }
                }
            }

            if (is_tenant_user($user)) {
                foreach ($rentInfo as $rentProperty) {
                    if (in_array($rentProperty['status'] ?? null, ['unpaid', 'partial'], true)) {
                        $unpaidRentPropertyIds[(int)$rentProperty['id']] = true;
                    }
                }
            }

            $unpaidRentProperties = count($unpaidRentPropertyIds);
            if ($unpaidRentProperties > 0) {
                $key = $unpaidRentProperties > 1
                    ? '%d properties have unpaid rent.'
                    : '%d property has unpaid rent.';
                $unpaidRentAlert = ['msg' => sprintf(__($key), $unpaidRentProperties)];
                if (can('rents.access')) {
                    $unpaidRentAlert['link'] = '/rent';
                }
                $alerts['warning'][] = $unpaidRentAlert;
            }
        }

        $recentTickets = [];
        $stats = [];

        $stats['properties'] = count($accessiblePropertyIds);
        $stats['tenants'] = Database::fetch(
            "SELECT COUNT(*) as count FROM property_tenant pt
             JOIN users u ON u.id = pt.tenant_id
             WHERE pt.property_id IN ({$propertyIdList})
               AND pt.moved_out_at IS NULL AND u.archived_at IS NULL"
        )['count'] ?? 0;
        if (!$isMaintenanceOnly) {
            $stats['leases'] = Database::fetch(
                "SELECT COUNT(*) as count FROM leases WHERE property_id IN ({$propertyIdList}) AND archived_at IS NULL"
            )['count'] ?? 0;
        }
        $stats['occupied'] = Database::fetch(
            "SELECT COUNT(*) as count FROM properties WHERE id IN ({$propertyIdList}) AND archived_at IS NULL AND " . Tenancy::hasTenantSql('properties')
        )['count'] ?? 0;
        $stats['total_units'] = $stats['properties'];
        $stats['open_tickets'] = Database::fetch(
            "SELECT COUNT(*) as count FROM tickets WHERE property_id IN ({$propertyIdList}) AND status IN ('open','in_progress','awaiting_parts','awaiting_contractor','awaiting_tenant') AND archived_at IS NULL"
        )['count'] ?? 0;

        if (!$isMaintenanceOnly) {
            try {
                $stats['applications'] = Database::fetch(
                    "SELECT COUNT(*) as count FROM tenant_applications WHERE property_id IN ({$propertyIdList}) AND status IN ('new','in_progress') AND archived_at IS NULL"
                )['count'] ?? 0;
            } catch (\Throwable $e) {
                $stats['applications'] = 0;
            }
        }

        if ((is_admin_user($user) || has_role($user, 'landlord') || is_property_manager_user($user)) && can('guest_chats.access')) {
            try {
                $stats['guest_chats'] = count(\App\Core\GuestChat::scopedChats($user, false));
            } catch (\Throwable $e) {
                $stats['guest_chats'] = 0;
            }
        }

        $recentTickets = Database::fetchAll(
            "SELECT t.*, p.name as property_name, u.name as tenant_name FROM tickets t 
             JOIN properties p ON p.id = t.property_id 
             JOIN users u ON u.id = t.tenant_id 
             WHERE t.property_id IN ({$propertyIdList}) AND t.archived_at IS NULL 
             ORDER BY t.created_at DESC LIMIT 5"
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Home']);
        $view->render('home/index', compact('alerts', 'stats', 'role', 'recentTickets', 'properties', 'openTickets', 'leases', 'rentInfo', 'rebuildRequired', 'rebuildRequested', 'autoUpdatesDisabled'));
    }

    private static function formatBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        $decimals = $i === 0 ? 0 : 1;
        return number_format($bytes, $decimals) . ' ' . $units[$i];
    }
}
