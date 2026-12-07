<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Edit Do Not Rent Entry') ?></h1>
<div class="bg-white rounded-lg shadow p-6 max-w-2xl">
    <form method="POST" action="/do-not-rent/<?= (int)$entry['id'] ?>/update" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Name') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="<?= h($entry['name']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required maxlength="255">
        </div>
        <?php $canSeeSensitiveIdOrComment = $canSeeSensitiveIdOrComment ?? (isset($user) && (is_admin_user($user) || has_role($user, 'landlord'))); ?>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('ID Upload') ?></label>
            <?php if (!empty($entry['id_file_path']) && $canSeeSensitiveIdOrComment): ?>
                <p class="text-xs text-gray-600 mb-2">
                    <?= __('Current file:') ?>
                    <a href="/do-not-rent/<?= (int)$entry['id'] ?>/download" class="text-blue-600 hover:underline"><?= h($entry['original_name'] ?? basename((string)$entry['id_file_path'])) ?></a>
                </p>
                <label class="inline-flex items-center text-sm text-gray-600 mb-2">
                    <input type="checkbox" name="remove_id_file" value="1" class="mr-2">
                    <?= __('Remove current ID file') ?>
                </label>
            <?php elseif (!empty($entry['id_file_path']) && !$canSeeSensitiveIdOrComment): ?>
                <p class="mb-2 text-xs text-gray-500"><?= __('An ID file is on file. Only administrators and landlords can view or download it.') ?></p>
            <?php endif; ?>
            <input type="file" name="id_file" accept="image/*,.pdf,.heic,.heif" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            <p class="text-xs text-gray-400 mt-1"><?= __('Optional. Upload a new image or PDF to replace the current file. Max 10 MB.') ?></p>
        </div>
        <?php if ($canSeeSensitiveIdOrComment): ?>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Comment') ?></label>
                <textarea name="comment" rows="4" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" maxlength="5000"><?= h($entry['comment'] ?? '') ?></textarea>
            </div>
        <?php endif; ?>
        <div class="flex space-x-3">
            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 font-medium"><?= __('Update Entry') ?></button>
            <a href="/do-not-rent" class="text-gray-600 px-6 py-2 rounded-lg border hover:bg-gray-50"><?= __('Cancel') ?></a>
        </div>
    </form>
</div>
