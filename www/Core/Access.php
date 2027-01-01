<?php

namespace App\Core;

/**
 * Per-resource authorization.
 *
 * Route middleware answers "may this role use this feature?"; these checks
 * answer "may this user touch *this* record?". List queries are scoped by
 * company/property manager, but every by-ID endpoint must pass through here
 * as well — otherwise a valid permission plus a guessed ID is enough to read
 * or change somebody else's data.
 */
class Access
{
    private const LEVELS = [
        'admin' => 0,
        'landlord' => 1,
        'property_manager' => 2,
        'maintenance' => 3,
        'tenant' => 4,
    ];

    public static function user(?array $user = null): ?array
    {
        return $user ?? Auth::instance()->user();
    }

    /** True only when the account is a tenant without any staff role. */
    private static function isTenantOnly(array $user): bool
    {
        return \is_tenant_only_user($user);
    }

    /** Whether a user may view another user's avatar. */
    public static function avatar(int $userId, ?array $actor = null): bool
    {
        $target = Database::fetch(
            "SELECT id, role, secondary_roles, archived_at FROM users WHERE id = ?",
            [$userId]
        );
        if (!$target || $target['archived_at'] !== null) {
            return false;
        }

        $actor = self::user($actor);
        if (!$actor) {
            return false;
        }

        $actorId = (int)($actor['id'] ?? 0);
        $targetId = (int)($target['id'] ?? 0);
        if ($actorId > 0 && $actorId === $targetId) {
            return true;
        }

        return self::canMessage($target, $actor) || self::canMessage($actor, $target);
    }

    /** Tenant ids on properties currently managed by the given property manager. */
    public static function managedTenantIds(int $propertyManagerId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT pt.tenant_id AS id
             FROM property_tenant pt
             JOIN properties p ON p.id = pt.property_id
             WHERE p.property_manager_id = ?
               AND pt.moved_out_at IS NULL
               AND p.archived_at IS NULL
               AND pt.tenant_id != ?",
            [$propertyManagerId, $propertyManagerId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Property manager ids for the properties a tenant currently rents. */
    public static function propertyManagersForTenant(int $tenantId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT p.property_manager_id AS id
             FROM property_tenant pt
             JOIN properties p ON p.id = pt.property_id
             WHERE pt.tenant_id = ?
               AND pt.moved_out_at IS NULL
               AND p.archived_at IS NULL
               AND p.property_manager_id IS NOT NULL
               AND p.property_manager_id != ?",
            [$tenantId, $tenantId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Landlord ids for the properties a tenant currently rents. */
    public static function landlordsForTenant(int $tenantId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT p.landlord_id AS id
             FROM property_tenant pt
             JOIN properties p ON p.id = pt.property_id
             WHERE pt.tenant_id = ?
               AND pt.moved_out_at IS NULL
               AND p.archived_at IS NULL
               AND p.landlord_id IS NOT NULL
               AND p.landlord_id != ?",
            [$tenantId, $tenantId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Company ids for properties a tenant currently rents. */
    private static function tenantPropertyCompanyIds(int $tenantId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT p.company_id AS id
             FROM property_tenant pt
             JOIN properties p ON p.id = pt.property_id
             WHERE pt.tenant_id = ?
               AND pt.moved_out_at IS NULL
               AND p.archived_at IS NULL
               AND p.company_id IS NOT NULL",
            [$tenantId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Maintenance user ids in companies of properties a tenant currently rents. */
    public static function maintenanceIdsForTenant(int $tenantId): array
    {
        $companyIds = self::tenantPropertyCompanyIds($tenantId);
        if ($companyIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
        $rows = Database::fetchAll(
            "SELECT DISTINCT u.id
             FROM company_user cu
             JOIN users u ON u.id = cu.user_id
             WHERE cu.company_id IN ({$placeholders})
               AND u.archived_at IS NULL
               AND u.id != ?
               AND (
                   u.role = 'maintenance'
                   OR FIND_IN_SET('maintenance', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0
               )",
            array_merge($companyIds, [$tenantId])
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Active admin user ids. */
    public static function adminIds(): array
    {
        $rows = Database::fetchAll(
            "SELECT id FROM users WHERE role = 'admin' AND archived_at IS NULL"
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Tenant IDs who currently rent a property owned by this landlord. */
    public static function landlordTenantIds(int $landlordId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT pt.tenant_id
             FROM property_tenant pt
             JOIN properties p ON p.id = pt.property_id
             WHERE p.landlord_id = ? AND pt.moved_out_at IS NULL",
            [$landlordId]
        );
        return array_map('intval', array_column($rows, 'tenant_id'));
    }

    /** Whether a property manager manages any property owned by a landlord. */
    public static function managesForLandlord(int $managerId, int $landlordId): bool
    {
        $row = Database::fetch(
            "SELECT 1 AS ok FROM properties WHERE property_manager_id = ? AND landlord_id = ? AND archived_at IS NULL LIMIT 1",
            [$managerId, $landlordId]
        );
        return !empty($row);
    }

    /** Whether two property managers both manage properties for the same landlord. */
    public static function propertyManagersShareLandlord(int $managerA, int $managerB): bool
    {
        $row = Database::fetch(
            "SELECT 1 AS ok
             FROM properties a
             JOIN properties b ON b.landlord_id = a.landlord_id AND b.archived_at IS NULL
             WHERE a.property_manager_id = ? AND b.property_manager_id = ? AND a.archived_at IS NULL
             LIMIT 1",
            [$managerA, $managerB]
        );
        return !empty($row);
    }

    /**
     * Whether one user may message another. Tenant-only users may reach
     * property managers, landlords, company maintenance, and admins; property
     * managers may only reach tenants they manage, but can still message other staff.
     */
    public static function canMessage(array $recipient, ?array $actor = null): bool
    {
        $actor = self::user($actor);
        if (!$actor) {
            return false;
        }
        $actorId = (int)($actor['id'] ?? 0);
        $recipientId = (int)($recipient['id'] ?? 0);
        if ($recipientId === 0 || $recipientId === $actorId) {
            return false;
        }

        $tenantOnlyActor = \is_tenant_only_user($actor);
        $tenantOnlyRecipient = \is_tenant_only_user($recipient);
        if ($tenantOnlyActor && $tenantOnlyRecipient) {
            return false;
        }
        if ($tenantOnlyActor) {
            if (\is_admin_user($recipient)) {
                return true;
            }
            $allowed = array_merge(
                self::propertyManagersForTenant($actorId),
                self::landlordsForTenant($actorId),
                self::maintenanceIdsForTenant($actorId)
            );
            return in_array($recipientId, $allowed, true);
        }
        if (\is_admin_user($actor)) {
            return true;
        }

        if ($tenantOnlyRecipient) {
            if (\has_role($actor, 'property_manager')) {
                return in_array($recipientId, self::managedTenantIds($actorId), true);
            }
            if (\has_role($actor, 'landlord')) {
                return in_array($recipientId, self::landlordTenantIds($actorId), true);
            }
            // Maintenance/admin-global staff can message tenants; other staff roles do not.
            return \has_role($actor, 'maintenance');
        }

        // Landlords must not message other landlords.
        if (\has_role($actor, 'landlord') && \has_role($recipient, 'landlord')) {
            return false;
        }

        // Property managers may message a landlord only if they manage a property for that landlord.
        if (\has_role($actor, 'property_manager') && \has_role($recipient, 'landlord')) {
            if (!self::managesForLandlord($actorId, $recipientId)) {
                return false;
            }
        }

        // Property managers may message another property manager only when they both
        // manage properties for the same landlord.
        if (\has_role($actor, 'property_manager') && \has_role($recipient, 'property_manager')) {
            if (!self::propertyManagersShareLandlord($actorId, $recipientId)) {
                return false;
            }
        }

        return true;
    }

    /** Abort with a 403 for the current request. */
    public static function deny(): void
    {
        http_response_code(403);
        require base_path('www/Views/errors/403.php');
        exit;
    }

    /** Require a resource check, aborting on failure. */
    public static function require(bool $allowed): void
    {
        if (!$allowed) {
            self::deny();
        }
    }

    /**
     * A staff member may only manage users below them in the role hierarchy
     * and within a company they both belong to. Admins may manage any user.
     */
    public static function canManageUser(array $target, ?array $actor = null): bool
    {
        $actor = self::user($actor);
        if (!$actor) {
            return false;
        }
        if (\is_admin_user($actor)) {
            return true;
        }
        if ((int)($actor['id'] ?? 0) === (int)($target['id'] ?? 0)) {
            // Editing one's own profile is allowed; role changes are already
            // restricted in StaffController.
            return true;
        }

        $actorLevel = self::LEVELS[\highest_role($actor) ?? ''] ?? 99;
        $targetLevel = self::LEVELS[\highest_role($target) ?? ''] ?? 99;
        if ($actorLevel >= $targetLevel) {
            return false;
        }

        $actorCompanies = array_map('intval', array_column(
            Database::fetchAll("SELECT company_id FROM company_user WHERE user_id = ?", [$actor['id']]),
            'company_id'
        ));
        $targetCompanies = array_map('intval', array_column(
            Database::fetchAll("SELECT company_id FROM company_user WHERE user_id = ?", [$target['id']]),
            'company_id'
        ));

        // Admin-created/unassigned staff may have no company membership (no company UI).
        // Allow management by role hierarchy in that case; it doesn't cross company
        // boundaries because the target is not in any company.
        if ($targetCompanies === []) {
            return true;
        }
        // An unscoped non-admin actor must not manage company-scoped staff.
        if ($actorCompanies === []) {
            return false;
        }

        return (bool) array_intersect($actorCompanies, $targetCompanies);
    }

    /**
     * Read-style property access: a tenant may view their own tenancy, and
     * staff may view properties inside their staff scope. Never use this for
     * staff mutations — residency alone must not grant staff authority.
     */
    public static function property(int $propertyId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        if (\is_tenant_user($user)) {
            $row = Database::fetch(
                "SELECT 1 FROM property_tenant pt
                 JOIN properties p ON p.id = pt.property_id
                 WHERE pt.property_id = ? AND pt.tenant_id = ?
                   AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$propertyId, $user['id']]
            );
            if ($row) {
                return true;
            }
            if (self::isTenantOnly($user)) {
                return false;
            }
        }
        $property = Database::fetch(
            "SELECT id, company_id, landlord_id, property_manager_id FROM properties WHERE id = ?",
            [$propertyId]
        );
        return $property ? \user_can_access_property($user, $property) : false;
    }

    /**
     * Staff authority over a property. Residency alone never qualifies:
     * property managers must be assigned to the property; landlords are scoped
     * to properties they own; maintenance is scoped by company; admins may act
     * on any property.
     */
    public static function staffProperty(int $propertyId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        $property = Database::fetch(
            "SELECT id, company_id, landlord_id, property_manager_id FROM properties WHERE id = ?",
            [$propertyId]
        );
        return $property ? \user_can_access_property($user, $property) : false;
    }

    public static function tenant(int $tenantId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        if ((int)($user['id'] ?? 0) === $tenantId) {
            return true;
        }
        if (self::isTenantOnly($user)) {
            $shared = Database::fetch(
                "SELECT 1
                 FROM property_tenant a
                 JOIN property_tenant b ON b.property_id = a.property_id AND b.moved_out_at IS NULL
                 WHERE a.tenant_id = ? AND a.moved_out_at IS NULL AND b.tenant_id = ?
                 LIMIT 1",
                [(int)($user['id'] ?? 0), $tenantId]
            );
            return $shared !== null;
        }
        $links = Database::fetchAll(
            "SELECT DISTINCT property_id FROM property_tenant WHERE tenant_id = ?",
            [$tenantId]
        );
        foreach ($links as $link) {
            if (self::staffProperty((int)$link['property_id'], $user)) {
                return true;
            }
        }
        return false;
    }

    public static function application(int $applicationId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        $row = Database::fetch(
            "SELECT p.company_id, p.landlord_id, p.property_manager_id
             FROM tenant_applications a
             LEFT JOIN properties p ON p.id = a.property_id
             WHERE a.id = ?",
            [$applicationId]
        );
        if (!$row) {
            return false;
        }
        $property = [
            'company_id' => $row['company_id'] ?? 0,
            'landlord_id' => $row['landlord_id'] ?? 0,
            'property_manager_id' => $row['property_manager_id'] ?? 0,
        ];
        return \user_can_access_property($user, $property);
    }

    public static function lease(int $leaseId, ?array $user = null): bool
    {
        $row = Database::fetch("SELECT property_id FROM leases WHERE id = ?", [$leaseId]);
        return $row ? self::property((int)$row['property_id'], $user) : false;
    }

    /** Staff authority over a lease (mutations, not tenant read access). */
    public static function staffLease(int $leaseId, ?array $user = null): bool
    {
        $row = Database::fetch("SELECT property_id FROM leases WHERE id = ?", [$leaseId]);
        return $row ? self::staffProperty((int)$row['property_id'], $user) : false;
    }

    public static function document(int $documentId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        $doc = Database::fetch(
            "SELECT documentable_type, documentable_id, uploaded_by FROM documents WHERE id = ?",
            [$documentId]
        );
        if (!$doc) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        if (($doc['documentable_type'] ?? '') === 'lease') {
            return self::lease((int)$doc['documentable_id'], $user);
        }
        if (($doc['documentable_type'] ?? '') === 'property') {
            return self::property((int)$doc['documentable_id'], $user);
        }
        return (int)($doc['uploaded_by'] ?? 0) === (int)($user['id'] ?? 0);
    }

    /** Staff authority over a document (archive/restore/delete). */
    public static function staffDocument(int $documentId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        $doc = Database::fetch(
            "SELECT documentable_type, documentable_id FROM documents WHERE id = ?",
            [$documentId]
        );
        if (!$doc) {
            return false;
        }
        if (\is_admin_user($user)) {
            return true;
        }
        if (($doc['documentable_type'] ?? '') === 'lease') {
            return self::staffLease((int)$doc['documentable_id'], $user);
        }
        if (($doc['documentable_type'] ?? '') === 'property') {
            return self::staffProperty((int)$doc['documentable_id'], $user);
        }
        return false;
    }

    public static function payment(int $paymentId, ?array $user = null): bool
    {
        $row = Database::fetch(
            "SELECT property_id FROM payments WHERE id = ?",
            [$paymentId]
        );
        return $row ? self::staffProperty((int)$row['property_id'], $user) : false;
    }

    public static function photo(int $photoId, ?array $user = null): bool
    {
        $row = Database::fetch("SELECT property_id FROM property_photos WHERE id = ?", [$photoId]);
        return $row ? self::property((int)$row['property_id'], $user) : false;
    }

    public static function ticket(int $ticketId, ?array $user = null): bool
    {
        $user = self::user($user);
        if (!$user) {
            return false;
        }
        $row = Database::fetch("SELECT property_id, tenant_id FROM tickets WHERE id = ?", [$ticketId]);
        if (!$row) {
            return false;
        }
        if (\is_tenant_user($user)) {
            if ((int)$row['tenant_id'] === (int)($user['id'] ?? 0)) {
                return true;
            }
            $link = Database::fetch(
                "SELECT 1 FROM property_tenant
                 WHERE tenant_id = ? AND property_id = ? AND moved_out_at IS NULL",
                [$user['id'], $row['property_id']]
            );
            if ($link) {
                return true;
            }
            if (self::isTenantOnly($user)) {
                return false;
            }
        }
        return self::property((int)$row['property_id'], $user);
    }

    /** Staff authority over a ticket (assignment, status, internal notes). */
    public static function staffTicket(int $ticketId, ?array $user = null): bool
    {
        $row = Database::fetch("SELECT property_id FROM tickets WHERE id = ?", [$ticketId]);
        return $row ? self::staffProperty((int)$row['property_id'], $user) : false;
    }
}
