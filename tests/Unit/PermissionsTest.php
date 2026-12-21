<?php

namespace Tests\Unit;

use App\Core\Permissions;
use Tests\TestCase;

final class PermissionsTest extends TestCase
{
    public function testLabelsAreUniqueAndWellFormed(): void
    {
        $labels = Permissions::labels();
        self::assertNotEmpty($labels);
        foreach ($labels as $permission => $label) {
            self::assertMatchesRegularExpression('/^[a-z_]+(\.[a-z_]+)+$/', $permission);
            self::assertNotSame('', trim($label));
        }
        self::assertSame(count($labels), count(array_unique($labels)), 'Permission labels must be unique');
    }

    public function testEveryListEntryIsAKnownPermission(): void
    {
        $all = array_fill_keys(Permissions::allKnown(), true);

        foreach (Permissions::defaults() as $role => $perms) {
            foreach ($perms as $perm) {
                self::assertArrayHasKey($perm, $all, "{$role} default contains unknown permission {$perm}");
            }
        }
        foreach (Permissions::tenantNever() as $perm) {
            self::assertArrayHasKey($perm, $all, "tenantNever contains unknown permission {$perm}");
        }
        foreach (Permissions::tenantAlways() as $perm) {
            self::assertArrayHasKey($perm, $all, "tenantAlways contains unknown permission {$perm}");
        }
        foreach (Permissions::blockedForRole() as $role => $perms) {
            foreach ($perms as $perm) {
                self::assertArrayHasKey($perm, $all, "{$role} blocked list contains unknown permission {$perm}");
            }
        }
    }

    public function testTenantNeverAndAlwaysAreDisjoint(): void
    {
        self::assertSame(
            [],
            array_values(array_intersect(Permissions::tenantNever(), Permissions::tenantAlways())),
            'A permission cannot be both never and always granted to tenants'
        );
    }

    public function testGroupsCoverEveryPermissionExactlyOnce(): void
    {
        $grouped = [];
        foreach (Permissions::groups() as $group => $perms) {
            self::assertNotSame('', $group);
            foreach ($perms as $perm) {
                $grouped[] = $perm;
            }
        }
        $expected = Permissions::all();
        sort($grouped);
        sort($expected);
        self::assertSame($expected, $grouped);
        self::assertArrayHasKey('leases', Permissions::groups(), 'documents.* permissions group under leases');
        self::assertContains('documents.download', Permissions::groups()['leases']);
    }

    public function testHiddenForRoleMatchesPolicy(): void
    {
        self::assertSame(
            Permissions::blockedForRole()['maintenance'],
            Permissions::hiddenForRole('maintenance')
        );
        self::assertSame(
            array_values(array_unique(array_merge(Permissions::tenantNever(), Permissions::tenantAlways()))),
            Permissions::hiddenForRole('tenant')
        );
        self::assertSame([], Permissions::hiddenForRole('landlord'));
    }

    public function testModeAndPermissionValidation(): void
    {
        self::assertTrue(Permissions::isValid('tickets.access'));
        self::assertTrue(Permissions::isValid('home.access'));
        self::assertFalse(Permissions::isValid('tickets.evil'));
        self::assertFalse(Permissions::isValid(''));
        self::assertTrue(Permissions::isValidMode('default'));
        self::assertTrue(Permissions::isValidMode('custom'));
        self::assertFalse(Permissions::isValidMode('superuser'));
        self::assertFalse(Permissions::isValidMode(''));
    }

    public function testEveryPermissionLabelIsTranslatedInAllLanguages(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['en', 'es', 'fr'] as $lang) {
            $translations = require $root . '/www/lang/' . $lang . '.php';
            self::assertIsArray($translations, "lang {$lang} should load");
            foreach (Permissions::labels() as $permission => $label) {
                self::assertArrayHasKey(
                    $label,
                    $translations,
                    "Missing {$lang} translation for permission label '{$label}' ({$permission})"
                );
                self::assertNotSame('', trim((string)$translations[$label]));
            }
        }
    }
}
