<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$me          = current_user();
$profile     = service('users')->publicProfile($me->id);
$hasPro      = service('permissions')->roleHas($me->role_id, 'professional.manage');
$hasBiz      = service('permissions')->roleHas($me->role_id, 'business.manage');
$unreadChat  = service('chat')->unreadTotal($me->id);
$unreadNotes = service('notifications')->unreadCount($me->id);

$groups = [
    'General' => [
        ['cuenta', 'gauge-high', 'Panel', null, true],
        ['cuenta/publicaciones', 'tags', 'Mis publicaciones', null, false],
        ['cuenta/solicitudes', 'magnifying-glass-location', 'Mis solicitudes', null, false],
        ['cuenta/cotizaciones', 'file-invoice-dollar', 'Cotizaciones enviadas', null, false],
        ['cuenta/favoritos', 'heart', 'Favoritos', null, false],
        ['cuenta/mensajes', 'comments', 'Mensajes', $unreadChat, false],
        ['cuenta/notificaciones', 'bell', 'Notificaciones', $unreadNotes, false],
    ],
    'Reputación y negocio' => [
        ['cuenta/operaciones', 'handshake', 'Operaciones', null, false],
        ['cuenta/resenas', 'star', 'Mis reseñas', null, false],
        ['cuenta/profesional', 'user-tie', 'Panel profesional', null, false],
        ['cuenta/empresa', 'building', 'Panel de empresa', null, false],
    ],
    'Plan y pagos' => [
        ['cuenta/plan', 'crown', 'Plan y suscripción', null, false],
        ['cuenta/creditos', 'coins', 'Créditos', null, false],
        ['cuenta/facturacion', 'file-invoice', 'Facturación', null, false],
        ['cuenta/api', 'plug', 'API e integraciones', null, false],
    ],
    'Cuenta' => [
        ['cuenta/configuracion', 'gear', 'Perfil y configuración', null, false],
        ['cuenta/privacidad', 'user-lock', 'Privacidad', null, false],
        ['cuenta/seguridad', 'shield-halved', 'Seguridad', null, false],
        ['cuenta/verificacion', 'badge-check', 'Verificaciones', null, false],
        ['cuenta/moderacion', 'scale-balanced', 'Moderación y apelaciones', null, false],
    ],
];
?>
<div class="container-app py-6 sm:py-8">
    <div class="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <aside class="min-w-0" aria-label="Menú de cuenta">
            <div class="card mb-4 flex items-center gap-3 p-4 lg:mb-5">
                <?= component('avatar', ['uuid' => $profile['avatar_uuid'] ?? null, 'name' => $profile['name'] ?? $me->fullName(), 'size' => 'md']) ?>
                <div class="min-w-0">
                    <p class="truncate font-bold"><?= esc($me->fullName()) ?></p>
                    <p class="truncate text-xs text-muted"><?= esc(\App\Enums\RoleCode::tryFrom($me->roleCode())?->label() ?? 'Usuario') ?> · Plan <?= esc(service('plans')->planFor($me->id)->name) ?></p>
                </div>
            </div>

            <!-- Móvil: pestañas horizontales -->
            <nav class="scroll-x -mx-4 px-4 lg:hidden" aria-label="Secciones de cuenta">
                <?php foreach ($groups as $items): foreach ($items as [$path, $ic, $label, $badge, $exact]): ?>
                    <a href="<?= site_url($path) ?>" class="chip <?= $exact ? (trim(uri_string(), '/') === 'cuenta' ? '!border-brand !bg-brand-soft font-bold' : '') : (nav_active($path) ? '!border-brand !bg-brand-soft font-bold' : '') ?>"><?= icon($ic, 'text-brand-ink') ?><?= esc($label) ?><?php if ($badge): ?><span class="badge-solid ml-1"><?= (int) $badge ?></span><?php endif; ?></a>
                <?php endforeach; endforeach; ?>
            </nav>

            <!-- Escritorio: menú lateral -->
            <nav class="card sticky top-24 hidden space-y-5 p-3 lg:block" aria-label="Secciones de cuenta">
                <?php foreach ($groups as $group => $items): ?>
                    <div>
                        <p class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-muted"><?= esc($group) ?></p>
                        <?php foreach ($items as [$path, $ic, $label, $badge, $exact]):
                            if ($path === 'cuenta/profesional' && ! $hasPro) { $label = 'Ser profesional'; }
                            if ($path === 'cuenta/empresa' && ! $hasBiz) { $label = 'Perfil de empresa'; }
                            $active = $exact ? trim(uri_string(), '/') === 'cuenta' : (bool) nav_active($path); ?>
                            <a href="<?= site_url($path) ?>" class="side-link <?= $active ? 'is-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                                <?= icon($ic, 'w-4 text-center') ?><span class="flex-1"><?= esc($label) ?></span>
                                <?php if ($badge): ?><span class="badge-solid"><?= (int) $badge ?></span><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>
        </aside>

        <div class="min-w-0">
            <?= $this->renderSection('account') ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
