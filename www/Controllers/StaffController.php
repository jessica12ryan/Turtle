<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Mailer;

class StaffController
{
    private const ROLE_HIERARCHY = ['admin' => 0, 'landlord' => 1, 'property_manager' => 2, 'maintenance' => 3, 'tenant' => 4];

    private function validSecondaryRoles(string $mainRole): array
    {
        $level = self::ROLE_HIERARCHY[$mainRole] ?? 99;
        $valid = [];
        foreach (self::ROLE_HIERARCHY as $role => $lvl) {
            if ($role === 'tenant') {
                continue;
            }
            if ($lvl > $level) {
                $valid[] = $role;
            }
        }
        return $valid;
    }

    private function parseSecondaryRoles(): array
    {
        $roles = $_POST['secondary_roles'] ?? [];
        if (!is_array($roles)) {
            return [];
        }
        $allowed = $this->validSecondaryRoles($_POST['role'] ?? '');
        return array_values(array_intersect($roles, $allowed));
    }
    public function index(): void
    {
        $canSeeArchived = can('staff.archive') || can('staff.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $archivedClause = $showArchived ? '' : ' AND u.archived_at IS NULL';

        $viewer = Auth::instance()->user();
        $visibleIds = [];
        foreach (
            Database::fetchAll(
                "SELECT u.id, u.role, u.secondary_roles FROM users u
             WHERE 1=1{$archivedClause}
             AND (
                 u.role IN ('admin','landlord','property_manager','maintenance')
                 OR (u.role = 'tenant' AND (
                     FIND_IN_SET('property_manager', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0
                     OR FIND_IN_SET('maintenance', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0
                 ))
             )",
                []
            ) as $candidate
        ) {
            $isTenantPrimary = ($candidate['role'] ?? '') === 'tenant';
            $visible = $isTenantPrimary
                ? Access::tenant((int)$candidate['id'], $viewer)
                : is_staff_access_user($viewer);
            if ($visible) {
                $visibleIds[] = (int)$candidate['id'];
            }
        }

        $staff = [];
        if ($visibleIds) {
            $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
            $staff = Database::fetchAll(
                "SELECT u.* FROM users u
                 WHERE u.id IN ({$placeholders})
                 ORDER BY u.archived_at IS NULL DESC, u.name",
                $visibleIds
            );
        }

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($staff), '/staff', ['show_archived' => $showArchived ? '1' : '']);
        $staff = array_slice($staff, $pagination['offset'], $pagination['perPage']);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Staff']);
        $view->render('staff/index', compact('staff', 'showArchived', 'viewer', 'pagination'));
    }

    public function create(): void
    {
        $roles = ['property_manager', 'maintenance'];
        if (is_admin_user(Auth::instance()->user())) {
            $roles[] = 'landlord';
        }

        $secondaryRoleMap = [];
        foreach ($roles as $r) {
            $secondaryRoleMap[$r] = $this->validSecondaryRoles($r);
        }
        $oldSecondary = old_raw('secondary_roles');
        $staffSecondaryRoles = is_array($oldSecondary)
            ? $oldSecondary
            : (is_string($oldSecondary) && $oldSecondary !== '' ? [$oldSecondary] : []);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Invite Staff']);
        $view->render('staff/create', compact('roles', 'secondaryRoleMap', 'staffSecondaryRoles'));
    }

    public function store(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $allowedRoles = ['property_manager', 'maintenance'];
        if (is_admin_user(Auth::instance()->user())) {
            $allowedRoles[] = 'landlord';
        }

        // Check for archived duplicate email
        $archived = Database::fetch("SELECT id, role FROM users WHERE email = ? AND archived_at IS NOT NULL", [$_POST['email']]);
        if ($archived) {
            $roleLabel = $archived['role'] === 'tenant' ? 'tenant' : 'staff member';
            flash('error', __('Email exists in archived :type.', [':type' => $roleLabel]));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/staff/create');
        }

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'name' => 'required|max:255',
            'email' => 'required|email|unique:users,email',
            'role' => 'required|in:' . implode(',', $allowedRoles),
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/staff/create');
        }

        $password = bin2hex(random_bytes(6));

        $timezone = $_POST['timezone'] ?: null;
        $language = $_POST['language'] ?: null;
        $secondaryRoles = $this->parseSecondaryRoles();
        $secondaryRolesStr = !empty($secondaryRoles) ? implode(',', $secondaryRoles) : null;

        $userId = Database::insert(
            "INSERT INTO users (name, email, password, role, theme, timezone, language, secondary_roles, must_change_password, created_at, updated_at) VALUES (?, ?, ?, ?, 'system', ?, ?, ?, 1, NOW(), NOW())",
            [$_POST['name'], $_POST['email'], password_hash($password, PASSWORD_DEFAULT), $_POST['role'], $timezone, $language, $secondaryRolesStr]
        );

        $creator = Auth::instance()->user();
        if (is_admin_user($creator)) {
            // Admin manages staff globally (no landlord/company picker). Do NOT add
            // new users to all companies, which would leak cross-landlord access.
            // Landlords get their own company so property/maintenance scoping works.
            if (($_POST['role'] ?? '') === 'landlord') {
                $companyId = Database::insert(
                    "INSERT INTO companies (name, created_at, updated_at) VALUES (?, NOW(), NOW())",
                    [trim((string)($_POST['name'] ?? 'Landlord')) . "'s Properties"]
                );
                Database::execute(
                    "INSERT IGNORE INTO company_user (company_id, user_id) VALUES (?, ?)",
                    [$companyId, $userId]
                );
            }
        } else {
            $creatorCompanies = Database::fetchAll(
                "SELECT company_id FROM company_user WHERE user_id = ?",
                [$creator['id']]
            );
            foreach ($creatorCompanies as $cc) {
                Database::execute(
                    "INSERT IGNORE INTO company_user (company_id, user_id) VALUES (?, ?)",
                    [$cc['company_id'], $userId]
                );
            }
        }

        if (!empty($_POST['send_welcome_email'])) {
            $loginUrl = \site_url() . '/login';
            Mailer::sendTemplate(
                $_POST['email'],
                'Welcome to Turtle - Your Account Has Been Created',
                'Hello ' . h($_POST['name']) . ',',
                'You have been added as a ' . ucwords(str_replace('_', ' ', $_POST['role'])) . ' on the Turtle portal.<br><br><strong>Your temporary password is: ' . $password . '</strong><br><br>Please log in and change your password immediately.',
                $loginUrl,
                'Log In'
            );
            notifyInApp((int)$userId, 'staff_welcome', 'Your Turtle staff account has been created.');
        }

        log_activity('staff.created', "Staff member '{$_POST['name']}' added ({$_POST['role']})");
        flash('success', __('Staff member added successfully.'));
        redirect('/staff');
    }

    public function show(int $id): void
    {
        $staff = Database::fetch(
            "SELECT u.* FROM users u WHERE u.id = ? AND u.role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$staff) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $viewer = Auth::instance()->user();
        if (!is_staff_access_user($viewer)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }
        $canManage = Access::canManageUser($staff, $viewer);

        // Only show properties the logged-in viewer can access.
        $landlordProperties = [];
        if (has_role($staff, 'landlord')) {
            $candidates = Database::fetchAll(
                "SELECT id, name, address, city FROM properties WHERE landlord_id = ? AND archived_at IS NULL ORDER BY name",
                [$id]
            );
            foreach ($candidates as $property) {
                if (Access::staffProperty((int)$property['id'], $viewer)) {
                    $landlordProperties[] = $property;
                }
            }
        }

        $managedProperties = [];
        if (has_role($staff, 'property_manager')) {
            $candidates = Database::fetchAll(
                "SELECT id, name, address, city FROM properties WHERE property_manager_id = ? AND archived_at IS NULL ORDER BY name",
                [$id]
            );
            foreach ($candidates as $property) {
                if (Access::staffProperty((int)$property['id'], $viewer)) {
                    $managedProperties[] = $property;
                }
            }
        }

        // A staff profile may only show tickets on properties the viewer can
        // access — otherwise a cross-company manager's assignments leak here.
        $candidates = Database::fetchAll(
            "SELECT t.*, p.name as property_name, p.company_id, p.property_manager_id
             FROM tickets t
             JOIN properties p ON p.id = t.property_id
             WHERE t.assigned_to = ? AND t.archived_at IS NULL
             ORDER BY t.created_at DESC LIMIT 100",
            [$id]
        );
        $assignedTickets = [];
        foreach ($candidates as $ticket) {
            if (!Access::staffProperty((int)$ticket['property_id'], $viewer)) {
                continue;
            }
            $assignedTickets[] = $ticket;
            if (count($assignedTickets) >= 10) {
                break;
            }
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => $staff['name']]);
        $view->render('staff/show', compact('staff', 'assignedTickets', 'canManage', 'landlordProperties', 'managedProperties'));
    }

    public function edit(int $id): void
    {
        if (!can('staff.edit')) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $staff = Database::fetch(
            "SELECT u.* FROM users u WHERE u.id = ? AND u.archived_at IS NULL AND u.role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$staff) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($staff));

        $editingSelf = $id === Auth::instance()->id();
        $canChangeOwnRoles = $editingSelf && in_array($staff['role'], ['admin', 'landlord']);
        $isAdmin = is_admin_user(Auth::instance()->user());

        $roles = ['property_manager', 'maintenance'];
        if ($staff['role'] === 'landlord' || $staff['role'] === 'admin') {
            $roles[] = $staff['role'];
            if ($staff['role'] === 'admin') {
                $roles[] = 'landlord';
            }
        }

        $secondaryRoleMap = [];
        foreach ($roles as $r) {
            $secondaryRoleMap[$r] = $this->validSecondaryRoles($r);
        }
        $staffSecondaryRoles = !empty($staff['secondary_roles'])
            ? array_map('trim', explode(',', $staff['secondary_roles']))
            : [];

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Edit Staff']);
        $view->render('staff/edit', compact('staff', 'roles', 'secondaryRoleMap', 'staffSecondaryRoles', 'editingSelf', 'canChangeOwnRoles', 'isAdmin'));
    }

    public function update(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        if (!can('staff.edit')) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $staff = Database::fetch(
            "SELECT * FROM users WHERE id = ? AND archived_at IS NULL AND role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$staff) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($staff));

        // Prevent self role changes for property_manager and maintenance
        $editingSelf = $id === Auth::instance()->id();
        $canChangeOwnRoles = $editingSelf && in_array($staff['role'], ['admin', 'landlord']);
        if ($editingSelf && !$canChangeOwnRoles && !empty($_POST['secondary_roles'])) {
            flash('error', __('You cannot change your own roles.'));
            redirect('/staff/' . $id . '/edit');
        }

        $isAdmin = is_admin_user(Auth::instance()->user());

        $validator = new Validator();
        $rules = ['name' => 'required|max:255'];
        if ($isAdmin) {
            $rules['email'] = 'required|email|unique:users,email,' . $id;
        }
        if (!empty($_POST['password'])) {
            $rules['password'] = 'min:8|confirmed';
        }
        if (!$validator->validate($_POST, $rules)) {
            $_SESSION['_errors'] = $validator->errors();
            redirect('/staff/' . $id . '/edit');
        }

        $timezone = $_POST['timezone'] ?: null;
        $language = $_POST['language'] ?: null;

        $sql = "UPDATE users SET name = ?, timezone = ?, language = ?, updated_at = NOW()";
        $params = [$_POST['name'], $timezone, $language];
        if ($isAdmin) {
            $sql .= ", email = ?";
            $params[] = $_POST['email'];
        }

        $passwordChanged = !empty($_POST['password']);
        if ($passwordChanged) {
            $sql .= ", password = ?";
            $params[] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        }

        $mustChange = !empty($_POST['must_change_password']) ? 1 : 0;
        $sql .= ", must_change_password = ?";
        $params[] = $mustChange;

        // Allow secondary_roles changes for non-self edits or admin/landlord self-edits
        if (!$editingSelf || $canChangeOwnRoles) {
            $secondaryRoles = $this->parseSecondaryRolesFromUpdate($staff['role']);
            $secondaryRolesStr = !empty($secondaryRoles) ? implode(',', $secondaryRoles) : null;
            $sql .= ", secondary_roles = ?";
            $params[] = $secondaryRolesStr;
        }

        $sql .= " WHERE id = ?";
        $params[] = $id;
        Database::execute($sql, $params);

        if ($passwordChanged) {
            try {
                Database::execute("UPDATE users SET session_version = COALESCE(session_version, 0) + 1 WHERE id = ?", [$id]);
                if ($id === Auth::instance()->id()) {
                    $row = Database::fetch("SELECT session_version FROM users WHERE id = ?", [$id]);
                    if ($row) {
                        $_SESSION['session_version'] = (int)($row['session_version'] ?? 0);
                    }
                    \App\Core\Auth::regenerateSessionId();
                    \App\Core\Auth::rotateCsrfToken();
                }
            } catch (\Throwable $e) {
                // Older schema without session_version.
            }
        }

        if ($id === Auth::instance()->id()) {
            if ($language) {
                $_SESSION['_language'] = $language;
            } else {
                unset($_SESSION['_language']);
            }
        }

        log_activity('staff.updated', "Staff member '{$_POST['name']}' updated");
        flash('success', __('Staff updated successfully.'));
        redirect('/staff/' . $id);
    }

    private function parseSecondaryRolesFromUpdate(string $mainRole): array
    {
        $roles = $_POST['secondary_roles'] ?? [];
        if (!is_array($roles)) {
            return [];
        }
        $allowed = $this->validSecondaryRoles($mainRole);
        return array_values(array_intersect($roles, $allowed));
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $target = Database::fetch(
            "SELECT * FROM users WHERE id = ? AND role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$target) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($target));

        Database::execute("UPDATE users SET archived_at = NULL WHERE id = ? AND role IN ('admin','landlord','property_manager','maintenance')", [$id]);
        log_activity('staff.restored', "Staff member #{$id} restored");
        flash('success', __('Staff member restored successfully.'));
        redirect('/staff');
    }

    public function destroy(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $target = Database::fetch(
            "SELECT * FROM users WHERE id = ? AND archived_at IS NULL AND role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$target) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($target));

        if ($target['role'] === 'admin') {
            $adminCount = Database::fetch("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin' AND archived_at IS NULL AND id != ?", [$id]);
            if (!$adminCount || $adminCount['cnt'] === 0) {
                flash('error', __('Cannot archive the only active admin account.'));
                redirect('/staff/' . $id);
            }
        }

        // Check for conflicts: properties and tickets assigned to this staff member
        $properties = Database::fetchAll(
            "SELECT p.id, p.name, p.company_id, p.landlord_id, p.property_manager_id FROM properties p
             WHERE p.property_manager_id = ? AND p.archived_at IS NULL",
            [$id]
        );
        $tickets = Database::fetchAll(
            "SELECT t.id, t.subject, p.id as property_id, p.name as property_name,
                    p.company_id, p.landlord_id, p.property_manager_id
             FROM tickets t
             JOIN properties p ON p.id = t.property_id
             WHERE t.assigned_to = ? AND t.archived_at IS NULL AND t.status != 'closed'",
            [$id]
        );

        // If there are conflicts, show the conflict resolution modal
        if (!empty($properties) || !empty($tickets)) {
            $availableManagers = Database::fetchAll(
                "SELECT id, name, email, role, secondary_roles FROM users
                 WHERE (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', '')))
                 AND archived_at IS NULL AND id != ?
                 ORDER BY name",
                [$id]
            );

            // Managers who can already access each conflicting ticket's property.
            // The view adds the manager selected for a property reassignment
            // dynamically, since that assignment happens in the same form.
            $managerIds = array_column($availableManagers, 'id');
            $managerCompanyMap = [];
            if (!empty($managerIds)) {
                $placeholders = implode(',', array_fill(0, count($managerIds), '?'));
                $companyRows = Database::fetchAll(
                    "SELECT user_id, company_id FROM company_user WHERE user_id IN ({$placeholders})",
                    $managerIds
                );
                foreach ($companyRows as $row) {
                    $managerCompanyMap[(int)$row['user_id']][] = (int)$row['company_id'];
                }
            }

            $ticketAccess = [];
            $ticketProperty = [];
            $propertyTickets = [];
            foreach ($tickets as $ticket) {
                $ticketId = (string)$ticket['id'];
                $propertyId = (string)$ticket['property_id'];
                $ticketProperty[$ticketId] = $propertyId;
                $propertyTickets[$propertyId][] = $ticketId;

                $property = [
                    'company_id' => $ticket['company_id'],
                    'landlord_id' => $ticket['landlord_id'] ?? 0,
                    'property_manager_id' => $ticket['property_manager_id'],
                ];
                $ticketAccess[$ticketId] = [];
                foreach ($availableManagers as $manager) {
                    if (
                        user_can_access_property(
                            $manager,
                            $property,
                            $managerCompanyMap[(int)$manager['id']] ?? []
                        )
                    ) {
                        $ticketAccess[$ticketId][] = (string)$manager['id'];
                    }
                }
            }

            // Every available manager is a property manager, whether that is
            // their primary role or a secondary role, so all are valid for the
            // "assign all properties" dropdown.
            $allManagerIds = array_map(fn($m) => (string)$m['id'], $availableManagers);
            $commonPropertyManagers = $allManagerIds;

            // For tickets, only offer managers who can access every conflicting
            // ticket's property (access already accounts for secondary roles).
            $commonTicketManagers = $allManagerIds;
            foreach ($ticketAccess as $allowed) {
                $commonTicketManagers = array_values(array_intersect($commonTicketManagers, $allowed));
            }

            $view = new View();
            $view->layout('layouts/main', ['title' => __('Archive Staff Member')]);
            $view->render('staff/archive_conflict', compact(
                'target',
                'properties',
                'tickets',
                'availableManagers',
                'ticketAccess',
                'ticketProperty',
                'propertyTickets',
                'commonPropertyManagers',
                'commonTicketManagers'
            ));
            return;
        }

        // No conflicts, proceed with archiving
        Database::execute("UPDATE users SET archived_at = NOW() WHERE id = ?", [$id]);
        log_activity('staff.archived', "Staff member #{$id} archived");
        flash('success', __('Staff member archived successfully.'));
        redirect('/staff');
    }

    public function archiveWithResolution(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $target = Database::fetch(
            "SELECT * FROM users WHERE id = ? AND archived_at IS NULL AND role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$target) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($target));

        if ($target['role'] === 'admin') {
            $adminCount = Database::fetch("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin' AND archived_at IS NULL AND id != ?", [$id]);
            if (!$adminCount || $adminCount['cnt'] === 0) {
                flash('error', __('Cannot archive the only active admin account.'));
                redirect('/staff/' . $id);
            }
        }

        // Fetch current conflicts to validate against
        $properties = Database::fetchAll(
            "SELECT p.id FROM properties p WHERE p.property_manager_id = ? AND p.archived_at IS NULL",
            [$id]
        );
        $tickets = Database::fetchAll(
            "SELECT t.id, p.id as property_id, p.company_id, p.landlord_id, p.property_manager_id
             FROM tickets t
             JOIN properties p ON p.id = t.property_id
             WHERE t.assigned_to = ? AND t.archived_at IS NULL AND t.status != 'closed'",
            [$id]
        );

        // Managers that conflicts may be reassigned to (must match the form's list)
        $availableManagers = Database::fetchAll(
            "SELECT id, name, role, secondary_roles FROM users
             WHERE (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', '')))
             AND archived_at IS NULL AND id != ?",
            [$id]
        );
        $validManagerIds = [];
        $managersById = [];
        $managerNames = [];
        foreach ($availableManagers as $manager) {
            $validManagerIds[] = (string)$manager['id'];
            $managersById[(int)$manager['id']] = $manager;
            $managerNames[(string)$manager['id']] = $manager['name'];
        }

        $managerCompanyMap = [];
        if (!empty($availableManagers)) {
            $managerIds = array_column($availableManagers, 'id');
            $placeholders = implode(',', array_fill(0, count($managerIds), '?'));
            foreach (
                Database::fetchAll(
                    "SELECT user_id, company_id FROM company_user WHERE user_id IN ({$placeholders})",
                    $managerIds
                ) as $row
            ) {
                $managerCompanyMap[(int)$row['user_id']][] = (int)$row['company_id'];
            }
        }

        $propertyAssignments = is_array($_POST['property_assignments'] ?? null) ? $_POST['property_assignments'] : [];
        $ticketAssignments = is_array($_POST['ticket_assignments'] ?? null) ? $_POST['ticket_assignments'] : [];

        // Validate: every conflicting property needs a valid manager,
        // every conflicting ticket needs a valid manager or an explicit "unassign".
        $errorRedirect = '/staff/' . $id;
        $pendingByProperty = [];
        foreach ($properties as $prop) {
            $value = (string)($propertyAssignments[(string)$prop['id']] ?? '');
            if ($value === '' || !in_array($value, $validManagerIds, true)) {
                flash('error', __('Each property must be assigned to a property manager.'));
                redirect($errorRedirect);
            }
            $pendingByProperty[(int)$prop['id']] = (int)$value;
        }
        foreach ($tickets as $ticket) {
            $value = (string)($ticketAssignments[(string)$ticket['id']] ?? '');
            if ($value === 'unassign') {
                continue;
            }
            if ($value === '' || !in_array($value, $validManagerIds, true)) {
                flash('error', __('Each ticket must be assigned or explicitly unassigned.'));
                redirect($errorRedirect);
            }

            $assigneeId = (int)$value;
            $property = [
                'company_id' => $ticket['company_id'],
                'landlord_id' => $ticket['landlord_id'] ?? 0,
                'property_manager_id' => $ticket['property_manager_id'],
            ];
            $hasAccess = user_can_access_property(
                $managersById[$assigneeId],
                $property,
                $managerCompanyMap[$assigneeId] ?? []
            );
            // A property being reassigned to a manager in this same request
            // grants that manager access to its tickets.
            $isPendingManager = ($pendingByProperty[(int)$ticket['property_id']] ?? 0) === $assigneeId;
            if (!$hasAccess && !$isPendingManager) {
                flash('error', __('Each ticket must be assigned to a property manager with access to its property.'));
                redirect($errorRedirect);
            }
        }

        $actor = Auth::instance()->user();

        try {
            Database::beginTransaction();

            // Only touch properties/tickets that actually belong to this staff member
            foreach ($properties as $prop) {
                Database::execute(
                    "UPDATE properties SET property_manager_id = ?, updated_at = NOW() WHERE id = ? AND property_manager_id = ?",
                    [(int)$propertyAssignments[(string)$prop['id']], (int)$prop['id'], $id]
                );
            }
            foreach ($tickets as $ticket) {
                $value = (string)$ticketAssignments[(string)$ticket['id']];
                $assigneeId = $value === 'unassign' ? null : (int)$value;
                $changed = Database::execute(
                    "UPDATE tickets SET assigned_to = ?, updated_at = NOW() WHERE id = ? AND assigned_to = ?",
                    [$assigneeId, (int)$ticket['id'], $id]
                );
                if ($changed > 0) {
                    $assigneeKey = $assigneeId === null ? '' : (string)$assigneeId;
                    $assigneeName = $assigneeId === null
                        ? null
                        : (array_key_exists($assigneeKey, $managerNames)
                            ? $managerNames[$assigneeKey]
                            : 'Unknown');
                    Database::insert(
                        "INSERT INTO ticket_comments (ticket_id, user_id, body, is_system, created_at) VALUES (?, ?, ?, 1, NOW())",
                        [
                            (int)$ticket['id'],
                            $actor['id'],
                            ticket_assignment_comment_body($actor['name'], $assigneeName),
                        ]
                    );
                }
            }

            Database::execute("UPDATE users SET archived_at = NOW() WHERE id = ?", [$id]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('archiveWithResolution failed: ' . $e->getMessage());
            flash('error', __('Could not archive this staff member. No changes were made.'));
            redirect('/staff/' . $id);
        }

        log_activity('staff.archived', "Staff member #{$id} archived with conflict resolution");
        flash('success', __('Staff member archived successfully.'));
        redirect('/staff');
    }

    public function hardDelete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $target = Database::fetch(
            "SELECT * FROM users WHERE id = ? AND role IN ('admin','landlord','property_manager','maintenance')",
            [$id]
        );
        if (!$target) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::canManageUser($target));

        // Guard: never remove the last active admin.
        if ($target['role'] === 'admin') {
            $adminCount = Database::fetch("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin' AND archived_at IS NULL AND id != ?", [$id]);
            if (!$adminCount || $adminCount['cnt'] === 0) {
                flash('error', __('Cannot permanently delete the only active admin account.'));
                redirect('/staff');
            }
        }

        // Historical records need a surviving user to point at.
        $replacement = Database::fetch(
            "SELECT id FROM users WHERE role = 'admin' AND archived_at IS NULL AND id != ? ORDER BY id LIMIT 1",
            [$id]
        );
        if (!$replacement) {
            flash('error', __('Cannot permanently delete this staff member because no active admin is available to retain their records.'));
            redirect('/staff');
        }
        $replacementId = (int)$replacement['id'];

        try {
            Database::beginTransaction();

            // Nullable references.
            Database::execute("UPDATE properties SET property_manager_id = NULL WHERE property_manager_id = ?", [$id]);
            Database::execute("UPDATE tickets SET assigned_to = NULL WHERE assigned_to = ?", [$id]);
            Database::execute("UPDATE leases SET tenant_id = NULL WHERE tenant_id = ?", [$id]);

            // Required references are reassigned to a surviving admin.
            Database::execute("UPDATE properties SET landlord_id = ? WHERE landlord_id = ?", [$replacementId, $id]);
            Database::execute("UPDATE tickets SET tenant_id = ? WHERE tenant_id = ?", [$replacementId, $id]);
            Database::execute("UPDATE payments SET recorded_by = ? WHERE recorded_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE rent_period_exemptions SET marked_by = ? WHERE marked_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE leases SET uploaded_by = ? WHERE uploaded_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE ticket_comments SET user_id = ? WHERE user_id = ?", [$replacementId, $id]);
            Database::execute("UPDATE ticket_files SET uploaded_by = ? WHERE uploaded_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE documents SET uploaded_by = ? WHERE uploaded_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE resources SET created_by = ? WHERE created_by = ?", [$replacementId, $id]);
            Database::execute("UPDATE activity_logs SET user_id = ? WHERE user_id = ?", [$replacementId, $id]);

            // Rows that only make sense for the user themselves.
            Database::execute("DELETE FROM notifications WHERE user_id = ?", [$id]);
            Database::execute("DELETE FROM sessions WHERE user_id = ?", [$id]);
            Database::execute("DELETE FROM password_reset_tokens WHERE email = ?", [$target['email']]);
            Database::execute("DELETE FROM company_user WHERE user_id = ?", [$id]);

            Database::execute("DELETE FROM users WHERE id = ?", [$id]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('hardDelete failed: ' . $e->getMessage());
            flash('error', __('Could not permanently delete this staff member. No changes were made.'));
            redirect('/staff');
        }

        log_activity('staff.deleted', "Staff member '{$target['name']}' permanently deleted");
        flash('success', __('Staff member permanently deleted.'));
        redirect('/staff');
    }
}
