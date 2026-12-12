<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\GoogleOAuth;
use App\Core\Logger;
use App\Core\Mailer;

class OAuthController
{
    /**
     * Start the Google authorization-code flow. The client credentials must
     * already be saved, because the in-app flow uses them on the callback too.
     */
    public function googleConnect(): void
    {
        $clientId = Mailer::getConfig('mail_oauth_client_id');
        $clientSecret = Mailer::getConfig('mail_oauth_client_secret');
        if ($clientId === '' || $clientSecret === '') {
            flash('error', __('Save the Google Client ID and Client Secret before connecting.'));
            redirect('/settings?tab=general');
        }

        $state = bin2hex(random_bytes(24));
        $_SESSION['oauth_google_state'] = $state;
        $authUrl = GoogleOAuth::authorizationUrl($clientId, $state);

        // The shared redirect() helper deliberately blocks absolute external
        // URLs; whitelist only Google's authorization endpoint here.
        if (!str_starts_with($authUrl, 'https://accounts.google.com/o/oauth2/v2/auth?')) {
            flash('error', __('Could not build a valid Google authorization URL.'));
            redirect('/settings?tab=general');
        }
        header('Location: ' . $authUrl);
        exit;
    }

    /**
     * Google redirects here with the one-time code. Store the refresh token
     * so future mail sends can mint access tokens without user interaction.
     */
    public function googleCallback(): void
    {
        $return = $this->safeOAuthReturn();
        $setupIncomplete = !setup_is_complete();

        if (!$setupIncomplete) {
            $user = Auth::instance()->user();
            if (!$user || !is_admin_user($user)) {
                flash('error', __('You do not have permission to do that.'));
                redirect('/login');
            }
        }

        $state = (string)($_GET['state'] ?? '');
        $expected = (string)($_SESSION['oauth_google_state'] ?? '');
        unset($_SESSION['oauth_google_state'], $_SESSION['oauth_google_return']);

        if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
            Logger::warning('Google OAuth callback rejected: invalid state.');
            flash('error', __('Invalid OAuth state. Please try connecting again.'));
            redirect($return);
        }

        if (!empty($_GET['error'])) {
            $reason = strip_tags((string)$_GET['error']);
            Logger::error('Google OAuth callback returned an error: ' . $reason);
            flash('error', __('Google could not complete the connection: :reason', [':reason' => $reason]));
            redirect($return);
        }

        $code = (string)($_GET['code'] ?? '');
        if ($code === '') {
            flash('error', __('Google did not return an authorization code.'));
            redirect($return);
        }

        $tokens = GoogleOAuth::exchangeCode(
            $code,
            Mailer::getConfig('mail_oauth_client_id'),
            Mailer::getConfig('mail_oauth_client_secret')
        );

        if (empty($tokens['refresh_token'])) {
            // Google only issues a refresh token when offline access is granted.
            flash('error', __('Google did not return a refresh token. Confirm the OAuth client is configured correctly and try again.'));
            redirect($return);
        }

        GoogleOAuth::saveTokens($tokens);
        if (!$setupIncomplete) {
            log_activity('settings.mail_oauth_connected', __('Gmail OAuth2 connected'));
        }
        flash('success', __('Gmail OAuth2 connected successfully.'));
        redirect($return);
    }

    public function googleDisconnect(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=general');
        }

        $this->clearOAuthTokens();

        log_activity('settings.mail_oauth_disconnected', __('Gmail OAuth2 disconnected'));
        flash('success', __('Gmail OAuth2 disconnected.'));
        redirect('/settings?tab=general');
    }

    /**
     * Start Google OAuth during initial setup (no admin exists yet). Persists
     * the setup draft and mail/OAuth settings so the callback can finish and
     * return the user to setup step 4.
     */
    public function googleConnectFromSetup(): void
    {
        if (setup_is_complete()) {
            if (Auth::instance()->check()) {
                redirect('/home');
            }
            redirect('/login');
        }
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/setup?step=4');
        }

        $this->storeSetupDraft($_POST);
        $this->saveSetupMailSettings($_POST);

        $clientId = Mailer::getConfig('mail_oauth_client_id');
        $clientSecret = Mailer::getConfig('mail_oauth_client_secret');
        if ($clientId === '' || $clientSecret === '') {
            flash('error', __('Save the Google Client ID and Client Secret before connecting.'));
            redirect('/setup?step=4');
        }

        $state = bin2hex(random_bytes(24));
        $_SESSION['oauth_google_state'] = $state;
        $_SESSION['oauth_google_return'] = '/setup?step=4';
        $authUrl = GoogleOAuth::authorizationUrl($clientId, $state);

        if (!str_starts_with($authUrl, 'https://accounts.google.com/o/oauth2/v2/auth?')) {
            flash('error', __('Could not build a valid Google authorization URL.'));
            redirect('/setup?step=4');
        }
        header('Location: ' . $authUrl);
        exit;
    }

    public function googleDisconnectFromSetup(): void
    {
        if (setup_is_complete()) {
            if (Auth::instance()->check()) {
                redirect('/home');
            }
            redirect('/login');
        }
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/setup?step=4');
        }

        $this->storeSetupDraft($_POST);
        $this->saveSetupMailSettings($_POST);
        $this->clearOAuthTokens();

        flash('success', __('Gmail OAuth2 disconnected.'));
        redirect('/setup?step=4');
    }

    private function safeOAuthReturn(): string
    {
        $return = (string)($_SESSION['oauth_google_return'] ?? '');
        if (!setup_is_complete()) {
            return $return === '/setup?step=4' ? '/setup?step=4' : '/setup?step=4';
        }

        return '/settings?tab=general';
    }

    private function clearOAuthTokens(): void
    {
        $keys = [
            'mail_oauth_refresh_token',
            'mail_oauth_access_token',
            'mail_oauth_expires_at',
            'mail_oauth_email',
        ];
        foreach ($keys as $key) {
            try {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES (?, '') ON DUPLICATE KEY UPDATE `value` = ''",
                    [$key]
                );
            } catch (\Throwable $e) {
                Logger::error('Could not clear OAuth setting ' . $key . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * @param array<string,mixed> $post
     *
     * Intentional (M3): setup draft is stored server-side in session to survive
     * the OAuth redirect during initial setup and is cleared on setup completion.
     * This includes setup credential/mail fields; do not expose draft contents.
     */
    private function storeSetupDraft(array $post): void
    {
        $allowed = [
            'site_name', 'site_url', 'logo_default',
            'default_country', 'default_language', 'timezone', 'ntp_server',
            'name', 'email', 'password', 'password_confirmation',
            'mail_host', 'mail_port', 'mail_username', 'mail_password',
            'mail_from_address', 'mail_from_name',
            'mail_auth_mode', 'mail_oauth_client_id', 'mail_oauth_client_secret',
            'mail_oauth_email', 'mail_oauth_refresh_token',
            'load_sample_data', 'telemetry_enabled',
        ];
        $draft = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $post)) {
                $value = $post[$key];
                $draft[$key] = is_string($value) ? $value : '';
            }
        }
        $_SESSION['setup_draft'] = $draft;
        $_SESSION['setup_draft_step'] = 4;
    }

    /**
     * Persist mail settings during setup so the OAuth redirect/callback can use them.
     * @param array<string,mixed> $post
     */
    private function saveSetupMailSettings(array $post): void
    {
        $mode = (string)($post['mail_auth_mode'] ?? 'password');
        if (!in_array($mode, ['password', 'oauth2'], true)) {
            $mode = 'password';
        }

        $mail = [
            'mail_host' => (string)($post['mail_host'] ?? 'mailpit'),
            'mail_port' => (string)($post['mail_port'] ?? '1025'),
            'mail_username' => (string)($post['mail_username'] ?? ''),
            'mail_password' => (string)($post['mail_password'] ?? ''),
            'mail_from_address' => (string)($post['mail_from_address'] ?? 'noreply@turtleapp.com'),
            'mail_from_name' => (string)($post['mail_from_name'] ?? 'Turtle'),
            'mail_auth_mode' => $mode,
            'mail_oauth_client_id' => trim((string)($post['mail_oauth_client_id'] ?? '')),
            'mail_oauth_client_secret' => trim((string)($post['mail_oauth_client_secret'] ?? '')),
            'mail_oauth_email' => trim((string)($post['mail_oauth_email'] ?? '')),
            'mail_oauth_refresh_token' => trim((string)($post['mail_oauth_refresh_token'] ?? '')),
        ];

        if ($mail['mail_auth_mode'] === 'oauth2' && $mail['mail_oauth_email'] === '' && $mail['mail_username'] !== '') {
            $mail['mail_oauth_email'] = trim($mail['mail_username']);
        }

        foreach ($mail as $key => $value) {
            if (in_array($key, ['mail_oauth_client_secret', 'mail_oauth_refresh_token'], true) && $value === '') {
                continue;
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$key, $value, $value]
            );
        }

        $newRefreshToken = $mail['mail_oauth_refresh_token'];
        if ($newRefreshToken !== '') {
            foreach (['mail_oauth_access_token', 'mail_oauth_expires_at'] as $key) {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES (?, '') ON DUPLICATE KEY UPDATE `value` = ''",
                    [$key]
                );
            }
        }
    }
}
