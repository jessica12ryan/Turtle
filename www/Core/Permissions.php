<?php

namespace App\Core;

/**
 * Single source of truth for the permission matrix.
 *
 * The settings view, the save handler, the manifest test and access checks all
 * read from here so unknown permission names or modes cannot be stored.
 */
final class Permissions
{
    /** Allowed values for the settings.permissions_mode key. */
    public const MODES = ['default', 'custom'];

    /** @return array<string, string> permission key => English label */
    public static function labels(): array
    {
        return [
            'properties.access' => 'View Properties',
            'properties.create' => 'Create Properties',
            'properties.edit' => 'Edit Properties',
            'properties.archive' => 'Archive Properties',
            'properties.restore' => 'Restore Properties',
            'properties.delete' => 'Delete Properties',
            'photos.create' => 'Upload Photos',
            'photos.edit' => 'Edit Photos',
            'photos.download' => 'Download Photos',
            'photos.delete' => 'Delete Photos',
            'tenants.access' => 'View Tenants',
            'tenants.create' => 'Create Tenants',
            'tenants.edit' => 'Edit Tenants',
            'tenants.archive' => 'Archive Tenants',
            'tenants.restore' => 'Restore Tenants',
            'tenants.delete' => 'Delete Tenants',
            'leases.access' => 'View Documents',
            'leases.create' => 'Create Documents',
            'leases.archive' => 'Archive Documents',
            'leases.restore' => 'Restore Documents',
            'leases.delete' => 'Delete Documents',
            'documents.download' => 'Download Documents',
            'tickets.access' => 'View Tickets',
            'tickets.create' => 'Create Tickets',
            'tickets.assign' => 'Assign Tickets',
            'tickets.update_status' => 'Update Ticket Status',
            'tickets.archive' => 'Archive Tickets',
            'tickets.restore' => 'Restore Tickets',
            'tickets.delete' => 'Delete Tickets',
            'tickets.comment' => 'Comment on Tickets',
            'tickets.internal_comment' => 'Internal Comments on Tickets',
            'tickets.upload_photos' => 'Upload Photos/Documents to Tickets',
            'tickets.download_photos' => 'Download Photos/Documents from Tickets',
            'staff.access' => 'View Staff',
            'staff.create' => 'Create Staff',
            'staff.edit' => 'Edit Staff',
            'staff.archive' => 'Archive Staff',
            'staff.restore' => 'Restore Staff',
            'staff.delete' => 'Delete Staff',
            'resources.access' => 'View Resources',
            'resources.create' => 'Create Resources',
            'resources.edit' => 'Edit Resources',
            'resources.delete' => 'Delete Resources',
            'calendar.access' => 'View Calendar',
            'preventive_maintenance.access' => 'View Preventive Maintenance',
            'preventive_maintenance.create' => 'Create Preventive Maintenance',
            'preventive_maintenance.edit' => 'Edit Preventive Maintenance',
            'preventive_maintenance.service_update' => 'Update Preventive Maintenance',
            'preventive_maintenance.archive' => 'Archive Preventive Maintenance',
            'preventive_maintenance.restore' => 'Restore Preventive Maintenance',
            'preventive_maintenance.delete' => 'Delete Preventive Maintenance',
            'ai_assistant.access' => 'Use AI Assistant',
            'rents.access' => 'View Rents',
            'rents.payments.create' => 'Add Payments',
            'rents.payments.edit' => 'Edit Payments',
            'rents.payments.archive' => 'Archive Payments',
            'rents.payments.restore' => 'Restore Payments',
            'applications.view' => 'View Applications',
            'applications.edit' => 'Edit Applications',
            'applications.archive' => 'Archive Applications',
            'applications.restore' => 'Restore Applications',
            'applications.delete' => 'Delete Applications',
            'guest_chats.access' => 'View Guest Chats',
            'guest_chats.archive' => 'Archive Guest Chats',
            'guest_chats.restore' => 'Restore Guest Chats',
            'guest_chats.delete' => 'Delete Guest Chats',
            'dnr.access' => 'View DNR List',
            'dnr.create' => 'Add DNR Entry',
            'dnr.edit' => 'Edit DNR Entry',
            'dnr.delete' => 'Delete DNR Entry',
            'dnr.view_id' => 'View/Download ID',
            'dnr.view_comments' => 'View Comments',
        ];
    }

    /**
     * Permissions that exist in the system but are not shown in the settings
     * matrix (always granted by role defaults / code paths).
     *
     * @return list<string>
     */
    public static function implicit(): array
    {
        return ['home.access'];
    }

    /** @return list<string> Matrix-configurable permission keys. */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    /** @return list<string> Every known permission key, including implicit ones. */
    public static function allKnown(): array
    {
        return array_values(array_unique(array_merge(self::implicit(), self::all())));
    }

    public static function isValid(string $permission): bool
    {
        return in_array($permission, self::allKnown(), true);
    }

    public static function isValidMode(string $mode): bool
    {
        return in_array($mode, self::MODES, true);
    }

    /** @return array<string, string> first segment => display group */
    public static function groupOverrides(): array
    {
        return [
            'documents' => 'leases',
        ];
    }

    /** @return array<string, string> group key => label */
    public static function groupLabels(): array
    {
        return [
            'ai_assistant' => 'AI Assistant',
            'guest_chats' => 'Guest Chats',
            'preventive_maintenance' => 'Preventive Maintenance',
            'dnr' => 'Do Not Rent List',
        ];
    }

    /**
     * Permission keys grouped for the settings matrix.
     *
     * @return array<string, list<string>>
     */
    public static function groups(): array
    {
        $overrides = self::groupOverrides();
        $groups = [];
        foreach (self::all() as $permission) {
            $group = explode('.', $permission, 2)[0];
            $group = $overrides[$group] ?? $group;
            $groups[$group][] = $permission;
        }
        return $groups;
    }

    /** @return array<string, list<string>> role => default permissions */
    public static function defaults(): array
    {
        return [
            'landlord' => [
                'home.access',
                'properties.access', 'properties.create', 'properties.edit', 'properties.archive', 'properties.restore',
                'photos.create', 'photos.edit', 'photos.download', 'photos.delete',
                'tenants.access', 'tenants.create', 'tenants.edit', 'tenants.archive', 'tenants.restore',
                'leases.access', 'leases.create', 'leases.archive', 'leases.restore',
                'tickets.access', 'tickets.create', 'tickets.assign', 'tickets.update_status', 'tickets.archive', 'tickets.restore', 'tickets.comment', 'tickets.internal_comment', 'tickets.upload_photos', 'tickets.download_photos',
                'staff.access', 'staff.create', 'staff.edit', 'staff.archive', 'staff.restore',
                'resources.access', 'resources.create', 'resources.edit', 'resources.delete',
                'calendar.access',
                'preventive_maintenance.access', 'preventive_maintenance.create', 'preventive_maintenance.edit', 'preventive_maintenance.service_update', 'preventive_maintenance.archive', 'preventive_maintenance.restore',
                'documents.download',
                'ai_assistant.access',
                'rents.access', 'rents.payments.create', 'rents.payments.edit', 'rents.payments.archive', 'rents.payments.restore',
                'applications.view', 'applications.edit', 'applications.archive', 'applications.restore',
                'guest_chats.access', 'guest_chats.archive', 'guest_chats.restore',
                'dnr.access', 'dnr.create', 'dnr.edit', 'dnr.delete', 'dnr.view_id', 'dnr.view_comments',
            ],
            'property_manager' => [
                'home.access',
                'properties.access', 'properties.edit',
                'photos.create', 'photos.edit', 'photos.download', 'photos.delete',
                'tenants.access', 'tenants.create', 'tenants.edit',
                'leases.access', 'leases.create',
                'tickets.access', 'tickets.create', 'tickets.assign', 'tickets.update_status', 'tickets.comment', 'tickets.internal_comment', 'tickets.upload_photos', 'tickets.download_photos',
                'staff.access',
                'resources.access', 'resources.create', 'resources.edit', 'resources.delete',
                'calendar.access',
                'preventive_maintenance.access', 'preventive_maintenance.create', 'preventive_maintenance.service_update',
                'documents.download',
                'ai_assistant.access',
                'rents.access', 'rents.payments.create',
                'applications.view', 'applications.edit',
                'guest_chats.access',
                'dnr.access', 'dnr.create',
            ],
            'maintenance' => [
                'home.access',
                'properties.access',
                'photos.download',
                'tenants.access',
                'staff.access',
                'tickets.access', 'tickets.create', 'tickets.assign', 'tickets.update_status', 'tickets.comment', 'tickets.internal_comment', 'tickets.upload_photos', 'tickets.download_photos',
                'preventive_maintenance.access', 'preventive_maintenance.create', 'preventive_maintenance.service_update',
            ],
            'tenant' => [
                'home.access',
                'properties.access',
                'tenants.access',
                'tickets.access', 'tickets.create', 'tickets.comment', 'tickets.upload_photos', 'tickets.download_photos',
                'resources.access',
                'leases.access',
                'documents.download',
                'rents.access',
            ],
        ];
    }

    /**
     * Permissions the tenant role must never hold, even via custom toggles.
     *
     * @return list<string>
     */
    public static function tenantNever(): array
    {
        return [
            'properties.create', 'properties.edit', 'properties.archive', 'properties.restore', 'properties.delete',
            'photos.create', 'photos.edit', 'photos.download', 'photos.delete',
            'tenants.create', 'tenants.edit', 'tenants.archive', 'tenants.restore', 'tenants.delete',
            'leases.create', 'leases.archive', 'leases.restore', 'leases.delete',
            'tickets.archive', 'tickets.restore', 'tickets.delete', 'tickets.internal_comment',
            'staff.access', 'staff.create', 'staff.edit', 'staff.archive', 'staff.restore', 'staff.delete',
            'resources.create', 'resources.edit', 'resources.delete',
            'calendar.access',
            'preventive_maintenance.access', 'preventive_maintenance.create', 'preventive_maintenance.edit', 'preventive_maintenance.service_update', 'preventive_maintenance.archive', 'preventive_maintenance.restore', 'preventive_maintenance.delete',
            'ai_assistant.access',
            'rents.payments.create', 'rents.payments.edit', 'rents.payments.archive', 'rents.payments.restore',
            'applications.view', 'applications.edit', 'applications.archive', 'applications.restore', 'applications.delete',
            'guest_chats.access', 'guest_chats.archive', 'guest_chats.restore', 'guest_chats.delete',
            'dnr.access', 'dnr.create', 'dnr.edit', 'dnr.delete', 'dnr.view_id', 'dnr.view_comments',
        ];
    }

    /**
     * Permissions always available to the tenant role and not configurable.
     *
     * @return list<string>
     */
    public static function tenantAlways(): array
    {
        return ['properties.access', 'tenants.access'];
    }

    /** @return array<string, list<string>> role => permissions blocked in custom mode */
    public static function blockedForRole(): array
    {
        return [
            'maintenance' => [
                'staff.create', 'staff.edit', 'staff.archive', 'staff.restore', 'staff.delete',
                'properties.delete', 'tenants.delete', 'leases.delete',
                'rents.access', 'rents.payments.create', 'rents.payments.edit', 'rents.payments.archive', 'rents.payments.restore',
                'applications.delete', 'guest_chats.delete',
            ],
            'tenant' => self::tenantNever(),
        ];
    }

    /**
     * Permissions rendered as a non-interactive dash for a role in the matrix.
     *
     * @return list<string>
     */
    public static function hiddenForRole(string $role): array
    {
        if ($role === 'tenant') {
            return array_values(array_unique(array_merge(self::tenantNever(), self::tenantAlways())));
        }
        return self::blockedForRole()[$role] ?? [];
    }
}
