<?php

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Database;

final class AuthCoverageMoreIntegrationTest extends IntegrationTestCase
{
    public function testMustChangePasswordAndIsStaff(): void
    {
        $userId = $this->insertUser('authflags@example.com', 'landlord');
        Database::execute("UPDATE users SET must_change_password = 1 WHERE id = ?", [$userId]);
        $_SESSION['user_id'] = $userId;

        $auth = Auth::instance();
        self::assertTrue($auth->mustChangePassword());
        self::assertTrue($auth->isStaff());

        Database::execute("UPDATE users SET must_change_password = 0 WHERE id = ?", [$userId]);
        self::assertFalse($auth->mustChangePassword());

        $tenantId = $this->insertUser('tenantflag@example.com', 'tenant');
        $_SESSION['user_id'] = $tenantId;
        self::assertFalse($auth->isStaff());
    }

    public function testRotateCsrfTokenAndLogout(): void
    {
        $userId = $this->insertUser('authlogout@example.com', 'admin');
        $_SESSION['user_id'] = $userId;
        $_SESSION['_csrf_token'] = 'old';
        $_SESSION['session_version'] = 0;

        Auth::rotateCsrfToken();
        self::assertNotSame('old', $_SESSION['_csrf_token'] ?? '');
        self::assertNotEmpty($_SESSION['_csrf_token']);

        Auth::instance()->logout();
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertArrayNotHasKey('_csrf_token', $_SESSION);
        self::assertArrayNotHasKey('session_version', $_SESSION);
    }

    public function testLoginSuccessAndFailure(): void
    {
        $email = 'loginok@example.com';
        $pass = 'secret123';
        $id = Database::insert(
            "INSERT INTO users (name, email, password, role, language, session_version, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
            ['Login Ok', $email, password_hash($pass, PASSWORD_DEFAULT), 'admin', 'fr', 3]
        );

        $auth = Auth::instance();
        self::assertFalse($auth->login($email, 'wrong'));
        self::assertTrue($auth->login($email, $pass));
        self::assertSame($id, $auth->id());
        self::assertSame('fr', $_SESSION['_language'] ?? null);
        self::assertSame(3, $_SESSION['session_version'] ?? null);
        self::assertNotEmpty($_SESSION['_csrf_token'] ?? '');
    }

    public function testRealUserAndImpersonationBasics(): void
    {
        $adminId = $this->insertUser('imp-admin@example.com', 'admin');
        $this->insertUser('imp-target@example.com', 'tenant');

        $_SESSION['user_id'] = $adminId;
        $_SESSION['session_version'] = 0;
        $auth = Auth::instance();

        self::assertSame($adminId, $auth->realId());
        $real = $auth->realUser();
        self::assertIsArray($real);
        self::assertSame($adminId, (int)$real['id']);
        self::assertFalse($auth->isImpersonating());
        self::assertNull($auth->impersonatorId());
    }
}
