<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;

class ApplicationController
{
    public function create(): void
    {
        $settings = $this->getSettings();
        if ($settings['enabled'] !== '1') {
            $view = new View();
            $view->layout('layouts/guest', ['title' => __('Tenancy Application')]);
            $view->render('applications/disabled');
            return;
        }

        $properties = Database::fetchAll(
            "SELECT id, name, address, city, province FROM properties 
             WHERE archived_at IS NULL AND listed = 1
             ORDER BY name"
        );

        $view = new View();
        $view->layout('layouts/guest', ['title' => __('Tenancy Application')]);
        $view->render('applications/create', [
            'properties' => $properties,
            'notes' => $settings['notes'] ?? '',
        ]);
    }

    public function store(): void
    {
        $uploaded = [];
        try {
            $settings = $this->getSettings();
            if ($settings['enabled'] !== '1') {
                $view = new View();
                $view->layout('layouts/guest', ['title' => __('Tenancy Application')]);
                $view->render('applications/disabled');
                return;
            }

            if (!verify_csrf($_POST['_csrf'] ?? '')) {
                flash('error', __('Invalid form token. Please try again.'));
                redirect('/applications/create');
            }

            $this->ensureTable();

            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            if (auth_rate_limit_exceeded('application:ip:' . $ip, 10, 900)) {
                flash('error', __('Too many applications submitted. Please try again later.'));
                redirect('/applications/create');
            }

            $propertyId = !empty($_POST['property_id']) ? (int)$_POST['property_id'] : null;
            if (!$propertyId) {
                flash('error', __('Please select a property.'));
                redirect('/applications/create');
            }
            $listed = Database::fetch("SELECT listed FROM properties WHERE id = ? AND archived_at IS NULL", [$propertyId]);
            if (!$listed || !$listed['listed']) {
                flash('error', __('Selected property is not available.'));
                redirect('/applications/create');
            }

            // Honeypot: bots fill every field, people never see this one.
            if (!empty($_POST['website'])) {
                redirect('/applications/thank-you');
            }

            $errors = $this->validateApplication($_POST);
            if ($errors !== []) {
                flash('error', implode(' ', $errors));
                redirect('/applications/create');
            }

            // Uploads happen only after all validation passes, so rejected
            // submissions never leave orphaned files behind.
            $uploaded = $this->handlePhotoUploads();
            $data = $this->buildData();

            $json = json_encode($data, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                $this->deleteUploadedPhotos($uploaded);
                \App\Core\Logger::error('Application submission failed: json_encode error: ' . json_last_error_msg());
                flash('error', __('Submission failed. Please try again.'));
                redirect('/applications/create');
            }

            $id = Database::insert(
                "INSERT INTO tenant_applications (property_id, status, data, notes, created_at, updated_at) VALUES (?, 'new', ?, '', NOW(), NOW())",
                [$propertyId, $json]
            );

            log_activity('application.created', "Tenancy application #{$id} submitted");
            auth_rate_limit_hit('application:ip:' . $ip, 900);
            $this->notifyNewApplication($id, $propertyId);
            flash('success', __('Your application has been submitted successfully. We will be in touch.'));
            redirect('/applications/thank-you');
        } catch (\Throwable $e) {
            $this->deleteUploadedPhotos($uploaded);
            \App\Core\Logger::error('Application submission failed: ' . get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            flash('error', __('Submission failed. Please try again.'));
            redirect('/applications/create');
        }
    }

    /** Notify the applicant property's team (manager, else landlord). */
    private function notifyNewApplication(int $applicationId, int $propertyId): void
    {
        $property = Database::fetch("SELECT name FROM properties WHERE id = ?", [$propertyId]);
        $propertyName = (string) ($property['name'] ?? __('Property'));
        $data = __('New Application') . ': ' . $propertyName;
        $url = site_url() . '/applications/' . $applicationId;

        foreach (propertyNotificationRecipients($propertyId, 'new_application', 'inapp') as $user) {
            notifyInAppResolved($user, 'new_application', $data, 'new_application');
        }
        foreach (propertyNotificationRecipients($propertyId, 'new_application', 'email') as $user) {
            try {
                \App\Core\Mailer::sendTemplate(
                    (string) $user['email'],
                    __('New Application') . ': ' . $propertyName,
                    'Hello ' . h($user['name']) . ',',
                    __('A new tenancy application was submitted for') . ' <strong>' . h($propertyName) . '</strong>.',
                    $url,
                    __('View Application')
                );
            } catch (\Throwable $e) {
                \App\Core\Logger::error('New application email failed: ' . $e->getMessage());
            }
        }
    }

    public function thankYou(): void
    {
        $view = new View();
        $view->layout('layouts/guest', ['title' => __('Application Submitted')]);
        $view->render('applications/thank-you');
    }

    public function index(): void
    {
        $canSeeArchived = can('applications.archive') || can('applications.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $showApproved = !empty($_GET['show_approved']);
        $showRejected = !empty($_GET['show_rejected']);
        $archivedClause = $showArchived ? '' : ' AND a.archived_at IS NULL';
        $approvedClause = $showApproved ? '' : " AND a.status != 'accepted'";
        $rejectedClause = $showRejected ? '' : " AND a.status != 'rejected'";

        try {
            $this->ensureTable();

            $user = Auth::instance()->user();
            $scopeClause = '';
            $params = [];
            if (!is_admin_user($user)) {
                [$scopeSql, $params] = property_scope_sql($user, 'p');
                $scopeClause = ' AND ' . $scopeSql;
            }

            $applications = Database::fetchAll(
                "SELECT a.*, p.name as property_name 
                 FROM tenant_applications a 
                 LEFT JOIN properties p ON p.id = a.property_id 
                 WHERE 1=1{$archivedClause}{$approvedClause}{$rejectedClause}{$scopeClause}
                 ORDER BY a.created_at DESC",
                $params
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('ApplicationController@index: ' . $e->getMessage());
            $applications = [];
        }

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($applications), '/applications', [
            'show_archived' => $showArchived ? '1' : '',
            'show_approved' => $showApproved ? '1' : '',
            'show_rejected' => $showRejected ? '1' : '',
        ]);
        $applications = array_slice($applications, $pagination['offset'], $pagination['perPage']);

        $dnrMatchesByAppId = [];
        $dnrMatchMode = application_dnr_match_mode();
        if ($dnrMatchMode !== 'off' && $applications !== []) {
            try {
                $dnrEntries = Database::fetchAll("SELECT id, name FROM do_not_rent_entries WHERE name <> '' ORDER BY name ASC");
            } catch (\Throwable $e) {
                \App\Core\Logger::error('ApplicationController@index DNR lookup: ' . $e->getMessage());
                $dnrEntries = [];
            }

            if ($dnrEntries !== []) {
                foreach ($applications as $app) {
                    $data = json_decode((string)($app['data'] ?? ''), true);
                    if (!is_array($data)) {
                        continue;
                    }
                    $matches = application_dnr_matches($data, $dnrEntries, $dnrMatchMode);
                    if ($matches !== []) {
                        $dnrMatchesByAppId[(int)$app['id']] = $matches;
                    }
                }
            }
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => __('Applications')]);
        $view->render('applications/index', [
            'applications' => $applications,
            'showArchived' => $showArchived,
            'showApproved' => $showApproved,
            'showRejected' => $showRejected,
            'dnrMatchesByAppId' => $dnrMatchesByAppId,
            'pagination' => $pagination,
        ]);
    }

    public function show(int $id): void
    {
        try {
            $this->ensureTable();

            $user = Auth::instance()->user();
            $scopeClause = '';
            $params = [$id];
            if (!is_admin_user($user)) {
                [$scopeSql, $scopeParams] = property_scope_sql($user, 'p');
                $scopeClause = ' AND ' . $scopeSql;
                $params = array_merge([$id], $scopeParams);
            }

            $application = Database::fetch(
                "SELECT a.*, p.name as property_name 
                 FROM tenant_applications a 
                 LEFT JOIN properties p ON p.id = a.property_id 
                 WHERE a.id = ?{$scopeClause}",
                $params
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('ApplicationController@show: ' . $e->getMessage());
            http_response_code(500);
            require base_path('www/Views/errors/500.php');
            return;
        }

        $canSeeArchived = can('applications.archive') || can('applications.restore');
        if (!$application || (!empty($application['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::application($id));
        try {
            Database::execute(
                "UPDATE tenant_applications SET seen_at = NOW() WHERE id = ? AND seen_at IS NULL",
                [$id]
            );
            $application['seen_at'] = $application['seen_at'] ?? date('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            // Column may not exist before migration.
        }

        $data = json_decode($application['data'], true);

        $dnrMatches = [];
        $dnrMatchMode = application_dnr_match_mode();
        if ($dnrMatchMode !== 'off' && is_array($data)) {
            try {
                $dnrEntries = Database::fetchAll("SELECT id, name FROM do_not_rent_entries WHERE name <> '' ORDER BY name ASC");
            } catch (\Throwable $e) {
                \App\Core\Logger::error('ApplicationController@show DNR lookup: ' . $e->getMessage());
                $dnrEntries = [];
            }
            if ($dnrEntries !== []) {
                $dnrMatches = application_dnr_matches($data, $dnrEntries, $dnrMatchMode);
            }
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => __('Application') . ' #' . $id]);
        $view->render('applications/show', [
            'application' => $application,
            'data' => $data,
            'dnrMatches' => $dnrMatches,
        ]);
    }

    public function updateNotes(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTable();
        Access::require(Access::application($id));

        Database::execute(
            "UPDATE tenant_applications SET notes = ?, updated_at = NOW() WHERE id = ?",
            [$_POST['notes'] ?? '', $id]
        );

        log_activity('application.notes_updated', "Notes updated for application #{$id}");
        flash('success', __('Notes saved.'));
        redirect('/applications/' . $id);
    }

    public function updateStatus(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTable();
        Access::require(Access::application($id));

        $allowed = ['new', 'in_progress', 'accepted', 'rejected'];
        $status = $_POST['status'] ?? '';
        if (!in_array($status, $allowed)) {
            flash('error', __('Invalid status.'));
            redirect('/applications/' . $id);
        }

        if ($status === 'accepted') {
            redirect('/applications/' . $id . '/convert');
        }

        Database::execute(
            "UPDATE tenant_applications SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status, $id]
        );

        log_activity('application.status_updated', "Application #{$id} status changed to {$status}");
        flash('success', __('Status updated.'));
        redirect('/applications/' . $id);
    }

    /**
     * Vacant properties the current user may convert an application into.
     * Listing status is deliberately ignored: properties are often delisted
     * before an application is accepted.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function convertibleProperties(array $user): array
    {
        $ids = accessible_property_ids($user);
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        return Database::fetchAll(
            "SELECT p.id, p.name, u.name AS landlord_name
             FROM properties p
             LEFT JOIN users u ON u.id = p.landlord_id
             WHERE p.id IN ({$placeholders}) AND p.archived_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM property_tenant pt
                   WHERE pt.property_id = p.id AND pt.moved_out_at IS NULL
               )
             ORDER BY p.name",
            $ids
        );
    }

    /** Server-side counterpart of the conversion dropdown's filters. */
    public static function propertyIsConvertible(int $propertyId, array $user): bool
    {
        if (!in_array($propertyId, accessible_property_ids($user), true)) {
            return false;
        }
        $property = Database::fetch(
            "SELECT p.id FROM properties p
             WHERE p.id = ? AND p.archived_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM property_tenant pt
                   WHERE pt.property_id = ? AND pt.moved_out_at IS NULL
               )",
            [$propertyId, $propertyId]
        );
        return $property !== null;
    }

    public function convert(int $id): void
    {
        $this->ensureTable();

        // Clear stale old form data when navigating to a different application
        if (isset($_SESSION['_old']) && (!isset($_SESSION['_old_app_id']) || $_SESSION['_old_app_id'] != $id)) {
            unset($_SESSION['_old'], $_SESSION['_old_app_id']);
        }

        $application = Database::fetch(
            "SELECT a.*, p.name as property_name
             FROM tenant_applications a
             LEFT JOIN properties p ON p.id = a.property_id
             WHERE a.id = ?",
            [$id]
        );
        if (!$application) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::application($id));
        if (!empty($application['archived_at'])) {
            flash('error', __('This application is archived. Restore it before converting.'));
            redirect('/applications/' . $id);
        }
        if (($application['status'] ?? '') === 'accepted') {
            flash('error', __('This application has already been converted.'));
            redirect('/applications/' . $id);
        }

        $data = json_decode($application['data'], true);

        $properties = self::convertibleProperties(Auth::instance()->user() ?? []);

        $view = new View();
        $view->layout('layouts/main', ['title' => __('Convert Application') . ' #' . $id]);
        $view->render('applications/convert', compact('application', 'data', 'properties'));
    }

    public function processConvert(int $id): void
    {
        try {
            $this->ensureTable();

            if (!verify_csrf($_POST['_csrf'] ?? '')) {
                flash('error', __('Invalid form token. Please try again.'));
                redirect('/applications/' . $id . '/convert');
            }

            $application = Database::fetch("SELECT * FROM tenant_applications WHERE id = ?", [$id]);
            if (!$application) {
                http_response_code(404);
                require base_path('www/Views/errors/404.php');
                return;
            }
            Access::require(Access::application($id));
            if (!empty($application['archived_at'])) {
                flash('error', __('This application is archived. Restore it before converting.'));
                redirect('/applications/' . $id);
            }
            if (($application['status'] ?? '') === 'accepted') {
                flash('error', __('This application has already been converted.'));
                redirect('/applications/' . $id);
            }

            $appData = json_decode($application['data'], true);
            $mainApplicant = $appData['primary_applicant'] ?? [];

            $phone = preg_replace('/[^0-9]/', '', $_POST['phone'] ?? '');
            if (strlen($phone) === 10) {
                $phone = '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6, 4);
            }

            $password = bin2hex(random_bytes(6));
            $timezone = $_POST['timezone'] ?: null;
            $language = $_POST['language'] ?: null;

            Database::beginTransaction();

            $archived = Database::fetch("SELECT id FROM users WHERE email = ? AND archived_at IS NOT NULL", [$_POST['email']]);
            if ($archived) {
                flash('error', __('Email exists in archived tenant.'));
                $_SESSION['_old'] = safe_old_input($_POST);
                $_SESSION['_old_app_id'] = $id;
                Database::rollback();
                redirect('/applications/' . $id . '/convert');
            }

            $validator = new \App\Core\Validator();
            $rules = [
                'name' => 'required|max:255',
                'email' => 'required|email|unique:users,email',
                'property_id' => 'required|exists:properties,id',
                'phone' => 'required|max:20',
                'lease_start' => 'required',
                'lease_type' => 'required',
            ];
            if (!$validator->validate($_POST, $rules)) {
                $_SESSION['_errors'] = $validator->errors();
                $_SESSION['_old'] = safe_old_input($_POST);
                $_SESSION['_old_app_id'] = $id;
                Database::rollback();
                redirect('/applications/' . $id . '/convert');
            }
            Access::require(Access::staffProperty((int)$_POST['property_id']));

            // The dropdown is only a UI filter — never let a crafted POST
            // convert an application into an occupied, archived or out-of-scope
            // property.
            if (!self::propertyIsConvertible((int)$_POST['property_id'], Auth::instance()->user() ?? [])) {
                flash('error', __('Selected property is not vacant or is unavailable.'));
                $_SESSION['_old'] = safe_old_input($_POST);
                $_SESSION['_old_app_id'] = $id;
                Database::rollback();
                redirect('/applications/' . $id . '/convert');
            }

            $tenantId = Database::insert(
                "INSERT INTO users (name, email, phone, password, role, theme, timezone, language, must_change_password, created_at, updated_at) VALUES (?, ?, ?, ?, 'tenant', 'system', ?, ?, 1, NOW(), NOW())",
                [$_POST['name'], $_POST['email'], $phone, password_hash($password, PASSWORD_DEFAULT), $timezone, $language]
            );

            Database::insert(
                "INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, assigned_at, lease_start, lease_end, move_out_date, lease_type, emergency_contact_name, emergency_contact_phone, created_at, updated_at) VALUES (?, ?, 1, NOW(), ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $_POST['property_id'], $tenantId,
                    $_POST['lease_start'] ?: null,
                    $_POST['lease_end'] ?: null,
                    $_POST['move_out_date'] ?: null,
                    $_POST['lease_type'] ?: null,
                    $_POST['emergency_contact_name'] ?: null,
                    $_POST['emergency_contact_phone'] ?: null,
                ]
            );

            // Upload each photo ID as a separate lease document
            $uploadDir = base_path('storage/uploads/leases');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $idDocuments = [];
            if (!empty($mainApplicant['photo_id'])) {
                $name = strtoupper(trim(($mainApplicant['first_name'] ?? '') . ' ' . ($mainApplicant['middle_names'] ?? '') . ' ' . ($mainApplicant['last_name'] ?? '')));
                $idDocuments[] = ['path' => $mainApplicant['photo_id'], 'label' => 'ID - ' . $name];
            }
            foreach ($appData['other_tenants'] ?? [] as $i => $ot) {
                if (!empty($ot['photo_id'])) {
                    $name = strtoupper(trim(($ot['first_name'] ?? '') . ' ' . ($ot['middle_names'] ?? '') . ' ' . ($ot['last_name'] ?? '')));
                    $idDocuments[] = ['path' => $ot['photo_id'], 'label' => 'ID - ' . $name];
                }
            }

            // Photo IDs are stored as free text from the public form. Resolve
            // them and require the real file to live inside the application
            // upload directory before copying — otherwise an applicant can
            // point at .env (or any other readable file) and exfiltrate it as a
            // lease document after conversion.
            $uploadBase = realpath(base_path('storage/uploads/application_photos'));
            foreach ($idDocuments as $item) {
                $srcFull = realpath(base_path((string) $item['path']));
                if (
                    $uploadBase === false || $srcFull === false
                    || !is_file($srcFull)
                    || !str_starts_with($srcFull, $uploadBase . DIRECTORY_SEPARATOR)
                ) {
                    continue;
                }

                $leaseId = Database::insert(
                    "INSERT INTO leases (property_id, tenant_id, title, description, uploaded_by, created_at, updated_at) VALUES (?, ?, ?, 'Converted from application', ?, NOW(), NOW())",
                    [$_POST['property_id'], $tenantId, $item['label'], Auth::instance()->id()]
                );

                $leaseDir = $uploadDir . '/' . $leaseId;
                if (!is_dir($leaseDir)) {
                    mkdir($leaseDir, 0777, true);
                }

                $ext = pathinfo($srcFull, PATHINFO_EXTENSION);
                $storedName = uniqid() . '.' . $ext;
                $destPath = $leaseDir . '/' . $storedName;

                if (copy($srcFull, $destPath)) {
                    $pathPrefix = str_starts_with($leaseDir, base_path())
                        ? 'storage/uploads/leases'
                        : $leaseDir;
                    $filePath = $pathPrefix . '/' . $leaseId . '/' . $storedName;
                    Database::insert(
                        "INSERT INTO documents (documentable_type, documentable_id, file_path, original_name, size, mime_type, uploaded_by, created_at, updated_at) VALUES ('lease', ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                        [$leaseId, $filePath, $item['label'], filesize($destPath), mime_content_type($destPath) ?: 'application/octet-stream', Auth::instance()->id()]
                    );
                }
            }

            // Create secondary tenants
            $secondaryNames = $_POST['secondary_name'] ?? [];
            $secondaryEmails = $_POST['secondary_email'] ?? [];
            $secondaryPhones = $_POST['secondary_phone'] ?? [];

            foreach ($secondaryNames as $i => $secName) {
                $secName = trim($secName);
                if ($secName === '') {
                    continue;
                }

                $secEmail = trim($secondaryEmails[$i] ?? '');
                $secPhone = preg_replace('/[^0-9]/', '', $secondaryPhones[$i] ?? '');
                if (strlen($secPhone) === 10) {
                    $secPhone = '(' . substr($secPhone, 0, 3) . ') ' . substr($secPhone, 3, 3) . '-' . substr($secPhone, 6, 4);
                }

                if ($secEmail !== '') {
                    $existing = Database::fetch("SELECT id FROM users WHERE email = ? AND archived_at IS NULL", [$secEmail]);
                    if ($existing) {
                        continue;
                    }
                }

                $secPassword = $secEmail !== '' ? bin2hex(random_bytes(6)) : null;
                $secTenantId = null;

                if ($secEmail !== '') {
                    $secTenantId = Database::insert(
                        "INSERT INTO users (name, email, phone, password, role, theme, must_change_password, created_at, updated_at) VALUES (?, ?, ?, ?, 'tenant', 'system', 1, NOW(), NOW())",
                        [$secName, $secEmail, $secPhone, password_hash($secPassword, PASSWORD_DEFAULT)]
                    );
                } else {
                    // users.email is UNIQUE NOT NULL — a literal empty string
                    // would make a second email-less co-tenant fail the whole
                    // conversion transaction.
                    $placeholderEmail = 'tenant-' . bin2hex(random_bytes(8)) . '@noemail.local';
                    $secTenantId = Database::insert(
                        "INSERT INTO users (name, email, phone, password, role, theme, must_change_password, created_at, updated_at) VALUES (?, ?, ?, ?, 'tenant', 'system', 0, NOW(), NOW())",
                        [$secName, $placeholderEmail, $secPhone, password_hash(bin2hex(random_bytes(6)), PASSWORD_DEFAULT)]
                    );
                }

                Database::insert(
                    "INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, assigned_at, created_at, updated_at) VALUES (?, ?, 0, NOW(), NOW(), NOW())",
                    [$_POST['property_id'], $secTenantId]
                );

                if ($secEmail !== '' && !empty($_POST['send_welcome_email'])) {
                    $loginUrl = \site_url() . '/login';
                    \App\Core\Mailer::sendTemplate(
                        $secEmail,
                        'Welcome to Turtle - Your Account Has Been Created',
                        'Hello ' . h($secName) . ',',
                        'Your account has been created on the Turtle Portal as part of a new tenancy.<br><br><strong>Your temporary password is: ' . $secPassword . '</strong><br><br>Please log in and change your password immediately.',
                        $loginUrl,
                        'Log In'
                    );
                    notifyInApp((int)$secTenantId, 'tenant_welcome', 'Your Turtle tenant account has been created.');
                }
            }

            Database::execute(
                "UPDATE tenant_applications SET status = 'accepted', archived_at = NOW(), updated_at = NOW() WHERE id = ?",
                [$id]
            );

            Database::commit();

            if (!empty($_POST['send_welcome_email'])) {
                $loginUrl = \site_url() . '/login';
                \App\Core\Mailer::sendTemplate(
                    $_POST['email'],
                    'Welcome to Turtle - Your Account Has Been Created',
                    'Hello ' . h($_POST['name']) . ',',
                    'Your tenancy application has been accepted! Your account has been created on the Turtle Portal.<br><br><strong>Your temporary password is: ' . $password . '</strong><br><br>Please log in and change your password immediately.',
                    $loginUrl,
                    'Log In'
                );
                notifyInApp((int)$tenantId, 'tenant_welcome', 'Your Turtle tenant account has been created.');
            }

            log_activity('tenant.created', "Tenant '{$_POST['name']}' added from application #{$id}");
            log_activity('application.status_updated', "Application #{$id} accepted and converted to tenant");

            flash('success', __('Application accepted and tenant created successfully.'));
            redirect('/tenants');
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('Application conversion failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
            flash('error', __('Failed to create tenant. Please try again.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            $_SESSION['_old_app_id'] = $id;
            redirect('/applications/' . $id . '/convert');
        }
    }

    public function archive(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTable();
        Access::require(Access::application($id));

        Database::execute(
            "UPDATE tenant_applications SET archived_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$id]
        );

        log_activity('application.archived', "Application #{$id} archived");
        flash('success', __('Application archived.'));
        redirect('/applications');
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTable();
        Access::require(Access::application($id));

        $application = Database::fetch("SELECT status FROM tenant_applications WHERE id = ?", [$id]);

        Database::execute(
            "UPDATE tenant_applications SET archived_at = NULL, status = CASE WHEN status = 'accepted' THEN 'new' ELSE status END, updated_at = NOW() WHERE id = ?",
            [$id]
        );

        log_activity('application.restored', "Application #{$id} restored");
        flash('success', __('Application restored.'));
        redirect('/applications?show_archived=1');
    }

    public function delete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTable();
        Access::require(Access::application($id));

        $application = Database::fetch("SELECT data FROM tenant_applications WHERE id = ?", [$id]);
        $photoPaths = $this->applicationPhotoPaths(is_array($application) ? ($application['data'] ?? '') : '');

        Database::execute(
            "DELETE FROM tenant_applications WHERE id = ?",
            [$id]
        );

        $this->deleteApplicationFiles($photoPaths);

        log_activity('application.deleted', "Application #{$id} permanently deleted");
        flash('success', __('Application permanently deleted.'));
        redirect('/applications');
    }

    /** Server-side validation for the public application form. */
    private function validateApplication(array $post): array
    {
        $errors = [];
        $required = [
            'primary_last_name' => __('Last name'),
            'primary_first_name' => __('First name'),
            'primary_email' => __('Email'),
            'primary_phone' => __('Phone'),
            'expected_move_in_date' => __('Expected move in date'),
        ];
        foreach ($required as $field => $label) {
            if (trim((string)($post[$field] ?? '')) === '') {
                $errors[] = $label . ' ' . __('is required.');
            }
        }
        $email = trim((string)($post['primary_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = __('Please enter a valid email address.');
        }
        $moveIn = trim((string)($post['expected_move_in_date'] ?? ''));
        if ($moveIn !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $moveIn)) {
            $errors[] = __('Please enter a valid move in date.');
        } elseif ($moveIn !== '' && $moveIn < date('Y-m-d')) {
            $errors[] = __('Expected move in date cannot be before today.');
        }

        $adultMax = date('Y-m-d', strtotime('-18 years'));
        $today = date('Y-m-d');
        $isDate = static function (string $value): bool {
            $dt = \DateTime::createFromFormat('Y-m-d', $value);
            return $dt !== false && $dt->format('Y-m-d') === $value;
        };
        $birthDate = trim((string)($post['primary_birth_date'] ?? ''));
        if ($birthDate !== '' && (!$isDate($birthDate) || $birthDate > $adultMax)) {
            $errors[] = __('You must be at least 18 years old.');
        }
        $movedIn = trim((string)($post['primary_address_date_moved_in'] ?? ''));
        if ($movedIn !== '' && (!$isDate($movedIn) || $movedIn > $today)) {
            $errors[] = __('Date moved in cannot be after today.');
        }

        $coBirths = $post['other_tenant_birth_date'] ?? [];
        if (is_array($coBirths)) {
            foreach ($coBirths as $value) {
                $value = trim((string)$value);
                if ($value !== '' && (!$isDate($value) || $value > $adultMax)) {
                    $errors[] = __('You must be at least 18 years old.');
                    break;
                }
            }
        }
        $coMovedIn = $post['other_tenant_address_date_moved_in'] ?? [];
        if (is_array($coMovedIn)) {
            foreach ($coMovedIn as $value) {
                $value = trim((string)$value);
                if ($value !== '' && (!$isDate($value) || $value > $today)) {
                    $errors[] = __('Date moved in cannot be after today.');
                    break;
                }
            }
        }

        $phoneDigits = static fn($value): string => preg_replace('/\D+/', '', (string)$value) ?? '';
        $primaryPhone = trim((string)($post['primary_phone'] ?? ''));
        if ($primaryPhone !== '' && strlen($phoneDigits($primaryPhone)) !== 10) {
            $errors[] = __('Please enter a valid phone number.');
        }
        $primaryEmergencyPhone = trim((string)($post['primary_emergency_phone'] ?? ''));
        if ($primaryEmergencyPhone !== '' && strlen($phoneDigits($primaryEmergencyPhone)) !== 10) {
            $errors[] = __('Please enter a valid phone number.');
        }
        $primaryEmploymentPhone = trim((string)($post['primary_employment_phone'] ?? ''));
        if ($primaryEmploymentPhone !== '' && strlen($phoneDigits($primaryEmploymentPhone)) !== 10) {
            $errors[] = __('Please enter a valid phone number.');
        }

        $otherTenantPhones = $post['other_tenant_phone'] ?? [];
        if (is_array($otherTenantPhones)) {
            foreach ($otherTenantPhones as $value) {
                $value = trim((string)$value);
                if ($value !== '' && strlen($phoneDigits($value)) !== 10) {
                    $errors[] = __('Please enter a valid phone number.');
                    break;
                }
            }
        }
        $otherTenantEmploymentPhones = $post['other_tenant_employment_phone'] ?? [];
        if (is_array($otherTenantEmploymentPhones)) {
            foreach ($otherTenantEmploymentPhones as $value) {
                $value = trim((string)$value);
                if ($value !== '' && strlen($phoneDigits($value)) !== 10) {
                    $errors[] = __('Please enter a valid phone number.');
                    break;
                }
            }
        }
        $referencePhones = $post['reference_phone'] ?? [];
        if (is_array($referencePhones)) {
            foreach ($referencePhones as $value) {
                $value = trim((string)$value);
                if ($value !== '' && strlen($phoneDigits($value)) !== 10) {
                    $errors[] = __('Please enter a valid phone number.');
                    break;
                }
            }
        }

        if (mb_strlen(trim((string)($post['primary_other_info'] ?? ''))) > 10000) {
            $errors[] = __('Additional information is too long.');
        }
        return $errors;
    }

    /** Remove files uploaded by an application attempt that did not persist. */
    private function deleteUploadedPhotos(array $paths): void
    {
        $base = realpath(base_path('storage/uploads/application_photos'));
        if ($base === false) {
            return;
        }
        foreach ($paths as $path) {
            $full = realpath(base_path($path));
            if ($full !== false && str_starts_with($full, $base . '/')) {
                @unlink($full);
            }
        }
    }

    private function buildData(): array
    {
        return [
            'expected_move_in_date' => $_POST['expected_move_in_date'] ?? '',
            'primary_applicant' => [
                'last_name' => $_POST['primary_last_name'] ?? '',
                'first_name' => $_POST['primary_first_name'] ?? '',
                'middle_names' => $_POST['primary_middle_names'] ?? '',
                'birth_date' => $_POST['primary_birth_date'] ?? '',
                'phone' => $_POST['primary_phone'] ?? '',
                'email' => $_POST['primary_email'] ?? '',
                'current_address' => [
                    'street' => $_POST['primary_address_street'] ?? '',
                    'apt_suite' => $_POST['primary_address_apt_suite'] ?? '',
                    'city' => $_POST['primary_address_city'] ?? '',
                    'province' => $_POST['primary_address_province'] ?? '',
                    'postal_code' => $_POST['primary_address_postal_code'] ?? '',
                    'date_moved_in' => $_POST['primary_address_date_moved_in'] ?? '',
                    'reason_leaving' => $_POST['primary_address_reason_leaving'] ?? '',
                ],
                'employment' => [
                    'occupation' => $_POST['primary_employment_occupation'] ?? '',
                    'employer' => $_POST['primary_employment_employer'] ?? '',
                    'street' => $_POST['primary_employment_street'] ?? '',
                    'suite' => $_POST['primary_employment_suite'] ?? '',
                    'city' => $_POST['primary_employment_city'] ?? '',
                    'province' => $_POST['primary_employment_province'] ?? '',
                    'postal_code' => $_POST['primary_employment_postal_code'] ?? '',
                    'start_date' => $_POST['primary_employment_start_date'] ?? '',
                    'supervisor_name' => $_POST['primary_employment_supervisor_name'] ?? '',
                    'phone' => $_POST['primary_employment_phone'] ?? '',
                    'other_income_source' => $_POST['primary_employment_other_income'] ?? '',
                ],
                'background' => [
                    'evicted' => $_POST['primary_background_evicted'] ?? 'no',
                    'evicted_details' => $_POST['primary_background_evicted_details'] ?? '',
                    'convicted' => $_POST['primary_background_convicted'] ?? 'no',
                    'convicted_details' => $_POST['primary_background_convicted_details'] ?? '',
                    'refused_rent' => $_POST['primary_background_refused_rent'] ?? 'no',
                    'refused_rent_details' => $_POST['primary_background_refused_rent_details'] ?? '',
                ],
                'emergency_contact' => [
                    'last_name' => $_POST['primary_emergency_last_name'] ?? '',
                    'first_name' => $_POST['primary_emergency_first_name'] ?? '',
                    'relationship' => $_POST['primary_emergency_relationship'] ?? '',
                    'phone' => $_POST['primary_emergency_phone'] ?? '',
                ],
                'other_info' => $_POST['primary_other_info'] ?? '',
                'photo_id' => $this->validPhotoPath($_POST['primary_photo_id'] ?? ''),
            ],
            'other_tenants' => $this->buildOtherTenants(),
            'other_occupants' => $this->buildOtherOccupants(),
            'references' => $this->buildReferences(),
        ];
    }

    private function buildOtherTenants(): array
    {
        $tenants = [];
        $names = $_POST['other_tenant_last_name'] ?? [];
        foreach ($names as $i => $lastName) {
            if (!is_string($lastName) || trim($lastName) === '') {
                continue;
            }
            $tenants[] = [
                'last_name' => $lastName,
                'first_name' => $_POST['other_tenant_first_name'][$i] ?? '',
                'middle_names' => $_POST['other_tenant_middle_names'][$i] ?? '',
                'birth_date' => $_POST['other_tenant_birth_date'][$i] ?? '',
                'phone' => $_POST['other_tenant_phone'][$i] ?? '',
                'email' => $_POST['other_tenant_email'][$i] ?? '',
                'relationship' => $_POST['other_tenant_relationship'][$i] ?? '',
                'current_address' => [
                    'street' => $_POST['other_tenant_address_street'][$i] ?? '',
                    'apt_suite' => $_POST['other_tenant_address_apt_suite'][$i] ?? '',
                    'city' => $_POST['other_tenant_address_city'][$i] ?? '',
                    'province' => $_POST['other_tenant_address_province'][$i] ?? '',
                    'postal_code' => $_POST['other_tenant_address_postal_code'][$i] ?? '',
                    'date_moved_in' => $_POST['other_tenant_address_date_moved_in'][$i] ?? '',
                    'reason_leaving' => $_POST['other_tenant_address_reason_leaving'][$i] ?? '',
                ],
                'employment' => [
                    'occupation' => $_POST['other_tenant_employment_occupation'][$i] ?? '',
                    'employer' => $_POST['other_tenant_employment_employer'][$i] ?? '',
                    'street' => $_POST['other_tenant_employment_street'][$i] ?? '',
                    'suite' => $_POST['other_tenant_employment_suite'][$i] ?? '',
                    'city' => $_POST['other_tenant_employment_city'][$i] ?? '',
                    'province' => $_POST['other_tenant_employment_province'][$i] ?? '',
                    'postal_code' => $_POST['other_tenant_employment_postal_code'][$i] ?? '',
                    'start_date' => $_POST['other_tenant_employment_start_date'][$i] ?? '',
                    'supervisor_name' => $_POST['other_tenant_employment_supervisor_name'][$i] ?? '',
                    'phone' => $_POST['other_tenant_employment_phone'][$i] ?? '',
                    'other_income_source' => $_POST['other_tenant_employment_other_income'][$i] ?? '',
                ],
                'background' => [
                    'evicted' => $_POST['other_tenant_background_evicted'][$i] ?? 'no',
                    'evicted_details' => $_POST['other_tenant_background_evicted_details'][$i] ?? '',
                    'convicted' => $_POST['other_tenant_background_convicted'][$i] ?? 'no',
                    'convicted_details' => $_POST['other_tenant_background_convicted_details'][$i] ?? '',
                    'refused_rent' => $_POST['other_tenant_background_refused_rent'][$i] ?? 'no',
                    'refused_rent_details' => $_POST['other_tenant_background_refused_rent_details'][$i] ?? '',
                ],
                'photo_id' => $this->validPhotoPath($_POST['other_tenant_photo_id'][$i] ?? ''),
            ];
        }
        return $tenants;
    }

    private function buildOtherOccupants(): array
    {
        $occupants = [];
        $names = $_POST['occupant_last_name'] ?? [];
        foreach ($names as $i => $lastName) {
            if (!is_string($lastName) || trim($lastName) === '') {
                continue;
            }
            $occupants[] = [
                'last_name' => $lastName,
                'first_name' => $_POST['occupant_first_name'][$i] ?? '',
                'age' => $_POST['occupant_age'][$i] ?? '',
                'relationship' => $_POST['occupant_relationship'][$i] ?? '',
            ];
        }
        return $occupants;
    }

    private function buildReferences(): array
    {
        $refs = [];
        $lastNames = $_POST['reference_last_name'] ?? [];
        foreach ($lastNames as $i => $lastName) {
            if (!is_string($lastName) || trim($lastName) === '') {
                continue;
            }
            $refs[] = [
                'last_name' => $lastName,
                'first_name' => $_POST['reference_first_name'][$i] ?? '',
                'relationship' => $_POST['reference_relationship'][$i] ?? '',
                'phone' => $_POST['reference_phone'][$i] ?? '',
            ];
        }
        return $refs;
    }

    private function ensureTable(): void
    {
        try {
            Database::query("SELECT 1 FROM tenant_applications LIMIT 1");
        } catch (\Throwable $e) {
            // Table does not exist — try to create it with engine/charset hints
            $created = false;
            $attempts = [
                "CREATE TABLE IF NOT EXISTS tenant_applications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    property_id INT DEFAULT NULL,
                    status VARCHAR(20) DEFAULT 'new',
                    data LONGTEXT NOT NULL,
                    notes TEXT,
                    archived_at TIMESTAMP NULL DEFAULT NULL,
                    seen_at TIMESTAMP NULL DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS tenant_applications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    property_id INT DEFAULT NULL,
                    status VARCHAR(20) DEFAULT 'new',
                    data LONGTEXT NOT NULL,
                    notes TEXT,
                    archived_at TIMESTAMP NULL DEFAULT NULL,
                    seen_at TIMESTAMP NULL DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
                )",
                "CREATE TABLE IF NOT EXISTS tenant_applications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    data LONGTEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )",
            ];
            foreach ($attempts as $sql) {
                try {
                    Database::query($sql);
                    $created = true;
                    break;
                } catch (\Throwable $e2) {
                    \App\Core\Logger::error('ensureTable attempt failed: ' . $e2->getMessage());
                }
            }
            if (!$created) {
                \App\Core\Logger::error('ensureTable: all CREATE TABLE attempts failed');
                return;
            }
        }
        // Add missing columns (ignore if already exist)
        $alterAttempts = [
            "ALTER TABLE tenant_applications ADD COLUMN property_id INT DEFAULT NULL",
            "ALTER TABLE tenant_applications ADD COLUMN status VARCHAR(20) DEFAULT 'new'",
            "ALTER TABLE tenant_applications ADD COLUMN notes TEXT",
            "ALTER TABLE tenant_applications ADD COLUMN archived_at TIMESTAMP NULL DEFAULT NULL",
            "ALTER TABLE tenant_applications ADD COLUMN seen_at TIMESTAMP NULL DEFAULT NULL",
            "ALTER TABLE tenant_applications ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
            "ALTER TABLE tenant_applications MODIFY COLUMN data LONGTEXT NOT NULL",
        ];
        foreach ($alterAttempts as $sql) {
            try {
                Database::query($sql);
            } catch (\Throwable $e) {
                // Column likely already exists — safe to ignore
            }
        }
        // Add indexes if missing
        foreach (['idx_status (status)', 'idx_created (created_at)', 'idx_seen (seen_at)'] as $idx) {
            try {
                Database::query("ALTER TABLE tenant_applications ADD INDEX {$idx}");
            } catch (\Throwable $e) {
            }
        }
    }

    private function getSettings(): array
    {
        $enabled = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_enabled'");
        $notes = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_notes'");
        return [
            'enabled' => ($enabled ?? [])['value'] ?? '0',
            'notes' => ($notes ?? [])['value'] ?? '',
        ];
    }

    public function saveSettings(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $enabled = !empty($_POST['applications_enabled']) ? '1' : '0';
        $notes = $_POST['applications_notes'] ?? '';
        $dnrMatchMode = (string)($_POST['applications_dnr_match_mode'] ?? 'exact_partial');
        if (!in_array($dnrMatchMode, ['off', 'exact', 'exact_partial'], true)) {
            $dnrMatchMode = 'exact_partial';
        }

        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('applications_enabled', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$enabled, $enabled]
        );
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('applications_notes', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$notes, $notes]
        );
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('applications_dnr_match_mode', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$dnrMatchMode, $dnrMatchMode]
        );

        log_activity('settings.applications_updated', __('Application settings updated'));
        flash('success', __('Application settings saved.'));
        redirect('/settings?tab=applications');
    }

    private const MAX_OTHER_PHOTOS = 5;
    private const MAX_TOTAL_UPLOAD_BYTES = 20 * 1024 * 1024;

    /**
     * @return list<string>
     */
    private function applicationPhotoPaths(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $paths = [];
        $collect = function ($value) use (&$paths, &$collect): void {
            if (is_array($value)) {
                foreach ($value as $v) {
                    $collect($v);
                }
                return;
            }
            if (is_string($value) && $this->validPhotoPath($value) !== '') {
                $paths[] = $value;
            }
        };
        $collect($data);
        return array_values(array_unique($paths));
    }

    /**
     * @param list<string> $paths
     */
    private function deleteApplicationFiles(array $paths): void
    {
        $root = realpath(base_path('storage/uploads/application_photos'));
        if ($root === false) {
            return;
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        foreach ($paths as $path) {
            $safe = $this->validPhotoPath($path);
            if ($safe === '') {
                continue;
            }
            $full = realpath(base_path($safe));
            if ($full === false || !str_starts_with($full, $root)) {
                continue;
            }
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    /** @return list<string> relative paths of files that were moved */
    private function handlePhotoUploads(): array
    {
        $uploadDir = base_path('storage/uploads/application_photos');
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $saved = [];

        if (!empty($_FILES['primary_photo_id']) && $_FILES['primary_photo_id']['error'] === UPLOAD_ERR_OK) {
            $path = $this->moveUploadedFile($_FILES['primary_photo_id'], $uploadDir);
            if ($path) {
                $_POST['primary_photo_id'] = $path;
                $saved[] = $path;
            }
        }

        if (!empty($_FILES['other_tenant_photo_id']) && is_array($_FILES['other_tenant_photo_id']['name'])) {
            $count = 0;
            foreach ($_FILES['other_tenant_photo_id']['name'] as $i => $name) {
                if ($count >= self::MAX_OTHER_PHOTOS) {
                    break;
                }
                if (!empty($name) && ($_FILES['other_tenant_photo_id']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $size = (int)($_FILES['other_tenant_photo_id']['size'][$i] ?? 0);
                    if ($size > self::MAX_TOTAL_UPLOAD_BYTES) {
                        continue;
                    }
                    $file = [
                        'name' => $_FILES['other_tenant_photo_id']['name'][$i],
                        'type' => $_FILES['other_tenant_photo_id']['type'][$i],
                        'tmp_name' => $_FILES['other_tenant_photo_id']['tmp_name'][$i],
                        'error' => $_FILES['other_tenant_photo_id']['error'][$i],
                        'size' => $size,
                    ];
                    $path = $this->moveUploadedFile($file, $uploadDir);
                    if ($path) {
                        $_POST['other_tenant_photo_id'][$i] = $path;
                        $saved[] = $path;
                        $count++;
                    }
                }
            }
        }
        return $saved;
    }

    private function moveUploadedFile(array $file, string $uploadDir): ?string
    {
        $actualSize = @filesize($file['tmp_name']);
        if (
            ($file['size'] ?? 0) > 5 * 1024 * 1024
            || $actualSize === false || $actualSize > 5 * 1024 * 1024
        ) {
            flash('error', __('Each photo must be smaller than 5 MB.'));
            return null;
        }

        $prepared = prepare_image_upload($file);
        if ($prepared === null) {
            // Application photos may also be PDFs.
            $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])));
            if ($mime !== 'application/pdf') {
                return null;
            }
            $prepared = ['tmp_name' => $file['tmp_name'], 'mime' => 'application/pdf', 'ext' => 'pdf', 'converted' => false];
        }

        $filename = uniqid('app_photo_') . '.' . $prepared['ext'];
        $destPath = $uploadDir . '/' . $filename;

        if (store_image_upload($prepared, $destPath)) {
            return 'storage/uploads/application_photos/' . $filename;
        }

        return null;
    }

    /**
     * Only accept photo paths generated by moveUploadedFile(). The application
     * form is public, so photo_id fields must never be stored verbatim.
     */
    private function validPhotoPath(mixed $path): string
    {
        if (!is_string($path)) {
            return '';
        }
        $path = str_replace('\\', '/', $path);
        if (
            !preg_match('#^storage/uploads/application_photos/[A-Za-z0-9_.\-]+$#', $path)
            || str_contains($path, '..')
        ) {
            return '';
        }
        return $path;
    }

    public function servePhoto(int $id, string $key): void
    {
        Access::require(Access::application($id));
        try {
            $this->ensureTable();
            $application = Database::fetch(
                "SELECT data FROM tenant_applications WHERE id = ?",
                [$id]
            );
        } catch (\Throwable $e) {
            http_response_code(500);
            exit;
        }

        if (!$application) {
            http_response_code(404);
            exit;
        }

        $data = json_decode($application['data'], true);
        $filePath = null;

        if ($key === 'primary' && !empty($data['primary_applicant']['photo_id'])) {
            $filePath = $data['primary_applicant']['photo_id'];
        } elseif (str_starts_with($key, 'tenant_')) {
            $index = (int) substr($key, 7);
            if (!empty($data['other_tenants'][$index]['photo_id'])) {
                $filePath = $data['other_tenants'][$index]['photo_id'];
            }
        }

        if (!$filePath) {
            http_response_code(404);
            exit;
        }

        $fullPath = realpath(base_path($filePath));
        $uploadDir = realpath(base_path('storage/uploads/application_photos/'));
        if ($fullPath === false || $uploadDir === false || !str_starts_with($fullPath, $uploadDir)) {
            http_response_code(404);
            exit;
        }
        if (!file_exists($fullPath)) {
            http_response_code(404);
            exit;
        }

        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . basename($filePath) . '"');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
    }
}
