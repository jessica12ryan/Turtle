<?php

namespace Tests\Unit;

use Tests\TestCase;

final class DashboardManifestTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        $path = dirname(__DIR__, 2) . '/e2e/dashboard/scope.manifest.json';
        $json = file_get_contents($path);
        self::assertIsString($json, 'scope.manifest.json should be readable');
        $data = json_decode($json, true);
        self::assertIsArray($data, 'scope.manifest.json should decode');
        return $data;
    }

    /** @return list<string> */
    private function permissionKeys(): array
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/www/Views/settings/partials/permissions.php');
        self::assertIsString($src);
        preg_match('/\$permissionLabels\s*=\s*\[(.*?)\];/s', $src, $m);
        self::assertNotEmpty($m[1] ?? '', 'permissionLabels not found');
        preg_match_all("/'([^']+)'\s*=>/", $m[1], $k);
        return $k[1];
    }

    /**
     * @return array<string, list<string>>
     */
    private function hiddenPermsByRole(): array
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/www/Views/settings/partials/permissions.php');
        self::assertIsString($src);
        $out = [];
        foreach (['hiddenTenantPerms' => 'tenant', 'hiddenMaintenancePerms' => 'maintenance'] as $var => $role) {
            preg_match('/\$' . $var . '\s*=\s*\[(.*?)\];/s', $src, $m);
            self::assertNotEmpty($m[1] ?? '', $var . ' not found');
            preg_match_all("/'([^']+)'/", $m[1], $k);
            $out[$role] = $k[1];
        }
        return $out;
    }

    public function testPermissionMatrixCoversAllPermissionsForEachRole(): void
    {
        $manifest = $this->manifest();
        $keys = $this->permissionKeys();
        sort($keys);

        foreach (['landlord', 'property_manager', 'maintenance', 'tenant'] as $role) {
            $rows = $manifest['permissions'][$role] ?? null;
            self::assertIsArray($rows, "Missing permissions matrix for {$role}");
            $areas = array_map(static fn($r) => str_replace($role . '/', '', (string)($r['area'] ?? '')), $rows);
            sort($areas);
            self::assertSame($keys, $areas, "Permission matrix keys drifted for {$role}");
        }
    }

    public function testPermissionTooltipsMatchDefaultAndHiddenPolicy(): void
    {
        $manifest = $this->manifest();
        $defaults = defaultPermissions();
        $hidden = $this->hiddenPermsByRole();
        $tenantNever = tenantNeverPermissions();

        // Sanity: the source policy lists we compare against are internally consistent.
        sort($tenantNever);
        $hiddenTenant = $hidden['tenant'];
        sort($hiddenTenant);
        self::assertSame($tenantNever, array_values(array_diff($hiddenTenant, ['properties.access'])), 'hiddenTenantPerms should be tenantNeverPermissions plus properties.access');
        self::assertSame([
            'staff.create', 'staff.edit', 'staff.archive', 'staff.restore', 'staff.delete',
            'properties.delete', 'tenants.delete', 'leases.delete',
            'rents.access', 'rents.payments.create', 'rents.payments.edit', 'rents.payments.archive', 'rents.payments.restore',
            'applications.delete', 'guest_chats.delete',
        ], $hidden['maintenance'], 'maintenance hidden permissions changed; update manifest/tooltips intentionally');

        foreach (['landlord', 'property_manager', 'maintenance', 'tenant'] as $role) {
            foreach (($manifest['permissions'][$role] ?? []) as $row) {
                $perm = str_replace($role . '/', '', (string)($row['area'] ?? ''));
                $can = (string)($row['canAccess'] ?? '');
                $isDefault = in_array($perm, $defaults[$role] ?? [], true);
                $isHidden = in_array($perm, $hidden[$role] ?? [], true);

                $expectedPrefix = $isDefault ? 'Default: granted by default.' : 'Default: not granted by default.';
                self::assertStringStartsWith($expectedPrefix, $can, "{$role}/{$perm} default prefix drifted");

                if ($role === 'tenant' && $perm === 'tenants.access') {
                    self::assertStringContainsString('co-tenants on the same property', $can, 'tenant tenants.access should keep scoped text');
                    continue;
                }

                if ($role === 'tenant' && $perm === 'properties.access') {
                    self::assertStringContainsString('Always granted to tenants', $can, 'tenant properties.access should be marked always granted');
                    continue;
                }

                if ($isHidden) {
                    self::assertStringContainsString('This role can never be granted this permission without a secondary role.', $can, "{$role}/{$perm} should be marked never-grantable");
                } else {
                    self::assertStringContainsString("When granted, role can perform this permission's action.", $can, "{$role}/{$perm} should be marked grantable");
                }
            }
        }
    }

    public function testNotificationManifestCoversAllPreferenceEvents(): void
    {
        $manifest = $this->manifest();
        $events = array_keys(defaultNotifications());
        sort($events);

        $inApp = array_map(static fn($r) => (string)($r['event'] ?? ''), $manifest['notifications']['inApp'] ?? []);
        $email = array_map(static fn($r) => (string)($r['event'] ?? ''), $manifest['notifications']['email'] ?? []);
        sort($inApp);
        $emailUnique = array_values(array_unique($email));
        sort($emailUnique);

        $missingInApp = array_values(array_diff($events, $inApp));

        // Email manifest uses descriptive IDs for some preference events and also contains
        // transactional/non-preference rows (e.g. settings_test_email, guest links).
        // ticket_created and ticket_comment are in-app only (no email is sent by the app).
        $emailPreferenceEvents = array_values(array_diff($events, ['ticket_created', 'ticket_comment']));
        $emailAliases = [
            'new_guest_chat' => 'new_guest_chat_staff',
            'guest_chat_reply' => 'guest_chat_reply_staff',
        ];
        $missingEmail = [];
        foreach ($emailPreferenceEvents as $event) {
            $alias = $emailAliases[$event] ?? $event;
            if (!in_array($event, $emailUnique, true) && !in_array($alias, $emailUnique, true)) {
                $missingEmail[] = $event;
            }
        }

        self::assertSame([], $missingInApp, 'In-app notification manifest is missing preference events');
        self::assertSame([], $missingEmail, 'Email notification manifest is missing email-triggering preference events');

        $labels = notificationEventLabels();
        foreach (($manifest['notifications']['inApp'] ?? []) as $row) {
            $event = (string)($row['event'] ?? '');
            self::assertNotSame('', $event, 'In-app notification row missing event');
            if (isset($labels[$event])) {
                self::assertNotSame('', trim((string)($row['label'] ?? '')), "In-app label missing for {$event}");
            }
            self::assertNotEmpty($row['trigger'] ?? null, "In-app trigger missing for {$event}");
            self::assertNotEmpty($row['receivers'] ?? null, "In-app receivers missing for {$event}");
            self::assertNotEmpty($row['verifications'] ?? null, "In-app verifications missing for {$event}");
        }
    }
}
