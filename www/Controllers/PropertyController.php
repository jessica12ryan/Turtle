<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Tenancy;
use App\Core\RentLedger;

class PropertyController
{
    private function ensureLandlordCompany(int $landlordId): int
    {
        $existing = Database::fetch(
            "SELECT cu.company_id FROM company_user cu WHERE cu.user_id = ? LIMIT 1",
            [$landlordId]
        );
        if ($existing) {
            return (int)$existing['company_id'];
        }
        $landlord = Database::fetch("SELECT name FROM users WHERE id = ?", [$landlordId]);
        $companyId = Database::insert(
            "INSERT INTO companies (name, created_at, updated_at) VALUES (?, NOW(), NOW())",
            [$landlord ? $landlord['name'] . '\'s Properties' : 'Properties']
        );
        Database::execute(
            "INSERT INTO company_user (company_id, user_id) VALUES (?, ?)",
            [$companyId, $landlordId]
        );
        return $companyId;
    }

    public function index(): void
    {
        $this->ensurePhotosTable();
        $auth = Auth::instance();
        $user = $auth->user();
        $canSeeArchived = can('properties.archive') || can('properties.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);

        $baseQuery = "p.*, u.name as landlord_name";
        if (is_staff_access_user($user)) {
            $baseQuery .= ",
                 " . Tenancy::tenantCountSql('p') . " as tenants_count,
                 (SELECT COUNT(*) FROM tickets WHERE property_id = p.id AND archived_at IS NULL) as tickets_count";
        }

        if (is_tenant_only_user($user)) {
            $properties = Database::fetchAll(
                "SELECT {$baseQuery} FROM properties p 
                 JOIN users u ON u.id = p.landlord_id
                 JOIN property_tenant pt ON pt.property_id = p.id 
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$auth->id()]
            );
        } elseif (is_admin_user($user)) {
            $archivedClause = $showArchived ? '' : ' AND p.archived_at IS NULL';
            $properties = Database::fetchAll(
                "SELECT {$baseQuery}, p.archived_at
                 FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE 1=1{$archivedClause}
                 ORDER BY p.archived_at IS NULL DESC, p.name"
            );
        } else {
            $archivedClause = $showArchived ? '' : ' AND p.archived_at IS NULL';
            [$scope, $params] = property_scope_sql($user, 'p');

            $properties = Database::fetchAll(
                "SELECT {$baseQuery}, p.archived_at
                 FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE {$scope}{$archivedClause}
                 ORDER BY p.archived_at IS NULL DESC, p.name",
                $params
            );
        }

        // A tenant with staff roles keeps their own active tenancy in the list
        // in addition to their staff-scoped properties.
        if (is_tenant_user($user) && !is_tenant_only_user($user)) {
            $seenIds = array_map(static fn($p) => (int)$p['id'], $properties);
            $own = Database::fetchAll(
                "SELECT {$baseQuery} FROM properties p
                 JOIN users u ON u.id = p.landlord_id
                 JOIN property_tenant pt ON pt.property_id = p.id
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$auth->id()]
            );
            foreach ($own as $property) {
                if (!in_array((int)$property['id'], $seenIds, true)) {
                    $properties[] = $property;
                }
            }
        }

        // Attach main photo to each property — only for visible properties (scoped)
        $photoMap = [];
        if (!empty($properties)) {
            $ids = array_column($properties, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $photoIds = Database::fetchAll(
                "SELECT property_id, id, file_path, original_name, mime_type FROM property_photos WHERE is_main = 1 AND property_id IN ({$placeholders})",
                $ids
            );
            foreach ($photoIds as $ph) {
                $photoMap[$ph['property_id']] = $ph;
            }
        }
        foreach ($properties as &$prop) {
            $prop['main_photo'] = $photoMap[$prop['id']] ?? null;

            $hasActiveTenants = ((int)($prop['tenants_count'] ?? 0) > 0) || is_tenant_only_user($user);
            $rentAmount = (float)($prop['rent_amount'] ?? 0);
            if ($hasActiveTenants && $rentAmount > 0) {
                $rentStatus = RentLedger::status((int)$prop['id'], $prop);
                $prop['rent_status'] = $rentStatus['status'] ?? null;
            } else {
                $prop['rent_status'] = null;
            }
        }
        unset($prop);

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($properties), '/properties', ['show_archived' => $showArchived ? '1' : '']);
        $properties = array_slice($properties, $pagination['offset'], $pagination['perPage']);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Properties']);
        $view->render('properties/index', compact('properties', 'showArchived', 'pagination'));
    }

    public function create(): void
    {
        $actor = Auth::instance()->user();
        if ($actor && has_role($actor, 'landlord') && !is_admin_user($actor)) {
            $landlords = Database::fetchAll(
                "SELECT id, name, email FROM users WHERE id = ? AND archived_at IS NULL",
                [(int)$actor['id']]
            );
        } else {
            $landlords = Database::fetchAll(
                "SELECT id, name, email FROM users WHERE (role = 'landlord' OR FIND_IN_SET('landlord', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) AND archived_at IS NULL ORDER BY name"
            );
        }

        $propertyManagers = Database::fetchAll(
            "SELECT id, name, email FROM users WHERE (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) AND archived_at IS NULL ORDER BY name"
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Add Property']);
        $view->render('properties/create', compact('landlords', 'propertyManagers'));
    }

    public function store(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'landlord_id' => 'required|exists:users,id',
            'property_manager_id' => 'required|exists:users,id',
            'name' => 'required|max:255',
            'address' => 'required|max:255',
            'apt_suite' => 'max:100',
            'city' => 'required|max:255',
            'province' => 'required|max:255',
            'postal_code' => 'required|max:20',
            'country' => 'required|max:2',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/create');
        }

        $actor = Auth::instance()->user();
        $landlordId = (int)$_POST['landlord_id'];
        if ($actor && has_role($actor, 'landlord') && !is_admin_user($actor)) {
            $landlordId = (int)$actor['id'];
        }

        $landlord = Database::fetch(
            "SELECT id FROM users WHERE id = ? AND archived_at IS NULL AND (role = 'landlord' OR FIND_IN_SET('landlord', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) LIMIT 1",
            [$landlordId]
        );
        $propertyManager = Database::fetch(
            "SELECT id FROM users WHERE id = ? AND archived_at IS NULL AND (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) LIMIT 1",
            [(int)$_POST['property_manager_id']]
        );
        if (!$landlord || !$propertyManager) {
            $errors = is_array($_SESSION['_errors'] ?? null) ? $_SESSION['_errors'] : [];
            if (!$landlord) {
                $errors['landlord_id'][] = __('Selected landlord is invalid.');
            }
            if (!$propertyManager) {
                $errors['property_manager_id'][] = __('Selected property manager is invalid.');
            }
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/create');
        }

        $companyId = $this->ensureLandlordCompany($landlordId);

        $rentAmount = !empty($_POST['rent_amount']) ? (float)$_POST['rent_amount'] : null;
        $rentDueDay = !empty($_POST['rent_due_day']) ? (int)$_POST['rent_due_day'] : null;

        $heatingType = !empty($_POST['heating_type']) ? $_POST['heating_type'] : null;
        $securityDeposit = !empty($_POST['security_deposit']) ? (float)$_POST['security_deposit'] : null;

        $propertyId = Database::insert(
            "INSERT INTO properties (landlord_id, company_id, property_manager_id, name, address, apt_suite, city, province, postal_code, country, rent_amount, rent_due_day, heating_type, security_deposit, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [$landlordId, $companyId, (int)$_POST['property_manager_id'], $_POST['name'], $_POST['address'] ?? '', $_POST['apt_suite'] ?? '', $_POST['city'] ?? '', $_POST['province'] ?? '', $_POST['postal_code'] ?? '', $_POST['country'] ?? 'CA', $rentAmount, $rentDueDay, $heatingType, $securityDeposit]
        );

        log_activity('property.created', "Property '{$_POST['name']}' created");
        flash('success', __('Property created successfully.'));
        redirect('/properties/' . $propertyId);
    }

    public function show(int $id): void
    {
        $property = Database::fetch(
            "SELECT p.*, l.name as landlord_name, pm.name as property_manager_name FROM properties p JOIN users l ON l.id = p.landlord_id LEFT JOIN users pm ON pm.id = p.property_manager_id WHERE p.id = ?",
            [$id]
        );
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::property($id));

        try {
            $tenants = Database::fetchAll(
                "SELECT u.*, pt.id as property_tenant_id, pt.is_main_tenant, pt.assigned_at, pt.lease_type FROM users u 
                 JOIN property_tenant pt ON pt.tenant_id = u.id 
                 WHERE pt.property_id = ? AND pt.moved_out_at IS NULL AND u.archived_at IS NULL",
                [$id]
            );
        } catch (\Throwable $e) {
            $tenants = Database::fetchAll(
                "SELECT u.*, pt.id as property_tenant_id, pt.is_main_tenant, pt.assigned_at FROM users u 
                 JOIN property_tenant pt ON pt.tenant_id = u.id 
                 WHERE pt.property_id = ? AND pt.moved_out_at IS NULL AND u.archived_at IS NULL",
                [$id]
            );
        }

        $leases = Database::fetchAll(
            "SELECT l.*, (SELECT COUNT(*) FROM documents WHERE documentable_type = 'lease' AND documentable_id = l.id AND archived_at IS NULL) as documents_count 
             FROM leases l WHERE l.property_id = ? AND l.archived_at IS NULL ORDER BY l.created_at DESC",
            [$id]
        );

        $tickets = Database::fetchAll(
            "SELECT t.*, u.name as tenant_name FROM tickets t 
             JOIN users u ON u.id = t.tenant_id 
             WHERE t.property_id = ? AND t.archived_at IS NULL 
             ORDER BY t.created_at DESC LIMIT 10",
            [$id]
        );

        $photos = Database::fetchAll(
            "SELECT * FROM property_photos WHERE property_id = ? ORDER BY is_main DESC, sort_order ASC, created_at ASC, id ASC",
            [$id]
        );

        $payments = Database::fetchAll(
            "SELECT p.*, COALESCE(p.tenant_name_snapshot, u.name) as tenant_name, r.name as recorded_by_name
             FROM payments p
             LEFT JOIN property_tenant pt ON pt.id = p.property_tenant_id
             LEFT JOIN users u ON u.id = pt.tenant_id
             JOIN users r ON r.id = p.recorded_by
             WHERE p.property_id = ?
             ORDER BY p.payment_date DESC",
            [$id]
        );
        $lastRentPayment = null;
        foreach ($payments as $p) {
            if (!empty($p['archived_at']) || !empty($p['is_security_deposit'])) {
                continue;
            }
            $lastRentPayment = $p;
            break;
        }

        // Extract main tenant's lease type for Property Details display
        $mainTenantLeaseType = null;
        foreach ($tenants as $t) {
            if (!empty($t['is_main_tenant'])) {
                $mainTenantLeaseType = $t['lease_type'] ?? null;
                break;
            }
        }

        // Status and the payment form's default both use defined pay periods.
        $status = RentLedger::status($id, $property);
        $dueDay = RentLedger::dueDay($property);
        $mainTenantId = 0;
        foreach ($tenants as $tenant) {
            if (!empty($tenant['is_main_tenant'])) {
                $mainTenantId = (int) $tenant['property_tenant_id'];
                break;
            }
        }
        if ($mainTenantId === 0 && $tenants !== []) {
            $mainTenantId = (int) $tenants[0]['property_tenant_id'];
        }
        $defaultPeriod = $mainTenantId > 0
            ? RentLedger::defaultPeriod($id, $property, $mainTenantId)
            : \App\Core\RentPeriod::forDate(date('Y-m-d'), $dueDay);

        $view = new View();
        $view->layout('layouts/main', ['title' => $property['name']]);
        $periods = RentLedger::periods($id, $property);
        $hasActiveTenant = RentLedger::activeTenancy($id) !== null;
        $canManageProperty = Access::staffProperty($id);
        $user = Auth::instance()->user() ?? [];
        $canViewDocuments = can('leases.access');
        $roles = effective_roles($user);
        $isMaintenanceOnly = in_array('maintenance', $roles, true) && count($roles) === 1;
        $view->render('properties/show', compact('property', 'tenants', 'leases', 'tickets', 'photos', 'payments', 'lastRentPayment', 'status', 'periods', 'dueDay', 'defaultPeriod', 'mainTenantId', 'mainTenantLeaseType', 'hasActiveTenant', 'canManageProperty', 'canViewDocuments', 'isMaintenanceOnly', 'user'));
    }

    public function edit(int $id): void
    {
        $property = Database::fetch("SELECT * FROM properties WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffProperty($id));

        $actor = Auth::instance()->user();
        if ($actor && has_role($actor, 'landlord') && !is_admin_user($actor)) {
            $landlords = Database::fetchAll(
                "SELECT id, name, email FROM users WHERE id = ? AND archived_at IS NULL",
                [(int)$actor['id']]
            );
        } else {
            $landlords = Database::fetchAll(
                "SELECT id, name, email FROM users WHERE (role = 'landlord' OR FIND_IN_SET('landlord', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) AND archived_at IS NULL ORDER BY name"
            );
        }

        $propertyManagers = Database::fetchAll(
            "SELECT id, name, email FROM users WHERE (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) AND archived_at IS NULL ORDER BY name"
        );

        $photos = Database::fetchAll(
            "SELECT * FROM property_photos WHERE property_id = ? ORDER BY is_main DESC, sort_order ASC, created_at ASC, id ASC",
            [$id]
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Edit Property']);
        $view->render('properties/edit', compact('property', 'landlords', 'propertyManagers', 'photos'));
    }

    public function update(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($id));

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'landlord_id' => 'required|exists:users,id',
            'property_manager_id' => 'required|exists:users,id',
            'name' => 'required|max:255',
            'address' => 'required|max:255',
            'apt_suite' => 'max:100',
            'city' => 'required|max:255',
            'province' => 'required|max:255',
            'postal_code' => 'required|max:20',
            'country' => 'required|max:2',
            'ad_description' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/' . $id . '/edit');
        }

        $actor = Auth::instance()->user();
        $landlordId = (int)$_POST['landlord_id'];
        if ($actor && has_role($actor, 'landlord') && !is_admin_user($actor)) {
            $landlordId = (int)$actor['id'];
        }

        $landlord = Database::fetch(
            "SELECT id FROM users WHERE id = ? AND archived_at IS NULL AND (role = 'landlord' OR FIND_IN_SET('landlord', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) LIMIT 1",
            [$landlordId]
        );
        $propertyManager = Database::fetch(
            "SELECT id FROM users WHERE id = ? AND archived_at IS NULL AND (role = 'property_manager' OR FIND_IN_SET('property_manager', REPLACE(COALESCE(secondary_roles, ''), ' ', ''))) LIMIT 1",
            [(int)$_POST['property_manager_id']]
        );
        if (!$landlord || !$propertyManager) {
            $errors = is_array($_SESSION['_errors'] ?? null) ? $_SESSION['_errors'] : [];
            if (!$landlord) {
                $errors['landlord_id'][] = __('Selected landlord is invalid.');
            }
            if (!$propertyManager) {
                $errors['property_manager_id'][] = __('Selected property manager is invalid.');
            }
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/' . $id . '/edit');
        }

        $companyId = $this->ensureLandlordCompany($landlordId);

        $rentAmount = !empty($_POST['rent_amount']) ? (float)$_POST['rent_amount'] : null;
        $rentDueDay = !empty($_POST['rent_due_day']) ? (int)$_POST['rent_due_day'] : null;

        $heatingType = !empty($_POST['heating_type']) ? $_POST['heating_type'] : null;
        $securityDeposit = !empty($_POST['security_deposit']) ? (float)$_POST['security_deposit'] : null;

        Database::execute(
            "UPDATE properties SET landlord_id = ?, company_id = ?, property_manager_id = ?, name = ?, address = ?, apt_suite = ?, city = ?, province = ?, postal_code = ?, country = ?, rent_amount = ?, rent_due_day = ?, heating_type = ?, security_deposit = ?, ad_description = ?, updated_at = NOW() WHERE id = ?",
            [$landlordId, $companyId, (int)$_POST['property_manager_id'], $_POST['name'], $_POST['address'] ?? '', $_POST['apt_suite'] ?? '', $_POST['city'] ?? '', $_POST['province'] ?? '', $_POST['postal_code'] ?? '', $_POST['country'] ?? 'CA', $rentAmount, $rentDueDay, $heatingType, $securityDeposit, trim((string)($_POST['ad_description'] ?? '')) !== '' ? trim((string)$_POST['ad_description']) : null, $id]
        );

        log_activity('property.updated', "Property '{$_POST['name']}' updated");
        flash('success', __('Property updated successfully.'));
        redirect('/properties/' . $id);
    }

    public function toggleListed(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $property = Database::fetch("SELECT id, name, listed FROM properties WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$property) {
            flash('error', __('Property not found.'));
            redirect('/properties');
        }
        Access::require(Access::staffProperty($id));

        $newListed = $property['listed'] ? 0 : 1;
        Database::execute("UPDATE properties SET listed = ?, updated_at = NOW() WHERE id = ?", [$newListed, $id]);

        $action = $newListed ? 'listed' : 'unlisted';
        log_activity("property.{$action}", "Property '{$property['name']}' {$action}");
        flash('success', $newListed ? __('Property listed for applications.') : __('Property unlisted from applications.'));
        redirect('/properties/' . $id);
    }

    private function ensurePhotosTable(): void
    {
        try {
            Database::query("SELECT 1 FROM property_photos LIMIT 1");
        } catch (\Throwable $e) {
            Database::query("CREATE TABLE IF NOT EXISTS property_photos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                property_id INT NOT NULL,
                file_path VARCHAR(500) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                mime_type VARCHAR(100) DEFAULT '',
                is_main TINYINT(1) DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
                INDEX idx_property (property_id),
                INDEX idx_main (property_id, is_main),
                INDEX idx_sort (property_id, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    }

    private function getPhotoUploadDir(int $propertyId): array
    {
        $dir = base_path('storage/uploads/property_photos/' . $propertyId);

        if (is_dir($dir) && is_writable($dir)) {
            return ['dir' => $dir, 'prefix' => 'storage/uploads/property_photos'];
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        // Ownership is managed by the deployment (www-data on Debian, apache
        // on Alpine); the application must not shell out to platform-specific
        // chown/chmod commands. Loosen permissions only if the inherited mode
        // prevents the web server from writing.
        if (is_dir($dir) && !is_writable($dir)) {
            @chmod($dir, 0775);
        }
        if (is_dir($dir) && is_writable($dir)) {
            return ['dir' => $dir, 'prefix' => 'storage/uploads/property_photos'];
        }
        return ['dir' => '', 'prefix' => ''];
    }

    public function uploadPhoto(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Invalid form token.']);
            return;
        }
        $this->ensurePhotosTable();
        $property = Database::fetch("SELECT id, name FROM properties WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$property) {
            http_response_code(404);
            echo json_encode(['error' => 'Property not found.']);
            return;
        }
        Access::require(Access::staffProperty($id));

        header('Content-Type: application/json');

        if (empty($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['error' => 'No valid photo uploaded.']);
            return;
        }

        // Trust the file on disk, not the client-reported size.
        $actualSize = @filesize($_FILES['photo']['tmp_name']);
        if ($actualSize === false || $actualSize > 5 * 1024 * 1024) {
            http_response_code(413);
            echo json_encode(['error' => 'Photo must be smaller than 5 MB.']);
            return;
        }

        $prepared = prepare_image_upload($_FILES['photo']);
        if ($prepared === null) {
            http_response_code(400);
            echo json_encode(['error' => 'Only JPG, PNG, GIF, WebP, and HEIC images are allowed.']);
            return;
        }
        $type = $prepared['mime'];

        $loc = $this->getPhotoUploadDir($id);
        if (!$loc['dir']) {
            http_response_code(500);
            echo json_encode(['error' => 'Upload directory is not writable.']);
            return;
        }

        // Extension comes from the detected MIME type, never from the client's
        // filename (a polyglot named "photo.php" must not be stored as PHP).
        $storedName = uniqid() . '.' . $prepared['ext'];
        $destPath = $loc['dir'] . '/' . $storedName;

        if (!store_image_upload($prepared, $destPath)) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save photo.']);
            return;
        }

        $existingPhotos = Database::fetch("SELECT COUNT(*) as cnt, COALESCE(MAX(sort_order), -1) + 1 AS next_order FROM property_photos WHERE property_id = ?", [$id]);
        $isMain = ($existingPhotos && (int)$existingPhotos['cnt'] === 0) ? 1 : 0;
        $sortOrder = (int) ($existingPhotos['next_order'] ?? 0);

        $photoId = Database::insert(
            "INSERT INTO property_photos (property_id, file_path, original_name, mime_type, is_main, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$id, $loc['prefix'] . '/' . $id . '/' . $storedName, $_FILES['photo']['name'], $type, $isMain, $sortOrder]
        );

        echo json_encode([
            'id' => $photoId,
            'original_name' => $_FILES['photo']['name'],
            'url' => '/properties/' . $id . '/photos/' . $photoId,
        ]);
    }

    /** AJAX requests from the photo manager get JSON instead of a redirect. */
    private function wantsJson(): bool
    {
        $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $requestedWith === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }

    public function setMainPhoto(int $id, int $photoId): void
    {
        $json = $this->wantsJson();
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            if ($json) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Invalid form token.']);
                return;
            }
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($id));
        $this->ensurePhotosTable();
        $photo = Database::fetch("SELECT id FROM property_photos WHERE id = ? AND property_id = ?", [$photoId, $id]);
        if ($photo === null) {
            if ($json) {
                http_response_code(404);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Photo not found.']);
                return;
            }
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Database::execute("UPDATE property_photos SET is_main = 0 WHERE property_id = ?", [$id]);
        Database::execute("UPDATE property_photos SET is_main = 1 WHERE id = ? AND property_id = ?", [$photoId, $id]);
        log_activity('property.photo_main', "Photo #{$photoId} set as main for property #{$id}");
        if ($json) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'photo_id' => $photoId]);
            return;
        }
        flash('success', __('Main photo updated.'));
        redirect('/properties/' . $id . '/edit');
    }

    /** Persist a new display order. The main photo is kept first by the ORDER BY. */
    public function reorderPhotos(int $id): void
    {
        header('Content-Type: application/json');

        $payload = json_decode((string) file_get_contents('php://input'), true);
        $token = is_array($payload) ? (string) ($payload['_csrf'] ?? '') : '';
        if (!verify_csrf($token)) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid form token.']);
            return;
        }

        Access::require(Access::staffProperty($id));
        $this->ensurePhotosTable();

        $submitted = is_array($payload) ? ($payload['ids'] ?? null) : null;
        if (!is_array($submitted)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid photo order.']);
            return;
        }

        $orderedIds = array_values(array_map('intval', $submitted));
        if (
            $orderedIds === [] || min($orderedIds) < 1
            || count(array_unique($orderedIds)) !== count($orderedIds)
        ) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid photo order.']);
            return;
        }

        $rows = Database::fetchAll("SELECT id FROM property_photos WHERE property_id = ?", [$id]);
        $existingIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $checkSubmitted = $orderedIds;
        sort($checkSubmitted);
        sort($existingIds);
        if ($checkSubmitted !== $existingIds) {
            http_response_code(400);
            echo json_encode(['error' => 'Photos do not belong to this property.']);
            return;
        }

        Database::beginTransaction();
        try {
            foreach ($orderedIds as $position => $photoId) {
                Database::execute(
                    "UPDATE property_photos SET sort_order = ? WHERE id = ? AND property_id = ?",
                    [$position, $photoId, $id]
                );
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            http_response_code(500);
            echo json_encode(['error' => 'Could not reorder photos.']);
            return;
        }

        log_activity('property.photos_reordered', "Photos reordered for property #{$id}");
        echo json_encode(['success' => true]);
    }

    public function deletePhoto(int $id, int $photoId): void
    {
        $json = $this->wantsJson();
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            if ($json) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Invalid form token.']);
                return;
            }
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($id));
        $this->ensurePhotosTable();
        $photo = Database::fetch("SELECT * FROM property_photos WHERE id = ? AND property_id = ?", [$photoId, $id]);
        if ($photo) {
            $realFull = resolve_secure_path((string)($photo['file_path'] ?? ''), base_path('storage/uploads/property_photos'));
            if ($realFull !== null) {
                @unlink($realFull);
            }
            Database::execute("DELETE FROM property_photos WHERE id = ?", [$photoId]);
        }
        log_activity('property.photo_deleted', "Photo #{$photoId} deleted from property #{$id}");
        if ($json) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'photo_id' => $photoId]);
            return;
        }
        flash('success', __('Photo deleted.'));
        redirect('/properties/' . $id . '/edit');
    }

    public function servePhoto(int $id, int $photoId): void
    {
        Access::require(Access::property($id) && Access::photo($photoId));
        $this->ensurePhotosTable();
        $photo = Database::fetch("SELECT * FROM property_photos WHERE id = ? AND property_id = ?", [$photoId, $id]);
        if (!$photo) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $realFull = resolve_secure_path((string)($photo['file_path'] ?? ''), base_path('storage/uploads/property_photos'));
        if ($realFull === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($realFull)));
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif'];
        if (!in_array($mime, $allowed, true)) {
            $mime = 'application/octet-stream';
        }
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($realFull));
        header('Cache-Control: max-age=86400');
        readfile($realFull);
        exit;
    }

    public function downloadPhoto(int $id, int $photoId): void
    {
        Access::require(Access::property($id) && Access::photo($photoId));
        $this->ensurePhotosTable();
        $photo = Database::fetch("SELECT * FROM property_photos WHERE id = ? AND property_id = ?", [$photoId, $id]);
        if (!$photo) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $realFull = resolve_secure_path((string)($photo['file_path'] ?? ''), base_path('storage/uploads/property_photos'));
        if ($realFull === null) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($realFull)));
        if ($mime === '' || str_contains($mime, "\r") || str_contains($mime, "\n")) {
            $mime = 'application/octet-stream';
        }
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . sanitize_filename((string)($photo['original_name'] ?? basename($realFull))) . '"');
        header('Content-Length: ' . (string)filesize($realFull));
        readfile($realFull);
        exit;
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $property = Database::fetch("SELECT id, name, archived_batch FROM properties WHERE id = ?", [$id]);
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffProperty($id));

        $batch = $property['archived_batch'] ?? null;
        if (!$batch) {
            // Legacy archives have no batch marker. Restoring them wholesale
            // would re-open links that ended years ago, so only the property
            // itself is re-activated.
            Database::execute("UPDATE properties SET archived_at = NULL WHERE id = ?", [$id]);
            log_activity('property.restored', "Property '{$property['name']}' restored (legacy archive)");
            flash('success', __('Property restored. Related records from this legacy archive were left unchanged.'));
            redirect('/properties');
        }

        $skipped = 0;
        $links = Database::fetchAll(
            "SELECT tenant_id FROM property_tenant
             WHERE property_id = ? AND moved_out_at IS NOT NULL AND archived_batch = ?",
            [$id, $batch]
        );
        foreach ($links as $link) {
            $tenantId = (int)$link['tenant_id'];
            // A tenant who has since moved to another property must not gain a
            // second active link by restoring this historical one.
            $elsewhere = Database::fetch(
                "SELECT 1 FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL AND property_id != ?",
                [$tenantId, $id]
            );
            if ($elsewhere) {
                $skipped++;
                continue;
            }
            Database::execute(
                "UPDATE property_tenant SET moved_out_at = NULL, archived_batch = NULL, updated_at = NOW()
                 WHERE property_id = ? AND tenant_id = ? AND archived_batch = ?",
                [$id, $tenantId, $batch]
            );
            $stillActive = Database::fetch(
                "SELECT 1 FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL",
                [$tenantId]
            );
            if ($stillActive) {
                Database::execute("UPDATE users SET archived_at = NULL WHERE id = ?", [$tenantId]);
            }
        }

        Database::execute(
            "UPDATE leases SET archived_at = NULL, archived_batch = NULL WHERE archived_batch = ?",
            [$batch]
        );
        Database::execute(
            "UPDATE tickets SET archived_at = NULL, archived_batch = NULL, closed_at = CASE WHEN status = 'closed' THEN NOW() ELSE NULL END, updated_at = NOW() WHERE archived_batch = ?",
            [$batch]
        );
        Database::execute(
            "UPDATE payments SET archived_at = NULL, archived_batch = NULL WHERE archived_batch = ?",
            [$batch]
        );
        Database::execute(
            "UPDATE preventive_maintenance_items SET archived_at = NULL, archived_batch = NULL WHERE archived_batch = ?",
            [$batch]
        );
        Database::execute(
            "UPDATE properties SET archived_at = NULL, archived_batch = NULL WHERE id = ?",
            [$id]
        );

        log_activity('property.restored', "Property '{$property['name']}' restored");
        $message = __('Property restored successfully. Related tenants, leases, and tickets have also been restored.');
        if ($skipped > 0) {
            $message .= ' ' . __('Some historical tenancies were left archived because those tenants are assigned elsewhere.');
        }
        flash('success', $message);
        redirect('/properties');
    }

    public function destroy(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $property = Database::fetch("SELECT id, name FROM properties WHERE id = ?", [$id]);
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffProperty($id));

        // Tag every row touched by this archive so a later restore can undo
        // exactly this operation instead of every historical move-out.
        $batch = bin2hex(random_bytes(16));

        Database::execute(
            "UPDATE properties SET archived_at = NOW(), archived_batch = ? WHERE id = ?",
            [$batch, $id]
        );

        // Cascade archive to related records
        $tenantIds = Database::fetchAll("SELECT tenant_id FROM property_tenant WHERE property_id = ? AND moved_out_at IS NULL", [$id]);
        foreach ($tenantIds as $t) {
            Database::execute(
                "UPDATE property_tenant SET moved_out_at = NOW(), archived_batch = ?, updated_at = NOW() WHERE property_id = ? AND tenant_id = ? AND moved_out_at IS NULL",
                [$batch, $id, $t['tenant_id']]
            );
            $tenantUser = Database::fetch("SELECT id, role, secondary_roles FROM users WHERE id = ?", [$t['tenant_id']]);
            if ($tenantUser && is_tenant_only_user($tenantUser)) {
                Database::execute("UPDATE users SET archived_at = NOW() WHERE id = ?", [$t['tenant_id']]);
            }
        }
        Database::execute(
            "UPDATE leases SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND archived_at IS NULL",
            [$batch, $id]
        );
        Database::execute(
            "UPDATE tickets SET archived_at = NOW(), archived_batch = ?, status = 'closed', closed_at = COALESCE(closed_at, NOW()), updated_at = NOW() WHERE property_id = ? AND archived_at IS NULL",
            [$batch, $id]
        );
        Database::execute(
            "UPDATE payments SET archived_at = NOW(), archived_batch = ?
             WHERE property_id = ? AND archived_at IS NULL",
            [$batch, $id]
        );
        Database::execute(
            "UPDATE preventive_maintenance_items SET archived_at = NOW(), archived_batch = ? WHERE property_id = ? AND archived_at IS NULL",
            [$batch, $id]
        );

        log_activity('property.archived', "Property '{$property['name']}' archived");
        flash('success', __('Property archived successfully. Related tenants, leases, and tickets have also been archived.'));
        redirect('/properties');
    }

    public function hardDelete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $property = Database::fetch("SELECT id, name FROM properties WHERE id = ?", [$id]);
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffProperty($id));

        $photoFiles = Database::fetchAll("SELECT file_path FROM property_photos WHERE property_id = ?", [$id]);
        $leaseIds = array_map(static fn($row) => (int)$row['id'], Database::fetchAll("SELECT id FROM leases WHERE property_id = ?", [$id]));
        $ticketIds = array_map(static fn($row) => (int)$row['id'], Database::fetchAll("SELECT id FROM tickets WHERE property_id = ?", [$id]));

        $documentFiles = Database::fetchAll(
            "SELECT file_path FROM documents WHERE documentable_type = 'property' AND documentable_id = ?",
            [$id]
        );
        if ($leaseIds !== []) {
            $leasePlaceholders = implode(',', array_fill(0, count($leaseIds), '?'));
            $leaseDocs = Database::fetchAll(
                "SELECT file_path FROM documents WHERE documentable_type = 'lease' AND documentable_id IN ($leasePlaceholders)",
                $leaseIds
            );
            $documentFiles = array_merge($documentFiles, $leaseDocs);
        }

        $ticketFiles = [];
        if ($ticketIds !== []) {
            $ticketPlaceholders = implode(',', array_fill(0, count($ticketIds), '?'));
            $ticketFiles = Database::fetchAll(
                "SELECT file_path FROM ticket_files WHERE ticket_id IN ($ticketPlaceholders)",
                $ticketIds
            );
        }

        $uploadsBase = realpath(base_path('storage/uploads'));

        try {
            Database::beginTransaction();
            // Related leases, tickets, property_tenant rows and their children
            // are removed by ON DELETE CASCADE.
            if ($leaseIds !== []) {
                $leasePlaceholders = implode(',', array_fill(0, count($leaseIds), '?'));
                Database::execute("DELETE FROM documents WHERE documentable_type = 'lease' AND documentable_id IN ($leasePlaceholders)", $leaseIds);
            }
            Database::execute("DELETE FROM property_photos WHERE property_id = ?", [$id]);
            Database::execute("DELETE FROM documents WHERE documentable_type = 'property' AND documentable_id = ?", [$id]);
            Database::execute("DELETE FROM properties WHERE id = ?", [$id]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('property hardDelete failed: ' . $e->getMessage());
            flash('error', __('Could not permanently delete this property. No changes were made.'));
            redirect('/properties?show_archived=1');
        }

        foreach (array_merge($photoFiles, $documentFiles, $ticketFiles) as $file) {
            $path = (string)($file['file_path'] ?? '');
            if ($path === '') {
                continue;
            }
            $full = resolve_secure_path($path, base_path('storage/uploads'));
            if ($full === null && $uploadsBase !== false) {
                $candidate = base_path(ltrim($path, '/'));
                $real = realpath($candidate);
                if ($real !== false && str_starts_with($real, rtrim($uploadsBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                    $full = $real;
                }
            }
            if ($full !== null && is_file($full)) {
                @unlink($full);
            }
        }

        log_activity('property.deleted', "Property '{$property['name']}' permanently deleted");
        flash('success', __('Property permanently deleted.'));
        redirect('/properties?show_archived=1');
    }
}
