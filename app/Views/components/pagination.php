<?php
/**
 * Paginación por querystring. @var int $page @var int $pages @var string $baseUrl @var array<string,mixed> $params
 */
$page   = (int) $page;
$pages  = (int) $pages;
$params = $params ?? [];
if ($pages <= 1) {
    return;
}
$url = static fn (int $p): string => $baseUrl . '?' . http_build_query($p > 1 ? $params + ['page' => $p] : $params);

$window = [];
for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
    $window[] = $i;
}
?>
<nav class="mt-8 flex items-center justify-center gap-1" aria-label="Paginación">
    <?php if ($page > 1): ?><a href="<?= esc($url($page - 1), 'attr') ?>" rel="prev" class="btn-outline btn-sm" aria-label="Página anterior"><?= icon('chevron-left') ?></a><?php endif; ?>
    <?php if ($window[0] > 1): ?><a href="<?= esc($url(1), 'attr') ?>" class="btn-ghost btn-sm">1</a><?php if ($window[0] > 2): ?><span class="px-1 text-muted">…</span><?php endif; ?><?php endif; ?>
    <?php foreach ($window as $p): ?>
        <a href="<?= esc($url($p), 'attr') ?>" class="btn-sm <?= $p === $page ? 'btn-primary' : 'btn-ghost' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
    <?php endforeach; ?>
    <?php if (end($window) < $pages): ?><?php if (end($window) < $pages - 1): ?><span class="px-1 text-muted">…</span><?php endif; ?><a href="<?= esc($url($pages), 'attr') ?>" class="btn-ghost btn-sm"><?= $pages ?></a><?php endif; ?>
    <?php if ($page < $pages): ?><a href="<?= esc($url($page + 1), 'attr') ?>" rel="next" class="btn-outline btn-sm" aria-label="Página siguiente"><?= icon('chevron-right') ?></a><?php endif; ?>
</nav>
