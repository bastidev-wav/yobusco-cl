<?php
/**
 * Panel de filtros (drawer en móvil, columna fija en escritorio). Envía por GET.
 *
 * @var \App\Services\Search\SearchCriteria $criteria
 * @var string $action URL del formulario
 * @var string $mode search|properties|services|products|requests|jobs
 * @var list<array<string,mixed>> $categories (solo en modo search)
 * @var array<string, mixed>|null $fixed parámetros ocultos que se conservan (p. ej. categoría o tipo de la sección)
 */
$c        = $criteria;
$mode     = $mode ?? 'search';
$regions  = service('geo')->regions();
$communes = array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'name' => $x['name'], 'region_id' => (int) $x['region_id']], array_values(service('geo')->communes()));
$region   = $c->regionId ?? ($c->communeId !== null ? (service('geo')->commune($c->communeId)['region_id'] ?? '') : '');
$keep     = $fixed ?? [];
?>
<div x-data="filterPanel({ regions: <?= json_attr(array_values($regions)) ?>, communes: <?= json_attr($communes) ?>, region: '<?= esc((string) $region, 'js') ?>', commune: '<?= esc((string) ($c->communeId ?? ''), 'js') ?>' })">
    <button type="button" class="btn-outline w-full lg:hidden" @click="open = true"><?= icon('sliders') ?>Filtros</button>

    <div x-show="open" x-cloak class="fixed inset-0 z-50 bg-black/50 lg:hidden" @click="open = false" x-transition.opacity></div>

    <aside :class="open ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed inset-y-0 left-0 z-[60] w-[88%] max-w-sm overflow-y-auto bg-surface p-5 shadow-pop transition-transform duration-200 lg:static lg:z-auto lg:w-auto lg:max-w-none lg:overflow-visible lg:bg-transparent lg:p-0 lg:shadow-none"
           aria-label="Filtros de búsqueda">
        <div class="mb-4 flex items-center justify-between lg:hidden">
            <h2 class="text-lg font-bold">Filtros</h2>
            <button type="button" class="btn-icon" @click="open = false" aria-label="Cerrar filtros"><?= icon('xmark') ?></button>
        </div>

        <form action="<?= esc($action, 'attr') ?>" method="get" class="card space-y-5 p-5 lg:sticky lg:top-24">
            <?php foreach ($keep as $k => $v): if (is_array($v)) { foreach ($v as $vv) { echo '<input type="hidden" name="' . esc($k, 'attr') . '[]" value="' . esc((string) $vv, 'attr') . '">'; } } else { echo '<input type="hidden" name="' . esc($k, 'attr') . '" value="' . esc((string) $v, 'attr') . '">'; } endforeach; ?>
            <?php if ($mode === 'search'): ?><input type="hidden" name="q" value="<?= esc($c->query, 'attr') ?>"><?php endif; ?>
            <?php if ($c->sort !== 'relevance'): ?><input type="hidden" name="orden" value="<?= esc($c->sort, 'attr') ?>"><?php endif; ?>

            <?php if ($mode === 'search'): ?>
                <fieldset>
                    <legend class="label">Tipo de publicación</legend>
                    <div class="space-y-1.5">
                        <?php foreach (\App\Enums\ListingType::cases() as $t): if (in_array($t, [\App\Enums\ListingType::OTHER], true)) { continue; } ?>
                            <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="type[]" value="<?= $t->value ?>" <?= in_array($t->value, $c->types, true) ? 'checked' : '' ?>><?= esc($t->label()) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div x-data="categoryPicker({ subs: <?= json_attr(array_column(array_map(static fn ($cat) => ['k' => $cat['id'], 'v' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name']], $cat['subs'])], $categories ?? []), 'v', 'k')) ?>, category: '<?= (int) $c->categoryId ?: '' ?>', subcategory: '<?= (int) $c->subcategoryId ?: '' ?>' })" class="space-y-3">
                    <div>
                        <label class="label" for="flt_cat">Categoría</label>
                        <select id="flt_cat" name="categoria" class="select" x-model="category" @change="onCategoryChange()">
                            <option value="">Todas</option>
                            <?php foreach ($categories ?? [] as $cat): ?><option value="<?= (int) $cat['id'] ?>"><?= esc($cat['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div x-show="options.length" x-cloak>
                        <label class="label" for="flt_sub">Subcategoría</label>
                        <select id="flt_sub" name="subcategoria" class="select" x-model="subcategory">
                            <option value="">Todas</option>
                            <template x-for="s in options" :key="s.id"><option :value="s.id" x-text="s.name" :selected="String(s.id) === subcategory"></option></template>
                        </select>
                    </div>
                </div>
            <?php endif; ?>

            <fieldset class="space-y-3">
                <legend class="label">Ubicación</legend>
                <select name="region" class="select" x-model="region" @change="onRegionChange()" aria-label="Región">
                    <option value="">Todo Chile</option>
                    <template x-for="r in regions" :key="r.id"><option :value="r.id" x-text="r.name" :selected="String(r.id) === region"></option></template>
                </select>
                <select name="comuna" class="select" x-model="commune" aria-label="Comuna">
                    <option value="">Todas las comunas</option>
                    <template x-for="m in communeOptions" :key="m.id"><option :value="m.id" x-text="m.name" :selected="String(m.id) === commune"></option></template>
                </select>
            </fieldset>

            <fieldset>
                <legend class="label">Precio (CLP)</legend>
                <div class="grid grid-cols-2 gap-2">
                    <input name="precio_min" inputmode="numeric" class="input" placeholder="Mínimo" value="<?= esc((string) ($c->priceMin ?? ''), 'attr') ?>" aria-label="Precio mínimo">
                    <input name="precio_max" inputmode="numeric" class="input" placeholder="Máximo" value="<?= esc((string) ($c->priceMax ?? ''), 'attr') ?>" aria-label="Precio máximo">
                </div>
                <p class="hint">Las publicaciones en UF o USD se convierten a pesos.</p>
            </fieldset>

            <?php if (in_array($mode, ['properties', 'search'], true)): ?>
                <fieldset class="space-y-3">
                    <legend class="label">Propiedades</legend>
                    <?php if ($mode === 'search'): ?>
                        <select name="operacion" class="select" aria-label="Operación"><option value="">Venta y arriendo</option><option value="sale" <?= selected('sale', $c->operation) ?>>Solo venta</option><option value="rent" <?= selected('rent', $c->operation) ?>>Solo arriendo</option></select>
                    <?php endif; ?>
                    <div class="grid grid-cols-2 gap-2">
                        <select name="dormitorios" class="select" aria-label="Dormitorios mínimos"><option value="">Dormitorios</option><?php foreach ([1, 2, 3, 4, 5] as $n): ?><option value="<?= $n ?>" <?= selected($n, $c->bedroomsMin) ?>><?= $n ?>+</option><?php endforeach; ?></select>
                        <select name="banos" class="select" aria-label="Baños mínimos"><option value="">Baños</option><?php foreach ([1, 2, 3, 4] as $n): ?><option value="<?= $n ?>" <?= selected($n, $c->bathroomsMin) ?>><?= $n ?>+</option><?php endforeach; ?></select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <input name="superficie_min" inputmode="numeric" class="input" placeholder="m² mín." value="<?= esc((string) ($c->areaMin ?? ''), 'attr') ?>" aria-label="Superficie mínima">
                        <input name="superficie_max" inputmode="numeric" class="input" placeholder="m² máx." value="<?= esc((string) ($c->areaMax ?? ''), 'attr') ?>" aria-label="Superficie máxima">
                    </div>
                    <select name="estacionamientos" class="select" aria-label="Estacionamientos"><option value="">Estacionamientos</option><?php foreach ([1, 2, 3] as $n): ?><option value="<?= $n ?>" <?= selected($n, $c->parkingMin) ?>><?= $n ?>+</option><?php endforeach; ?></select>
                </fieldset>
            <?php endif; ?>

            <?php if (in_array($mode, ['products', 'search'], true)): ?>
                <div>
                    <label class="label" for="flt_cond">Estado del producto</label>
                    <select id="flt_cond" name="estado" class="select"><option value="">Cualquiera</option><?php foreach (\App\Services\ListingDetailService::CONDITIONS as $k => $label): ?><option value="<?= $k ?>" <?= selected($k, $c->condition) ?>><?= esc($label) ?></option><?php endforeach; ?></select>
                </div>
            <?php endif; ?>

            <?php if (in_array($mode, ['requests', 'search'], true)): ?>
                <div>
                    <label class="label" for="flt_urg">Urgencia (solicitudes)</label>
                    <select id="flt_urg" name="urgencia" class="select"><option value="">Cualquiera</option><?php foreach (\App\Services\ListingDetailService::URGENCY as $k => $label): ?><option value="<?= $k ?>" <?= selected($k, $c->urgency) ?>><?= esc($label) ?></option><?php endforeach; ?></select>
                </div>
            <?php endif; ?>

            <div class="space-y-1.5">
                <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="con_fotos" value="1" <?= $c->withImages ? 'checked' : '' ?>>Solo con fotos</label>
                <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="destacados" value="1" <?= $c->featuredOnly ? 'checked' : '' ?>>Solo destacadas</label>
            </div>

            <div class="flex gap-2 border-t border-line pt-4">
                <button type="submit" class="btn-primary flex-1"><?= icon('check') ?>Aplicar</button>
                <a href="<?= esc($action . ($keep ? '?' . http_build_query($keep) : ''), 'attr') ?>" class="btn-outline">Limpiar</a>
            </div>
        </form>
    </aside>
</div>
