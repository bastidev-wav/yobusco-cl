<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$icons = ['new_message' => 'comments', 'new_quote' => 'file-invoice-dollar', 'quote_accepted' => 'handshake', 'quote_rejected' => 'circle-xmark', 'new_match' => 'bullseye', 'new_lead' => 'bullseye',
    'listing_approved' => 'circle-check', 'listing_rejected' => 'triangle-exclamation', 'listing_expiring' => 'hourglass-half', 'listing_expired' => 'hourglass-end', 'review_received' => 'star',
    'payment_ok' => 'receipt', 'plan_activated' => 'crown', 'plan_expiring' => 'crown', 'verification_approved' => 'shield-check', 'verification_rejected' => 'shield-halved', 'security' => 'shield-halved', 'appeal_result' => 'scale-balanced'];
$todayLabel = static fn (string $d): string => date('Y-m-d', strtotime($d)) === date('Y-m-d') ? 'Hoy' : (date('Y-m-d', strtotime($d)) === date('Y-m-d', strtotime('-1 day')) ? 'Ayer' : date_es($d));
?>
<?= component('page_header', ['title' => 'Notificaciones', 'subtitle' => $unread > 0 ? plural_es($unread, 'sin leer', 'sin leer') . '.' : 'Estás al día.',
    'actions' => $unread > 0 ? '<form action="' . site_url('cuenta/notificaciones/leer') . '" method="post">' . csrf_field() . '<button class="btn-outline">' . icon('check-double') . 'Marcar todas como leídas</button></form>' : '']) ?>

<?php if ($items === []): ?>
    <?= component('empty_state', ['title' => 'No tienes notificaciones', 'text' => 'Te avisaremos aquí de mensajes, cotizaciones, coincidencias y cambios en tus publicaciones.', 'icon' => 'bell']) ?>
<?php else: $lastDay = null; ?>
    <div class="card divide-y divide-line overflow-hidden">
        <?php foreach ($items as $n):
            $day = $todayLabel((string) $n->created_at);
            $ic  = $icons[$n->type] ?? 'bell'; $unreadItem = ! $n->isRead(); ?>
            <?php if ($day !== $lastDay): $lastDay = $day; ?><p class="bg-surface-2 px-5 py-2 text-xs font-bold uppercase tracking-wide text-muted"><?= esc($day) ?></p><?php endif; ?>
            <div class="flex items-start gap-4 p-4 sm:px-5 <?= $unreadItem ? 'bg-brand-soft/40' : '' ?>">
                <span class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-xl <?= $unreadItem ? 'bg-brand text-on-brand' : 'bg-surface-2 text-muted' ?>"><?= icon($ic) ?></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm <?= $unreadItem ? 'font-bold' : 'font-semibold' ?>"><?php if ($n->url): ?><a class="hover:text-brand-ink" href="<?= esc($n->url, 'attr') ?>"><?= esc($n->title) ?></a><?php else: ?><?= esc($n->title) ?><?php endif; ?></p>
                    <?php if ($n->body): ?><p class="mt-0.5 text-sm text-muted"><?= esc($n->body) ?></p><?php endif; ?>
                    <p class="mt-1 text-xs text-muted"><?= esc(time_ago((string) $n->created_at)) ?></p>
                </div>
                <?php if ($unreadItem): ?>
                    <form action="<?= site_url('cuenta/notificaciones/leer') ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n->id ?>"><button class="btn-icon" title="Marcar como leída" aria-label="Marcar como leída"><?= icon('check') ?></button></form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('cuenta/notificaciones'), 'params' => []]) ?>
<?php endif; ?>
<p class="mt-6 text-xs text-muted">Puedes elegir qué avisos recibes por correo en <a class="font-semibold underline" href="<?= site_url('cuenta/configuracion#comunicaciones') ?>">Perfil y configuración</a>.</p>
<?= $this->endSection() ?>
