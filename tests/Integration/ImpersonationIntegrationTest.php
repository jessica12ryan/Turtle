<?php

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Database;

final class ImpersonationIntegrationTest extends IntegrationTestCase
{
    private function asUser(int $userId): Auth
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(16));
        return Auth::instance();
    }

    public function testAdminCanStartAndStopViewingAsAnotherAccount(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('tenant@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertFalse($auth->isImpersonating());
        self::assertTrue($auth->startImpersonation($tenant));

        self::assertTrue($auth->isImpersonating());
        self::assertSame($tenant, $auth->id());
        self::assertSame($admin, $auth->impersonatorId());
        self::assertSame('tenant', $auth->user()['role']);
        self::assertSame('admin', $auth->realUser()['role']);
        self::assertSame($admin, $auth->realId());

        self::assertTrue($auth->stopImpersonation());
        self::assertFalse($auth->isImpersonating());
        self::assertSame($admin, $auth->id());
        self::assertSame('admin', $auth->user()['role']);
    }

    public function testOnlyAdminsCanStartImpersonation(): void
    {
        $staff = $this->insertUser('manager@impersonation.test', 'property_manager');
        $admin = $this->insertUser('other-admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('other-tenant@impersonation.test', 'tenant');

        $auth = $this->asUser($staff);
        self::assertFalse($auth->startImpersonation($tenant));
        self::assertFalse($auth->isImpersonating());
        self::assertSame($staff, $auth->id());

        $auth = $this->asUser($tenant);
        self::assertFalse($auth->startImpersonation($admin));
        self::assertFalse($auth->isImpersonating());
    }

    public function testAdminCannotImpersonateAdminsSelfMissingOrArchivedAccounts(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $otherAdmin = $this->insertUser('admin2@impersonation.test', 'admin');
        $archived = $this->insertUser('archived@impersonation.test', 'tenant');
        Database::execute('UPDATE users SET archived_at = NOW() WHERE id = ?', [$archived]);
        $secondaryAdmin = $this->insertUser('secondary-admin@impersonation.test', 'tenant');
        Database::execute("UPDATE users SET secondary_roles = 'admin' WHERE id = ?", [$secondaryAdmin]);
        $auth = $this->asUser($admin);

        self::assertFalse($auth->startImpersonation($admin));
        self::assertFalse($auth->startImpersonation($otherAdmin));
        self::assertFalse($auth->startImpersonation($archived));
        self::assertFalse($auth->startImpersonation($secondaryAdmin));
        self::assertFalse($auth->startImpersonation(999_999));
        self::assertFalse($auth->isImpersonating());
    }

    public function testImpersonationCannotBeChained(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $first = $this->insertUser('first@impersonation.test', 'tenant');
        $second = $this->insertUser('second@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertTrue($auth->startImpersonation($first));
        self::assertFalse($auth->startImpersonation($second));
        self::assertSame($first, $auth->id());
    }

    public function testStopRestoresTheStoredAdminEvenWhenTheViewedAccountIsArchived(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('tenant@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertTrue($auth->startImpersonation($tenant));
        Database::execute('UPDATE users SET archived_at = NOW() WHERE id = ?', [$tenant]);
        self::assertNull($auth->user());

        self::assertTrue($auth->stopImpersonation());
        self::assertSame($admin, $auth->id());
    }

    public function testStopFailsClosedWhenTheStoredAdminIsNoLongerValid(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('tenant@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertTrue($auth->startImpersonation($tenant));
        Database::execute("UPDATE users SET role = 'tenant' WHERE id = ?", [$admin]);

        self::assertFalse($auth->stopImpersonation());
        self::assertFalse($auth->isImpersonating());
        self::assertFalse($auth->check());
    }

    public function testStopOutsideImpersonationIsANoOp(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $auth = $this->asUser($admin);

        self::assertFalse($auth->stopImpersonation());
        self::assertSame($admin, $auth->id());
    }

    public function testLogoutClearsImpersonation(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('tenant@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertTrue($auth->startImpersonation($tenant));
        $auth->logout();

        self::assertFalse($auth->check());
        self::assertFalse($auth->isImpersonating());
        self::assertNull($auth->impersonatorId());
    }

    public function testLoginClearsAnyStaleImpersonationState(): void
    {
        $admin = $this->insertUser('admin@impersonation.test', 'admin');
        $tenant = $this->insertUser('tenant@impersonation.test', 'tenant');
        $auth = $this->asUser($admin);

        self::assertTrue($auth->startImpersonation($tenant));
        self::assertTrue($auth->login('admin@impersonation.test', 'secret123'));

        self::assertFalse($auth->isImpersonating());
        self::assertSame($admin, $auth->id());
    }
}
