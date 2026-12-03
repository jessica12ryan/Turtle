<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;

/**
 * Admin-only "View As" (impersonation).
 *
 * Only an active admin can start impersonation. The original admin identity is
 * kept server-side in the session and is the only possible restore target.
 */
class ImpersonationController
{
    public function index(): void
    {
        $auth = Auth::instance();
        if ($auth->isImpersonating() || !$this->isAdmin($auth->user())) {
            Access::deny();
        }

        $staff = Database::fetchAll(
            "SELECT id, name, email, role, secondary_roles
             FROM users
             WHERE archived_at IS NULL
               AND role IN ('landlord', 'property_manager', 'maintenance')
               AND (secondary_roles IS NULL OR FIND_IN_SET('admin', secondary_roles) = 0)
             ORDER BY name"
        );

        $tenants = Database::fetchAll(
            "SELECT u.id, u.name, u.email, u.role,
                    (SELECT p.name
                     FROM property_tenant pt
                     JOIN properties p ON p.id = pt.property_id
                     WHERE pt.tenant_id = u.id
                       AND pt.moved_out_at IS NULL
                       AND p.archived_at IS NULL
                     ORDER BY pt.is_main_tenant DESC, pt.id ASC
                     LIMIT 1) AS property_name
             FROM users u
             WHERE u.archived_at IS NULL
               AND u.role = 'tenant'
               AND (u.secondary_roles IS NULL OR FIND_IN_SET('admin', u.secondary_roles) = 0)
             ORDER BY u.name"
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'View As']);
        $view->render('impersonation/index', compact('staff', 'tenants'));
    }

    public function start(string $id): void
    {
        $auth = Auth::instance();
        if ($auth->isImpersonating() || !$this->isAdmin($auth->user())) {
            Access::deny();
        }

        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/view-as');
        }

        if (!$auth->startImpersonation((int) $id)) {
            flash('error', __('You cannot view the app as that account.'));
            redirect('/view-as');
        }

        flash('success', __('You are now viewing the app as another account.'));
        redirect('/home');
    }

    public function stop(): void
    {
        $auth = Auth::instance();
        if (!$auth->isImpersonating()) {
            flash('error', __('You are not viewing another account.'));
            redirect('/home');
        }

        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/home');
        }

        if (!$auth->stopImpersonation()) {
            flash('error', __('Session expired. Please log in again.'));
            redirect('/login');
        }

        flash('success', __('You have returned to your admin account.'));
        redirect('/home');
    }

    private function isAdmin(?array $user): bool
    {
        return $user !== null && ($user['role'] ?? '') === 'admin';
    }
}
