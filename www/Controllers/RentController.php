<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Tenancy;
use App\Core\RentLedger;
use App\Core\RentPeriod;

class RentController
{
    public function index(): void
    {
        $auth = Auth::instance();
        $user = $auth->user();
        if ($user !== null && is_tenant_only_user($user)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $propertyIdList = implode(',', accessible_property_ids($user)) ?: '0';

        $properties = Database::fetchAll(
            "SELECT p.*, u.name as landlord_name,
             " . Tenancy::tenantCountSql('p') . " as tenants_count
             FROM properties p
             JOIN users u ON u.id = p.landlord_id
             WHERE p.id IN ({$propertyIdList}) AND p.archived_at IS NULL
               AND " . Tenancy::hasTenantSql('p') . "
             ORDER BY p.name"
        );

        $rentData = [];
        foreach ($properties as $prop) {
            $totalRent = $prop['rent_amount'] ?? 0;
            if ($totalRent <= 0) {
                continue;
            }

            $status = RentLedger::status((int) $prop['id'], $prop);

            $lastPayment = Database::fetch(
                "SELECT p.payment_date, p.amount
                 FROM payments p
                 WHERE p.property_id = ?
                 ORDER BY p.payment_date DESC LIMIT 1",
                [$prop['id']]
            );

            $prop['paid_amount'] = $status['paid_amount'];
            $prop['rent_status'] = $status['status'];
            $prop['period_label'] = $status['label'];
            $prop['last_payment_date'] = $lastPayment['payment_date'] ?? null;
            $prop['last_payment_amount'] = $lastPayment['amount'] ?? null;
            $rentData[] = $prop;
        }

        // Calculate totals
        $totalExpected = array_sum(array_column($rentData, 'rent_amount'));
        $totalCollected = array_sum(array_column($rentData, 'paid_amount'));

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($rentData), '/rent');
        $rentData = array_slice($rentData, $pagination['offset'], $pagination['perPage']);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Rent']);
        $view->render('rent/index', compact('rentData', 'totalExpected', 'totalCollected', 'pagination'));
    }

    public function show(int $propertyId): void
    {
        $property = Database::fetch(
            "SELECT p.*, l.name as landlord_name FROM properties p
             JOIN users l ON l.id = p.landlord_id WHERE p.id = ?",
            [$propertyId]
        );
        if (!$property) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::property($propertyId));

        $user = Auth::instance()->user();
        $isTenantViewer = $user !== null && is_tenant_only_user($user);
        $tenantCutoff = null;
        if ($isTenantViewer) {
            $tenantLink = Database::fetch(
                "SELECT lease_start, assigned_at FROM property_tenant
                 WHERE property_id = ? AND tenant_id = ? AND moved_out_at IS NULL
                 ORDER BY is_main_tenant DESC, id DESC LIMIT 1",
                [$propertyId, $user['id']]
            );
            if ($tenantLink) {
                $tenantCutoff = !empty($tenantLink['lease_start'])
                    ? (string) $tenantLink['lease_start']
                    : (!empty($tenantLink['assigned_at']) ? substr((string) $tenantLink['assigned_at'], 0, 10) : null);
            }
        }

        $tenants = Database::fetchAll(
            "SELECT u.*, pt.id as property_tenant_id, pt.is_main_tenant, pt.assigned_at
             FROM users u
             JOIN property_tenant pt ON pt.tenant_id = u.id
             WHERE pt.property_id = ? AND pt.moved_out_at IS NULL AND u.archived_at IS NULL",
            [$propertyId]
        );

        // Payment history includes archived rows: a scheduled move-out archives
        // every payment of that tenancy, but that history must stay accessible.
        $paymentParams = [$propertyId];
        $paymentScopeSql = '';
        if ($isTenantViewer && $tenantCutoff !== null) {
            $paymentScopeSql = ' AND (p.payment_date >= ? OR (p.period_start IS NOT NULL AND p.period_start >= ?))';
            $paymentParams[] = $tenantCutoff;
            $paymentParams[] = $tenantCutoff;
        } elseif ($isTenantViewer) {
            $paymentScopeSql = ' AND 1=0';
        }

        $payments = Database::fetchAll(
            "SELECT p.*, COALESCE(p.tenant_name_snapshot, u.name) as tenant_name, r.name as recorded_by_name
             FROM payments p
             LEFT JOIN property_tenant pt ON pt.id = p.property_tenant_id
             LEFT JOIN users u ON u.id = pt.tenant_id
             JOIN users r ON r.id = p.recorded_by
             WHERE p.property_id = ?{$paymentScopeSql}
             ORDER BY p.payment_date DESC",
            $paymentParams
        );
        $lastRentPayment = null;
        foreach ($payments as $p) {
            if (!empty($p['archived_at']) || !empty($p['is_security_deposit'])) {
                continue;
            }
            $lastRentPayment = $p;
            break;
        }

        $status = RentLedger::status($propertyId, $property);
        $periods = RentLedger::periods($propertyId, $property);
        $dueDay = RentLedger::dueDay($property);
        $hasActiveTenant = RentLedger::activeTenancy($propertyId) !== null;

        if ($isTenantViewer) {
            $cutoffPeriod = $tenantCutoff !== null
                ? RentPeriod::forDate($tenantCutoff, $dueDay)
                : null;
            if ($cutoffPeriod !== null) {
                $periods = array_values(array_filter($periods, static function (array $period) use ($cutoffPeriod): bool {
                    return (string)($period['start'] ?? '') >= $cutoffPeriod;
                }));
            } else {
                $periods = [];
            }

            $current = null;
            foreach ($periods as $period) {
                if (!empty($period['is_current'])) {
                    $current = $period;
                    break;
                }
            }
            if ($current !== null) {
                $status = [
                    'label' => $current['label'],
                    'start' => $current['start'],
                    'end' => $current['end'],
                    'paid_amount' => $current['paid_amount'],
                    'status' => $current['status'],
                ];
            }
            // If the current period was filtered out by a cutoff edge case, keep
            // the real ledger status instead of showing a misleading "Vacant" state.
        }

        $refererPath = safe_referer_path((string)($_SERVER['HTTP_REFERER'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? ''), base_url());
        $cameFromProperties = $refererPath === '/properties'
            || (str_starts_with($refererPath, '/properties/') && !preg_match('#^/properties/\d+/rent(?:$|[/?])#', $refererPath));
        $backUrl = $cameFromProperties ? '/properties' : '/rent';
        $backLabel = $cameFromProperties ? __('← Back to Properties') : __('← Back to Dashboard');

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
            ? RentLedger::defaultPeriod($propertyId, $property, $mainTenantId)
            : RentPeriod::forDate(date('Y-m-d'), $dueDay);

        $canManageRent = Access::staffProperty($propertyId);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Rent - ' . $property['name']]);
        $view->render('rent/show', array_merge(compact(
            'property',
            'tenants',
            'payments',
            'lastRentPayment',
            'status',
            'periods',
            'dueDay',
            'defaultPeriod',
            'mainTenantId',
            'hasActiveTenant',
            'canManageRent',
            'backUrl',
            'backLabel'
        ), ['canExempt' => RentLedger::canExempt(Auth::instance()->user())]));
    }

    public function store(int $propertyId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($propertyId));
        // Auto-detect main tenant for this property
        $mainTenant = Database::fetch(
            "SELECT pt.id, u.name as tenant_name FROM property_tenant pt
             JOIN users u ON u.id = pt.tenant_id
             WHERE pt.property_id = ? AND pt.is_main_tenant = 1
               AND " . Tenancy::activeLinkCondition('pt', 'u'),
            [$propertyId]
        );
        if (!$mainTenant) {
            flash('error', __('No active main tenant found for this property.'));
            redirect('/properties/' . $propertyId);
        }

        $property = Database::fetch("SELECT * FROM properties WHERE id = ?", [$propertyId]);

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'max:50',
            'reference' => 'max:100',
            'notes' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/' . $propertyId . '/rent');
        }

        $dueDay = RentLedger::dueDay($property ?? []);
        $periodStart = trim((string) ($_POST['period_start'] ?? ''));
        if ($periodStart === '') {
            $periodStart = RentLedger::defaultPeriod($propertyId, $property ?? [], (int) $mainTenant['id']);
        } elseif (!RentLedger::validPeriodStart($periodStart, $dueDay)) {
            $_SESSION['_errors'] = ['period_start' => __('Select a valid pay period.')];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/' . $propertyId . '/rent');
        }

        $active = RentLedger::activeTenancy($propertyId);
        if (
            $active !== null
            && RentPeriod::end($periodStart, $dueDay) < substr((string) $active['starts_on'], 0, 10)
        ) {
            $_SESSION['_errors'] = ['period_start' => __('No active tenant found for this pay period.')];
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/properties/' . $propertyId . '/rent');
        }

        $isDeposit = !empty($_POST['is_security_deposit']) ? 1 : 0;

        Database::insert(
            "INSERT INTO payments (property_id, property_tenant_id, tenant_name_snapshot, amount, payment_date, period_start, payment_method, reference, notes, is_security_deposit, recorded_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $propertyId,
                $mainTenant['id'],
                $mainTenant['tenant_name'] ?? null,
                $_POST['amount'],
                $_POST['payment_date'],
                $periodStart,
                $_POST['payment_method'] ?: null,
                $_POST['reference'] ?: null,
                $_POST['notes'] ?: null,
                $isDeposit,
                Auth::instance()->id(),
            ]
        );

        log_activity('payment.created', "Payment of \${$_POST['amount']} recorded for property #{$propertyId} (period {$periodStart})");
        flash('success', __('Payment recorded successfully.'));
        redirect('/properties/' . $propertyId . '/rent');
    }

    public function update(int $paymentId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $payment = Database::fetch("SELECT p.* FROM payments p WHERE p.id = ?", [$paymentId]);
        if (!$payment) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::payment($paymentId));

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'max:50',
            'reference' => 'max:100',
            'notes' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            redirect('/properties/' . $payment['property_id'] . '/rent');
        }

        $periodStart = trim((string) ($_POST['period_start'] ?? ''));
        if ($periodStart !== '') {
            $property = Database::fetch("SELECT * FROM properties WHERE id = ?", [$payment['property_id']]);
            if (!RentLedger::validPeriodStart($periodStart, RentLedger::dueDay($property ?? []))) {
                $_SESSION['_errors'] = ['period_start' => __('Select a valid pay period.')];
                redirect('/properties/' . $payment['property_id'] . '/rent');
            }
        }

        Database::execute(
            "UPDATE payments SET amount = ?, payment_date = ?, period_start = COALESCE(?, period_start), payment_method = ?, reference = ?, notes = ?, updated_at = NOW() WHERE id = ?",
            [
                $_POST['amount'],
                $_POST['payment_date'],
                $periodStart !== '' ? $periodStart : null,
                $_POST['payment_method'] ?: null,
                $_POST['reference'] ?: null,
                $_POST['notes'] ?: null,
                $paymentId,
            ]
        );

        log_activity('payment.updated', "Payment #{$paymentId} updated");
        flash('success', __('Payment updated successfully.'));
        redirect('/properties/' . $payment['property_id'] . '/rent');
    }

    /** Exemptions may predate a due-day change, so accept any real date. */
    private function validPeriodDate(string $start): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1
            && checkdate(
                (int) substr($start, 5, 2),
                (int) substr($start, 8, 2),
                (int) substr($start, 0, 4)
            );
    }

    public function exempt(int $propertyId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($propertyId));
        Access::require(RentLedger::canExempt(Auth::instance()->user()));

        $property = Database::fetch("SELECT id FROM properties WHERE id = ?", [$propertyId]);
        $periodStart = trim((string) ($_POST['period_start'] ?? ''));
        if (!$property || !$this->validPeriodDate($periodStart)) {
            flash('error', __('Select a valid pay period.'));
            redirect('/properties/' . $propertyId . '/rent');
        }

        // Exemptions belong to the property/period, not to a current tenancy:
        // historical and vacant periods can be exempted too.
        $active = RentLedger::activeTenancy($propertyId);
        RentLedger::exempt(
            $propertyId,
            $active === null ? null : (int) $active['id'],
            $periodStart,
            (int) Auth::instance()->id(),
            trim((string) ($_POST['reason'] ?? ''))
        );
        log_activity('rent.period_exempted', "Rent period {$periodStart} exempted for property #{$propertyId}");
        flash('success', __('Pay period marked as exempt.'));
        redirect('/properties/' . $propertyId . '/rent');
    }

    public function unexempt(int $propertyId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        Access::require(Access::staffProperty($propertyId));
        Access::require(RentLedger::canExempt(Auth::instance()->user()));

        $periodStart = trim((string) ($_POST['period_start'] ?? ''));
        if (!$this->validPeriodDate($periodStart)) {
            flash('error', __('Select a valid pay period.'));
            redirect('/properties/' . $propertyId . '/rent');
        }

        RentLedger::unexempt($propertyId, $periodStart);
        log_activity('rent.period_unexempted', "Rent period {$periodStart} exemption removed for property #{$propertyId}");
        flash('success', __('Pay period exemption removed.'));
        redirect('/properties/' . $propertyId . '/rent');
    }

    public function archive(int $paymentId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $payment = Database::fetch("SELECT p.* FROM payments p WHERE p.id = ?", [$paymentId]);
        if (!$payment) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::payment($paymentId));

        Database::execute("UPDATE payments SET archived_at = NOW() WHERE id = ?", [$paymentId]);
        log_activity('payment.archived', "Payment #{$paymentId} archived");
        flash('success', __('Payment archived successfully.'));
        redirect('/properties/' . $payment['property_id'] . '/rent');
    }

    public function restore(int $paymentId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $payment = Database::fetch("SELECT p.* FROM payments p WHERE p.id = ?", [$paymentId]);
        if (!$payment) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::payment($paymentId));

        Database::execute("UPDATE payments SET archived_at = NULL WHERE id = ?", [$paymentId]);
        log_activity('payment.restored', "Payment #{$paymentId} restored");
        flash('success', __('Payment restored successfully.'));
        redirect('/properties/' . $payment['property_id'] . '/rent');
    }

    public function destroy(int $paymentId): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $payment = Database::fetch("SELECT p.* FROM payments p WHERE p.id = ?", [$paymentId]);
        if (!$payment) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::payment($paymentId));

        Database::execute("DELETE FROM payments WHERE id = ?", [$paymentId]);
        log_activity('payment.deleted', "Payment #{$paymentId} permanently deleted");
        flash('success', __('Payment permanently deleted.'));
        redirect('/properties/' . $payment['property_id'] . '/rent');
    }
}
