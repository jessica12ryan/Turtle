<div class="text-center py-10">
    <h1 class="text-8xl sm:text-9xl font-bold text-gray-300 dark:text-slate-600"><?= h($code ?? '') ?></h1>
    <p class="text-2xl text-gray-600 dark:text-slate-300 mt-4"><?= h($heading ?? '') ?></p>
    <p class="text-gray-500 dark:text-slate-400 mt-2 max-w-xl mx-auto"><?= h($message ?? '') ?></p>
    <div class="mt-8 flex items-center justify-center gap-4 flex-wrap">
        <button data-action="historyBack" class="bg-gray-200 text-gray-700 px-6 py-3 rounded-lg hover:bg-gray-300 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600"><?= __('Go Back') ?></button>
        <a href="/home" class="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700"><?= __('Go to Home') ?></a>
    </div>
</div>
