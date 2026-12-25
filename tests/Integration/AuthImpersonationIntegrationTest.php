<?php

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Database;

final class AuthImpersonationIntegrationTest extends IntegrationTestCase
{
    public function testStartAndStopImpersonation(): void
    {
        $adminId = $this->insertUser('imp-admin2@example.com', 'admin');
        $tenantId = $this->insertUser('imp-tenant2@example.com', 'tenant');

        $_SESSION['user_id'] = $adminId;
        $_SESSION['session_version'] = 0;
        $auth = Auth::instance();

        self::assertTrue($auth->startImpersonation($tenantId));
        self::assertTrue($auth->isImpersonating());
        self::assertSame($adminId, $auth->impersonatorId());
        self::assertSame($tenantId, $auth->id());

        $imp = $auth->impersonator();
        self::assertIsArray($imp);
        self::assertSame($adminId, (int)$imp['id']);

        self::assertTrue($auth->stopImpersonation());
        self::assertFalse($auth->isImpersonating());
        self::assertSame($adminId, $auth->id());
    }

    public function testImpersonationFailures(): void
    {
        $adminId = $this->insertUser('imp-admin3@example.com', 'admin');
        $admin2 = $this->insertUser('imp-admin4@example.com', 'admin');
        $tenantId = $this->insertUser('imp-tenant3@example.com', 'tenant');

        $_SESSION['user_id'] = $tenantId;
        $auth = Auth::instance();
        self::assertFalse($auth->startImpersonation($adminId)); // not admin

        $_SESSION['user_id'] = $adminId;
        $_SESSION['session_version'] = 0;
        self::assertFalse($auth->startImpersonation($admin2)); // cannot impersonate admin
        self::assertFalse($auth->startImpersonation(999999)); // missing
        self::assertFalse($auth->stopImpersonation()); // not impersonating
    }
}
