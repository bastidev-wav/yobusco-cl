<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$active = ($counts['published'] ?? 0) + ($counts['pending'] ?? 0) + ($counts['paused'] ?? 0);
$pct    = (int) $completion['percent'];
?>
<?= component('page_header', ['title' => 'Hola, ' . esc(explode(' ', $user->first_name)[0]), 'subtitle' => 'Esto es lo que está pasando en tu cuenta.',
    'actions' => '<a href="' . site_url('publicar') . '" class="btn-primary">' . icon('plus') . 'Publicar</a><a href="' . site_url('publicar') . '?tipo=REQUEST" class="btn-outline">' . icon('magnifying-glass-location') . 'Publicar solicitud</a>']) ?>

<?php if (! $user->isEmailVerified()): ?>
    <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-warning/40 bg-warning-soft p-4 sm:flex-row sm:items-center sm:justify-between" role="alert">
        <p class="text-sm"><strong><?= icon('envelope') ?> Verifica tu correo</strong> para poder publicar. Te enviamos un enlace a <?= esc($user->email) ?>.</p>
        <form action="<?= site_url('verificar-email/reenviar') ?>" method="post"><?= csrf_field() ?><button class="btn-dark btn-sm">Reenviar correo</button></form>
    </div>
<?php endif; ?>

<?php if ($user->status === 'pending_deletion'): ?>
    <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-danger/40 bg-danger-soft p-4 sm:flex-row sm:items-center sm:justify-between" role="alert">
        <p class="text-sm"><strong><?= icon('triangle-exclamation') ?> Tu cuenta está programada para eliminarse.</strong> Puedes cancelar la eliminación mientras dure el período de gracia.</p>
        <form action="<?= site_url('cuenta/privacidad/cancelar-eliminacion') ?>" method="post"><?= csrf_field() ?><button class="btn-dark btn-sm">Cancelar eliminación</button></form>
    </div>
<?php endif; ?>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Publicaciones activas', 'value' => $active, 'icon' => 'tags', 'hint' => $listingGate->limit === null ? 'Ilimitadas en tu plan' : 'Límite del plan: ' . $listingGate->limit]) ?>
    <?= component('stat_card', ['label' => 'Mensajes sin leer', 'value' => $unreadChat, 'icon' => 'comments', 'hint' => 'Conversaciones activas']) ?>
    <?= component('stat_card', ['label' => 'Cotizaciones por revisar', 'value' => $pendingQuotes, 'icon' => 'file-invoice-dollar', 'hint' => $openRequests . ' solicitudes abiertas']) ?>
    <?= component('stat_card', ['label' => 'Créditos', 'value' => $credits, 'icon' => 'coins', 'hint' => 'Para destacar publicaciones']) ?>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <section class="card p-6 xl:col-span-2">
        <h2 class="text-base font-bold">Completa tu perfil <span class="ml-1 text-sm font-semibold text-brand-ink"><?= $pct ?>%</span></h2>
        <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full bg-brand transition-all" x-data :style="{ width: '<?= $pct ?>%' }"></div></div>
        <?php if ($completion['missing'] === []): ?>
            <p class="mt-4 flex items-center gap-2 text-sm text-success"><?= icon('circle-check') ?>¡Perfil completo! Tu cuenta inspira confianza.</p>
        <?php else: ?>
            <p class="mt-3 text-sm text-muted">Pedimos tus datos de forma progresiva y solo cuando tienen una finalidad concreta. Todo lo privado permanece privado.</p>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                <?php foreach (array_slice($completion['missing'], 0, 4) as $m): ?>
                    <li><a href="<?= esc($m['url'], 'attr') ?>" class="flex items-center gap-3 rounded-xl border border-line p-3 text-sm font-semibold hover:border-brand hover:bg-brand-soft"><span class="text-brand-ink"><?= icon('circle-plus') ?></span><?= esc($m['label']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card p-6">
        <h2 class="text-base font-bold">Tu plan</h2>
        <p class="mt-3 text-2xl font-extrabold"><?= esc($plan->name) ?></p>
        <p class="text-sm text-muted"><?= $subscription ? 'Vigente hasta ' . esc(date_es($subscription->current_period_end)) . ($subscription->cancel_at_period_end ? ' (no se renovará)' : '') : 'Plan gratuito' ?></p>
        <a href="<?= site_url('cuenta/plan') ?>" class="btn-outline btn-sm mt-4"><?= icon('crown') ?>Gestionar plan</a>
        <?php if ($plan->code === 'free'): ?><a href="<?= site_url('planes') ?>" class="btn-soft btn-sm mt-2 w-full">Ver beneficios de mejorar</a><?php endif; ?>
    </section>
</div>

<?php if ($drafts !== []): ?>
    <section class="card mt-6 p-6">
        <h2 class="mb-3 text-base font-bold">Borradores para terminar</h2>
        <ul class="divide-y divide-line">
            <?php foreach ($drafts as $d): ?>
                <li class="flex items-center justify-between gap-3 py-3"><div class="min-w-0"><p class="truncate text-sm font-semibold"><?= esc($d->title ?: 'Borrador sin título') ?></p><p class="text-xs text-muted"><?= esc(\App\Enums\ListingType::from($d->type)->label()) ?> · <?= esc(time_ago($d->raw('updated_at'))) ?></p></div><a href="<?= esc($d->editUrl(), 'attr') ?>" class="btn-outline btn-sm">Continuar</a></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card p-6">
        <div class="mb-3 flex items-center justify-between"><h2 class="text-base font-bold">Últimas notificaciones</h2><a href="<?= site_url('cuenta/notificaciones') ?>" class="text-sm font-semibold text-brand-ink hover:underline">Ver todas</a></div>
        <?php if ($notifications === []): ?><p class="text-sm text-muted">No tienes notificaciones todavía.</p>
        <?php else: ?><ul class="space-y-3"><?php foreach ($notifications as $n): ?>
            <li class="flex gap-3"><span class="mt-1.5 size-2 shrink-0 rounded-full <?= $n->isRead() ? 'bg-line-strong' : 'bg-brand' ?>"></span><a href="<?= esc($n->url ?: site_url('cuenta/notificaciones'), 'attr') ?>" class="min-w-0 text-sm hover:text-brand-ink"><span class="block font-semibold"><?= esc($n->title) ?></span><span class="block truncate text-xs text-muted"><?= esc((string) $n->body) ?> · <?= esc(time_ago($n->created_at)) ?></span></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="card p-6">
        <h2 class="mb-3 text-base font-bold">Tu actividad</h2>
        <dl class="grid grid-cols-2 gap-4 text-sm">
            <div><dt class="text-muted">Visitas a tus avisos</dt><dd class="text-2xl font-extrabold"><?= number_es($stats['views']) ?></dd></div>
            <div><dt class="text-muted">Contactos recibidos</dt><dd class="text-2xl font-extrabold"><?= number_es($stats['contacts']) ?></dd></div>
            <div><dt class="text-muted">Favoritos guardados</dt><dd class="text-2xl font-extrabold"><?= number_es($favorites) ?></dd></div>
            <div><dt class="text-muted">Conversión</dt><dd class="text-2xl font-extrabold"><?= esc(number_format($stats['conversion'], 1, ',', '.')) ?>%</dd></div>
        </dl>
        <?php if (! $hasPro): ?>
            <div class="mt-5 rounded-2xl bg-brand-soft p-4 text-sm"><p class="font-bold text-brand-ink"><?= icon('user-tie') ?> ¿Ofreces servicios?</p><p class="mt-1 text-muted">Activa tu perfil profesional gratis para cotizar solicitudes y recibir clientes.</p><a href="<?= site_url('cuenta/profesional') ?>" class="btn-primary btn-sm mt-3">Activar perfil profesional</a></div>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
