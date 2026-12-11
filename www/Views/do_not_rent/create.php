<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Add to Do Not Rent List') ?></h1>
<div class="bg-white rounded-lg shadow p-6 max-w-2xl">
    <form method="POST" action="/do-not-rent" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Name') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="<?= old('name') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required maxlength="255" placeholder="<?= __('Full name') ?>">
        </div>
        <?php if (!empty($canViewId)): ?>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('ID Upload') ?></label>
            <input type="file" name="id_file" accept="image/*,.pdf,.heic,.heif" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            <p class="text-xs text-gray-400 mt-1"><?= __('Optional. Upload an ID image or PDF. Max 10 MB.') ?></p>
        </div>
        <?php endif; ?>
        <?php if (!empty($canViewComments)): ?>
        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Comment') ?></label>
            <textarea name="comment" rows="4" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" maxlength="5000" placeholder="<?= __('Reason or notes') ?>"><?= old('comment') ?></textarea>
        </div>
        <?php endif; ?>
        <div class="flex space-x-3">
            <button type="submit" class="bg-red-600 text-white px-6 py-2 rounded-lg hover:bg-red-700 font-medium"><?= __('Add Entry') ?></button>
            <a href="/do-not-rent" class="text-gray-600 px-6 py-2 rounded-lg border hover:bg-gray-50"><?= __('Cancel') ?></a>
        </div>
    </form>
</div>
