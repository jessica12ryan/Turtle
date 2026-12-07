<?php
$privacyEnabled = privacy_policy_enabled();
$footerClass = $footerClass ?? 'text-center text-xs text-gray-600 py-6';
$linkClass = $linkClass ?? 'text-blue-600 hover:underline';
$sepClass = $sepClass ?? 'mx-2 text-gray-400';
?>
<footer class="<?= h($footerClass) ?>">
    <span><?= __('Copyright') ?> &copy; <?= date('Y') ?> <?= h(site_name()) ?></span>
    <?php if ($privacyEnabled): ?>
        <span class="<?= h($sepClass) ?>">|</span>
        <a href="/privacy-policy" class="<?= h($linkClass) ?>"><?= __('Privacy Policy') ?></a>
    <?php endif; ?>
</footer>
