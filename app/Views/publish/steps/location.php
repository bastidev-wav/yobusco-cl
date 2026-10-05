<?php
/**
 * Paso: ubicación. Región/comuna + punto opcional en el mapa. La ubicación exacta es PRIVADA:
 * públicamente se muestra una zona aproximada (o solo la comuna).
 * @var \App\Entities\Listing $listing @var array $regions @var list<array> $communes @var array $exact
 */
$isRequest = $listing->isRequest();
$commune   = $listing->commune_id ? service('geo')->commune($listing->commune_id) : null;
$precision = old('location_precision', $listing->location_precision ?: ($isRequest ? 'commune' : 'approximate'));
?>
<div x-data="mapPicker({ communes: <?= json_attr($communes) ?>, communeId: '<?= (int) old('commune_id', $listing->commune_id) ?: '' ?>', regionId: '<?= (int) ($commune['region_id'] ?? 0) ?: '' ?>', lat: <?= $exact['lat'] !== null ? (float) $exact['lat'] : 'null' ?>, lng: <?= $exact['lng'] !== null ? (float) $exact['lng'] : 'null' ?> })" class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="region">Región</label>
            <select id="region" class="select" x-model="region" @change="onRegionChange()">
                <option value="">Todas las regiones</option>
                <?php foreach ($regions as $r): ?><option value="<?= (int) $r['id'] ?>"><?= esc($r['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label" for="commune">Comuna <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="commune" name="commune_id" class="select <?= field_error('commune_id', $errors) ? 'input-invalid' : '' ?>" x-model="commune" @change="onCommuneChange()" required>
                <option value="">Selecciona tu comuna</option>
                <template x-for="c in communeOptions" :key="c.id"><option :value="c.id" x-text="c.name" :selected="String(c.id) === commune"></option></template>
            </select>
            <?php if ($e = field_error('commune_id', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
        </div>
    </div>

    <?php if (! $isRequest): ?>
        <div class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <p class="label !mb-0">Ubicación en el mapa <span class="font-normal text-muted">(opcional)</span></p>
                <div class="flex gap-2"><button type="button" class="btn-outline btn-sm" @click="locateMe()"><?= icon('location-crosshairs') ?>Mi ubicación</button><button type="button" class="btn-ghost btn-sm" x-show="lat !== null" x-cloak @click="clearPoint()">Quitar punto</button></div>
            </div>
            <div class="overflow-hidden rounded-2xl border border-line"><div x-ref="map" class="h-72 w-full bg-surface-2" role="application" aria-label="Mapa para marcar la ubicación"></div></div>
            <p class="hint">Haz clic para marcar el punto exacto. Puedes arrastrar el marcador. <span x-show="lat !== null" x-cloak>Punto: <span x-text="lat"></span>, <span x-text="lng"></span></span></p>
            <input type="hidden" name="exact_lat" :value="lat === null ? '' : lat">
            <input type="hidden" name="exact_lng" :value="lng === null ? '' : lng">
            <?php if ($e = field_error('exact_lat', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>

            <fieldset>
                <legend class="label">¿Qué ubicación mostramos públicamente?</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    <?php foreach ([['approximate', 'circle-dot', 'Zona aproximada', 'Recomendado: un círculo de ~450 m. Protege tu privacidad.'], ['commune', 'city', 'Solo la comuna', 'No se muestra mapa detallado.'], ['exact', 'location-dot', 'Punto exacto', 'Ideal para negocios y locales públicos.']] as [$val, $ic, $t, $d]): ?>
                        <label class="choice !p-4"><input type="radio" name="location_precision" value="<?= $val ?>" class="mt-1" <?= checked($val, $precision) ?>><span><span class="block text-sm font-bold"><?= icon($ic, 'mr-1 text-brand-ink') ?><?= $t ?></span><span class="mt-0.5 block text-xs text-muted"><?= $d ?></span></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <?= component('input', ['name' => 'address_private', 'label' => 'Dirección (privada)', 'value' => old('address_private', $listing->address_private), 'hint' => 'Solo la ves tú y la usamos para validar el punto. Nunca se muestra públicamente.', 'autocomplete' => 'off', 'attrs' => 'maxlength="255"']) ?>
        </div>
    <?php else: ?>
        <input type="hidden" name="location_precision" value="commune">
        <p class="rounded-xl bg-surface-2 p-4 text-sm text-muted"><?= icon('circle-info') ?> En las solicitudes solo se muestra la comuna.</p>
    <?php endif; ?>
</div>
