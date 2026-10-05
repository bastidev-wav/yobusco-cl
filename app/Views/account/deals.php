<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$status = ['open' => ['En curso', 'badge-info'], 'completed' => ['Completada', 'badge-success']];
$open = array_filter($deals, static fn (array $d): bool => $d['status'] === 'open');
$done = array_filter($deals, static fn (array $d): bool => $d['status'] === 'completed');
$row = static function (array $d) use ($userId, $status): string {
    $iSell = (int) $d['seller_id'] === $userId;
    [$sl, $sc] = $status[$d['status']] ?? [$d['status'], 'badge-neutral'];
    $title = $d['listing_title'] ?: 'Operación #' . $d['id'];
    $url   = $d['listing_id'] ? site_url('publicacion/' . ($d['listing_slug'] ?: 'publicacion') . '-' . $d['listing_id']) : null;

    ob_start(); ?>
    <article class="card p-5">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-surface-2 text-xl text-muted"><?= icon($iSell ? 'hand-holding-dollar' : 'bag-shopping') ?></span>
            <div class="min-w-0 flex-1">
                <div class="mb-1 flex flex-wrap items-center gap-2"><span class="<?= $sc ?>"><?= esc($sl) ?></span><span class="badge-neutral"><?= $iSell ? 'Vendes / ofreces' : 'Compras / contratas' ?></span></div>
                <h2 class="truncate font-bold"><?php if ($url): ?><a class="hover:text-brand-ink" href="<?= esc($url, 'attr') ?>"><?= esc($title) ?></a><?php else: ?><?= esc($title) ?><?php endif; ?></h2>
                <p class="text-sm text-muted">Con <strong class="text-fg"><?= esc($d['counterpart_name'] ?? 'Usuario') ?></strong> · <?= esc(date_es($d['completed_at'] ?: $d['created_at'])) ?><?php if ((float) $d['amount'] > 0): ?> · <?= esc(money((float) $d['amount'], $d['currency'])) ?><?php endif; ?></p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
                <a href="<?= site_url('cuenta/mensajes') ?>" class="btn-ghost btn-sm"><?= icon('comments') ?>Chat</a>
                <?php if ($d['status'] === 'open'): ?>
                    <form action="<?= site_url('cuenta/operaciones/' . (int) $d['id'] . '/completar') ?>" method="post" x-data="confirmForm('¿Marcar esta operación como completada? Ambas partes podrán calificarse.')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-primary btn-sm"><?= icon('check') ?>Marcar completada</button></form>
                <?php elseif ((int) $d['reviewed_by_me'] === 0): ?>
                    <a href="<?= site_url('cuenta/operaciones/' . (int) $d['id'] . '/resena') ?>" class="btn-primary btn-sm"><?= icon('star') ?>Calificar</a>
                <?php else: ?><span class="badge-success"><?= icon('check', 'text-[0.7em]') ?>Ya calificaste</span><?php endif; ?>
            </div>
        </div>
    </article>
    <?php return (string) ob_get_clean();
};
?>
<?= component('page_header', ['title' => 'Operaciones', 'subtitle' => 'Cotizaciones aceptadas y ventas o arriendos concretados. Solo aquí se pueden dejar reseñas.']) ?>

<?php if ($deals === []): ?>
    <?= component('empty_state', ['title' => 'Aún no tienes operaciones', 'text' => 'Cuando aceptes una cotización o concretes una venta, aparecerá aquí y podrán calificarse mutuamente.', 'icon' => 'handshake', 'actionLabel' => 'Explorar publicaciones', 'actionHref' => site_url('buscar')]) ?>
<?php else: ?>
    <?php if ($open !== []): ?><h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-muted">En curso</h2><div class="mb-8 space-y-4"><?php foreach ($open as $d): ?><?= $row($d) ?><?php endforeach; ?></div><?php endif; ?>
    <?php if ($done !== []): ?><h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-muted">Completadas</h2><div class="space-y-4"><?php foreach ($done as $d): ?><?= $row($d) ?><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
