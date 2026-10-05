<?= $this->extend('layouts/main') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= asset('vendor/leaflet/leaflet.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * @var \App\Entities\Listing $listing
 * @var \App\Enums\ListingType $type
 */
$isRequest  = $type === \App\Enums\ListingType::REQUEST;
$isProperty = $type->isProperty();
$isFav      = listing_is_favorite($listing->id);
$location   = trim((string) $listing->raw('commune_name') . ($listing->city && $listing->city !== $listing->raw('commune_name') ? ', ' . $listing->city : '') . ($listing->raw('region_name') ? ' · ' . $listing->raw('region_name') : ''));
$clpEq      = ($listing->currency !== 'CLP' && $listing->price_clp) ? money($listing->price_clp) : '';
$sellerName = $seller['name'] ?? 'Usuario';
$closed     = in_array($listing->status, ['sold', 'rented'], true);
$closedText = $listing->status === 'rented' ? 'Arrendada' : 'Vendida';
?>
<div class="container-app py-6 sm:py-8">
    <div class="mb-4"><?= component('breadcrumb', ['items' => $breadcrumb]) ?></div>

    <?php if (! $listing->isPublished()): ?>
        <div class="mb-5 rounded-2xl border border-warning/40 bg-warning-soft p-4 text-sm" role="status">
            <p class="font-bold"><?= icon('eye') ?> <?= $closed ? 'Esta publicación está ' . strtolower($closedText) . '.' : 'Esta publicación no está visible públicamente.' ?></p>
            <p class="mt-1 text-muted"><?= $isOwner ? 'Estado: <strong>' . esc(\App\Enums\ListingStatus::from($listing->status)->label()) . '</strong>.' : 'Solo la ves porque tienes permisos de revisión.' ?>
                <?php if ($isOwner): ?> <a class="font-semibold text-brand-ink underline" href="<?= site_url('cuenta/publicaciones') ?>">Gestionar mis publicaciones</a><?php endif; ?></p>
        </div>
    <?php endif; ?>

    <div class="grid gap-8 lg:grid-cols-[1fr_24rem]">
        <!-- ========== Columna principal ========== -->
        <div class="min-w-0 space-y-8">
            <?php if (! $isRequest): ?>
                <?= component('gallery', ['images' => $images, 'alt' => (string) $listing->title, 'placeholder' => $isProperty ? 'property' : ($type === \App\Enums\ListingType::SERVICE ? 'service' : 'listing')]) ?>
            <?php endif; ?>

            <header>
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="badge-brand"><?= icon($type->icon(), 'text-[0.7em]') ?><?= esc($type->label()) ?></span>
                    <?php if ($listing->isFeatured() || $listing->isPromoted()): ?><span class="badge-solid"><?= icon('star', 'text-[0.7em]') ?>Destacada</span><?php endif; ?>
                    <?php if ($listing->isSponsored()): ?><span class="badge-neutral">Patrocinada</span><?php endif; ?>
                    <?php if ($closed): ?><span class="badge-info"><?= $closedText ?></span><?php endif; ?>
                    <span class="text-xs text-muted">Publicada <?= esc(time_ago($listing->raw('published_at') ?: $listing->raw('created_at'))) ?> · ID <?= $listing->id ?></span>
                </div>
                <h1 class="text-2xl font-extrabold leading-tight tracking-tight sm:text-3xl"><?= esc((string) $listing->title) ?></h1>
                <p class="mt-2 flex items-center gap-2 text-sm text-muted"><?= icon('location-dot') ?><?= esc($location) ?></p>
                <p class="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl"><?= esc(price_label($listing)) ?></p>
                <?php if ($clpEq): ?><p class="text-sm text-muted">≈ <?= esc($clpEq) ?><?= $type === \App\Enums\ListingType::PROPERTY_RENT ? ' / mes' : '' ?> <span class="text-xs">(según valor de UF/USD vigente)</span></p><?php endif; ?>
            </header>

            <?php if ($facts !== []): ?>
                <section aria-labelledby="facts-title">
                    <h2 id="facts-title" class="mb-4 text-lg font-bold">Detalles</h2>
                    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <?php foreach ($facts as [$ic, $label, $value]): ?>
                            <div class="card-flat flex items-start gap-3 p-3.5">
                                <span class="mt-0.5 text-brand-ink"><?= icon($ic) ?></span>
                                <div class="min-w-0"><dt class="text-xs font-semibold text-muted"><?= esc($label) ?></dt><dd class="text-sm font-bold"><?= esc($value) ?></dd></div>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endif; ?>

            <section aria-labelledby="desc-title">
                <h2 id="desc-title" class="mb-3 text-lg font-bold"><?= $isRequest ? 'Qué necesita' : 'Descripción' ?></h2>
                <div class="prose-yb whitespace-pre-line break-words"><?= esc((string) $listing->description) ?></div>
                <?php if (! empty($listing->tags)): ?>
                    <p class="mt-4 flex flex-wrap gap-2"><?php foreach ($listing->tags as $tag): ?><a href="<?= site_url('buscar') . '?' . http_build_query(['q' => $tag]) ?>" class="badge-neutral hover:bg-brand-soft">#<?= esc($tag) ?></a><?php endforeach; ?></p>
                <?php endif; ?>
            </section>

            <?php if ($isRequest && ! empty($details['request']['requirements'])): ?>
                <section>
                    <h2 class="mb-3 text-lg font-bold">Requisitos</h2>
                    <ul class="space-y-2"><?php foreach ($details['request']['requirements'] as $req): ?><li class="flex items-start gap-2.5 text-sm"><span class="mt-0.5 text-success"><?= icon('circle-check') ?></span><?= esc($req) ?></li><?php endforeach; ?></ul>
                </section>
            <?php endif; ?>

            <?php if ($type === \App\Enums\ListingType::SERVICE): ?>
                <?php if (! empty($details['service']['includes'])): ?>
                    <section><h2 class="mb-3 text-lg font-bold">Qué incluye</h2><p class="prose-yb whitespace-pre-line"><?= esc($details['service']['includes']) ?></p></section>
                <?php endif; ?>
                <?php if (! empty($details['service']['certifications'])): ?>
                    <section><h2 class="mb-3 text-lg font-bold">Certificaciones</h2><ul class="flex flex-wrap gap-2"><?php foreach ($details['service']['certifications'] as $c): ?><li class="badge-success"><?= icon('certificate', 'text-[0.7em]') ?><?= esc($c) ?></li><?php endforeach; ?></ul></section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($features !== []): ?>
                <section aria-labelledby="feat-title">
                    <h2 id="feat-title" class="mb-4 text-lg font-bold">Características</h2>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <?php foreach ($features as $group => $labels): ?>
                            <div><h3 class="mb-2 text-sm font-bold text-muted"><?= esc($group) ?></h3><ul class="space-y-1.5"><?php foreach ($labels as $l): ?><li class="flex items-center gap-2 text-sm"><span class="text-success"><?= icon('check') ?></span><?= esc($l) ?></li><?php endforeach; ?></ul></div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($listing->lat !== null && $listing->lng !== null && ! $isRequest): ?>
                <section aria-labelledby="map-title">
                    <h2 id="map-title" class="mb-3 text-lg font-bold">Ubicación</h2>
                    <?= component('map', ['lat' => $listing->lat, 'lng' => $listing->lng, 'precision' => $listing->location_precision === 'exact' ? 'exact' : 'approximate', 'label' => $location]) ?>
                </section>
            <?php endif; ?>

            <?= component('safety_notice', ['text' => $warnings[0] ?? null]) ?>
            <?php if (count($warnings) > 1): ?><p class="-mt-4 flex items-start gap-2 rounded-xl bg-danger-soft p-3 text-sm text-danger"><?= icon('circle-exclamation', 'mt-0.5') ?><span><?= esc($warnings[1]) ?></span></p><?php endif; ?>

            <?php if ($similar !== []): ?>
                <section aria-labelledby="sim-title">
                    <h2 id="sim-title" class="mb-4 text-lg font-bold"><?= $isRequest ? 'Otras solicitudes parecidas' : 'Publicaciones similares' ?></h2>
                    <div class="grid gap-5 <?= $isRequest ? 'md:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-3' ?>"><?php foreach ($similar as $s): ?><?= component('listing_card', ['listing' => $s]) ?><?php endforeach; ?></div>
                </section>
            <?php endif; ?>
        </div>

        <!-- ========== Columna lateral ========== -->
        <aside class="space-y-5 lg:sticky lg:top-24 lg:self-start" aria-label="Contacto y vendedor">
            <div class="card space-y-4 p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-2xl font-extrabold tracking-tight"><?= esc(price_label($listing)) ?></p>
                        <?php if ($isRequest): ?><p class="text-xs text-muted"><?= plural_es((int) $listing->quotes_count, 'cotización recibida', 'cotizaciones recibidas') ?></p><?php endif; ?>
                    </div>
                    <?= component('favorite_button', ['id' => $listing->id, 'active' => $isFav]) ?>
                </div>

                <?php if ($isOwner): ?>
                    <p class="rounded-xl bg-surface-2 p-3 text-sm"><?= icon('circle-info') ?> Esta es tu publicación.</p>
                    <div class="grid gap-2">
                        <a href="<?= esc($listing->editUrl(), 'attr') ?>" class="btn-primary"><?= icon('pen') ?>Editar</a>
                        <?php if ($isRequest): ?><a href="<?= site_url('cuenta/solicitudes/' . $listing->id . '/cotizaciones') ?>" class="btn-outline"><?= icon('file-invoice-dollar') ?>Ver cotizaciones</a><?php endif; ?>
                        <a href="<?= site_url('cuenta/publicaciones/' . $listing->id . '/estadisticas') ?>" class="btn-outline"><?= icon('chart-line') ?>Estadísticas</a>
                    </div>

                <?php elseif (! is_logged_in()): ?>
                    <p class="text-sm text-muted">Inicia sesión para <?= $isRequest ? 'enviar tu cotización' : 'contactar a quien publica' ?> de forma segura.</p>
                    <div class="grid gap-2">
                        <a href="<?= site_url('ingresar') . '?volver=' . rawurlencode('/' . uri_string()) ?>" class="btn-primary">Ingresar</a>
                        <a href="<?= site_url('registro') ?>" class="btn-outline">Crear cuenta gratis</a>
                    </div>

                <?php elseif ($isRequest): ?>
                    <?php if ($myQuote !== null): ?>
                        <p class="rounded-xl bg-success-soft p-3 text-sm text-success"><?= icon('circle-check') ?> Ya enviaste una cotización (<?= esc($myQuote->status) ?>).</p>
                        <a href="<?= site_url('solicitudes/' . $listing->id . '/cotizar') ?>" class="btn-outline"><?= icon('pen') ?>Ver / editar mi cotización</a>
                    <?php elseif ($canQuote): ?>
                        <a href="<?= site_url('solicitudes/' . $listing->id . '/cotizar') ?>" class="btn-primary btn-lg"><?= icon('paper-plane') ?>Enviar cotización</a>
                        <p class="text-xs text-muted">Describe tu propuesta, precio y plazo. El solicitante podrá compararla con otras.</p>
                    <?php else: ?>
                        <p class="text-sm text-muted">Para responder solicitudes activa tu perfil profesional (es gratis).</p>
                        <a href="<?= site_url('cuenta/profesional') ?>" class="btn-primary"><?= icon('user-tie') ?>Activar perfil profesional</a>
                    <?php endif; ?>
                    <?php if ($listing->isPublished()): ?>
                        <form action="<?= site_url('publicacion/' . $listing->id . '/contactar') ?>" method="post" class="border-t border-line pt-4"><?= csrf_field() ?>
                            <input type="hidden" name="message" value="<?= esc('Hola, vi tu solicitud «' . $listing->title . '» y quisiera conversar.', 'attr') ?>">
                            <button type="submit" class="btn-outline w-full"><?= icon('comments') ?>Escribir al solicitante</button>
                        </form>
                    <?php endif; ?>

                <?php elseif ($listing->isPublished()): ?>
                    <form action="<?= site_url('publicacion/' . $listing->id . '/contactar') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
                        <label for="msg" class="label">Envía un mensaje</label>
                        <textarea id="msg" name="message" rows="3" maxlength="1000" class="textarea !min-h-24" required><?= esc('Hola, me interesa «' . $listing->title . '». ¿Sigue disponible?') ?></textarea>
                        <button type="submit" class="btn-primary btn-lg w-full"><?= icon('comments') ?>Contactar por chat</button>
                    </form>
                    <?php if ($conversation !== null): ?><a href="<?= site_url('cuenta/mensajes/' . $conversation->id) ?>" class="btn-outline w-full"><?= icon('clock-rotate-left') ?>Ver mi conversación</a><?php endif; ?>
                    <?php if ($phone): ?>
                        <div x-data="{ shown: false }" class="border-t border-line pt-4">
                            <button type="button" class="btn-outline w-full" x-show="!shown" @click="shown = true"><?= icon('phone') ?>Ver teléfono (<?= esc(\App\Libraries\Phone::mask($phone)) ?>)</button>
                            <a x-cloak x-show="shown" href="tel:<?= esc($phone, 'attr') ?>" class="btn-dark w-full"><?= icon('phone') ?><?= esc(\App\Libraries\Phone::format($phone)) ?></a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="flex items-center justify-between border-t border-line pt-4 text-sm">
                    <div x-data="copy('<?= esc($listing->url(), 'js') ?>')"><button type="button" class="inline-flex items-center gap-2 font-semibold text-muted hover:text-fg" @click="run()"><?= icon('link') ?><span x-text="done ? '¡Enlace copiado!' : 'Copiar enlace'"></span></button></div>
                    <a class="inline-flex items-center gap-2 font-semibold text-muted hover:text-fg" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($listing->title . ' ' . $listing->url()) ?>"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i>Compartir</a>
                </div>
            </div>

            <?php if ($seller !== null): ?>
                <div class="card p-5">
                    <p class="mb-3 text-xs font-bold uppercase tracking-wide text-muted"><?= $isRequest ? 'Solicitante' : ($type === \App\Enums\ListingType::SERVICE ? 'Profesional' : 'Publicado por') ?></p>
                    <div class="flex items-start gap-3">
                        <?= component('avatar', ['uuid' => $seller['avatar_uuid'], 'name' => $sellerName, 'size' => 'md']) ?>
                        <div class="min-w-0">
                            <p class="truncate font-bold"><a class="hover:text-brand-ink" href="<?= $professional && $type === \App\Enums\ListingType::SERVICE ? site_url('profesionales/' . $professional['slug']) : site_url('perfil/' . $seller['uuid']) ?>"><?= esc($sellerName) ?></a></p>
                            <?php if (! empty($seller['commune'])): ?><p class="text-xs text-muted"><?= icon('location-dot') ?> <?= esc($seller['commune']) ?></p><?php endif; ?>
                            <?php if ($seller['rating_avg'] !== null && $summary['count'] > 0): ?><div class="mt-1"><?= component('rating', ['value' => $summary['avg'], 'count' => $summary['count']]) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="mt-3"><?= component('verified_badges', ['badges' => $seller['badges']]) ?></div>
                    <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line pt-4 text-xs">
                        <?php if (! empty($seller['member_since'])): ?><div><dt class="text-muted">Miembro desde</dt><dd class="font-bold"><?= esc(date_es($seller['member_since'])) ?></dd></div><?php endif; ?>
                        <div><dt class="text-muted">Operaciones</dt><dd class="font-bold"><?= (int) $seller['deals'] ?></dd></div>
                    </dl>
                    <p class="mt-4 flex items-start gap-2 text-xs text-muted"><?= icon('user-shield', 'mt-0.5') ?>Por privacidad no mostramos RUT, dirección ni datos de contacto salvo que el usuario lo decida.</p>
                </div>
            <?php endif; ?>

            <?php if (! empty($ad)): ?><?= component('ad_banner', ['ad' => $ad]) ?><?php endif; ?>

            <?php if (! $isOwner): ?>
                <div x-data="modal" class="text-center">
                    <button type="button" class="text-xs font-semibold text-muted hover:text-danger" @click="show()"><?= icon('flag') ?> Reportar esta publicación</button>
                    <template x-teleport="body">
                        <div x-cloak x-show="open" class="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-label="Reportar publicación" @keydown.escape.window="hide()"
                             x-data="{ reason: 'scam', details: '', sent: false, busy: false, error: '', async submit() { this.busy = true; this.error = ''; const r = await YB.request('<?= site_url('api/reportar') ?>', { method: 'POST', body: { target_type: 'listing', target_id: <?= $listing->id ?>, reason: this.reason, details: this.details } }); this.busy = false; if (r.ok) { this.sent = true; } else { this.error = r.data.error || 'No pudimos enviar el reporte.'; } } }">
                            <div class="absolute inset-0 bg-black/60" @click="hide()"></div>
                            <div class="relative w-full max-w-md rounded-t-3xl bg-surface p-6 text-left shadow-pop sm:rounded-3xl">
                                <h2 class="text-lg font-bold">Reportar publicación</h2>
                                <template x-if="!sent">
                                    <form @submit.prevent="submit()" class="mt-4 space-y-4">
                                        <div><label class="label" for="rp_reason">Motivo</label>
                                            <select id="rp_reason" class="select" x-model="reason"><?php foreach ($reasons as $k => $label): ?><option value="<?= $k ?>"><?= esc($label) ?></option><?php endforeach; ?></select></div>
                                        <div><label class="label" for="rp_details">Detalles (opcional)</label><textarea id="rp_details" class="textarea" x-model="details" maxlength="1500"></textarea></div>
                                        <p class="field-error" x-show="error" x-text="error"></p>
                                        <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="hide()">Cancelar</button><button type="submit" class="btn-danger" :disabled="busy">Enviar reporte</button></div>
                                    </form>
                                </template>
                                <template x-if="sent"><div class="mt-4 text-center"><p class="text-success"><i class="fa-solid fa-circle-check text-3xl" aria-hidden="true"></i></p><p class="mt-2 font-bold">¡Gracias! Revisaremos tu reporte.</p><button type="button" class="btn-outline mt-4" @click="hide()">Cerrar</button></div></template>
                            </div>
                        </div>
                    </template>
                </div>
            <?php endif; ?>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset('vendor/leaflet/leaflet.js') ?>" defer></script>
<script src="<?= asset('js/map.js') ?>" defer></script>
<?= $this->endSection() ?>
