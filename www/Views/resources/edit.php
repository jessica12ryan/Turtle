<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Edit Resource') ?></h1>
<div class="bg-white rounded-lg shadow p-6 max-w-2xl">
    <form method="POST" action="/resources/<?= $link['id'] ?>/update" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Title') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="<?= h($link['title']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('URL') ?></label>
            <input type="url" name="url" value="<?= h($link['url'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" placeholder="https://example.com">
            <p class="text-xs text-gray-400 mt-1"><?= __('Provide a URL or upload a file below. If no scheme is provided, https:// will be added automatically.') ?></p>
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Upload File') ?></label>
            <?php if (!empty($link['file_path'])): ?>
                <p class="text-xs text-gray-600 mb-2">
                    <?= __('Current file:') ?>
                    <a href="/resources/<?= (int)$link['id'] ?>/download" class="text-blue-600 hover:underline"><?= h($link['original_name'] ?? basename((string)$link['file_path'])) ?></a>
                </p>
            <?php endif; ?>
            <input type="file" name="resource_file" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            <p class="text-xs text-gray-400 mt-1"><?= __('Upload a new file to replace the current URL or file. Leave blank to keep the current resource. Max 10 MB.') ?></p>
        </div>
        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Type') ?> <span class="text-red-500">*</span></label>
            <select name="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <option value="general" <?= ($link['type'] ?? 'general') === 'general' ? 'selected' : '' ?>><?= __('General Resource') ?></option>
                <option value="staff" <?= ($link['type'] ?? '') === 'staff' ? 'selected' : '' ?>><?= __('Staff Resource') ?></option>
            </select>
            <p class="text-xs text-gray-400 mt-1"><?= __('General resources are visible to all users. Staff resources are only visible to staff members.') ?></p>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Description') ?></label>
            <textarea name="description" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"><?= h($link['description']) ?></textarea>
        </div>
        <div class="flex space-x-3">
            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 font-medium"><?= __('Update Resource') ?></button>
            <a href="/resources" class="text-gray-600 px-6 py-2 rounded-lg border hover:bg-gray-50"><?= __('Cancel') ?></a>
        </div>
    </form>
</div>
