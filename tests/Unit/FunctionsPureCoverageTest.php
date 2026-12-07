<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsPureCoverageTest extends TestCase
{
    public function testRoleHelpers(): void
    {
        $admin = ['role' => 'admin', 'secondary_roles' => null];
        $tenant = ['role' => 'tenant', 'secondary_roles' => null];
        $pm = ['role' => 'property_manager', 'secondary_roles' => 'maintenance'];

        self::assertTrue(is_admin_user($admin));
        self::assertFalse(is_admin_user($tenant));
        self::assertTrue(has_role($admin, 'admin'));
        self::assertFalse(has_role($tenant, 'admin'));
        self::assertTrue(is_tenant_user($tenant));
        self::assertFalse(is_tenant_only_user($admin));
        self::assertTrue(is_tenant_only_user($tenant));
        self::assertTrue(is_staff_access_user($admin));
        self::assertFalse(is_staff_access_user($tenant));
        self::assertTrue(is_property_manager_user($pm));
        self::assertFalse(is_property_manager_user($tenant));
        self::assertSame(['property_manager', 'maintenance'], tenant_secondary_roles());

        self::assertSame(0, role_rank('admin'));
        self::assertSame(99, role_rank('unknown'));
        self::assertSame('admin', highest_role(['role' => 'landlord', 'secondary_roles' => 'admin']));
        self::assertSame(['property_manager', 'maintenance'], effective_roles($pm));
    }

    public function testTicketHelpers(): void
    {
        $statuses = ticket_statuses();
        self::assertContains('open', $statuses);
        self::assertTrue(is_valid_ticket_status('open'));
        self::assertFalse(is_valid_ticket_status('nope'));
        self::assertSame('Alice assigned ticket to Bob', ticket_assignment_comment_body('Alice', 'Bob'));
        self::assertSame('Alice assigned ticket to Unassigned', ticket_assignment_comment_body('Alice', null));
    }

    public function testRegionHelpers(): void
    {
        $provinces = provinces();
        self::assertArrayHasKey('ON', $provinces);
        $us = regions('US');
        self::assertArrayHasKey('CA', $us);
        $ca = regions('CA');
        self::assertArrayHasKey('BC', $ca);
        self::assertSame('Province', region_label('CA'));
        self::assertSame('State', region_label('US'));
        self::assertSame('Postal Code', postal_label('CA'));
        self::assertSame('Zip Code', postal_label('US'));
    }

    public function testNetworkValidationHelpers(): void
    {
        self::assertTrue(isPrivateIpv4('127.0.0.1'));
        self::assertTrue(isPrivateIpv4('10.0.0.1'));
        self::assertTrue(isPrivateIpv4('192.168.1.2'));
        self::assertFalse(isPrivateIpv4('8.8.8.8'));

        self::assertFalse(isPublicIpv6('::1'));
        self::assertFalse(isPublicIpv6('fc00::1'));
        self::assertTrue(isPublicIpv6('2001:4860:4860::8888'));

        self::assertFalse(isPublicHttpsUrl('http://example.com'));
        self::assertFalse(isPublicHttpsUrl('https://localhost/foo'));
        self::assertFalse(isPublicHttpsUrl('https://127.0.0.1/foo'));
        self::assertFalse(isPublicHttpsUrl('not-a-url'));

        $upgraded = httpsOnlyUrl('http://example.com/path');
        self::assertSame('https://example.com/path', $upgraded);
        self::assertNull(httpsOnlyUrl('ftp://example.com'));
        $u = httpsOnlyUrl('https://example.com/path');
        self::assertIsString($u);
        self::assertStringContainsString('https://example.com/path', (string) $u);
    }

    public function testHttpParsingHelpers(): void
    {
        $headers = httpParseResponseHeaders(["HTTP/1.1 302 Found\r\n", "Location: https://example.com/next\r\n"]);
        self::assertSame(302, $headers[0] ?? null);
        self::assertSame('https://example.com/next', $headers[1] ?? null);

        $url = resolveHttpUrl('https://example.com/a/b', '/c');
        self::assertSame('https://example.com/c', $url);
        $url2 = resolveHttpUrl('https://example.com/a/b', 'd');
        self::assertSame('https://example.com/a/d', $url2);
        $url3 = resolveHttpUrl('https://example.com/a/b', 'https://other.test/x');
        self::assertSame('https://other.test/x', $url3);

        self::assertNull(httpRedirectTarget('https://example.com', 200, '', 3));
        self::assertNull(httpRedirectTarget('https://example.com', 302, '', 3));
        self::assertNull(httpRedirectTarget('https://example.com', 302, 'https://other.com', 0));

        $ts = parseHttpDateHeader("Date: Wed, 21 Oct 2015 07:28:00 GMT");
        self::assertIsInt($ts);
    }

    public function testRenderAdDescription(): void
    {
        $property = [
            'name' => 'Lakeside',
            'address' => '1 Main',
            'city' => 'Toronto',
            'province' => 'ON',
            'postal_code' => 'M1M 1M1',
            'rent_amount' => 1500,
            'security_deposit' => 1500,
            'bedrooms' => 2,
            'bathrooms' => 1,
            'property_type' => 'apartment',
            'available_from' => '2026-06-01',
            'lease_term' => '12 months',
            'ad_description' => 'Welcome to {{name}} in {{city}} for ${{rent}} (deposit {{deposit}}) {{bedrooms}}bd/{{bathrooms}}ba {{type}} available {{available}} term {{term}} at {{address}} {{province}} {{postal}}.',
        ];
        $out = render_ad_description($property);
        self::assertStringContainsString('Lakeside', $out);
        self::assertStringContainsString('Toronto', $out);
        self::assertStringContainsString('1,500.00', $out);

        self::assertSame('', render_ad_description(['ad_description' => '']));
    }

    public function testDefaultPermissionsShape(): void
    {
        $p = defaultPermissions();
        self::assertNotEmpty($p);
        self::assertArrayHasKey('landlord', $p);
        self::assertArrayHasKey('property_manager', $p);
        self::assertContains('home.access', $p['landlord']);
    }
}
