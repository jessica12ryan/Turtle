<?php

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;
use App\Core\Mailer;

class TicketController
{
    public function index(): void
    {
        $auth = Auth::instance();
        $user = $auth->user();
        $canSeeArchived = can('tickets.archive') || can('tickets.restore');
        $showArchived = $canSeeArchived && !empty($_GET['show_archived']);
        $archivedClause = $showArchived ? '' : ' AND t.archived_at IS NULL';

        $query = "SELECT t.*, p.name as property_name, u.name as tenant_name, a.name as assignee_name,
                         t.archived_at
                  FROM tickets t 
                  LEFT JOIN properties p ON p.id = t.property_id 
                  JOIN users u ON u.id = t.tenant_id 
                  LEFT JOIN users a ON a.id = t.assigned_to 
                  WHERE 1=1{$archivedClause}";
        $params = [];

        if (is_tenant_only_user($user)) {
            $query .= " AND (t.tenant_id = ? OR t.property_id IN (SELECT property_id FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL)) AND t.status != 'closed'";
            $params[] = $auth->id();
            $params[] = $auth->id();
        } elseif (is_admin_user($user)) {
            // Admin sees all tickets
        } elseif (is_staff_access_user($user)) {
            $propertyIdList = implode(',', accessible_property_ids($user)) ?: '0';
            $assignedClause = has_role($user, 'maintenance') ? 't.assigned_to = ? OR ' : '';
            $query .= " AND ({$assignedClause}t.property_id IN ({$propertyIdList}))";
            if (has_role($user, 'maintenance')) {
                $params[] = $auth->id();
            }
        }

        $query .= " ORDER BY t.archived_at IS NULL DESC, t.created_at DESC";

        $tickets = Database::fetchAll($query, $params);

        // A tenant with staff roles also sees tickets tied to their own active
        // tenancy, even when that property is outside their staff scope.
        if (is_tenant_user($user) && !is_tenant_only_user($user)) {
            $own = Database::fetchAll(
                "SELECT t.*, p.name as property_name, u.name as tenant_name, a.name as assignee_name,
                        t.archived_at
                 FROM tickets t
                 LEFT JOIN properties p ON p.id = t.property_id
                 JOIN users u ON u.id = t.tenant_id
                 LEFT JOIN users a ON a.id = t.assigned_to
                 WHERE 1=1{$archivedClause}
                   AND (t.tenant_id = ? OR t.property_id IN (
                       SELECT property_id FROM property_tenant WHERE tenant_id = ? AND moved_out_at IS NULL
                   ))",
                [$auth->id(), $auth->id()]
            );
            $seen = array_map(static fn($t) => (int)$t['id'], $tickets);
            foreach ($own as $ticket) {
                if (!in_array((int)$ticket['id'], $seen, true)) {
                    $tickets[] = $ticket;
                }
            }
            usort($tickets, static function (array $a, array $b): int {
                $aArchived = empty($a['archived_at']) ? 0 : 1;
                $bArchived = empty($b['archived_at']) ? 0 : 1;
                if ($aArchived !== $bArchived) {
                    return $aArchived <=> $bArchived;
                }
                return strcmp((string)$b['created_at'], (string)$a['created_at']);
            });
        }

        $paginationInput = pagination_input($_GET);
        $pagination = pagination_meta($paginationInput, count($tickets), '/tickets', ['show_archived' => $showArchived ? '1' : '']);
        $tickets = array_slice($tickets, $pagination['offset'], $pagination['perPage']);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Tickets']);
        $view->render('tickets/index', compact('tickets', 'showArchived', 'pagination'));
    }

    public function create(): void
    {
        $auth = Auth::instance();
        $user = $auth->user();

        if (is_tenant_only_user($user)) {
            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN users u ON u.id = p.landlord_id
                 JOIN property_tenant pt ON pt.property_id = p.id 
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [$auth->id()]
            );
        } elseif (is_admin_user($user)) {
            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE p.archived_at IS NULL 
                 ORDER BY p.name"
            );
        } else {
            [$scope, $params] = property_scope_sql($user, 'p');
            $properties = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p 
                 JOIN users u ON u.id = p.landlord_id 
                 WHERE {$scope} AND p.archived_at IS NULL 
                 ORDER BY p.name",
                $params
            );
        }

        if (is_tenant_user($user) && !is_tenant_only_user($user)) {
            $seenIds = array_map(static fn($p) => (int)$p['id'], $properties);
            $own = Database::fetchAll(
                "SELECT p.*, u.name as landlord_name FROM properties p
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

        $categories = ['plumbing', 'electrical', 'hvac', 'appliances', 'structural', 'pest_control', 'general_repair', 'other'];
        $priorities = ['low', 'medium', 'high', 'emergency'];

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Create Ticket']);
        $view->render('tickets/create', compact('properties', 'categories', 'priorities'));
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
            'subject' => 'required|max:255',
            'description' => 'required',
            'category' => 'required',
            'priority' => 'required',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/tickets/create');
        }
        Access::require(Access::property((int)$_POST['property_id']));

        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'open', ?, NOW(), NOW())",
            [(int)$_POST['property_id'], Auth::instance()->id(), $_POST['subject'], $_POST['description'], $_POST['category'], $_POST['priority']]
        );

        $this->uploadTicketFiles($ticketId, null);

        $actorId = (int) Auth::instance()->id();
        notifyTicketInApp($ticketId, 'ticket_created', 'New ticket: ' . $_POST['subject'], $actorId);

        $ticket = Database::fetch(
            "SELECT t.subject, t.priority, p.name AS property_name
             FROM tickets t LEFT JOIN properties p ON p.id = t.property_id
             WHERE t.id = ?",
            [$ticketId]
        );
        $subject = (string) ($ticket['subject'] ?? $_POST['subject']);
        $body = 'A new ticket was created.<br><br><strong>Subject:</strong> ' . h($subject);
        if (!empty($ticket['property_name'])) {
            $body .= '<br><strong>Property:</strong> ' . h((string) $ticket['property_name']);
        }
        $body .= '<br><strong>Priority:</strong> ' . h(ucfirst((string) ($ticket['priority'] ?? $_POST['priority'])));
        $this->notifyTicketEmails($ticketId, 'ticket_created', 'New Ticket: ' . $subject, $body, $actorId);

        log_activity('ticket.created', "Ticket '{$_POST['subject']}' created");
        flash('success', __('Ticket created successfully.'));
        redirect('/tickets/' . $ticketId);
    }

    public function show(int $id): void
    {
        $ticket = Database::fetch(
            "SELECT t.*, p.name as property_name, p.landlord_id, p.company_id, p.property_manager_id,
                    u.name as tenant_name, a.name as assignee_name 
             FROM tickets t 
             JOIN properties p ON p.id = t.property_id 
             JOIN users u ON u.id = t.tenant_id 
             LEFT JOIN users a ON a.id = t.assigned_to 
             WHERE t.id = ?",
            [$id]
        );
        $canSeeArchived = can('tickets.archive') || can('tickets.restore');
        if (!$ticket || (!empty($ticket['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::ticket($id));

        $user = Auth::instance()->user();
        if (is_tenant_only_user($user)) {
            if ($ticket['status'] === 'closed') {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
            $assigned = Database::fetch(
                "SELECT 1 FROM property_tenant WHERE tenant_id = ? AND property_id = ? AND moved_out_at IS NULL",
                [$user['id'], $ticket['property_id']]
            );
            if (!$assigned && $ticket['tenant_id'] != $user['id']) {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
        }

        $canManageTicket = Access::staffTicket($id);
        $comments = Database::fetchAll(
            "SELECT tc.*, u.name as user_name, u.role as user_role, u.secondary_roles FROM ticket_comments tc 
             JOIN users u ON u.id = tc.user_id 
             WHERE tc.ticket_id = ? ORDER BY tc.created_at ASC",
            [$id]
        );
        if (!$canManageTicket) {
            $comments = array_values(array_filter(
                $comments,
                static fn(array $comment): bool => empty($comment['is_internal'])
            ));
        }

        $staffUsers = [];
        if ($canManageTicket && !$ticket['archived_at'] && can('tickets.assign')) {
            $staffUsers = $this->assignableStaffForProperty($ticket);
        }

        $files = Database::fetchAll(
            "SELECT * FROM ticket_files WHERE ticket_id = ? ORDER BY created_at ASC",
            [$id]
        );

        $statuses = ticket_statuses();
        $categories = ['plumbing', 'electrical', 'hvac', 'appliances', 'structural', 'pest_control', 'general_repair', 'other'];
        $priorities = ['low', 'medium', 'high', 'emergency'];

        $view = new View();
        $view->layout('layouts/main', ['title' => $ticket['subject']]);
        $view->render('tickets/show', compact('ticket', 'comments', 'files', 'staffUsers', 'statuses', 'categories', 'priorities', 'canManageTicket'));
    }

    public function assign(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffTicket($id));

        // The "Unassigned" option submits an empty string; normalize it to NULL.
        $assignedTo = $_POST['assigned_to'] ?? null;
        $assignedTo = ($assignedTo === '' || $assignedTo === null) ? null : (int)$assignedTo;

        $assignee = null;
        if ($assignedTo !== null) {
            $assignee = Database::fetch(
                "SELECT id, name, email, role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL",
                [$assignedTo]
            );
            if (!$assignee) {
                flash('error', __('Selected assignee is invalid.'));
                redirectBack();
            }

            $property = Database::fetch(
                "SELECT company_id, property_manager_id FROM properties WHERE id = ?",
                [$ticket['property_id']]
            );
            if (!$property || !$this->canBeTicketAssignee($assignee, $property)) {
                flash('error', __('Selected assignee is not a staff member with access to this property.'));
                redirectBack();
            }
        }

        // Assigning moves the ticket to in progress; unassigning leaves the status untouched.
        $status = $assignedTo !== null ? 'in_progress' : $ticket['status'];
        Database::execute(
            "UPDATE tickets SET assigned_to = ?, status = ?, updated_at = NOW() WHERE id = ?",
            [$assignedTo, $status, $id]
        );

        $user = Auth::instance()->user();
        if ($assignee) {
            $commentBody = ticket_assignment_comment_body($user['name'], $assignee['name']);
            if ((int)$assignedTo !== (int)($user['id'] ?? 0) && Access::staffTicket($id, $assignee)) {
                $assigneeRole = highest_role($assignee) ?? (string)($assignee['role'] ?? '');
                $assigneeNotify = !empty($assignee['email']) && shouldNotifyEmail('ticket_assigned', $assigneeRole);
                if (!$assigneeNotify && !empty($assignee['email'])) {
                    foreach (effective_roles($assignee) as $assigneeRoleCandidate) {
                        if (shouldNotifyEmail('ticket_assigned', $assigneeRoleCandidate)) {
                            $assigneeNotify = true;
                            break;
                        }
                    }
                }
                if ($assigneeNotify) {
                    Mailer::sendTemplate(
                        $assignee['email'],
                        'Ticket Assigned: ' . $ticket['subject'],
                        'Hello ' . h($assignee['name']) . ',',
                        'A ticket has been assigned to you.<br><br><strong>Subject:</strong> ' . h($ticket['subject']) . '<br><strong>Priority:</strong> ' . ucfirst($ticket['priority']),
                        \site_url() . '/tickets/' . $id,
                        'View Ticket'
                    );
                }
                notifyInApp((int)$assignedTo, 'ticket_assigned', 'A ticket has been assigned to you: ' . $ticket['subject']);
            }
        } else {
            $commentBody = ticket_assignment_comment_body($user['name'], null);
        }

        Database::insert(
            "INSERT INTO ticket_comments (ticket_id, user_id, body, is_system, created_at) VALUES (?, ?, ?, 1, NOW())",
            [$id, $user['id'], $commentBody]
        );

        log_activity('ticket.assigned', "Ticket #{$id} assigned");
        flash('success', __('Ticket assigned successfully.'));
        redirect('/tickets/' . $id);
    }

    public function restore(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }

        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NOT NULL", [$id]);
        if (!$ticket) {
            flash('error', __('Ticket not found or already restored.'));
            redirect('/tickets?show_archived=1');
        }
        Access::require(Access::staffTicket($id));

        $conflicts = $this->restoreConflicts($ticket);
        if ($conflicts['property_missing'] || $conflicts['assignee_invalid']) {
            redirect('/tickets/' . $id . '/restore-conflict');
        }

        $assigneeId = !empty($ticket['assigned_to']) ? (int)$ticket['assigned_to'] : null;
        $this->performRestore($id, (int)$ticket['property_id'], $assigneeId, null, false);
    }

    public function restoreConflict(int $id): void
    {
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NOT NULL", [$id]);
        if (!$ticket) {
            flash('error', __('Ticket not found or already restored.'));
            redirect('/tickets?show_archived=1');
        }
        Access::require(Access::staffTicket($id));

        $conflicts = $this->restoreConflicts($ticket);
        if (!$conflicts['property_missing'] && !$conflicts['assignee_invalid']) {
            redirect('/tickets?show_archived=1');
        }

        $properties = $this->restoreProperties();
        $managersByProperty = [];
        foreach ($properties as $property) {
            $managersByProperty[(string)$property['id']] = array_map(
                fn($u) => (string)$u['id'],
                $this->assignableStaffForProperty($property)
            );
        }

        $currentProperty = $conflicts['property_missing']
            ? null
            : Database::fetch(
                "SELECT id, name, company_id, property_manager_id FROM properties WHERE id = ?",
                [$ticket['property_id']]
            );
        $initialManagers = $currentProperty ? $this->assignableStaffForProperty($currentProperty) : [];

        $managerNames = [];
        foreach (Database::fetchAll("SELECT id, name, email FROM users WHERE archived_at IS NULL", []) as $user) {
            $managerNames[(string)$user['id']] = $user['name'] . ' (' . $user['email'] . ')';
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => __('Restore Ticket')]);
        $view->render('tickets/restore_conflict', compact(
            'ticket',
            'conflicts',
            'properties',
            'managersByProperty',
            'initialManagers',
            'managerNames'
        ));
    }

    public function restoreResolve(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }

        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NOT NULL", [$id]);
        if (!$ticket) {
            flash('error', __('Ticket not found or already restored.'));
            redirect('/tickets?show_archived=1');
        }
        Access::require(Access::staffTicket($id));

        $conflicts = $this->restoreConflicts($ticket);
        $errorRedirect = '/tickets/' . $id . '/restore-conflict';
        $propertyId = (int)$ticket['property_id'];

        if ($conflicts['property_missing']) {
            $candidate = (string)($_POST['property_id'] ?? '');
            $allowed = array_map(fn($p) => (string)$p['id'], $this->restoreProperties());
            if ($candidate === '' || !in_array($candidate, $allowed, true)) {
                flash('error', __('Selected property is invalid.'));
                redirect($errorRedirect);
            }
            $propertyId = (int)$candidate;
        }

        $assignmentChanged = $conflicts['assignee_invalid'];
        $assigneeId = $conflicts['assignee_invalid'] ? null : (!empty($ticket['assigned_to']) ? (int)$ticket['assigned_to'] : null);
        $assigneeName = $conflicts['assignee_invalid'] ? null : ($conflicts['assignee_name'] ?? null);
        $property = Database::fetch(
            "SELECT id, name, company_id, landlord_id, property_manager_id FROM properties WHERE id = ? AND archived_at IS NULL",
            [$propertyId]
        );
        if (!$property) {
            flash('error', __('Selected property is invalid.'));
            redirect($errorRedirect);
        }

        if ($conflicts['assignee_invalid']) {
            $value = (string)($_POST['assigned_to'] ?? '');
            if ($value === '' || $value === 'unassign') {
                $assigneeId = null;
                $assigneeName = null;
            } else {
                $allowed = array_map(fn($u) => (string)$u['id'], $this->assignableStaffForProperty($property));
                if (!ctype_digit($value) || !in_array($value, $allowed, true)) {
                    flash('error', __('Selected assignee does not have access to this property.'));
                    redirect($errorRedirect);
                }
                $assigneeId = (int)$value;
                $row = Database::fetch("SELECT name FROM users WHERE id = ?", [$assigneeId]);
                $assigneeName = $row['name'] ?? 'Unknown';
            }
        } elseif ($assigneeId !== null) {
            $assignee = Database::fetch("SELECT * FROM users WHERE id = ? AND archived_at IS NULL", [$assigneeId]);
            if (!$assignee || !$this->canBeTicketAssignee($assignee, $property)) {
                flash('error', __('Selected assignee does not have access to this property.'));
                redirect($errorRedirect);
            }
        }

        $this->performRestore($id, $propertyId, $assigneeId, $assigneeName, $assignmentChanged);
    }

    public function status(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffTicket($id));

        $submittedStatus = (string)($_POST['status'] ?? '');
        if (!is_valid_ticket_status($submittedStatus)) {
            flash('error', __('Invalid ticket status.'));
            redirect('/tickets/' . $id);
        }

        $oldStatus = str_replace('_', ' ', $ticket['status']);
        $newStatus = str_replace('_', ' ', $submittedStatus);

        $closedAtExpr = $submittedStatus === 'closed' ? 'NOW()' : 'NULL';
        Database::execute(
            "UPDATE tickets SET status = ?, closed_at = {$closedAtExpr}, updated_at = NOW() WHERE id = ?",
            [$submittedStatus, $id]
        );

        $user = Auth::instance()->user();
        Database::insert(
            "INSERT INTO ticket_comments (ticket_id, user_id, body, is_system, created_at) VALUES (?, ?, ?, 1, NOW())",
            [$id, $user['id'], $user['name'] . ' changed ticket status from ' . $oldStatus . ' to ' . $newStatus]
        );

        $statusLabel = ucfirst($newStatus);
        $statusMessage = 'Ticket status updated: ' . $ticket['subject'] . ' — ' . $statusLabel;
        $ticketUrl = \site_url() . '/tickets/' . $id;
        $context = [
            'ticket_id' => $id,
            'exclude_user_ids' => [(int)($user['id'] ?? 0)],
        ];

        foreach (notificationRecipients('ticket_status_updated', 'email', $context) as $recipient) {
            if (empty($recipient['email'])) {
                continue;
            }
            Mailer::sendTemplate(
                (string)$recipient['email'],
                'Ticket Update: ' . $ticket['subject'],
                'Hello ' . h((string)$recipient['name']) . ',',
                'A ticket status has been updated.<br><br><strong>Subject:</strong> ' . h($ticket['subject']) . '<br><strong>New Status:</strong> ' . h($statusLabel),
                $ticketUrl,
                'View Ticket'
            );
        }

        foreach (notificationRecipients('ticket_status_updated', 'inapp', $context) as $recipient) {
            notifyInAppResolved($recipient, 'ticket_status_updated', $statusMessage);
        }

        log_activity('ticket.status_updated', "Ticket #{$id} status updated");
        flash('success', __('Ticket status updated.'));
        redirect('/tickets/' . $id);
    }

    public function comment(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::ticket($id));

        $user = Auth::instance()->user();
        if (is_tenant_only_user($user)) {
            if ($ticket['status'] === 'closed') {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
            $assigned = Database::fetch(
                "SELECT 1 FROM property_tenant WHERE tenant_id = ? AND property_id = ? AND moved_out_at IS NULL",
                [$user['id'], $ticket['property_id']]
            );
            if (!$assigned && $ticket['tenant_id'] != $user['id']) {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
        }

        $wantsInternal = !empty($_POST['is_internal']);
        if ($wantsInternal && !can('tickets.internal_comment')) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $validator = new Validator();
        if (!$validator->validate($_POST, ['body' => 'required'])) {
            flash('error', __('Comment cannot be empty.'));
            redirect('/tickets/' . $id);
        }

        $isInternal = ($wantsInternal && Access::staffTicket($id)) ? 1 : 0;

        $commentId = Database::insert(
            "INSERT INTO ticket_comments (ticket_id, user_id, body, is_internal, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$id, Auth::instance()->id(), $_POST['body'], $isInternal]
        );

        $this->uploadTicketFiles((int)$id, $commentId);

        $actorId = (int) Auth::instance()->id();
        if ($isInternal === 1) {
            $event = 'ticket_internal_comment';
            $data = 'New internal comment on ticket: ' . $ticket['subject'];
            foreach (ticketNotificationRecipients($id, $event, false) as $recipient) {
                $recipientId = $recipient['id'];
                if ($recipientId <= 0 || $recipientId === $actorId) {
                    continue;
                }
                notifyInAppResolved($recipient, $event, $data);
            }
            $this->notifyTicketEmails(
                $id,
                $event,
                'Internal Comment: ' . $ticket['subject'],
                'A new internal ticket comment was posted.<br><br><strong>Subject:</strong> ' . h($ticket['subject']),
                $actorId,
                false
            );
        } else {
            notifyTicketInApp($id, 'ticket_comment', 'New comment on ticket: ' . $ticket['subject'], $actorId, true);
            $this->notifyTicketEmails(
                $id,
                'ticket_comment',
                'New Comment: ' . $ticket['subject'],
                'A new ticket comment was posted.<br><br><strong>Subject:</strong> ' . h($ticket['subject']),
                $actorId,
                true
            );
        }

        log_activity('ticket.comment_added', "Comment added to ticket #{$id}");
        flash('success', __('Comment added successfully.'));
        redirect('/tickets/' . $id);
    }

    public function uploadPhotos(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::ticket($id));

        $user = Auth::instance()->user();
        if (is_tenant_only_user($user)) {
            if ($ticket['status'] === 'closed') {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
            $assigned = Database::fetch(
                "SELECT 1 FROM property_tenant WHERE tenant_id = ? AND property_id = ? AND moved_out_at IS NULL",
                [$user['id'], $ticket['property_id']]
            );
            if (!$assigned && $ticket['tenant_id'] != $user['id']) {
                http_response_code(403);
                require base_path('www/Views/errors/403.php');
                return;
            }
        }

        $this->uploadTicketFiles((int)$id, null);
        redirect('/tickets/' . $id);
    }

    public function downloadFile(int $ticketId, int $fileId): void
    {
        $auth = Auth::instance();
        $user = $auth->user();

        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ?", [$ticketId]);
        $canSeeArchived = can('tickets.archive') || can('tickets.restore');
        if (!$ticket || (!empty($ticket['archived_at']) && !$canSeeArchived)) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::ticket($ticketId));
        if (is_tenant_only_user($user) && ($ticket['status'] ?? '') === 'closed') {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }


        $file = Database::fetch("SELECT * FROM ticket_files WHERE id = ? AND ticket_id = ?", [$fileId, $ticketId]);
        if (!$file) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $realFull = resolve_secure_path((string)($file['file_path'] ?? ''), base_path('storage/uploads/ticket_files'));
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
        header('Content-Disposition: attachment; filename="' . sanitize_filename((string)($file['original_name'] ?? basename($realFull))) . '"');
        header('Content-Length: ' . (string)filesize($realFull));
        readfile($realFull);
        exit;
    }

    /**
     * Send ticket-scoped emails using the same recipient resolution and
     * role/event preference checks as ticket in-app notifications.
     */
    private function notifyTicketEmails(
        int $ticketId,
        string $event,
        string $subject,
        string $body,
        ?int $excludeUserId = null,
        bool $includeTenants = true
    ): void {
        foreach (ticketNotificationRecipients($ticketId, $event, $includeTenants, 'email') as $recipient) {
            $recipientId = $recipient['id'];
            if ($recipientId <= 0 || ($excludeUserId !== null && $recipientId === $excludeUserId)) {
                continue;
            }

            $email = $recipient['email'];
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            try {
                Mailer::sendTemplate(
                    $email,
                    $subject,
                    'Hello ' . h($recipient['name'] !== '' ? $recipient['name'] : 'User') . ',',
                    $body,
                    \site_url() . '/tickets/' . $ticketId,
                    'View Ticket'
                );
            } catch (\Throwable $e) {
                \App\Core\Logger::error("Ticket email '{$event}' failed for user #{$recipientId}: " . $e->getMessage());
            }
        }
    }

    private function uploadTicketFiles(int $ticketId, ?int $commentId): void
    {
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) {
            return;
        }

        $hasFiles = false;
        foreach ($_FILES['attachments']['error'] as $err) {
            if ($err === UPLOAD_ERR_OK) {
                $hasFiles = true;
                break;
            }
        }
        if (!$hasFiles) {
            return;
        }

        if (!can('tickets.upload_photos')) {
            flash('error', __('You do not have permission to upload photos.'));
            return;
        }

        $uploadDir = base_path('storage/uploads/ticket_files/' . $ticketId);
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                return;
            }
        }

        $userId = Auth::instance()->id();
        foreach ($_FILES['attachments']['error'] as $i => $error) {
            if ($error !== UPLOAD_ERR_OK) {
                continue;
            }

            $name = $_FILES['attachments']['name'][$i];
            $tmpName = $_FILES['attachments']['tmp_name'][$i];
            $size = $_FILES['attachments']['size'][$i];

            if ($name === '' || $tmpName === '') {
                continue;
            }

            $actualSize = @filesize($tmpName);
            if ($size > 10 * 1024 * 1024 || $actualSize === false || $actualSize > 10 * 1024 * 1024) {
                flash('error', __('Each attachment must be smaller than 10 MB.'));
                continue;
            }

            $allowedExts = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'txt', 'heic', 'heif'];
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExts)) {
                continue;
            }

            $prepared = prepare_image_upload(['tmp_name' => $tmpName]);
            if ($prepared === null) {
                $detectedType = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmpName)));
                $allowedMimes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain'];
                if (!in_array($detectedType, $allowedMimes, true)) {
                    continue;
                }
                $prepared = ['tmp_name' => $tmpName, 'mime' => $detectedType, 'ext' => $ext, 'converted' => false];
            }
            $detectedType = $prepared['mime'];
            $filename = uniqid() . '.' . $prepared['ext'];
            $destPath = $uploadDir . '/' . $filename;

            if (store_image_upload($prepared, $destPath)) {
                Database::insert(
                    "INSERT INTO ticket_files (ticket_id, comment_id, file_path, original_name, size, mime_type, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$ticketId, $commentId, 'storage/uploads/ticket_files/' . $ticketId . '/' . $filename, $name, $size, $detectedType, $userId]
                );
            }
        }
    }

    public function archive(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ? AND archived_at IS NULL", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffTicket($id));

        Database::execute("UPDATE tickets SET archived_at = NOW(), status = 'closed', closed_at = COALESCE(closed_at, NOW()), updated_at = NOW() WHERE id = ?", [$id]);
        log_activity('ticket.archived', "Ticket #{$id} archived");
        flash('success', __('Ticket archived successfully.'));
        redirect('/tickets');
    }

    public function delete(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $ticket = Database::fetch("SELECT * FROM tickets WHERE id = ?", [$id]);
        if (!$ticket) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        Access::require(Access::staffTicket($id));

        $files = Database::fetchAll("SELECT file_path FROM ticket_files WHERE ticket_id = ?", [$id]);
        $uploadsBase = realpath(base_path('storage/uploads'));
        Database::execute("DELETE FROM ticket_files WHERE ticket_id = ?", [$id]);
        Database::execute("DELETE FROM ticket_comments WHERE ticket_id = ?", [$id]);
        Database::execute("DELETE FROM tickets WHERE id = ?", [$id]);
        foreach ($files as $file) {
            $full = resolve_secure_path((string)($file['file_path'] ?? ''), base_path('storage/uploads/ticket_files'));
            if ($full === null && $uploadsBase !== false) {
                $candidate = base_path(ltrim((string)($file['file_path'] ?? ''), '/'));
                $real = realpath($candidate);
                if ($real !== false && str_starts_with($real, rtrim($uploadsBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                    $full = $real;
                }
            }
            if ($full !== null && is_file($full)) {
                @unlink($full);
            }
        }
        log_activity('ticket.deleted', "Ticket #{$ticket['subject']} permanently deleted");
        flash('success', __('Ticket permanently deleted.'));
        redirect('/tickets');
    }

    /** An assignee must be active staff with ticket access to this property. */
    private function canBeTicketAssignee(array $user, array $property): bool
    {
        $staffRoles = ['admin', 'landlord', 'property_manager', 'maintenance'];
        if (!array_intersect(effective_roles($user), $staffRoles)) {
            return false;
        }
        if (!user_can($user, 'tickets.access')) {
            return false;
        }
        return user_can_access_property($user, $property);
    }

    private function assignableStaffForProperty(array $property): array
    {
        $staffUsers = Database::fetchAll(
            "SELECT u.* FROM users u
             WHERE u.archived_at IS NULL
             ORDER BY u.name"
        );

        return array_values(array_filter(
            $staffUsers,
            fn($u) => $this->canBeTicketAssignee($u, $property)
        ));
    }

    private function restoreProperties(): array
    {
        $actor = Auth::instance()->user();
        $properties = Database::fetchAll(
            "SELECT id, name, company_id, landlord_id, property_manager_id FROM properties WHERE archived_at IS NULL ORDER BY name"
        );

        return array_values(array_filter(
            $properties,
            fn($p) => user_can_access_property($actor, $p)
        ));
    }

    private function restoreConflicts(array $ticket): array
    {
        $property = Database::fetch(
            "SELECT id, name, company_id, landlord_id, property_manager_id FROM properties WHERE id = ? AND archived_at IS NULL",
            [$ticket['property_id']]
        );

        $assignee = null;
        $assigneeInvalid = false;
        if (!empty($ticket['assigned_to'])) {
            $assignee = Database::fetch(
                "SELECT * FROM users WHERE id = ? AND archived_at IS NULL",
                [$ticket['assigned_to']]
            );
            if ($assignee === null) {
                $assigneeInvalid = true;
            } elseif ($property === null || !$this->canBeTicketAssignee($assignee, $property)) {
                // Property will be re-selected, or assignee is no longer eligible.
                $assigneeInvalid = true;
            }
        }

        return [
            'property_missing' => $property === null,
            'assignee_invalid' => $assigneeInvalid,
            'assignee_name' => $assignee['name'] ?? null,
        ];
    }

    private function performRestore(
        int $id,
        int $propertyId,
        ?int $assigneeId,
        ?string $assigneeName,
        bool $assignmentChanged = false
    ): void {
        $actor = Auth::instance()->user();

        try {
            Database::beginTransaction();
            Database::execute(
                "UPDATE tickets SET property_id = ?, assigned_to = ?, archived_at = NULL, closed_at = CASE WHEN status = 'closed' THEN NOW() ELSE NULL END, updated_at = NOW() WHERE id = ?",
                [$propertyId, $assigneeId, $id]
            );
            if ($assignmentChanged) {
                Database::insert(
                    "INSERT INTO ticket_comments (ticket_id, user_id, body, is_system, created_at) VALUES (?, ?, ?, 1, NOW())",
                    [$id, $actor['id'], ticket_assignment_comment_body($actor['name'], $assigneeName)]
                );
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            \App\Core\Logger::error('ticket restore failed: ' . $e->getMessage());
            flash('error', __('Could not restore this ticket. No changes were made.'));
            redirect('/tickets?show_archived=1');
        }

        log_activity('ticket.restored', "Ticket #{$id} restored");
        flash('success', __('Ticket restored successfully.'));
        redirect('/tickets/' . $id);
    }
}
