<?php

namespace Tests\Integration;

use App\Core\Access;
use App\Core\Database;

final class AccessCoverageIntegrationTest extends IntegrationTestCase
{
    public function testApplicationLeasePaymentPhotoTicketAndDocumentAccess(): void
    {
        $companyId = $this->insertCompany('Acme');
        $landlordId = $this->insertUser('landlord@example.com', 'landlord');
        $managerId = $this->insertUser('pm@example.com', 'property_manager');
        $tenantId = $this->insertUser('tenant@example.com', 'tenant');
        $otherTenantId = $this->insertUser('other@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Prop');
        Database::execute('UPDATE properties SET property_manager_id = ? WHERE id = ?', [$managerId, $propertyId]);
        Database::execute('INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())', [$propertyId, $tenantId]);

        $adminId = $this->insertUser('admin@example.com', 'admin');
        $admin = Database::fetch('SELECT * FROM users WHERE id = ?', [$adminId]);
        $landlord = Database::fetch('SELECT * FROM users WHERE id = ?', [$landlordId]);
        $manager = Database::fetch('SELECT * FROM users WHERE id = ?', [$managerId]);
        $tenant = Database::fetch('SELECT * FROM users WHERE id = ?', [$tenantId]);
        $otherTenant = Database::fetch('SELECT * FROM users WHERE id = ?', [$otherTenantId]);

        $appId = Database::insert(
            "INSERT INTO tenant_applications (property_id, status, data, notes, created_at, updated_at)
             VALUES (?, 'new', ?, '', NOW(), NOW())",
            [$propertyId, json_encode(['name' => 'A B'])]
        );
        self::assertTrue(Access::application($appId, $admin));
        self::assertTrue(Access::application($appId, $manager));
        self::assertFalse(Access::application($appId, $otherTenant));
        self::assertFalse(Access::application(999999, $otherTenant));

        $leaseId = Database::insert(
            "INSERT INTO leases (property_id, tenant_id, title, document_type, description, uploaded_by, created_at, updated_at)
             VALUES (?, ?, 'Lease', 'lease', 'desc', ?, NOW(), NOW())",
            [$propertyId, $tenantId, $landlordId]
        );
        self::assertTrue(Access::lease($leaseId, $tenant));
        self::assertTrue(Access::staffLease($leaseId, $manager));
        self::assertFalse(Access::staffLease($leaseId, $tenant));

        $docId = Database::insert(
            "INSERT INTO documents (documentable_type, documentable_id, file_path, original_name, size, mime_type, uploaded_by, created_at, updated_at)
             VALUES ('lease', ?, 'a.txt', 'a.txt', 1, 'text/plain', ?, NOW(), NOW())",
            [$leaseId, $landlordId]
        );
        self::assertTrue(Access::document($docId, $tenant));
        self::assertTrue(Access::staffDocument($docId, $manager));
        self::assertFalse(Access::staffDocument($docId, $tenant));

        $propDocId = Database::insert(
            "INSERT INTO documents (documentable_type, documentable_id, file_path, original_name, size, mime_type, uploaded_by, created_at, updated_at)
             VALUES ('property', ?, 'b.txt', 'b.txt', 1, 'text/plain', ?, NOW(), NOW())",
            [$propertyId, $landlordId]
        );
        self::assertTrue(Access::document($propDocId, $manager));
        self::assertTrue(Access::staffDocument($propDocId, $manager));

        $ownDocId = Database::insert(
            "INSERT INTO documents (documentable_type, documentable_id, file_path, original_name, size, mime_type, uploaded_by, created_at, updated_at)
             VALUES ('user', ?, 'c.txt', 'c.txt', 1, 'text/plain', ?, NOW(), NOW())",
            [$tenantId, $tenantId]
        );
        self::assertTrue(Access::document($ownDocId, $tenant));
        self::assertFalse(Access::staffDocument($ownDocId, $tenant));

        $photoId = Database::insert(
            "INSERT INTO property_photos (property_id, file_path, original_name, mime_type, is_main, sort_order, created_at)
             VALUES (?, 'p.jpg', 'p.jpg', 'image/jpeg', 0, 0, NOW())",
            [$propertyId]
        );
        self::assertTrue(Access::photo($photoId, $tenant));
        self::assertFalse(Access::photo($photoId, $otherTenant));

        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at)
             VALUES (?, ?, 'Leak', 'desc', 'general_repair', 'open', 'low', NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        self::assertTrue(Access::ticket($ticketId, $tenant));
        self::assertTrue(Access::ticket($ticketId, $manager));
        self::assertFalse(Access::ticket($ticketId, $otherTenant));
        self::assertTrue(Access::staffTicket($ticketId, $manager));
        self::assertFalse(Access::staffTicket($ticketId, $tenant));
    }
}
