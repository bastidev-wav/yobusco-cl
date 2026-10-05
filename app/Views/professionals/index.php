<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app py-8">
    <?= component('page_header', ['title' => 'Profesionales', 'subtitle' => 'Perfiles con reputación real. Compara, contacta y pide cotizaciones.', 'breadcrumb' => [['label' => 'Profesionales']],
        'actions' => '<a href="' . site_url('cuenta/profesional') . '" class="btn-primary">' . icon('user-tie') . 'Ofrece tus servicios</a>']) ?>

    <form action="<?= site_url('profesionales') ?>" method="get" class="card mb-8 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5" x-data="filterPanel({ regions: <?= json_attr(array_values($regions)) ?>, communes: <?= json_attr(array_map(static fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'region_id' => (int) $c['region_id']], $communes)) ?>, region: '<?= (int) $filters['region'] ?: '' ?>', commune: '<?= (int) $filters['comuna'] ?: '' ?>' })">
        <div class="lg:col-span-2"><label class="sr-only" for="pq">Buscar profesional</label><input id="pq" name="q" class="input" placeholder="Nombre o especialidad…" value="<?= esc($filters['q'], 'attr') ?>"></div>
        <div><label class="sr-only" for="psub">Especialidad</label><select id="psub" name="subcategoria" class="select"><option value="">Todas las especialidades</option><?php foreach ($subcategories as $s): ?><option value="<?= (int) $s['id'] ?>" <?= selected($s['id'], $filters['subcategoria']) ?>><?= esc($s['name']) ?></option><?php endforeach; ?></select></div>
        <div><label class="sr-only" for="pcom">Comuna</label><select id="pcom" name="comuna" class="select" x-model="commune"><option value="">Todas las comunas</option><template x-for="m in communeOptions" :key="m.id"><option :value="m.id" x-text="m.name" :selected="String(m.id) === commune"></option></template></select></div>
        <button type="submit" class="btn-primary"><?= icon('magnifying-glass') ?>Buscar</button>
    </form>

    <p class="mb-4 text-sm text-muted"><strong class="text-fg"><?= number_es($total) ?></strong> profesionales</p>
    <?php if ($rows === []): ?>
        <?= component('empty_state', ['title' => 'Aún no hay profesionales con esos filtros', 'text' => 'Sé el primero: crea tu perfil profesional gratis y recibe solicitudes de clientes.', 'icon' => 'user-tie', 'actionLabel' => 'Crear perfil profesional', 'actionHref' => site_url('cuenta/profesional')]) ?>
    <?php else: ?>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($rows as $pro): ?><?= component('professional_card', ['pro' => $pro]) ?><?php endforeach; ?></div>
        <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('profesionales'), 'params' => $params]) ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
