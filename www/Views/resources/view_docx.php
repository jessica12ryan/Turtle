<?php $resourceId = (int)($resource['id'] ?? 0); ?>
<div class="mb-6 flex items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800 dark:text-slate-100"><?= h($resource['title'] ?? '') ?></h1>
        <p class="text-sm text-gray-500 mt-1 dark:text-slate-400"><?= __('Word document') ?></p>
    </div>
    <a href="/resources/<?= $resourceId ?>/download" class="text-sm text-blue-600 hover:underline dark:text-blue-400"><?= __('Download') ?></a>
</div>

<div class="bg-white rounded-lg shadow p-6 max-w-4xl mx-auto dark:bg-slate-800">
    <div id="docx-status" class="text-sm text-gray-500 dark:text-slate-400"><?= __('Loading document...') ?></div>
    <div id="docx-content" class="docx-document prose max-w-none"></div>
</div>

<style nonce="<?= h(csp_nonce()) ?>">
    .docx-document h1 { font-size: 1.5rem; font-weight: 700; margin: 1rem 0 .5rem; }
    .docx-document h2 { font-size: 1.25rem; font-weight: 700; margin: 1rem 0 .5rem; }
    .docx-document h3 { font-size: 1.125rem; font-weight: 600; margin: 1rem 0 .5rem; }
    .docx-document p { margin: .5rem 0; line-height: 1.6; }
    .docx-document ul, .docx-document ol { margin: .5rem 0 .5rem 1.5rem; list-style: disc; }
    .docx-document ol { list-style: decimal; }
    .docx-document table { border-collapse: collapse; width: 100%; margin: 1rem 0; }
    .docx-document td, .docx-document th { border: 1px solid #d1d5db; padding: .4rem .6rem; }
    .docx-document img { max-width: 100%; height: auto; }
    .dark .docx-document { color: #e2e8f0; }
    .dark .docx-document td, .dark .docx-document th { border-color: #475569; }
</style>
<script src="/assets/vendor/mammoth.browser.min.js"></script>
<script nonce="<?= h(csp_nonce()) ?>">
(async function () {
    const status = document.getElementById('docx-status');
    const target = document.getElementById('docx-content');
    const failedText = <?= json_encode((string)__('Unable to display this document in the browser. You can download it instead.'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>;
    try {
        const response = await fetch(<?= json_encode('/resources/' . $resourceId . '/raw', JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS) ?>, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!response.ok) throw new Error('fetch failed');
        const arrayBuffer = await response.arrayBuffer();
        const result = await mammoth.convertToHtml({ arrayBuffer: arrayBuffer }, {
            convertImage: mammoth.images.imgElement(function (image) {
                return image.read('base64').then(function (data) {
                    return { src: 'data:' + image.contentType + ';base64,' + data };
                });
            })
        });
        let html = result.value || '';
        if (window.DOMPurify && typeof window.DOMPurify.sanitize === 'function') {
            html = window.DOMPurify.sanitize(html);
        }
        target.innerHTML = html;
        status.textContent = '';
        status.classList.add('hidden');
    } catch (e) {
        status.textContent = failedText;
    }
})();
</script>
