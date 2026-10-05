<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php $labels = ['sent' => ['Enviada', 'badge-brand'], 'viewed' => ['Vista por el solicitante', 'badge-info'], 'saved' => ['Guardada por el solicitante', 'badge-info'], 'accepted' => ['Aceptada', 'badge-success'], 'rejected' => ['Rechazada', 'badge-danger'], 'withdrawn' => ['Retirada', 'badge-neutral'], 'expired' => ['Vencida', 'badge-neutral']]; ?>
<?= component('page_header', ['title' => 'Cotizaciones enviadas', 'subtitle' => $gate->limit === null ? 'Tu plan permite cotizar sin límite.' : 'Este mes: ' . (int) $gate->used . ' de ' . (int) $gate->limit . ' cotizaciones usadas.',
    'actions' => '<a href="' . site_url('solicitudes') . '" class="btn-primary">' . icon('magnifying-glass') . 'Buscar solicitudes</a>']) ?>

<?php if (! $canQuote): ?>
    <?= component('empty_state', ['title' => 'Activa tu perfil profesional', 'text' => 'Para enviar cotizaciones necesitas un perfil profesional (es gratis).', 'icon' => 'user-tie', 'actionLabel' => 'Activar perfil', 'actionHref' => site_url('cuenta/profesional')]) ?>
<?php elseif ($quotes === []): ?>
    <?= component('empty_state', ['title' => 'Aún no has enviado cotizaciones', 'text' => 'Encuentra personas que buscan lo que ofreces y envía tu propuesta.', 'icon' => 'file-invoice-dollar', 'actionLabel' => 'Ver solicitudes', 'actionHref' => site_url('solicitudes')]) ?>
<?php else: ?>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
        <thead><tr><th>Solicitud</th><th>Precio</th><th>Estado</th><th>Enviada</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
        <?php foreach ($quotes as $q): [$l, $c] = $labels[$q['status']] ?? [$q['status'], 'badge-neutral']; ?>
            <tr>
                <td class="max-w-xs"><a class="font-semibold hover:text-brand-ink" href="<?= site_url('publicacion/' . ($q['request_slug'] ?: 'solicitud') . '-' . $q['request_id']) ?>"><?= esc($q['request_title']) ?></a><br><span class="text-xs text-muted"><?= esc($q['commune_name'] ?? '') ?></span></td>
                <td class="whitespace-nowrap font-bold"><?= esc(money($q['price'], $q['currency'])) ?></td>
                <td><span class="<?= $c ?>"><?= esc($l) ?></span><?php if ($q['status'] === 'rejected' && $q['reject_reason']): ?><br><span class="text-xs text-muted"><?= esc($q['reject_reason']) ?></span><?php endif; ?></td>
                <td class="whitespace-nowrap text-muted"><?= esc(time_ago($q['created_at'])) ?></td>
                <td class="text-right whitespace-nowrap">
                    <?php if (in_array($q['status'], ['sent', 'viewed', 'saved'], true)): ?>
                        <a href="<?= site_url('solicitudes/' . $q['request_id'] . '/cotizar') ?>" class="btn-outline btn-sm">Editar</a>
                        <form action="<?= site_url('cuenta/cotizaciones/' . (int) $q['id'] . '/retirar') ?>" method="post" class="inline" x-data="confirmForm('¿Retirar tu cotización?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-ghost btn-sm !text-danger">Retirar</button></form>
                    <?php elseif ($q['status'] === 'accepted'): ?><a href="<?= site_url('cuenta/mensajes') ?>" class="btn-primary btn-sm">Ir al chat</a><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
<?= $this->endSection() ?>
