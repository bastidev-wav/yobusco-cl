<?php
/**
 * Cargador de fotos (arrastrar y soltar, reordenar, principal, eliminar).
 * @var string $base URL base de la API @var string $statusBase @var list<array<string,mixed>> $images @var int $max @var string|null $role photo|portfolio
 */
$items = array_map(static fn (array $i): array => [
    'id' => (int) $i['media_id'], 'uuid' => $i['uuid'], 'url' => media_url($i['uuid'], 'thumb'), 'primary' => (bool) $i['is_primary'],
    'status' => $i['moderation_status'], 'ready' => ! empty($i['thumb_path']),
], $images ?? []);
?>
<div x-data="photoUploader({ base: '<?= esc($base, 'js') ?>', statusBase: '<?= esc($statusBase, 'js') ?>', images: <?= json_attr($items) ?>, max: <?= (int) ($max ?? 10) ?>, role: '<?= esc($role ?? 'photo', 'js') ?>' })">
    <div @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="onDrop($event)"
         class="flex flex-col items-center justify-center rounded-3xl border-2 border-dashed px-6 py-10 text-center transition-colors"
         :class="dragging ? 'border-brand bg-brand-soft' : 'border-line-strong bg-surface'">
        <span class="mb-3 flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-xl text-brand-ink"><?= icon('cloud-arrow-up') ?></span>
        <p class="font-bold">Arrastra tus fotos aquí</p>
        <p class="mt-1 text-sm text-muted">JPG, PNG, WebP o GIF · hasta 8 MB cada una · <span x-text="remaining"></span> disponibles</p>
        <label class="btn-primary mt-4 cursor-pointer"><?= icon('images') ?>Seleccionar fotos<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="sr-only" @change="onPick($event)" :disabled="remaining === 0"></label>
    </div>

    <ul class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4" x-show="items.length" x-cloak>
        <template x-for="(item, idx) in items" :key="item.id || item.tmpId">
            <li class="group relative aspect-square overflow-hidden rounded-2xl border border-line bg-surface-2" draggable="true" @dragstart="onDragStart(idx)" @dragover="onDragOver($event)" @drop.prevent="onDropItem(idx)" :class="item.primary ? 'ring-2 ring-brand' : ''">
                <template x-if="thumb(item) && item.ready !== false || item.preview"><img :src="thumb(item)" alt="" class="size-full object-cover"></template>
                <template x-if="!item.preview && item.ready === false"><div class="flex size-full items-center justify-center text-sm text-muted"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Procesando…</div></template>

                <span x-show="item.primary" class="absolute left-2 top-2 badge-solid shadow-sm">Principal</span>
                <span x-show="item.status && ['manual_review','blocked'].includes(item.status)" class="absolute left-2 top-2 mt-7 badge-warning shadow-sm" x-text="item.status === 'blocked' ? 'Bloqueada' : 'En revisión'"></span>

                <div x-show="item.uploading" class="absolute inset-x-0 bottom-0 h-1.5 bg-black/20"><div class="h-full bg-brand transition-all" :class="{ 'w-0': item.progress < 5 }" :style="{ width: item.progress + '%' }"></div></div>
                <p x-show="item.error" class="absolute inset-x-0 bottom-0 bg-danger px-2 py-1 text-xs font-semibold text-white" x-text="item.error"></p>

                <div x-show="item.id" class="absolute inset-x-0 top-0 flex justify-end gap-1 p-2 opacity-100 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                    <button type="button" class="flex size-8 items-center justify-center rounded-full bg-surface/95 text-xs shadow-sm hover:bg-surface" @click="move(idx, -1)" :disabled="idx === 0" aria-label="Mover antes"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                    <button type="button" class="flex size-8 items-center justify-center rounded-full bg-surface/95 text-xs shadow-sm hover:bg-surface" @click="move(idx, 1)" :disabled="idx === items.length - 1" aria-label="Mover después"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                    <button type="button" class="flex size-8 items-center justify-center rounded-full bg-surface/95 text-xs shadow-sm hover:bg-surface" @click="makePrimary(item)" x-show="!item.primary" aria-label="Usar como foto principal" title="Usar como principal"><i class="fa-solid fa-star" aria-hidden="true"></i></button>
                    <button type="button" class="flex size-8 items-center justify-center rounded-full bg-surface/95 text-xs text-danger shadow-sm hover:bg-surface" @click="remove(item)" aria-label="Eliminar foto"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                </div>
            </li>
        </template>
    </ul>
    <p class="hint mt-3"><?= icon('circle-info') ?> Puedes reordenar arrastrando o con las flechas. La primera foto (o la marcada como principal) será la portada. Revisamos las fotos antes de mostrarlas públicamente.</p>
</div>
