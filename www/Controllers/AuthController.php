<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Mailer;

class AuthController
{
    public function login(): void
    {
        $hasListedProperties = false;
        try {
            $hasListedProperties = (bool) Database::fetch(
                "SELECT 1 FROM properties WHERE listed = 1 AND archived_at IS NULL LIMIT 1"
            );
        } catch (\Throwable $e) {
            $hasListedProperties = false;
        }

        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Login']);
        $view->render('auth/login', [
            'hasListedProperties' => $hasListedProperties,
            'applicationsEnabled' => applications_enabled(),
        ]);
    }

    public function loginPost(): void
    {
        try {
            if (!verify_csrf($_POST['_csrf'] ?? '')) {
                flash('error', __('Invalid form token.'));
                redirect('/login');
            }

            $validator = new Validator();
            if (
                !$validator->validate($_POST, [
                'email' => 'required|email',
                'password' => 'required',
                ])
            ) {
                $_SESSION['_old'] = safe_old_input($_POST);
                $_SESSION['_errors'] = $validator->errors();
                redirect('/login');
            }

            $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
            $rateKey = 'login:' . $clientIp . ':' . strtolower(trim($_POST['email']));
            $skipRateLimit = getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1';
            if (
                !$skipRateLimit
                && (
                    !auth_rate_limit('login:ip:' . $clientIp, 30, 300)
                    || !auth_rate_limit($rateKey, 8, 300)
                )
            ) {
                flash('error', __('Too many login attempts. Please wait a few minutes.'));
                redirect('/login');
            }

            $auth = Auth::instance();
            if (!$auth->login($_POST['email'], $_POST['password'])) {
                flash('error', __('Invalid email or password.'));
                redirect('/login');
            }

            auth_rate_limit_clear($rateKey);

            if ($auth->mustChangePassword()) {
                redirect('/password/change');
            }

            $loggedInUser = $auth->user();
            $loggedInEmail = is_array($loggedInUser) ? (string)($loggedInUser['email'] ?? '') : '';
            log_activity('auth.login', "User '" . ($loggedInEmail !== '' ? $loggedInEmail : ('#' . (int)$auth->id())) . "' logged in");
            redirect('/home');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('AuthController::loginPost: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            throw $e;
        }
    }

    public function logout(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/home');
        }
        $user = Auth::instance()->user();
        if ($user) {
            log_activity('auth.logout', "User '{$user['email']}' logged out");
        }
        Auth::instance()->logout();
        redirect('/listings');
    }

    public function forgotPassword(): void
    {
        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Forgot Password']);
        $view->render('auth/forgot-password');
    }

    public function forgotPasswordPost(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $validator = new Validator();
        if (!$validator->validate($_POST, ['email' => 'required|email'])) {
            $_SESSION['_errors'] = $validator->errors();
            redirect('/forgot-password');
        }

        if (!auth_rate_limit('password_reset_request:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 5, 900)) {
            flash('error', __('Too many reset requests. Please wait a few minutes.'));
            redirect('/login');
        }

        $user = Database::fetch("SELECT id FROM users WHERE email = ? AND archived_at IS NULL", [$_POST['email']]);

        if ($user) {
            $token = bin2hex(random_bytes(32));
            Database::execute(
                "DELETE FROM password_reset_tokens WHERE email = ?",
                [$_POST['email']]
            );
            Database::execute(
                "INSERT INTO password_reset_tokens (email, token, created_at) VALUES (?, ?, NOW())",
                [$_POST['email'], hash('sha256', $token)]
            );

            $resetUrl = \site_url() . '/reset-password/' . $token;
            $sent = Mailer::sendTemplate(
                $_POST['email'],
                'Reset Your Password',
                'Hello,',
                'We received a request to reset your password. Click the button below to choose a new one.',
                $resetUrl,
                'Reset Password'
            );
            if ($sent) {
                notifyInApp((int)$user['id'], 'password_reset', 'A password reset link has been sent to your email.');
            } else {
                \App\Core\Logger::warning('Password reset email failed for user #' . (int)$user['id']);
            }
        }

        flash('success', __('If that email exists, a reset link has been sent.'));
        redirect('/login');
    }

    public function resetPassword(string $token): void
    {
        $record = Database::fetch(
            "SELECT email, created_at FROM password_reset_tokens WHERE token = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [hash('sha256', $token)]
        );

        if (!$record) {
            flash('error', __('Invalid or expired reset link.'));
            redirect('/login');
        }

        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Reset Password']);
        $view->render('auth/reset-password', ['token' => $token, 'email' => $record['email']]);
    }

    public function resetPasswordPost(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $validator = new Validator();
        $token = (string)($_POST['token'] ?? '');
        if (
            !$validator->validate($_POST, [
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:8|confirmed',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            if (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
                redirect('/reset-password/' . $token);
            }
            flash('error', __('Invalid or expired reset link.'));
            redirect('/login');
        }

        if (!auth_rate_limit('password_reset_use:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 900)) {
            flash('error', __('Too many attempts. Please wait a few minutes.'));
            redirect('/login');
        }

        $record = Database::fetch(
            "SELECT email FROM password_reset_tokens WHERE token = ? AND email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [hash('sha256', $_POST['token']), $_POST['email']]
        );

        if (!$record) {
            flash('error', __('Invalid or expired reset link.'));
            redirect('/login');
        }

        try {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 0, session_version = session_version + 1 WHERE email = ?",
                [password_hash($_POST['password'], PASSWORD_DEFAULT), $_POST['email']]
            );
        } catch (\Throwable $e) {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 0 WHERE email = ?",
                [password_hash($_POST['password'], PASSWORD_DEFAULT), $_POST['email']]
            );
        }
        Database::execute("DELETE FROM password_reset_tokens WHERE email = ?", [$_POST['email']]);

        log_activity('auth.password_reset', "Password reset for '{$_POST['email']}'");
        flash('success', __('Password reset successfully. Please log in.'));
        redirect('/login');
    }

    public function onboarding(): void
    {
        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Tenant Onboarding']);
        $view->render('auth/onboarding');
    }

    public function onboardingPost(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $validator = new Validator();
        if (!$validator->validate($_POST, ['email' => 'required|email'])) {
            $_SESSION['_errors'] = $validator->errors();
            redirect('/onboarding');
        }

        // Email alone can reset a pending tenant's password. Throttle by both
        // source and address so this cannot be used to lock accounts or flood
        // inboxes.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (
            !auth_rate_limit('onboarding:ip:' . $ip, 5, 900)
            || !auth_rate_limit('onboarding:email:' . strtolower(trim($_POST['email'])), 3, 3600)
        ) {
            flash('error', __('Too many requests. Please wait a few minutes.'));
            redirect('/login');
        }

        $user = Database::fetch(
            "SELECT id, name, email, must_change_password FROM users WHERE email = ? AND role = 'tenant' AND archived_at IS NULL",
            [$_POST['email']]
        );

        if (!$user || !$user['must_change_password']) {
            // Do not disclose whether an account exists or has already been
            // onboarded. Only a matching, not-yet-onboarded tenant triggers an
            // email with a fresh temporary password.
            \App\Core\Logger::info('Onboarding email skipped: no pending tenant invitation for submitted address.');
            flash('success', __('If an invitation is pending, a welcome email has been sent.'));
            redirect('/login');
        }

        $password = bin2hex(random_bytes(6));
        $loginUrl = \site_url() . '/login';

        try {
            $sent = Mailer::sendTemplate(
                $user['email'],
                'Welcome to Turtle - Complete Your Onboarding',
                'Hello ' . h($user['name']) . ',',
                'Your landlord has invited you to the Turtle Tenant Management Portal.<br><br><strong>Your temporary password is: ' . $password . '</strong><br><br>Please log in with your email and this temporary password. You will be prompted to set a new password.',
                $loginUrl,
                'Log In'
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Onboarding email failed for user #' . $user['id'] . ': ' . $e->getMessage());
            $sent = false;
        }

        if (!$sent) {
            \App\Core\Logger::error('Onboarding email not sent for user #' . $user['id'] . ' (SMTP/config failure).');
            flash('error', __('We could not send the onboarding email right now. Please try again later or contact your administrator.'));
            redirect('/onboarding');
        }

        try {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 1, session_version = session_version + 1 WHERE id = ?",
                [password_hash($password, PASSWORD_DEFAULT), $user['id']]
            );
        } catch (\Throwable $e) {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?",
                [password_hash($password, PASSWORD_DEFAULT), $user['id']]
            );
        }

        notifyInApp((int)$user['id'], 'onboarding', 'Your Turtle account is ready. Please log in to complete onboarding.');

        log_activity('auth.welcome_sent', "Welcome email sent to '{$user['email']}'");
        // Same message as the no-invitation branch: the endpoint must not
        // disclose whether an account exists.
        flash('success', __('If an invitation is pending, a welcome email has been sent.'));
        redirect('/login');
    }

    public function changePassword(): void
    {
        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Change Password']);
        $view->render('auth/change-password');
    }

    public function changePasswordPost(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'password' => 'required|min:8|confirmed',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            redirect('/password/change');
        }

        $userId = Auth::instance()->id();
        try {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 0, session_version = session_version + 1 WHERE id = ?",
                [password_hash($_POST['password'], PASSWORD_DEFAULT), $userId]
            );
            $row = Database::fetch("SELECT session_version FROM users WHERE id = ?", [$userId]);
            if ($row) {
                $_SESSION['session_version'] = (int)($row['session_version'] ?? 0);
            }
        } catch (\Throwable $e) {
            Database::execute(
                "UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?",
                [password_hash($_POST['password'], PASSWORD_DEFAULT), $userId]
            );
        }

        \App\Core\Auth::regenerateSessionId();
        \App\Core\Auth::rotateCsrfToken();

        log_activity('auth.password_changed', "Password changed for user #" . (int)$userId);
        flash('success', __('Password changed successfully.'));
        redirect('/home');
    }
}
