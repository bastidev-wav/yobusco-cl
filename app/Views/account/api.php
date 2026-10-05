<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/**
 * API e integraciones.
 * @var bool $allowed @var \App\Entities\Plan $plan @var list<array<string,mixed>> $tokens @var list<array<string,mixed>> $endpoints
 * @var array<string,string> $events @var int $rateLimit @var string|null $newToken @var array{id:int,secret:string}|null $newSecret @var string $baseUrl
 */
$statusBadge = ['delivered' => ['Entregado', 'badge-success'], 'pending' => ['Pendiente', 'badge-warning'], 'failed' => ['Falló', 'badge-danger']];
?>
<?= component('page_header', ['title' => 'API e integraciones', 'subtitle' => 'Conecta YoBusco con tu CRM, tu sistema de inventario o tu sitio web.']) ?>
<?= component('form_errors') ?>

<?php if (! $allowed): ?>
    <section class="card p-8 text-center">
        <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('plug') ?></span>
        <h2 class="text-xl font-extrabold">El acceso por API no está incluido en tu plan</h2>
        <p class="mx-auto mt-2 max-w-xl text-sm text-muted">Con la API puedes publicar y actualizar avisos desde tu propio sistema, consultar solicitudes que coinciden con tus ofertas y recibir avisos (webhooks) cuando llega una cotización o un mensaje. Tu plan actual es <strong><?= esc($plan->name) ?></strong>.</p>
        <a href="<?= site_url('planes') ?>" class="btn-primary mt-6"><?= icon('crown') ?>Ver planes</a>
    </section>
<?php else: ?>
<div class="space-y-6">
    <?php if ($newToken): ?>
        <section class="card border-brand p-6" x-data="{ copied: false }" aria-labelledby="token-nuevo">
            <h2 id="token-nuevo" class="text-base font-bold"><?= icon('key') ?> Tu token nuevo</h2>
            <p class="mt-1 text-sm text-muted"><strong>Cópialo ahora y guárdalo en un lugar seguro.</strong> Por seguridad solo guardamos una huella: no podremos mostrártelo otra vez.</p>
            <p class="mt-3 select-all break-all rounded-lg bg-surface-2 px-3 py-2 font-mono text-sm"><?= esc($newToken) ?></p>
            <button type="button" class="btn-outline mt-3" data-v="<?= esc($newToken, 'attr') ?>" @click="navigator.clipboard.writeText($el.dataset.v).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"><?= icon('copy') ?><span x-show="!copied">Copiar</span><span x-cloak x-show="copied">¡Copiado!</span></button>
        </section>
    <?php endif; ?>

    <section class="card p-6" aria-labelledby="inicio">
        <h2 id="inicio" class="text-base font-bold">Cómo empezar</h2>
        <p class="mt-1 text-sm text-muted">Crea un token, y úsalo en la cabecera <code>Authorization: Bearer …</code>. Límite: <?= $rateLimit ?> solicitudes por minuto por token. Documentación completa en <code>docs/API.md</code>.</p>
        <pre class="mt-3 overflow-x-auto rounded-xl bg-surface-2 p-3 text-xs"><code>curl <?= esc($baseUrl) ?>/me \
  -H "Authorization: Bearer ybk_tu_token"</code></pre>
    </section>

    <section class="card p-6" aria-labelledby="tokens">
        <h2 id="tokens" class="text-base font-bold">Tokens de acceso</h2>
        <form action="<?= site_url('cuenta/api/tokens') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-[1fr_12rem_9rem_auto] sm:items-end" novalidate><?= csrf_field() ?>
            <?= component('input', ['name' => 'name', 'label' => 'Nombre', 'value' => '', 'required' => true, 'placeholder' => 'Ej.: Mi CRM', 'attrs' => 'maxlength="80"']) ?>
            <div><label class="label" for="scope">Permisos</label><select id="scope" name="scope" class="select"><option value="read">Solo lectura</option><option value="write">Lectura y escritura</option></select></div>
            <div><label class="label" for="expires_days">Vence en</label><select id="expires_days" name="expires_days" class="select"><option value="0">Nunca</option><option value="30">30 días</option><option value="90">90 días</option><option value="365">1 año</option></select></div>
            <button class="btn-primary"><?= icon('plus') ?>Crear token</button>
        </form>

        <?php if ($tokens === []): ?>
            <p class="mt-5 text-sm text-muted">Aún no tienes tokens.</p>
        <?php else: ?>
            <div class="table-wrap mt-5" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
                <thead><tr><th>Nombre</th><th>Token</th><th>Permisos</th><th>Último uso</th><th>Vence</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                <tbody><?php foreach ($tokens as $t): ?>
                    <tr>
                        <td class="font-semibold"><?= esc($t['name']) ?></td>
                        <td class="font-mono text-xs"><?= esc($t['token_prefix']) ?>…</td>
                        <td><span class="<?= $t['scope'] === 'write' ? 'badge-warning' : 'badge-neutral' ?>"><?= $t['scope'] === 'write' ? 'Lectura y escritura' : 'Solo lectura' ?></span></td>
                        <td class="whitespace-nowrap text-xs text-muted"><?= $t['last_used_at'] ? esc(date_es((string) $t['last_used_at'], true)) : 'Nunca' ?></td>
                        <td class="whitespace-nowrap text-xs text-muted"><?= $t['expires_at'] ? esc(date_es((string) $t['expires_at'])) : '—' ?></td>
                        <td class="text-right"><form action="<?= site_url('cuenta/api/tokens/' . (int) $t['id'] . '/revocar') ?>" method="post" x-data="confirmForm('¿Revocar este token? Los sistemas que lo usen dejarán de funcionar.')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-ghost btn-sm text-danger">Revocar</button></form></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="card p-6" aria-labelledby="webhooks">
        <h2 id="webhooks" class="text-base font-bold">Webhooks (avisos a tu servidor)</h2>
        <p class="mt-1 text-sm text-muted">Te enviamos un POST con JSON firmado cuando ocurre algo en tu cuenta. Debe ser una URL pública con <code>https://</code>.</p>

        <?php if ($newSecret): ?>
            <div class="mt-4 rounded-2xl border border-brand p-4" x-data="{ copied: false }">
                <p class="text-sm font-bold"><?= icon('key') ?> Secreto de firma del destino #<?= (int) $newSecret['id'] ?></p>
                <p class="mt-1 text-sm text-muted">Úsalo para verificar la cabecera <code>X-YoBusco-Signature</code>. <strong>Cópialo ahora: no volveremos a mostrarlo.</strong></p>
                <p class="mt-2 select-all break-all rounded-lg bg-surface-2 px-3 py-2 font-mono text-sm"><?= esc($newSecret['secret']) ?></p>
                <button type="button" class="btn-outline mt-2" data-v="<?= esc($newSecret['secret'], 'attr') ?>" @click="navigator.clipboard.writeText($el.dataset.v).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"><?= icon('copy') ?><span x-show="!copied">Copiar</span><span x-cloak x-show="copied">¡Copiado!</span></button>
            </div>
        <?php endif; ?>

        <form action="<?= site_url('cuenta/api/webhooks') ?>" method="post" class="mt-4 space-y-4" novalidate><?= csrf_field() ?>
            <?= component('input', ['name' => 'url', 'label' => 'URL de tu servidor', 'type' => 'url', 'value' => '', 'required' => true, 'placeholder' => 'https://mi-sistema.cl/webhooks/yobusco', 'attrs' => 'maxlength="500"']) ?>
            <fieldset><legend class="label">Eventos</legend>
                <div class="grid gap-2 sm:grid-cols-2"><?php foreach ($events as $key => $label): ?>
                    <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" name="events[]" value="<?= esc($key, 'attr') ?>" class="mt-1" checked><span><span class="font-mono text-xs"><?= esc($key) ?></span><br><span class="text-muted"><?= esc($label) ?></span></span></label>
                <?php endforeach; ?></div>
            </fieldset>
            <button class="btn-primary"><?= icon('plus') ?>Agregar destino</button>
        </form>

        <?php foreach ($endpoints as $e): ?>
            <div class="mt-5 rounded-2xl border border-line p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0"><p class="break-all font-mono text-sm font-semibold"><?= esc($e['url']) ?></p>
                        <p class="mt-1 text-xs text-muted"><?= esc(implode(' · ', (array) $e['events'])) ?></p></div>
                    <?= (int) $e['is_active'] === 1 ? '<span class="badge-success">Activo</span>' : '<span class="badge-danger">Desactivado</span>' ?>
                </div>
                <?php if ((int) $e['is_active'] === 0): ?><p class="mt-2 text-xs text-danger">Se desactivó tras <?= (int) $e['consecutive_failures'] ?> fallos seguidos. Arregla tu servidor y reactívalo.</p><?php endif; ?>
                <div class="mt-3 flex flex-wrap gap-2">
                    <?php foreach ([['probar', 'Enviar prueba', 'paper-plane', ''], ['secreto', 'Nuevo secreto', 'rotate', '¿Generar un secreto nuevo? El anterior dejará de servir.'], ['reactivar', 'Reactivar', 'power-off', ''], ['eliminar', 'Eliminar', 'trash', '¿Eliminar este destino?']] as [$act, $label, $ic, $confirm]):
                        if ($act === 'reactivar' && (int) $e['is_active'] === 1) { continue; }
                        if ($act === 'probar' && (int) $e['is_active'] === 0) { continue; } ?>
                        <form action="<?= site_url('cuenta/api/webhooks/' . (int) $e['id'] . '/' . $act) ?>" method="post" <?= $confirm !== '' ? 'x-data="confirmForm(\'' . esc($confirm, 'js') . '\')" @submit="submit($event)"' : '' ?>><?= csrf_field() ?><button class="btn-outline btn-sm <?= $act === 'eliminar' ? 'text-danger' : '' ?>"><?= icon($ic) ?><?= $label ?></button></form>
                    <?php endforeach; ?>
                </div>
                <?php if ($e['deliveries'] !== []): ?>
                    <details class="mt-3 text-sm"><summary class="cursor-pointer font-semibold text-brand-ink">Últimas entregas</summary>
                        <ul class="mt-2 space-y-1.5"><?php foreach ($e['deliveries'] as $d): [$dl, $dc] = $statusBadge[$d['status']] ?? [$d['status'], 'badge-neutral']; ?>
                            <li class="flex flex-wrap items-center gap-2 text-xs"><span class="<?= $dc ?>"><?= $dl ?></span><span class="font-mono"><?= esc($d['event']) ?></span><span class="text-muted"><?= $d['response_status'] ? 'HTTP ' . (int) $d['response_status'] : 'sin respuesta' ?> · intento <?= (int) $d['attempts'] ?> · <?= esc(date_es((string) $d['created_at'], true)) ?></span><?php if ($d['response_excerpt'] && $d['status'] !== 'delivered'): ?><span class="text-danger"><?= esc((string) $d['response_excerpt']) ?></span><?php endif; ?></li>
                        <?php endforeach; ?></ul>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
