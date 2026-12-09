<div class="max-w-4xl mx-auto">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 sm:p-8">
        <h1 class="text-2xl font-bold text-gray-800 dark:text-slate-100 mb-6"><?= __('Privacy Policy') ?></h1>
        <div class="text-sm text-gray-700 dark:text-slate-300 leading-6 break-words policy-content"><?= render_privacy_policy_html((string) ($content ?? '')) ?></div>
    </div>
</div>
<style nonce="<?= h(csp_nonce()) ?>">
    .policy-content h1{font-size:1.5rem;font-weight:700;margin:0.75rem 0;}
    .policy-content h2{font-size:1.25rem;font-weight:700;margin:0.75rem 0;}
    .policy-content h3{font-size:1.1rem;font-weight:600;margin:0.75rem 0;}
    .policy-content p{margin:0.5rem 0;}
    .policy-content ul{list-style:disc;margin:0.5rem 0 0.5rem 1.25rem;}
    .policy-content ol{list-style:decimal;margin:0.5rem 0 0.5rem 1.25rem;}
    .policy-content blockquote{border-left:3px solid #d1d5db;padding-left:0.75rem;margin:0.5rem 0;color:#4b5563;}
    .policy-content a{color:#2563eb;text-decoration:underline;}
    .policy-content table{width:100%;border-collapse:collapse;margin:0.75rem 0;}
    .policy-content th,.policy-content td{border:1px solid #d1d5db;padding:0.4rem;vertical-align:top;}
    .dark .policy-content blockquote{border-left-color:#475569;color:#cbd5e1;}
    .dark .policy-content a{color:#60a5fa;}
    .dark .policy-content th,.dark .policy-content td{border-color:#475569;}
    .dark .policy-content hr{border-color:#475569;}
</style>
