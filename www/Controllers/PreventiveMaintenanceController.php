<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use App\Core\View;

class PreventiveMaintenanceController
{
    public function index(): void
    {
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $canSeeArchived = can('preventive_maintenance.archive') || can('preventive_maintenance.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $archivedClause = $showArchived ? '' : ' AND pm.archived_at IS NULL';

        $params = [];
        $where = "1=1{$archivedClause}";
        if (!is_admin_user($user)) {
            $ids = accessible_property_ids($user);
            if ($ids === []) {
                $where .= " AND 1=0";
            } else {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $where .= " AND pm.property_id IN ({$placeholders})";
                $params = array_merge($params, $ids);
            }
        }

        $items = Database::fetchAll(
            "SELECT pm.*, p.name AS property_name, cb.name AS created_by_name, ub.name AS updated_by_name
             FROM preventive_maintenance_items pm
             JOIN properties p ON p.id = pm.property_id
             JOIN users cb ON cb.id = pm.created_by
             LEFT JOIN users ub ON ub.id = pm.updated_by
             WHERE {$where}
             ORDER BY pm.archived_at IS NULL DESC, pm.next_service_date ASC, pm.id DESC",
            $params
        );

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($items), '/preventive-maintenance', ['show_archived' => $showArchived ? '1' : '']);
        $items = array_slice($items, $pagination['offset'], $pagination['perPage']);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Preventive Maintenance']);
        $view->render('preventive-maintenance/index', compact('items', 'showArchived', 'pagination'));
    }

    public function create(): void
    {
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $properties = $this->accessibleProperties($user);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Add Preventive Maintenance Item']);
        $view->render('preventive-maintenance/create', compact('properties'));
    }

    public function store(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);

        $propertyId = (int)($_POST['property_id'] ?? 0);
        $this->requirePropertyAccess($user, $propertyId, false);

        $errors = $this->validateItemInput($_POST, (string)($_POST['initial_service_date'] ?? ''));
        if (!empty($errors)) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/create');
        }

        $next = $this->resolveNextServiceDate($_POST, (string)($_POST['initial_service_date'] ?? ''));
        if ($next === null) {
            $_SESSION['_errors'] = ['next_service_date' => [__('Please provide a valid next scheduled service date or interval.')]];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/create');
        }

        $id = Database::insert(
            "INSERT INTO preventive_maintenance_items
                (property_id, title, description, initial_service_date, next_service_date, service_interval, created_by, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $propertyId,
                trim((string)$_POST['title']),
                trim((string)($_POST['description'] ?? '')) ?: null,
                (string)$_POST['initial_service_date'],
                $next['date'],
                $next['interval'],
                Auth::instance()->id(),
                Auth::instance()->id(),
            ]
        );

        log_activity('preventive_maintenance.created', 'Preventive maintenance item #' . $id . ' created');
        flash('success', __('Preventive maintenance item created.'));
        redirect('/preventive-maintenance/' . $id);
    }

    public function show(int $id): void
    {
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        $canSeeArchived = can('preventive_maintenance.archive') || can('preventive_maintenance.restore');
        if (!$item || (!empty($item['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);

        $logs = Database::fetchAll(
            "SELECT l.*, u.name AS created_by_name
             FROM preventive_maintenance_logs l
             JOIN users u ON u.id = l.created_by
             WHERE l.pm_item_id = ?
             ORDER BY l.service_date DESC, l.id DESC",
            [$id]
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Preventive Maintenance']);
        $view->render('preventive-maintenance/show', compact('item', 'logs'));
    }

    public function edit(int $id): void
    {
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        $canSeeArchived = can('preventive_maintenance.archive') || can('preventive_maintenance.restore');
        if (!$item || (!empty($item['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);
        $properties = $this->accessibleProperties($user);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Edit Preventive Maintenance']);
        $view->render('preventive-maintenance/edit', compact('item', 'properties'));
    }

    public function update(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        if (!$item) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id'], false);

        $propertyId = (int)($_POST['property_id'] ?? 0);
        $this->requirePropertyAccess($user, $propertyId, false);

        $errors = $this->validateItemInput($_POST, (string)($_POST['initial_service_date'] ?? ''));
        if (!empty($errors)) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/' . $id . '/edit');
        }

        $next = $this->resolveNextServiceDate($_POST, (string)($_POST['initial_service_date'] ?? ''));
        if ($next === null) {
            $_SESSION['_errors'] = ['next_service_date' => [__('Please provide a valid next scheduled service date or interval.')]];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/' . $id . '/edit');
        }

        Database::execute(
            "UPDATE preventive_maintenance_items
             SET property_id = ?, title = ?, description = ?, initial_service_date = ?, next_service_date = ?, service_interval = ?, updated_by = ?, updated_at = NOW()
             WHERE id = ?",
            [
                $propertyId,
                trim((string)$_POST['title']),
                trim((string)($_POST['description'] ?? '')) ?: null,
                (string)$_POST['initial_service_date'],
                $next['date'],
                $next['interval'],
                Auth::instance()->id(),
                $id,
            ]
        );

        log_activity('preventive_maintenance.updated', 'Preventive maintenance item #' . $id . ' updated');
        flash('success', __('Preventive maintenance item updated.'));
        redirect('/preventive-maintenance/' . $id);
    }

    public function logService(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        if (!$item) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);

        $serviceDate = trim((string)($_POST['service_date'] ?? date('Y-m-d')));
        $input = $_POST;
        $input['service_date'] = $serviceDate;
        $validator = new Validator();
        $ok = $validator->validate($input, [
            'service_date' => 'required|date',
        ]);
        $errors = $ok ? [] : $validator->errors();
        $initialServiceDate = (string)($item['initial_service_date'] ?? '');
        $nextErrors = $this->validateNextServiceInput($input, $initialServiceDate);
        foreach ($nextErrors as $k => $msgs) {
            $errors[$k] = array_merge($errors[$k] ?? [], $msgs);
        }
        if (!empty($errors)) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/' . $id);
        }

        $next = $this->resolveNextServiceDate($input, $initialServiceDate);
        if ($next === null) {
            $_SESSION['_errors'] = ['next_service_date' => [__('Please provide a valid next scheduled service date or interval.')]];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/preventive-maintenance/' . $id);
        }

        Database::insert(
            "INSERT INTO preventive_maintenance_logs
                (pm_item_id, service_date, notes, previous_next_service_date, next_service_date, service_interval, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $id,
                $serviceDate,
                trim((string)($_POST['notes'] ?? '')) ?: null,
                $item['next_service_date'] ?? null,
                $next['date'],
                $next['interval'],
                Auth::instance()->id(),
            ]
        );

        Database::execute(
            "UPDATE preventive_maintenance_items
             SET next_service_date = ?, service_interval = ?, updated_by = ?, updated_at = NOW()
             WHERE id = ?",
            [$next['date'], $next['interval'], Auth::instance()->id(), $id]
        );

        log_activity('preventive_maintenance.serviced', 'Preventive maintenance item #' . $id . ' service logged');
        flash('success', __('Service update saved. Next scheduled service date updated.'));
        redirect('/preventive-maintenance/' . $id);
    }

    public function archive(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        if (!$item) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);
        Database::execute("UPDATE preventive_maintenance_items SET archived_at = NOW(), updated_by = ?, updated_at = NOW() WHERE id = ?", [Auth::instance()->id(), $id]);
        log_activity('preventive_maintenance.archived', 'Preventive maintenance item #' . $id . ' archived');
        flash('success', __('Preventive maintenance item archived.'));
        redirect('/preventive-maintenance');
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        if (!$item) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);
        Database::execute("UPDATE preventive_maintenance_items SET archived_at = NULL, updated_by = ?, updated_at = NOW() WHERE id = ?", [Auth::instance()->id(), $id]);
        log_activity('preventive_maintenance.restored', 'Preventive maintenance item #' . $id . ' restored');
        flash('success', __('Preventive maintenance item restored.'));
        redirect('/preventive-maintenance/' . $id);
    }

    public function destroy(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $user = Auth::instance()->user();
        $this->denyIfTenantOnly($user);
        $item = $this->findItem($id);
        if (!$item) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        $this->requirePropertyAccess($user, (int)$item['property_id']);
        Database::execute("DELETE FROM preventive_maintenance_items WHERE id = ?", [$id]);
        log_activity('preventive_maintenance.deleted', 'Preventive maintenance item #' . $id . ' deleted');
        flash('success', __('Preventive maintenance item deleted.'));
        redirect('/preventive-maintenance');
    }

    private function findItem(int $id): ?array
    {
        return Database::fetch(
            "SELECT pm.*, p.name AS property_name, p.company_id AS property_company_id, p.property_manager_id, p.landlord_id,
                    cb.name AS created_by_name, ub.name AS updated_by_name
             FROM preventive_maintenance_items pm
             JOIN properties p ON p.id = pm.property_id
             JOIN users cb ON cb.id = pm.created_by
             LEFT JOIN users ub ON ub.id = pm.updated_by
             WHERE pm.id = ?",
            [$id]
        );
    }

    private function accessibleProperties(array $user): array
    {
        if (is_admin_user($user)) {
            return Database::fetchAll(
                "SELECT id, name FROM properties WHERE archived_at IS NULL ORDER BY name"
            );
        }
        $ids = accessible_property_ids($user);
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        return Database::fetchAll(
            "SELECT id, name FROM properties WHERE archived_at IS NULL AND id IN ({$placeholders}) ORDER BY name",
            $ids
        );
    }

    private function requirePropertyAccess(array $user, int $propertyId, bool $allowArchivedProperty = true): void
    {
        $property = Database::fetch(
            "SELECT id, company_id, property_manager_id, landlord_id, archived_at FROM properties WHERE id = ?",
            [$propertyId]
        );
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        if (!$allowArchivedProperty && !empty($property['archived_at'])) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            exit;
        }
        if (is_admin_user($user)) {
            return;
        }
        if (!user_can_access_property($user, $property)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            exit;
        }
    }

    private function denyIfTenantOnly(array $user): void
    {
        if (is_tenant_only_user($user)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            exit;
        }
    }

    private function validateItemInput(array $input, string $baseDate): array
    {
        $validator = new Validator();
        $rules = [
            'title' => 'required|max:255',
            'property_id' => 'required',
            'initial_service_date' => 'required|date',
        ];
        $mode = (string)($input['next_mode'] ?? 'date');
        if ($mode !== 'interval') {
            $rules['next_service_date'] = 'required|date';
        }
        $ok = $validator->validate($input, $rules);
        $errors = $ok ? [] : $validator->errors();

        $nextErrors = $this->validateNextServiceInput($input, $baseDate);
        foreach ($nextErrors as $k => $msgs) {
            $errors[$k] = array_merge($errors[$k] ?? [], $msgs);
        }
        return $errors;
    }

    private function validateNextServiceInput(array $input, string $baseDate): array
    {
        $errors = [];
        $mode = (string)($input['next_mode'] ?? 'date');
        $baseDate = trim($baseDate);
        $baseValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $baseDate) === 1;
        if ($mode === 'interval') {
            $interval = trim((string)($input['service_interval'] ?? ''));
            if ($interval === '' || !array_key_exists($interval, preventiveMaintenanceIntervalOptions())) {
                $errors['service_interval'] = [__('Please select a valid interval.')];
            } elseif (preventiveMaintenanceNextDate($baseDate, $interval) === null) {
                $errors['service_interval'] = [__('Could not calculate the next service date from the selected interval.')];
            }
        } else {
            $date = trim((string)($input['next_service_date'] ?? ''));
            if ($date === '') {
                $errors['next_service_date'] = [__('Next service date is required.')];
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $errors['next_service_date'] = [__('Next service date must be a valid date.')];
            } elseif ($baseValid && $date < $baseDate) {
                $errors['next_service_date'] = [__('Next scheduled service date cannot be before the initial service date.')];
            }
        }
        return $errors;
    }

    /**
     * @return array{date:string,interval:?string}|null
     */
    private function resolveNextServiceDate(array $input, string $baseDate): ?array
    {
        $mode = (string)($input['next_mode'] ?? 'date');
        if ($mode === 'interval') {
            $interval = trim((string)($input['service_interval'] ?? ''));
            $date = preventiveMaintenanceNextDate($baseDate, $interval);
            if ($date === null) {
                return null;
            }
            return ['date' => $date, 'interval' => $interval];
        }

        $date = trim((string)($input['next_service_date'] ?? ''));
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            return null;
        }
        $baseDate = trim($baseDate);
        $baseDt = \DateTime::createFromFormat('Y-m-d', $baseDate);
        if ($baseDt && $baseDt->format('Y-m-d') === $baseDate && $date < $baseDate) {
            return null;
        }
        $interval = trim((string)($input['service_interval'] ?? ''));
        if ($interval !== '' && !array_key_exists($interval, preventiveMaintenanceIntervalOptions())) {
            $interval = '';
        }
        return ['date' => $date, 'interval' => $interval !== '' ? $interval : null];
    }
}
