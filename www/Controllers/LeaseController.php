<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Tenancy;

class LeaseController
{
    public function index(): void
    {
        $auth = Auth::instance();
        $user = $auth->user();
        $canSeeArchived = can('leases.archive') || can('leases.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $archivedClause = $showArchived ? '' : ' AND l.archived_at IS NULL';

        if (is_tenant_only_user($user)) {
            $leases = Database::fetchAll(
                "SELECT l.*, p.name as property_name FROM leases l 
                 JOIN properties p ON p.id = l.property_id 
                 JOIN property_tenant pt ON pt.property_id = l.property_id 
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL{$archivedClause} 
                 ORDER BY l.archived_at IS NULL DESC, l.created_at DESC",
                [$auth->id()]
            );
        } elseif (is_admin_user($user)) {
            $leases = Database::fetchAll(
                "SELECT l.*, p.name as property_name, u.name as landlord_name,
                 (SELECT COUNT(*) FROM documents WHERE documentable_type = 'lease' AND documentable_id = l.id AND archived_at IS NULL) as documents_count,
                 l.archived_at
                 FROM leases l 
                 JOIN properties p ON p.id = l.property_id 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE 1=1{$archivedClause}
                 ORDER BY l.archived_at IS NULL DESC, l.created_at DESC"
            );
        } else {
            $companyIds = Database::fetchAll(
                "SELECT company_id FROM company_user WHERE user_id = ?",
                [$auth->id()]
            );
            $companyIdList = implode(',', array_column($companyIds, 'company_id')) ?: '0';
            $clauses = [];
            $pmParams = [];
            if (has_role($user, 'landlord') || has_role($user, 'maintenance')) {
                $clauses[] = "p.company_id IN ({$companyIdList})";
            }
            if (is_property_manager_user($user)) {
                $clauses[] = "p.property_manager_id = ?";
                $pmParams[] = $auth->id();
            }
            $scope = $clauses ? '(' . implode(' OR ', $clauses) . ')' : '1=0';

            $leases = Database::fetchAll(
                "SELECT l.*, p.name as property_name, u.name as landlord_name,
                 (SELECT COUNT(*) FROM documents WHERE documentable_type = 'lease' AND documentable_id = l.id AND archived_at IS NULL) as documents_count,
                 l.archived_at
                 FROM leases l 
                 JOIN properties p ON p.id = l.property_id 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE {$scope}{$archivedClause}
                 ORDER BY l.archived_at IS NULL DESC, l.created_at DESC",
                $pmParams
            );
        }

        // Keep the tenant's own active lease visible alongside staff scope.
        if (is_tenant_user($user) && !is_tenant_only_user($user)) {
            $seenIds = array_map(static fn($l) => (int)$l['id'], $leases);
            $own = Database::fetchAll(
                "SELECT l.*, p.name as property_name FROM leases l
                 JOIN properties p ON p.id = l.property_id
                 JOIN property_tenant pt ON pt.property_id = l.property_id
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL{$archivedClause}
                 ORDER BY l.archived_at IS NULL DESC, l.created_at DESC",
                [$auth->id()]
            );
            foreach ($own as $lease) {
                if (!in_array((int)$lease['id'], $seenIds, true)) {
                    $leases[] = $lease;
                }
            }
        }

        // Get document counts for each lease
        foreach ($leases as &$lease) {
            $lease['documents'] = Database::fetchAll(
                "SELECT * FROM documents WHERE documentable_type = 'lease' AND documentable_id = ? AND archived_at IS NULL",
                [$lease['id']]
            );
        }
        unset($lease);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Leases']);
        $view->render('leases/index', compact('leases', 'showArchived'));
    }

    public function create(): void
    {
        $user = Auth::instance()->user();
        if (is_admin_user($user)) {
            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name,
                 " . Tenancy::mainTenantIdSql('p') . " as main_tenant_id
                 FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE p.archived_at IS NULL
                 AND " . Tenancy::hasTenantSql('p') . "
                 ORDER BY p.name"
            );
        } else {
            $companyIds = Database::fetchAll(
                "SELECT company_id FROM company_user WHERE user_id = ?",
                [$user['id']]
            );
            $companyIdList = implode(',', array_column($companyIds, 'company_id')) ?: '0';
            $clauses = [];
            $params = [];
            if (has_role($user, 'landlord') || has_role($user, 'maintenance')) {
                $clauses[] = "p.company_id IN ({$companyIdList})";
            }
            if (is_property_manager_user($user)) {
                $clauses[] = "p.property_manager_id = ?";
                $params[] = $user['id'];
            }
            $scope = $clauses ? '(' . implode(' OR ', $clauses) . ')' : '1=0';

            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name,
                 " . Tenancy::mainTenantIdSql('p') . " as main_tenant_id
                 FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE {$scope} AND p.archived_at IS NULL
                 AND " . Tenancy::hasTenantSql('p') . "
                 ORDER BY p.name",
                $params
            );
        }

        // Fetch tenant names for main tenants
        $tenantNames = [];
        foreach ($properties as $p) {
            if (!empty($p['main_tenant_id'])) {
                $tenant = Database::fetch("SELECT id, name FROM users WHERE id = ?", [$p['main_tenant_id']]);
                if ($tenant) {
                    $tenantNames[$p['id']] = $tenant['name'];
                }
            }
        }

        // Fetch all tenants per property (for ID document type tenant selection)
        $propertyTenants = [];
        foreach ($properties as $p) {
            $tenants = Database::fetchAll(
                "SELECT u.id, u.name FROM users u 
                 JOIN property_tenant pt ON pt.tenant_id = u.id 
                 WHERE pt.property_id = ? AND pt.moved_out_at IS NULL AND u.archived_at IS NULL 
                 ORDER BY pt.is_main_tenant DESC, u.name ASC",
                [$p['id']]
            );
            if ($tenants) {
                $propertyTenants[$p['id']] = $tenants;
            }
        }

        $noTenantProperties = [];
        if (is_admin_user($user)) {
            $noTenantProperties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN users u ON u.id = p.landlord_id
                 WHERE p.archived_at IS NULL
                 AND NOT " . Tenancy::hasTenantSql('p') . "
                 ORDER BY p.name"
            );
        } else {
            $companyIds = Database::fetchAll(
                "SELECT company_id FROM company_user WHERE user_id = ?",
                [$user['id']]
            );
            $companyIdList = implode(',', array_column($companyIds, 'company_id')) ?: '0';
            $clauses = [];
            $params2 = [];
            if (has_role($user, 'landlord') || has_role($user, 'maintenance')) {
                $clauses[] = "p.company_id IN ({$companyIdList})";
            }
            if (is_property_manager_user($user)) {
                $clauses[] = "p.property_manager_id = ?";
                $params2[] = $user['id'];
            }
            $scope = $clauses ? '(' . implode(' OR ', $clauses) . ')' : '1=0';
            $noTenantProperties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN users u ON u.id = p.landlord_id
                 WHERE {$scope} AND p.archived_at IS NULL
                 AND NOT " . Tenancy::hasTenantSql('p') . "
                 ORDER BY p.name",
                $params2
            );
        }

        $preselectedPropertyId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : null;

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Upload Lease']);
        $view->render('leases/create', compact('properties', 'tenantNames', 'propertyTenants', 'noTenantProperties', 'preselectedPropertyId'));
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
            'property_id' => 'required|exists:properties,id',
            'tenant_id' => 'required|exists:users,id',
            'document_type' => 'required|max:50',
            'title' => 'required|max:255',
            'description' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/leases/create');
        }
        Access::require(Access::staffProperty((int)$_POST['property_id']));

        $tenant = Database::fetch(
            "SELECT u.id, u.name, u.email, u.role, u.secondary_roles, u.archived_at
             FROM users u
             JOIN property_tenant pt ON pt.tenant_id = u.id
             WHERE u.id = ? AND pt.property_id = ?",
            [(int)$_POST['tenant_id'], (int)$_POST['property_id']]
        );
        if (!$tenant) {
            $_SESSION['_errors'] = ['tenant_id' => [__('Selected tenant is not assigned to this property.')]];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/leases/create');
        }

        Database::beginTransaction();

        try {
            $leaseId = Database::insert(
                "INSERT INTO leases (property_id, tenant_id, title, document_type, description, uploaded_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [(int)$_POST['property_id'], (int)$tenant['id'], $_POST['title'], $_POST['document_type'], $_POST['description'] ?? '', Auth::instance()->id()]
            );

            if (!empty($_FILES['documents']) && is_array($_FILES['documents']['name'])) {
                $uploadDir = base_path('storage/uploads/leases');
                $pathPrefix = 'storage/uploads/leases';

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                    throw new \RuntimeException('Upload directory is not writable. Check permissions.');
                }

                $leaseDir = $uploadDir . '/' . $leaseId;
                if (!is_dir($leaseDir)) {
                    mkdir($leaseDir, 0777, true);
                }

                $allOk = true;
                $emailAttachments = [];
                foreach ($_FILES['documents']['name'] as $i => $name) {
                    if (empty($name)) {
                        continue;
                    }
                    if ($_FILES['documents']['error'][$i] !== UPLOAD_ERR_OK) {
                        $allOk = false;
                        break;
                    }

                    $allowedExts = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif'];
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExts)) {
                        continue;
                    }

                    $prepared = prepare_image_upload(['tmp_name' => $_FILES['documents']['tmp_name'][$i]]);
                    if ($prepared === null) {
                        $detectedType = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($_FILES['documents']['tmp_name'][$i])));
                        $allowedMimes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
                        if (!in_array($detectedType, $allowedMimes, true)) {
                            continue;
                        }
                        $prepared = ['tmp_name' => $_FILES['documents']['tmp_name'][$i], 'mime' => $detectedType, 'ext' => $ext, 'converted' => false];
                    }
                    $detectedType = $prepared['mime'];
                    $storedName = uniqid() . '.' . $prepared['ext'];
                    $destPath = $leaseDir . '/' . $storedName;

                    if (!store_image_upload($prepared, $destPath)) {
                        $allOk = false;
                        break;
                    }

                    Database::insert(
                        "INSERT INTO documents (documentable_type, documentable_id, file_path, original_name, size, mime_type, uploaded_by, created_at, updated_at) VALUES ('lease', ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                        [$leaseId, $pathPrefix . '/' . $leaseId . '/' . $storedName, $name, filesize($destPath), $detectedType, Auth::instance()->id()]
                    );

                    $emailAttachments[] = ['path' => $destPath, 'name' => $name];
                }

                if (!$allOk) {
                    throw new \RuntimeException('File upload failed. Check file size and permissions.');
                }
            }

            // Send notification email to tenant if requested
            if (!empty($_POST['email_tenant']) && !empty($emailAttachments)) {
                $tenantId = (int)$tenant['id'];
                $tenantRole = highest_role($tenant) ?? (string)($tenant['role'] ?? 'tenant');
                $property = Database::fetch(
                    "SELECT name FROM properties WHERE id = ?",
                    [(int)$_POST['property_id']]
                );

                $tenantNotifyEmail = empty($tenant['archived_at']) && !empty($tenant['email']) && shouldNotifyEmail('document_uploaded', $tenantRole);
                if (!$tenantNotifyEmail && empty($tenant['archived_at']) && !empty($tenant['email'])) {
                    foreach (effective_roles($tenant) as $tenantRoleCandidate) {
                        if (shouldNotifyEmail('document_uploaded', $tenantRoleCandidate)) {
                            $tenantNotifyEmail = true;
                            break;
                        }
                    }
                }
                if ($tenantNotifyEmail) {
                    \App\Core\Mailer::sendTemplate(
                        $tenant['email'],
                        __('New document uploaded'),
                        __('Hello') . ' ' . h($tenant['name']) . ',',
                        __('A new document has been uploaded for your property') . ' ' . h($property['name'] ?? '') . ': <strong>' . h($_POST['title']) . '</strong>.<br><br>' . __('The document is attached to this email.'),
                        '',
                        '',
                        $emailAttachments
                    );
                }

                if (empty($tenant['archived_at'])) {
                    notifyInApp(
                        $tenantId,
                        'document_uploaded',
                        'New document uploaded: ' . $_POST['title']
                    );
                }
            }

            Database::commit();
            log_activity('lease.created', "Document #{$leaseId} uploaded for property #{$_POST['property_id']}");
            flash('success', __('Document uploaded successfully.'));
            redirect('/leases/' . $leaseId);
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('Document upload failed: ' . $e->getMessage());
            $_SESSION['_errors'] = ['documents' => [__('Failed to upload document. Please try again.')]];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/leases/create');
        }
    }

    public function show(int $id): void
    {
        $lease = Database::fetch(
            "SELECT l.*, p.name as property_name, u.name as uploader_name 
             FROM leases l 
             JOIN properties p ON p.id = l.property_id 
             JOIN users u ON u.id = l.uploaded_by 
             WHERE l.id = ?",
            [$id]
        );
        $canSeeArchived = can('leases.archive') || can('leases.restore');
        if (!$lease || (!empty($lease['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::lease($id));

        $canSeeArchived = can('leases.archive') || can('leases.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $archivedClause = $showArchived ? '' : ' AND archived_at IS NULL';
        $documents = Database::fetchAll(
            "SELECT * FROM documents WHERE documentable_type = 'lease' AND documentable_id = ?{$archivedClause} ORDER BY archived_at IS NULL DESC, created_at DESC",
            [$id]
        );

        $canManageLease = Access::staffLease($id);

        $view = new View();
        $view->layout('layouts/main', ['title' => $lease['title']]);
        $view->render('leases/show', compact('lease', 'documents', 'showArchived', 'canManageLease'));
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffLease($id));
        Database::execute("UPDATE leases SET archived_at = NULL WHERE id = ?", [$id]);
        log_activity('lease.restored', "Document #{$id} restored");
        flash('success', __('Document restored successfully.'));
        redirect('/leases');
    }

    public function destroy(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffLease($id));
        Database::execute("UPDATE leases SET archived_at = NOW() WHERE id = ?", [$id]);
        log_activity('lease.archived', "Document #{$id} archived");
        flash('success', __('Document archived successfully.'));
        redirect('/leases');
    }

    public function hardDelete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffLease($id));
        $documents = Database::fetchAll(
            "SELECT file_path FROM documents WHERE documentable_type = 'lease' AND documentable_id = ?",
            [$id]
        );
        foreach ($documents as $doc) {
            $path = $doc['file_path'];
            $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }
        Database::execute("DELETE FROM documents WHERE documentable_type = 'lease' AND documentable_id = ?", [$id]);
        Database::execute("DELETE FROM leases WHERE id = ?", [$id]);
        log_activity('lease.deleted', "Document #{$id} permanently deleted");
        flash('success', __('Document permanently deleted.'));
        redirect('/leases');
    }
}
