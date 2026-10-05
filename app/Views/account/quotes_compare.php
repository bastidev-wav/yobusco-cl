<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$prices  = array_filter(array_map(static fn (array $q): ?int => in_array($q['status'], ['sent', 'viewed', 'saved', 'accepted'], true) ? (int) $q['price_clp'] : null, $quotes));
$minPrice = $prices ? min($prices) : null;
$statusLabels = ['sent' => ['Nueva', 'badge-brand'], 'viewed' => ['Vista', 'badge-neutral'], 'saved' => ['Guardada', 'badge-info'], 'accepted' => ['Aceptada', 'badge-success'], 'rejected' => ['Rechazada', 'badge-danger'], 'expired' => ['Vencida', 'badge-neutral']];
$accepted = array_filter($quotes, static fn (array $q): bool => $q['status'] === 'accepted');
?>
<?= component('page_header', ['title' => 'Cotizaciones recibidas', 'subtitle' => (string) $request->title, 'breadcrumb' => [['label' => 'Mis solicitudes', 'url' => site_url('cuenta/solicitudes')], ['label' => 'Cotizaciones']],
    'actions' => '<a href="' . site_url('cuenta/solicitudes/' . $request->id . '/coincidencias') . '" class="btn-outline">' . icon('bullseye') . 'Ver coincidencias</a>']) ?>

<?php if ($accepted !== []): ?><div class="mb-6 rounded-2xl border border-success/30 bg-success-soft p-4 text-sm text-success" role="status"><?= icon('circle-check') ?> Aceptaste una cotización. Coordina los detalles por el chat; cuando se concrete, podrán calificarse desde <a class="font-bold underline" href="<?= site_url('cuenta/operaciones') ?>">Operaciones</a>.</div><?php endif; ?>

<?php if ($quotes === []): ?>
    <?= component('empty_state', ['title' => 'Aún no recibes cotizaciones', 'text' => 'Los profesionales que coinciden con tu solicitud reciben un aviso. Mientras tanto, revisa las ofertas que ya coinciden.', 'icon' => 'file-invoice-dollar', 'actionLabel' => 'Ver coincidencias', 'actionHref' => site_url('cuenta/solicitudes/' . $request->id . '/coincidencias')]) ?>
<?php else: ?>
    <p class="mb-4 text-sm text-muted"><?= plural_es(count($quotes), 'cotización', 'cotizaciones') ?>. Presupuesto pedido: <strong class="text-fg"><?= esc(price_label($request)) ?></strong>.</p>
    <div class="space-y-5">
        <?php foreach ($quotes as $q):
            $open = in_array($q['status'], ['sent', 'viewed', 'saved'], true); [$sLabel, $sCls] = $statusLabels[$q['status']] ?? [$q['status'], 'badge-neutral'];
            $cheapest = $minPrice !== null && (int) $q['price_clp'] === $minPrice && $open; ?>
            <article class="card p-5 sm:p-6 <?= $q['status'] === 'accepted' ? '!border-success' : '' ?>">
                <div class="flex flex-col gap-5 lg:flex-row">
                    <div class="flex items-start gap-4 lg:w-72 lg:shrink-0">
                        <?= component('avatar', ['uuid' => $q['avatar_uuid'] ?? null, 'name' => $q['display_name'], 'size' => 'md']) ?>
                        <div class="min-w-0">
                            <p class="truncate font-bold"><a class="hover:text-brand-ink" href="<?= ! empty($q['pro_slug']) ? site_url('profesionales/' . $q['pro_slug']) : site_url('perfil/' . $q['user_uuid']) ?>"><?= esc($q['display_name']) ?></a></p>
                            <?php if ((float) $q['rating_avg'] > 0): ?><?= component('rating', ['value' => (float) $q['rating_avg'], 'count' => (int) $q['rating_count']]) ?><?php else: ?><p class="text-xs text-muted">Sin reseñas aún</p><?php endif; ?>
                            <div class="mt-1"><?= component('verified_badges', ['badges' => ['identity' => ! empty($q['identity_verified_at']), 'business' => ! empty($q['business_verified_at']), 'email' => ! empty($q['email_verified_at'])], 'compact' => true]) ?></div>
                            <p class="mt-1 text-xs text-muted"><?= (int) $q['deals_completed'] ?> operaciones completadas</p>
                        </div>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="mb-2 flex flex-wrap items-center gap-2"><span class="<?= $sCls ?>"><?= esc($sLabel) ?></span><?php if ($cheapest): ?><span class="badge-success"><?= icon('tag', 'text-[0.7em]') ?>Más económica</span><?php endif; ?>
                            <?php if ($q['match_score'] !== null): ?><span class="badge-info"><?= icon('bullseye', 'text-[0.7em]') ?><?= (int) $q['match_score'] ?>% coincidencia</span><?php endif; ?></div>
                        <p class="text-3xl font-extrabold tracking-tight"><?= esc(money($q['price'], $q['currency'])) ?></p>
                        <?php if ($q['currency'] !== 'CLP'): ?><p class="text-xs text-muted">≈ <?= esc(money($q['price_clp'])) ?></p><?php endif; ?>
                        <p class="mt-3 whitespace-pre-line text-sm"><?= esc($q['description']) ?></p>
                        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <?php foreach ([['Plazo', $q['duration_text']], ['Fecha estimada', $q['estimated_date'] ? date_es($q['estimated_date']) : null], ['Vigencia', $q['valid_until'] ? 'hasta ' . date_es($q['valid_until']) : null], ['Enviada', time_ago($q['created_at'])]] as [$k, $v]): if (! $v) { continue; } ?>
                                <div><dt class="text-xs text-muted"><?= esc($k) ?></dt><dd class="font-semibold"><?= esc($v) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                        <?php if ($q['included_services'] !== []): ?><ul class="mt-4 flex flex-wrap gap-2"><?php foreach ($q['included_services'] as $i): ?><li class="badge-neutral"><?= icon('check', 'text-[0.7em] text-success') ?><?= esc($i) ?></li><?php endforeach; ?></ul><?php endif; ?>
                        <?php if (! empty($q['conditions'])): ?><p class="mt-3 rounded-xl bg-surface-2 p-3 text-xs text-muted"><strong>Condiciones:</strong> <?= esc($q['conditions']) ?></p><?php endif; ?>
                        <?php if (! empty($attachments[(int) $q['id']])): ?><ul class="mt-3 flex flex-wrap gap-2"><?php foreach ($attachments[(int) $q['id']] as $a): ?><li><a class="chip" href="<?= site_url('media/' . $a['uuid'] . '/' . (str_starts_with($a['mime'], 'image/') ? 'large' : 'download')) ?>" target="_blank" rel="noopener"><?= icon('paperclip') ?><?= esc($a['original_name']) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
                    </div>

                    <?php if ($open): ?>
                        <div class="flex gap-2 lg:w-44 lg:shrink-0 lg:flex-col">
                            <form action="<?= site_url('cuenta/cotizaciones/' . (int) $q['id'] . '/aceptar') ?>" method="post" x-data="confirmForm('¿Aceptar esta cotización? Se rechazarán las demás y se abrirá el chat con el profesional.')" @submit="submit($event)" class="flex-1"><?= csrf_field() ?><button class="btn-primary w-full"><?= icon('check') ?>Aceptar</button></form>
                            <form action="<?= site_url('cuenta/cotizaciones/' . (int) $q['id'] . '/guardar') ?>" method="post" class="flex-1"><?= csrf_field() ?><button class="btn-outline w-full"><?= icon($q['is_saved'] ? 'fa-solid fa-bookmark' : 'fa-regular fa-bookmark') ?><?= $q['is_saved'] ? 'Guardada' : 'Guardar' ?></button></form>
                            <form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post" class="flex-1"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $q['professional_id'] ?>"><input type="hidden" name="message" value="<?= esc('Hola, vi tu cotización para «' . $request->title . '» y quisiera hacerte una consulta.', 'attr') ?>"><button class="btn-ghost w-full"><?= icon('comments') ?>Escribir</button></form>
                            <form action="<?= site_url('cuenta/cotizaciones/' . (int) $q['id'] . '/rechazar') ?>" method="post" x-data="confirmForm('¿Rechazar esta cotización?')" @submit="submit($event)" class="flex-1"><?= csrf_field() ?><button class="btn-ghost w-full !text-danger"><?= icon('xmark') ?>Rechazar</button></form>
                        </div>
                    <?php elseif ($q['status'] === 'accepted'): ?>
                        <div class="flex gap-2 lg:w-44 lg:shrink-0 lg:flex-col"><form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $q['professional_id'] ?>"><button class="btn-primary w-full"><?= icon('comments') ?>Ir al chat</button></form><a href="<?= site_url('cuenta/operaciones') ?>" class="btn-outline w-full">Operación</a></div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= component('safety_notice', ['class' => 'mt-8']) ?>
<?= $this->endSection() ?>
