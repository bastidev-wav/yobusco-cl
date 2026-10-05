<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var array<string,mixed>|null $profile */
$f   = static fn (string $k, $d = '') => old($k, $profile[$k] ?? $d);
$soc = (array) ($profile['social'] ?? []);
$coverage = old('coverage_type', $profile['coverage_type'] ?? 'commune');
$selectedCommunes = old('coverage_communes', $profile['coverage_communes'] ?? []);
$specs = array_map('intval', (array) old('specialties', $profile['specialties'] ?? []));
$statusBadge = ['sent' => ['Enviada', 'badge-brand'], 'viewed' => ['Vista', 'badge-info'], 'saved' => ['Guardada', 'badge-info'], 'accepted' => ['Aceptada', 'badge-success'], 'rejected' => ['Rechazada', 'badge-danger'], 'withdrawn' => ['Retirada', 'badge-neutral'], 'expired' => ['Vencida', 'badge-neutral']];
$publicUrl = $profile ? site_url('profesionales/' . $profile['slug']) : null;
?>
<?= component('page_header', ['title' => 'Panel profesional', 'subtitle' => $profile ? 'Gestiona tu perfil público, tu portafolio y las oportunidades que te llegan.' : 'Ofrece tus servicios y recibe solicitudes que coinciden contigo.',
    'actions' => $publicUrl ? '<a href="' . $publicUrl . '" target="_blank" rel="noopener" class="btn-outline">' . icon('arrow-up-right-from-square') . 'Ver mi perfil público</a>' : '']) ?>
<?= component('form_errors') ?>

<?php if ($profile === null): ?>
    <section class="card mx-auto max-w-2xl p-8 text-center">
        <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('user-tie') ?></span>
        <h2 class="text-xl font-extrabold">Activa tu perfil profesional</h2>
        <p class="mx-auto mt-2 max-w-lg text-sm text-muted">Tendrás una página pública con tu portafolio, reseñas y datos de contacto protegidos. Podrás cotizar solicitudes y recibir avisos de oportunidades que coinciden contigo.</p>
        <?php if ($canCreate): ?>
            <form action="<?= site_url('cuenta/profesional') ?>" method="post" class="mx-auto mt-6 max-w-md space-y-4 text-left"><?= csrf_field() ?>
                <div><label class="label" for="headline">Tu título profesional</label><input id="headline" name="headline" class="input" maxlength="160" placeholder="Ej: Electricista certificado SEC · Santiago" value="<?= esc(old('headline'), 'attr') ?>"></div>
                <button class="btn-primary btn-lg w-full"><?= icon('rocket') ?>Activar perfil profesional</button>
            </form>
        <?php else: ?>
            <p class="mt-6 rounded-xl bg-warning-soft p-4 text-sm text-warning">Tu plan actual no incluye perfil profesional.</p><a href="<?= site_url('planes') ?>" class="btn-primary mt-4">Ver planes</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <?= component('stat_card', ['label' => 'Visitas a tus publicaciones', 'value' => number_es($stats['views']), 'icon' => 'eye', 'hint' => number_es($stats['impressions']) . ' impresiones']) ?>
        <?= component('stat_card', ['label' => 'Contactos recibidos', 'value' => number_es($stats['contacts']), 'icon' => 'comments', 'hint' => $analytics >= 1 ? 'Conversión ' . number_es($stats['conversion'], 1) . '%' : 'Estadísticas básicas']) ?>
        <?= component('stat_card', ['label' => 'Cotizaciones enviadas', 'value' => number_es($stats['quotes_sent']), 'icon' => 'file-invoice-dollar', 'hint' => $stats['quotes_accepted'] . ' aceptadas']) ?>
        <?= component('stat_card', ['label' => 'Reputación', 'value' => $reviews['count'] > 0 ? rating_label($reviews['avg']) : '—', 'icon' => 'star', 'hint' => plural_es($reviews['count'], 'reseña', 'reseñas')]) ?>
    </div>

    <?php if ($analytics >= 1): ?>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <?= component('stat_card', ['label' => 'Clientes', 'value' => number_es($stats['clients']), 'icon' => 'users', 'hint' => 'Personas con operaciones contigo']) ?>
            <?= component('stat_card', ['label' => 'Ingresos registrados', 'value' => money($stats['income']), 'icon' => 'sack-dollar', 'hint' => 'Operaciones en YoBusco']) ?>
            <?= component('stat_card', ['label' => 'Conversión de cotizaciones', 'value' => number_es($stats['quote_conversion'], 1) . '%', 'icon' => 'bullseye', 'hint' => 'Aceptadas / enviadas']) ?>
        </div>
    <?php else: ?>
        <p class="mt-4 rounded-2xl bg-surface-2 p-4 text-sm text-muted"><?= icon('chart-line', 'mr-1') ?>Mejora tu plan para ver clientes, ingresos y conversión. <a class="font-bold underline" href="<?= site_url('planes') ?>">Ver planes</a></p>
    <?php endif; ?>

    <!-- Oportunidades -->
    <section class="mt-8" aria-labelledby="leads">
        <div class="mb-3 flex items-center justify-between"><h2 id="leads" class="text-lg font-bold">Oportunidades para ti</h2><a class="text-sm font-semibold text-brand-ink hover:underline" href="<?= site_url('solicitudes') ?>">Ver todas las solicitudes</a></div>
        <?php if (! $canLeads): ?>
            <div class="card flex flex-col items-start gap-3 p-6 sm:flex-row sm:items-center sm:justify-between"><p class="text-sm text-muted"><?= icon('lock') ?> Los avisos de solicitudes que coinciden con tus servicios se activan desde el plan Plus.</p><a href="<?= site_url('planes') ?>" class="btn-primary btn-sm">Mejorar plan</a></div>
        <?php elseif ($leads === []): ?>
            <?= component('empty_state', ['title' => 'Aún no hay solicitudes que coincidan', 'text' => 'Publica tus servicios con categoría y comuna para que podamos conectarte con quienes los buscan.', 'icon' => 'bullseye', 'actionLabel' => 'Publicar un servicio', 'actionHref' => site_url('publicar') . '?tipo=SERVICE']) ?>
        <?php else: ?>
            <div class="grid gap-3 lg:grid-cols-2"><?php foreach ($leads as $m): $l = $m['listing']; $score = (int) round($m['score']); ?>
                <article class="card flex items-center gap-4 p-4"><div class="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl <?= $score >= 85 ? 'bg-success-soft text-success' : 'bg-warning-soft text-warning' ?>"><span class="text-lg font-extrabold leading-none"><?= $score ?>%</span></div>
                    <div class="min-w-0 flex-1"><p class="truncate font-bold"><a class="hover:text-brand-ink" href="<?= esc($l->url(), 'attr') ?>"><?= esc((string) $l->title) ?></a></p><p class="truncate text-xs text-muted"><?= esc($l->raw('commune_name')) ?> · <?= esc(price_label($l)) ?> · <?= esc(time_ago((string) $l->published_at)) ?></p></div>
                    <a href="<?= site_url('solicitudes/' . $l->id . '/cotizar') ?>" class="btn-primary btn-sm shrink-0">Cotizar</a></article>
            <?php endforeach; ?></div>
        <?php endif; ?>
    </section>

    <!-- Perfil -->
    <section class="card mt-8 p-6" aria-labelledby="perfil">
        <h2 id="perfil" class="mb-5 text-lg font-bold">Perfil público</h2>
        <form action="<?= site_url('cuenta/profesional') ?>" method="post" class="space-y-6" novalidate><?= csrf_field() ?>
            <?= component('input', ['name' => 'headline', 'label' => 'Título profesional', 'value' => $f('headline'), 'placeholder' => 'Ej: Maestro electricista · SEC clase A', 'attrs' => 'maxlength="160"']) ?>
            <?= component('textarea', ['name' => 'about', 'label' => 'Sobre mí', 'value' => $f('about'), 'max' => 3000, 'rows' => 6, 'hint' => 'Cuenta tu experiencia y cómo trabajas. Los teléfonos y correos se ocultan automáticamente: el contacto es por el chat.']) ?>

            <div class="grid gap-4 sm:grid-cols-3">
                <?= component('input', ['name' => 'experience_years', 'label' => 'Años de experiencia', 'type' => 'number', 'value' => $f('experience_years'), 'attrs' => 'min="0" max="70"']) ?>
                <?= component('input', ['name' => 'rate_from', 'label' => 'Valor desde (CLP)', 'value' => $f('rate_from') !== '' ? (string) (int) $f('rate_from') : '', 'prefix' => '$', 'attrs' => 'inputmode="numeric"', 'hint' => 'Referencial: visita, hora o servicio base.']) ?>
                <?= component('input', ['name' => 'website', 'label' => 'Sitio web', 'type' => 'url', 'value' => $f('website'), 'placeholder' => 'https://']) ?>
            </div>

            <?php if ($subcategories !== []): ?>
                <fieldset><legend class="label">Especialidades</legend>
                    <div class="flex flex-wrap gap-2"><?php foreach ($subcategories as $s): ?>
                        <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand-soft has-[:checked]:font-bold"><input type="checkbox" class="sr-only" name="specialties[]" value="<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $specs, true) ? 'checked' : '' ?>><?= esc($s['name']) ?></label>
                    <?php endforeach; ?></div></fieldset>
            <?php endif; ?>

            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="certs">Certificaciones <span class="font-normal text-muted">(una por línea)</span></label><textarea id="certs" name="certifications" rows="3" class="textarea" placeholder="SEC clase A&#10;Curso de seguridad eléctrica"><?= esc(old('certifications', implode("\n", (array) ($profile['certifications'] ?? [])))) ?></textarea></div>
                <div><label class="label" for="langs">Idiomas <span class="font-normal text-muted">(uno por línea)</span></label><textarea id="langs" name="languages" rows="3" class="textarea" placeholder="Español&#10;Inglés"><?= esc(old('languages', implode("\n", (array) ($profile['languages'] ?? [])))) ?></textarea></div>
            </div>

            <fieldset x-data="{ type: '<?= esc($coverage, 'js') ?>' }" class="space-y-4"><legend class="label">Cobertura de servicio</legend>
                <div class="grid gap-3 sm:grid-cols-4">
                    <?php foreach (['commune' => 'Comunas específicas', 'region' => 'Mi región', 'country' => 'Todo Chile', 'radius' => 'Radio en km'] as $v => $t): ?>
                        <label class="choice cursor-pointer"><input type="radio" name="coverage_type" value="<?= $v ?>" x-model="type" class="sr-only"><span class="block text-sm font-bold"><?= $t ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div x-show="type === 'radius'" x-cloak class="max-w-xs"><?= component('input', ['name' => 'coverage_radius_km', 'label' => 'Radio de cobertura (km)', 'type' => 'number', 'value' => $f('coverage_radius_km'), 'attrs' => 'min="1" max="2000"']) ?></div>
                <div x-show="type === 'commune'" x-cloak><?= component('commune_multi', ['name' => 'coverage_communes', 'selected' => (array) $selectedCommunes, 'communes' => $communes, 'label' => 'Comunas donde trabajas']) ?></div>
            </fieldset>

            <fieldset><legend class="label">Redes sociales <span class="font-normal text-muted">(opcional)</span></legend>
                <div class="grid gap-3 sm:grid-cols-3"><?php foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'x' => 'X'] as $k => $t): ?>
                    <div><label class="sr-only" for="soc_<?= $k ?>"><?= $t ?></label><input id="soc_<?= $k ?>" type="url" name="social[<?= $k ?>]" class="input" placeholder="<?= $t ?> (URL)" value="<?= esc((string) ($soc[$k] ?? ''), 'attr') ?>"></div>
                <?php endforeach; ?></div></fieldset>

            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4"><input type="checkbox" name="is_public" value="1" class="mt-1 size-4 accent-brand" <?= ! empty($profile['is_public']) ? 'checked' : '' ?>><span><span class="block text-sm font-semibold">Mostrar mi perfil en el directorio de profesionales</span><span class="block text-xs text-muted">Si lo desactivas, tu perfil no aparecerá en búsquedas ni listados.</span></span></label>
            <div class="flex justify-end"><button class="btn-primary"><?= icon('floppy-disk') ?>Guardar perfil</button></div>
        </form>
    </section>

    <!-- Portafolio -->
    <section id="portafolio" class="card mt-8 p-6" aria-labelledby="port">
        <h2 id="port" class="mb-1 text-lg font-bold">Portafolio</h2>
        <p class="mb-5 text-sm text-muted">Muestra trabajos reales. Cada imagen pasa por revisión automática antes de mostrarse.</p>
        <?php if ($portfolio !== []): ?>
            <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($portfolio as $it): ?>
                <figure class="overflow-hidden rounded-2xl border border-line"><img src="<?= esc(media_url($it['uuid'], 'medium'), 'attr') ?>" alt="<?= esc($it['title'], 'attr') ?>" class="aspect-[4/3] w-full object-cover" loading="lazy">
                    <figcaption class="flex items-start justify-between gap-2 p-3"><div class="min-w-0"><p class="truncate text-sm font-bold"><?= esc($it['title']) ?></p><?php if ($it['description']): ?><p class="line-clamp-2 text-xs text-muted"><?= esc($it['description']) ?></p><?php endif; ?></div>
                        <form action="<?= site_url('cuenta/profesional/portafolio/' . (int) $it['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar este trabajo del portafolio?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-icon !text-danger" aria-label="Eliminar"><?= icon('trash') ?></button></form></figcaption></figure>
            <?php endforeach; ?></div>
        <?php endif; ?>
        <form action="<?= site_url('cuenta/profesional/portafolio') ?>" method="post" enctype="multipart/form-data" class="grid gap-4 rounded-2xl bg-surface-2 p-4 sm:grid-cols-2"><?= csrf_field() ?>
            <div><label class="label" for="pf_title">Título del trabajo</label><input id="pf_title" name="title" class="input" maxlength="160" required></div>
            <div><label class="label" for="pf_img">Imagen</label><input id="pf_img" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="input" required></div>
            <div class="sm:col-span-2"><label class="label" for="pf_desc">Descripción (opcional)</label><textarea id="pf_desc" name="description" rows="2" maxlength="500" class="textarea"></textarea></div>
            <div class="sm:col-span-2 flex justify-end"><button class="btn-primary btn-sm"><?= icon('plus') ?>Agregar al portafolio</button></div>
        </form>
    </section>

    <!-- Cotizaciones recientes -->
    <section class="mt-8" aria-labelledby="cots">
        <div class="mb-3 flex items-center justify-between"><h2 id="cots" class="text-lg font-bold">Mis últimas cotizaciones</h2><a class="text-sm font-semibold text-brand-ink hover:underline" href="<?= site_url('cuenta/cotizaciones') ?>">Ver todas</a></div>
        <p class="mb-3 text-sm text-muted"><?= $quoteGate->limit === null ? 'Tu plan permite cotizar sin límite.' : 'Este mes: ' . (int) $quoteGate->used . ' de ' . (int) $quoteGate->limit . ' cotizaciones usadas.' ?></p>
        <?php if ($recentQuotes === []): ?><p class="rounded-2xl border border-dashed border-line-strong p-6 text-center text-sm text-muted">Aún no has enviado cotizaciones.</p>
        <?php else: ?><div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>Solicitud</th><th>Precio</th><th>Estado</th><th>Enviada</th></tr></thead>
            <tbody><?php foreach ($recentQuotes as $q): [$l, $c] = $statusBadge[$q['status']] ?? [$q['status'], 'badge-neutral']; ?><tr><td class="max-w-xs truncate font-semibold"><?= esc($q['request_title']) ?></td><td class="whitespace-nowrap"><?= esc(money($q['price'], $q['currency'])) ?></td><td><span class="<?= $c ?>"><?= esc($l) ?></span></td><td class="whitespace-nowrap text-muted"><?= esc(time_ago($q['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
