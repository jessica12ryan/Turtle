<?php
$hideNotifCell = static fn(string $event, string $role): bool => notification_setting_hidden($event, $role);
$recipientNotes = [
    __('Property notifications go to the property manager, or to the landlord when no manager is set. Only the actual recipient\'s role toggle applies.'),
    __('Preventive maintenance reminders go to property managers and maintenance staff with access to the property.'),
    __('Ticket notifications are scoped to the ticket\'s property: eligible tenants, the property manager or landlord fallback, maintenance staff, and admins when enabled.'),
];
$recipientNotesHtml = '<ul class="text-xs text-gray-500 mb-4 space-y-1">';
foreach ($recipientNotes as $note) {
    $recipientNotesHtml .= '<li>' . h($note) . '</li>';
}
$recipientNotesHtml .= '</ul>';
$eventGroupNote = static function (string $event) use ($recipientNotes): string {
    if (in_array($event, propertyNotificationEvents(), true)) {
        return $recipientNotes[0];
    }
    if ($event === 'preventive_maintenance_scheduled') {
        return $recipientNotes[1];
    }
    if (str_starts_with($event, 'ticket_')) {
        return $recipientNotes[2];
    }
    return '';
};
?>
<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold mb-4"><?= __('Email Notifications') ?></h2>
    <p class="text-sm text-gray-600 mb-6"><?= __('Choose who receives email notifications for each event.') ?></p>
    <?= $recipientNotesHtml ?>

    <form method="POST" action="/settings/notifications">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="intent" value="matrix">

        <div class="mb-6 p-4 bg-gray-50 rounded-lg border">
            <label class="flex items-center space-x-3">
                <input type="radio" name="notification_mode" value="default" <?= ($notificationMode ?? 'default') === 'default' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('Use default email notifications') ?></span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Use the default notifications designed for Turtle.') ?></p>
            <label class="flex items-center space-x-3 mt-2">
                <input type="radio" name="notification_mode" value="custom" <?= ($notificationMode ?? 'default') === 'custom' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('Custom email notifications') ?></span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Manually configure who receives each notification.') ?></p>
        </div>

        <?php
        // Email toggles only cover events whose delivery is gated by
        // shouldNotifyEmail(). Welcome/reset/onboarding emails are sent by
        // their workflows directly, so they are listed in the automatic-email
        // table below instead of pretending to be configurable here.
        $emailLabels = notificationEventLabels();
        foreach (['staff_welcome', 'tenant_welcome', 'password_reset', 'onboarding'] as $automaticEvent) {
            unset($emailLabels[$automaticEvent]);
        }

        $isDefault = ($notificationMode ?? 'default') === 'default';
        ?>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="sticky top-0 z-10 bg-white">
                    <tr class="border-b">
                        <th class="text-left py-2 pr-4 font-medium text-gray-500 bg-white"><?= __('Event') ?></th>
                        <?php foreach ($notifRoles as $role): ?>
                            <th class="text-center py-2 px-3 font-medium text-gray-500 bg-white"><?= h(ucwords(str_replace('_', ' ', $role))) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($emailLabels as $event => $label): ?>
                        <?php $eventNote = $eventGroupNote($event); ?>
                        <tr class="border-t border-gray-100 hover:bg-gray-50 <?= $isDefault ? 'opacity-60' : '' ?>">
                            <td class="py-1.5 pr-4 text-blue-600 font-medium"<?= $eventNote !== '' ? ' title="' . h($eventNote) . '"' : '' ?>><?= h($label) ?></td>
                            <?php foreach ($notifRoles as $role): ?>
                                <?php if ($hideNotifCell($event, $role)): ?>
                                    <td class="text-center py-1.5 px-3 text-gray-300">—</td>
                                <?php else: ?>
                                    <?php $defaultGranted = in_array($role, $notifDefaults[$event] ?? []); ?>
                                    <?php $overridden = isset($notifOverrides[$event]) && in_array($role, $notifOverrides[$event]); ?>
                                    <?php $checked = $isDefault ? $defaultGranted : $overridden; ?>
                                    <td class="text-center py-1.5 px-3">
                                        <input type="checkbox"
                                               name="events[<?= h($event) ?>][]"
                                               value="<?= h($role) ?>"
                                               <?= $checked ? 'checked' : '' ?>
                                               <?= $isDefault ? 'disabled' : '' ?>
                                               data-auto-submit
                                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 <?= $isDefault ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                    </td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>

<div class="bg-white rounded-lg shadow p-6 mt-6">
    <h2 class="text-lg font-semibold mb-4"><?= __('Automatic emails') ?></h2>
    <p class="text-sm text-gray-600 mb-2"><?= __('These emails are always sent as part of their workflow. They have no role toggle on this page.') ?></p>
    <p class="text-xs text-gray-500 mb-5"><?= __('The in-app notifications for welcome, reset, and onboarding remain configurable in the in-app table below.') ?></p>

    <?php
    $automaticEmails = [
        [
            'label' => __('Staff welcome email'),
            'trigger' => __('A staff account is created with the welcome-email option selected.'),
            'recipient' => __('The newly created staff user.'),
            'scope' => __('Login link and temporary password. Sent by the staff-creation form, not by notification preferences.'),
        ],
        [
            'label' => __('Tenant welcome email'),
            'trigger' => __('A tenant account is created directly or from an accepted application with the welcome-email option selected.'),
            'recipient' => __('The newly created tenant user(s).'),
            'scope' => __('Login link and temporary password. Sent by tenant creation or application acceptance, not by notification preferences.'),
        ],
        [
            'label' => __('Password reset email'),
            'trigger' => __('A user submits the forgot-password form for an existing account.'),
            'recipient' => __('The account owner.'),
            'scope' => __('Contains a one-hour reset link. Rate limited; the response is generic to avoid account enumeration.'),
        ],
        [
            'label' => __('Onboarding email'),
            'trigger' => __('A pending tenant requests onboarding.'),
            'recipient' => __('The pending tenant.'),
            'scope' => __('Contains a fresh temporary password. The password is rotated only after a successful send; failures do not claim success.'),
        ],
        [
            'label' => __('Settings test email'),
            'trigger' => __('An admin sends a test email from Settings.'),
            'recipient' => __('The address entered in the test-email form.'),
            'scope' => __('Manual SMTP/configuration check; not a notification event.'),
        ],
        [
            'label' => __('Guest conversation link email'),
            'trigger' => __('A visitor starts a property conversation.'),
            'recipient' => __('The visitor email address provided.'),
            'scope' => __('Contains the private conversation link (and hub link when available). The link is a bearer credential; earlier links stay valid.'),
        ],
        [
            'label' => __('Guest conversations hub link email'),
            'trigger' => __('A visitor requests a conversations link, or starts their first conversation.'),
            'recipient' => __('The visitor email address with matching conversations.'),
            'scope' => __('One hub link opens all property conversations for that guest identity. A generic response prevents address enumeration.'),
        ],
        [
            'label' => __('Guest chat staff reply email'),
            'trigger' => __('A staff member replies to a guest conversation.'),
            'recipient' => __('The visitor email address on that conversation.'),
            'scope' => __('Contains a fresh direct conversation link. Earlier links remain valid; guests have no in-app account.'),
        ],
    ];
    ?>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="sticky top-0 z-10 bg-white">
                <tr class="border-b">
                    <th class="text-left py-2 pr-4 font-medium text-gray-500 bg-white"><?= __('Email') ?></th>
                    <th class="text-left py-2 px-3 font-medium text-gray-500 bg-white"><?= __('When it is sent') ?></th>
                    <th class="text-left py-2 px-3 font-medium text-gray-500 bg-white"><?= __('Sent to') ?></th>
                    <th class="text-left py-2 px-3 font-medium text-gray-500 bg-white"><?= __('Scope') ?></th>
                    <th class="text-center py-2 px-3 font-medium text-gray-500 bg-white"><?= __('Toggle') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($automaticEmails as $email): ?>
                    <tr class="border-t border-gray-100 hover:bg-gray-50">
                        <td class="py-2 pr-4 font-medium text-gray-800"><?= h($email['label']) ?></td>
                        <td class="py-2 px-3 text-gray-600"><?= h($email['trigger']) ?></td>
                        <td class="py-2 px-3 text-gray-600"><?= h($email['recipient']) ?></td>
                        <td class="py-2 px-3 text-gray-600"><?= h($email['scope']) ?></td>
                        <td class="text-center py-2 px-3">
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                <span aria-hidden="true">✅</span> <?= __('Automatic') ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="bg-white rounded-lg shadow p-6 mt-6">
    <h2 class="text-lg font-semibold mb-4"><?= __('In-App Notifications') ?></h2>
    <p class="text-sm text-gray-600 mb-6"><?= __('Choose who receives in-app notifications for each event. Defaults match email notifications.') ?></p>
    <?= $recipientNotesHtml ?>

    <form method="POST" action="/settings/inapp-notifications">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="intent" value="matrix">

        <div class="mb-6 p-4 bg-gray-50 rounded-lg border">
            <label class="flex items-center space-x-3">
                <input type="radio" name="inapp_mode" value="default" <?= ($inappMode ?? 'default') === 'default' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('Use default in-app notifications') ?></span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Use the default notifications designed for Turtle.') ?></p>
            <label class="flex items-center space-x-3 mt-2">
                <input type="radio" name="inapp_mode" value="custom" <?= ($inappMode ?? 'default') === 'custom' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('Custom in-app notifications') ?></span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Manually configure who receives each notification.') ?></p>
        </div>

        <?php
        $inappLabels = notificationEventLabels();
        $inappIsDefault = ($inappMode ?? 'default') === 'default';
        ?>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="sticky top-0 z-10 bg-white">
                    <tr class="border-b">
                        <th class="text-left py-2 pr-4 font-medium text-gray-500 bg-white"><?= __('Event') ?></th>
                        <?php foreach (($inappRoles ?? []) as $role): ?>
                            <th class="text-center py-2 px-3 font-medium text-gray-500 bg-white"><?= h(ucwords(str_replace('_', ' ', $role))) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inappLabels as $event => $label): ?>
                        <?php $eventNote = $eventGroupNote($event); ?>
                        <tr class="border-t border-gray-100 hover:bg-gray-50 <?= $inappIsDefault ? 'opacity-60' : '' ?>">
                            <td class="py-1.5 pr-4 text-blue-600 font-medium"<?= $eventNote !== '' ? ' title="' . h($eventNote) . '"' : '' ?>><?= h($label) ?></td>
                            <?php foreach (($inappRoles ?? []) as $role): ?>
                                <?php if ($hideNotifCell($event, $role)): ?>
                                    <td class="text-center py-1.5 px-3 text-gray-300">—</td>
                                <?php else: ?>
                                    <?php $defaultGranted = in_array($role, ($inappDefaults ?? [])[$event] ?? []); ?>
                                    <?php $overridden = isset($inappOverrides[$event]) && in_array($role, $inappOverrides[$event]); ?>
                                    <?php $checked = $inappIsDefault ? $defaultGranted : $overridden; ?>
                                    <td class="text-center py-1.5 px-3">
                                        <input type="checkbox"
                                               name="inapp_events[<?= h($event) ?>][]"
                                               value="<?= h($role) ?>"
                                               <?= $checked ? 'checked' : '' ?>
                                               <?= $inappIsDefault ? 'disabled' : '' ?>
                                               data-auto-submit
                                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 <?= $inappIsDefault ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                    </td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
