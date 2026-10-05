<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app py-8">
    <?= component('page_header', ['title' => 'Empresas e inmobiliarias', 'subtitle' => 'Negocios con perfil verificado. Conoce sus publicaciones y contáctalas.', 'breadcrumb' => [['label' => 'Empresas']],
        'actions' => '<a href="' . site_url('planes') . '" class="btn-primary">' . icon('building') . 'Registra tu empresa</a>']) ?>

    <form action="<?= site_url('empresas') ?>" method="get" class="card mb-8 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4" x-data="filterPanel({ regions: <?= json_attr(array_values($regions)) ?>, communes: <?= json_attr(array_map(static fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'region_id' => (int) $c['region_id']], $communes)) ?>, region: '<?= (int) $filters['region'] ?: '' ?>', commune: '<?= (int) $filters['comuna'] ?: '' ?>' })">
        <div><label class="sr-only" for="bq">Buscar empresa</label><input id="bq" name="q" class="input" placeholder="Nombre de la empresa…" value="<?= esc($filters['q'], 'attr') ?>"></div>
        <div><label class="sr-only" for="bcom">Comuna</label><select id="bcom" name="comuna" class="select" x-model="commune"><option value="">Todas las comunas</option><template x-for="m in communeOptions" :key="m.id"><option :value="m.id" x-text="m.name" :selected="String(m.id) === commune"></option></template></select></div>
        <label class="flex items-center gap-2.5 px-2 text-sm"><input type="checkbox" name="inmobiliaria" value="1" <?= $filters['inmobiliaria'] ? 'checked' : '' ?>>Solo inmobiliarias</label>
        <button type="submit" class="btn-primary"><?= icon('magnifying-glass') ?>Buscar</button>
    </form>

    <p class="mb-4 text-sm text-muted"><strong class="text-fg"><?= number_es($total) ?></strong> empresas</p>
    <?php if ($rows === []): ?>
        <?= component('empty_state', ['title' => 'No hay empresas con esos filtros', 'text' => 'Si tienes un negocio, crea su perfil con el plan Empresa.', 'icon' => 'building', 'actionLabel' => 'Ver planes', 'actionHref' => site_url('planes')]) ?>
    <?php else: ?>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($rows as $biz): ?><?= component('business_card', ['biz' => $biz]) ?><?php endforeach; ?></div>
        <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('empresas'), 'params' => $params]) ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
