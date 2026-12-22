<?php
/** @var array<string,mixed> $pagination */
$page = max(1, (int)($pagination['page'] ?? 1));
$perPage = max(1, (int)($pagination['perPage'] ?? 25));
$defaultPerPage = max(1, (int)($pagination['defaultPerPage'] ?? (function_exists('pagination_default_per_page') ? pagination_default_per_page() : 25)));
$total = max(0, (int)($pagination['total'] ?? 0));
$totalPages = max(1, (int)($pagination['totalPages'] ?? 1));
$baseUrl = (string)($pagination['baseUrl'] ?? '');
$query = is_array($pagination['query'] ?? null) ? $pagination['query'] : [];
$perPageOptions = is_array($pagination['perPageOptions'] ?? null) ? $pagination['perPageOptions'] : [10, 25, 50, 100];
$pageParam = (string)($pagination['pageParam'] ?? 'page');
$perPageParam = (string)($pagination['perPageParam'] ?? 'per_page');
$from = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$to = min($page * $perPage, $total);

if ($total <= $perPage) {
    return;
}

$buildUrl = static function (array $overrides) use ($baseUrl, $query, $perPage, $defaultPerPage, $pageParam, $perPageParam): string {
    $params = $query;
    foreach ($overrides as $key => $value) {
        $params[$key] = $value;
    }
    if ((int)($params[$perPageParam] ?? $perPage) === $defaultPerPage) {
        unset($params[$perPageParam]);
    }
    if ((int)($params[$pageParam] ?? 1) <= 1) {
        unset($params[$pageParam]);
    }
    $qs = http_build_query($params);
    return $baseUrl . ($qs !== '' ? '?' . $qs : '');
};
?>
<div class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-center gap-3 text-sm text-gray-600">
        <span><?= __('Showing') ?> <?= $from ?>–<?= $to ?> <?= __('of') ?> <?= $total ?></span>
        <form method="GET" action="<?= h($baseUrl) ?>" class="inline-flex items-center gap-2">
            <?php foreach ($query as $key => $value): ?>
                <?php if ($key === $pageParam || $key === $perPageParam || $value === '' || $value === null): continue; endif; ?>
                <input type="hidden" name="<?= h((string)$key) ?>" value="<?= h((string)$value) ?>">
            <?php endforeach; ?>
            <label for="<?= h($perPageParam . '_' . md5($baseUrl)) ?>" class="text-xs text-gray-500"><?= __('Per page') ?></label>
            <select id="<?= h($perPageParam . '_' . md5($baseUrl)) ?>" name="<?= h($perPageParam) ?>" onchange="this.form.submit()" class="rounded-lg border border-gray-300 px-2 py-1 text-sm">
                <?php foreach ($perPageOptions as $option): ?>
                    <?php $option = (int)$option; ?>
                    <option value="<?= $option ?>" <?= $option === $perPage ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="flex flex-wrap gap-1">
            <?php if ($page > 1): ?>
                <a href="<?= h($buildUrl([$pageParam => $page - 1, $perPageParam => $perPage])) ?>" class="px-3 py-1 text-sm border border-gray-300 rounded-lg hover:bg-gray-100"><?= __('Previous') ?></a>
            <?php endif; ?>
            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);
            if ($startPage > 1): ?>
                <a href="<?= h($buildUrl([$pageParam => 1, $perPageParam => $perPage])) ?>" class="px-3 py-1 text-sm border border-gray-300 rounded-lg hover:bg-gray-100">1</a>
                <?php if ($startPage > 2): ?><span class="px-2 py-1 text-sm text-gray-400">...</span><?php endif; ?>
            <?php endif; ?>
            <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                <a href="<?= h($buildUrl([$pageParam => $p, $perPageParam => $perPage])) ?>" class="px-3 py-1 text-sm border rounded-lg <?= $p === $page ? 'bg-blue-600 text-white border-blue-600' : 'border-gray-300 hover:bg-gray-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($endPage < $totalPages): ?>
                <?php if ($endPage < $totalPages - 1): ?><span class="px-2 py-1 text-sm text-gray-400">...</span><?php endif; ?>
                <a href="<?= h($buildUrl([$pageParam => $totalPages, $perPageParam => $perPage])) ?>" class="px-3 py-1 text-sm border border-gray-300 rounded-lg hover:bg-gray-100"><?= $totalPages ?></a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= h($buildUrl([$pageParam => $page + 1, $perPageParam => $perPage])) ?>" class="px-3 py-1 text-sm border border-gray-300 rounded-lg hover:bg-gray-100"><?= __('Next') ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
