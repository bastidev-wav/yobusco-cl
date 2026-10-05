<?= $this->extend('layouts/main') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= asset('vendor/leaflet/leaflet.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container-app py-8">
    <div class="mb-4"><?= component('breadcrumb', ['items' => [['label' => 'Empresas', 'url' => site_url('empresas')], ['label' => $business['name']]]]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-8">
            <header class="card p-6 sm:p-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <?php if (! empty($business['logo_uuid'])): ?><img src="<?= esc(media_url($business['logo_uuid'], 'medium', 'avatar'), 'attr') ?>" alt="Logo de <?= esc($business['name'], 'attr') ?>" class="size-24 shrink-0 rounded-2xl border border-line bg-surface-2 object-cover">
                    <?php else: ?><span class="flex size-24 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-4xl text-brand-ink"><?= icon($business['is_real_estate'] ? 'house-chimney' : 'building') ?></span><?php endif; ?>
                    <div class="min-w-0">
                        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl"><?= esc($business['name']) ?></h1>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <?php if ($business['is_real_estate']): ?><span class="badge-brand">Inmobiliaria</span><?php endif; ?>
                            <?php if ($business['verified']): ?><span class="badge-success"><?= icon('building-circle-check', 'text-[0.7em]') ?>Empresa verificada</span><?php endif; ?>
                            <?php if ($summary['count'] > 0): ?><?= component('rating', ['value' => $summary['avg'], 'count' => $summary['count']]) ?><?php endif; ?>
                        </div>
                        <?php if (! empty($business['commune'])): ?><p class="mt-2 flex items-center gap-1.5 text-sm text-muted"><?= icon('location-dot') ?><?= esc($business['commune']) ?><?= ! empty($business['address']) ? ' · ' . esc($business['address']) : '' ?></p><?php endif; ?>
                    </div>
                </div>
                <?php if (! empty($business['description'])): ?><div class="prose-yb mt-6 whitespace-pre-line border-t border-line pt-6"><?= esc($business['description']) ?></div><?php endif; ?>
            </header>

            <section>
                <h2 class="mb-4 text-xl font-extrabold">Publicaciones</h2>
                <?php if ($listings === []): ?><?= component('empty_state', ['title' => 'Sin publicaciones activas', 'icon' => 'tags']) ?>
                <?php else: ?><div class="grid gap-5 sm:grid-cols-2"><?php foreach ($listings as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div><?php endif; ?>
            </section>

            <?php if ($portfolio !== []): ?>
                <section><h2 class="mb-4 text-xl font-extrabold">Galería</h2>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3"><?php foreach ($portfolio as $item): ?><img src="<?= esc(media_url($item['uuid'], 'medium'), 'attr') ?>" alt="<?= esc($item['title'], 'attr') ?>" loading="lazy" class="aspect-[4/3] w-full rounded-2xl border border-line object-cover"><?php endforeach; ?></div></section>
            <?php endif; ?>

            <?php if ($branches !== []): ?>
                <section><h2 class="mb-4 text-xl font-extrabold">Sucursales</h2>
                    <ul class="grid gap-3 sm:grid-cols-2"><?php foreach ($branches as $br): ?><li class="card-flat flex items-start gap-3 p-4"><span class="text-brand-ink"><?= icon($br['is_main'] ? 'building-flag' : 'building') ?></span><div><p class="font-bold"><?= esc($br['name']) ?><?= $br['is_main'] ? ' <span class="badge-brand ml-1">Principal</span>' : '' ?></p><p class="text-sm text-muted"><?= esc(trim(($br['address'] ?? '') . ' ' . ($br['commune'] ? '· ' . $br['commune'] : ''))) ?></p></div></li><?php endforeach; ?></ul></section>
            <?php endif; ?>
        </div>

        <aside class="space-y-5 lg:sticky lg:top-24 lg:self-start">
            <div class="card space-y-3 p-5">
                <?php if ($isMe): ?><a href="<?= site_url('cuenta/empresa') ?>" class="btn-primary"><?= icon('pen') ?>Editar perfil de empresa</a>
                <?php elseif (is_logged_in()): ?>
                    <form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int) $owner['id'] ?>">
                        <label class="label" for="bm">Escribe a la empresa</label>
                        <textarea id="bm" name="message" rows="3" class="textarea !min-h-24" maxlength="1000" required>Hola, quisiera más información sobre sus servicios.</textarea>
                        <button type="submit" class="btn-primary w-full"><?= icon('comments') ?>Enviar mensaje</button>
                    </form>
                <?php else: ?><p class="text-sm text-muted">Inicia sesión para contactar a esta empresa.</p><a href="<?= site_url('ingresar') ?>" class="btn-primary">Ingresar</a><?php endif; ?>
                <?php if (! empty($business['phone'])): ?><a href="tel:<?= esc($business['phone'], 'attr') ?>" class="btn-outline w-full"><?= icon('phone') ?><?= esc(\App\Libraries\Phone::format($business['phone'])) ?></a><?php endif; ?>
                <?php if (! empty($business['website'])): ?><a href="<?= esc($business['website'], 'attr') ?>" class="btn-outline w-full" target="_blank" rel="noopener nofollow"><?= icon('globe') ?>Sitio web</a><?php endif; ?>
            </div>
            <?php $main = $branches[0] ?? null; if ($main && $main['lat'] !== null): ?>
                <div><?= component('map', ['lat' => (float) $main['lat'], 'lng' => (float) $main['lng'], 'precision' => 'exact', 'label' => $business['name'], 'height' => 'h-56']) ?></div>
            <?php endif; ?>
            <p class="flex items-start gap-2 text-xs text-muted"><?= icon('user-shield', 'mt-0.5') ?>Los datos legales de la empresa (razón social, RUT) se mantienen privados.</p>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset('vendor/leaflet/leaflet.js') ?>" defer></script>
<script src="<?= asset('js/map.js') ?>" defer></script>
<?= $this->endSection() ?>
