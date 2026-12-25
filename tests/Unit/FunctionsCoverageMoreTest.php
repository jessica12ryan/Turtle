<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsCoverageMoreTest extends TestCase
{
    public function testPaginationDefaultAndInputNormalization(): void
    {
        self::assertSame(25, pagination_default_per_page());

        $d = pagination_input(null, null);
        self::assertSame(1, $d['page']);
        self::assertSame(25, $d['per_page']);
        self::assertSame(0, $d['offset']);
        self::assertSame([10, 25, 50, 100], $d['allowed']);
        self::assertSame(25, $d['default']);

        $custom = pagination_input(['page' => '3', 'per_page' => '50'], 10);
        self::assertSame(3, $custom['page']);
        self::assertSame(50, $custom['per_page']);
        self::assertSame(100, $custom['offset']);
        self::assertSame(10, $custom['default']);

        $bad = pagination_input(['page' => '0', 'per_page' => '13'], 999);
        self::assertSame(1, $bad['page']);
        self::assertSame(25, $bad['per_page']); // invalid default reset to 25, invalid per_page falls back to default
        self::assertSame(25, $bad['default']);

        $neg = pagination_input(['page' => '-2', 'per_page' => '10'], 25);
        self::assertSame(1, $neg['page']);
        self::assertSame(10, $neg['per_page']);
    }

    public function testPaginationInputUsesGetWhenSourceNotArray(): void
    {
        $_GET['page'] = '2';
        $_GET['per_page'] = '100';
        $p = pagination_input('nope');
        self::assertSame(2, $p['page']);
        self::assertSame(100, $p['per_page']);
        unset($_GET['page'], $_GET['per_page']);
    }

    public function testPaginationMeta(): void
    {
        $meta = pagination_meta(
            ['page' => 2, 'per_page' => 10, 'offset' => 10, 'allowed' => [10, 25], 'default' => 10],
            95,
            '/items',
            ['q' => 'x']
        );
        self::assertSame(2, $meta['page']);
        self::assertSame(10, $meta['perPage']);
        self::assertSame(10, $meta['defaultPerPage']);
        self::assertSame(10, $meta['offset']);
        self::assertSame(95, $meta['total']);
        self::assertSame(10, $meta['totalPages']);
        self::assertSame('/items', $meta['baseUrl']);
        self::assertSame(['q' => 'x'], $meta['query']);
        self::assertSame([10, 25], $meta['perPageOptions']);

        // page clamped to totalPages
        $clamped = pagination_meta(['page' => 99, 'per_page' => 25, 'offset' => 0, 'allowed' => [25]], 10, '/x');
        self::assertSame(1, $clamped['page']);
        self::assertSame(0, $clamped['offset']);
        self::assertSame(1, $clamped['totalPages']);

        // zero/negative values normalized
        $zero = pagination_meta(['page' => 0, 'per_page' => 0, 'offset' => 0, 'allowed' => []], 0, '/z');
        self::assertSame(1, $zero['page']);
        self::assertSame(1, $zero['perPage']);
        self::assertSame(25, $zero['defaultPerPage']);
        self::assertSame(0, $zero['total']);
        self::assertSame(1, $zero['totalPages']);
    }

    public function testPropertyIndicatorState(): void
    {
        $staff = ['id' => 1, 'role' => 'admin', 'secondary_roles' => ''];
        $tenant = ['id' => 2, 'role' => 'tenant', 'secondary_roles' => ''];

        self::assertSame('yellow', property_indicator_state(['listed' => 1, 'tenants_count' => 1, 'rent_status' => 'paid'], $staff));
        self::assertSame('yellow', property_indicator_state(['listed' => 0, 'tenants_count' => 1, 'rent_status' => 'unpaid'], $staff));
        self::assertSame('yellow', property_indicator_state(['listed' => 0, 'tenants_count' => 1, 'rent_status' => 'partial'], $staff));
        self::assertSame('green', property_indicator_state(['listed' => 0, 'tenants_count' => 1, 'rent_status' => 'paid'], $staff));
        self::assertSame('red', property_indicator_state(['listed' => 0, 'tenants_count' => 0, 'rent_status' => null], $staff));
        // missing tenants_count => treated as occupied
        self::assertSame('green', property_indicator_state(['listed' => 0, 'rent_status' => 'paid'], $staff));
        // tenant-only user is treated as occupied
        self::assertSame('green', property_indicator_state(['listed' => 0, 'tenants_count' => 0, 'rent_status' => null], $tenant));
    }

    public function testBlockedEmailPatternHelpers(): void
    {
        self::assertSame('foo@bar.com', normalize_blocked_email_pattern('  Foo@Bar.COM  '));

        self::assertTrue(blocked_email_pattern_matches('*@checkform.email', 'x@checkform.email'));
        self::assertTrue(blocked_email_pattern_matches('*@*.test', 'user@mail.test'));
        self::assertTrue(blocked_email_pattern_matches('*@example.*', 'a@example.org'));
        self::assertFalse(blocked_email_pattern_matches('*@example.*', 'a@notexample.org'));
        self::assertFalse(blocked_email_pattern_matches('', 'a@example.org'));
        self::assertFalse(blocked_email_pattern_matches('*@example.*', ''));

        // Defaults apply when no DB setting exists (DB unavailable in unit context => fallback).
        self::assertTrue(is_blocked_contact_email('bot@checkform.email'));
        self::assertFalse(is_blocked_contact_email('person@realcompany.com'));
        self::assertFalse(is_blocked_contact_email(''));
    }

    public function testPropertyScopeSqlBuildsClauses(): void
    {
        $admin = ['id' => 1, 'role' => 'admin', 'secondary_roles' => ''];
        [$sql, $params] = property_scope_sql($admin, 'p');
        self::assertSame('1=1', $sql);
        self::assertSame([], $params);

        $maintenance = ['id' => 2, 'role' => 'maintenance', 'secondary_roles' => ''];
        [$sql, $params] = property_scope_sql($maintenance, 'props');
        self::assertSame('1=1', $sql);
        self::assertSame([], $params);

        $landlord = ['id' => 3, 'role' => 'landlord', 'secondary_roles' => ''];
        [$sql, $params] = property_scope_sql($landlord, 'p');
        self::assertSame('(p.landlord_id = ?)', $sql);
        self::assertSame([3], $params);

        $pm = ['id' => 4, 'role' => 'property_manager', 'secondary_roles' => ''];
        [$sql, $params] = property_scope_sql($pm, 'p');
        self::assertSame('(p.property_manager_id = ?)', $sql);
        self::assertSame([4], $params);

        $both = ['id' => 5, 'role' => 'landlord', 'secondary_roles' => 'property_manager'];
        [$sql, $params] = property_scope_sql($both, 'p');
        self::assertSame('(p.landlord_id = ? OR p.property_manager_id = ?)', $sql);
        self::assertSame([5, 5], $params);

        $tenant = ['id' => 6, 'role' => 'tenant', 'secondary_roles' => ''];
        [$sql, $params] = property_scope_sql($tenant);
        self::assertSame('1=0', $sql);
        self::assertSame([], $params);
    }
}
