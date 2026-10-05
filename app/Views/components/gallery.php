<?php
/**
 * Galería de imágenes con miniaturas y visor ampliado.
 * @var list<array{uuid:string}> $images @var string $alt @var string|null $placeholder
 */
$images = array_values($images ?? []);
$data   = array_map(static fn (array $i): array => ['large' => media_url($i['uuid'], 'large'), 'medium' => media_url($i['uuid'], 'medium'), 'thumb' => media_url($i['uuid'], 'thumb')], $images);
?>
<?php if ($images === []): ?>
    <div class="aspect-[16/10] overflow-hidden rounded-3xl border border-line bg-surface-2"><img src="<?= esc(media_url(null, 'medium', $placeholder ?? 'listing'), 'attr') ?>" alt="" class="size-full object-cover"></div>
<?php else: ?>
<div x-data="{ i: 0, open: false, imgs: <?= json_attr($data) ?>, next() { this.i = (this.i + 1) % this.imgs.length }, prev() { this.i = (this.i - 1 + this.imgs.length) % this.imgs.length } }"
     @keydown.arrow-right.window="open && next()" @keydown.arrow-left.window="open && prev()" @keydown.escape.window="open = false">
    <div class="relative aspect-[16/10] overflow-hidden rounded-3xl border border-line bg-surface-2">
        <img :src="imgs[i].medium" alt="<?= esc($alt ?? '', 'attr') ?>" class="size-full cursor-zoom-in object-cover" @click="open = true" fetchpriority="high">
        <template x-if="imgs.length > 1">
            <div>
                <button type="button" class="absolute left-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/90 shadow-card hover:bg-surface" @click="prev()" aria-label="Foto anterior"><?= icon('chevron-left') ?></button>
                <button type="button" class="absolute right-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/90 shadow-card hover:bg-surface" @click="next()" aria-label="Foto siguiente"><?= icon('chevron-right') ?></button>
                <span class="absolute bottom-3 right-3 rounded-full bg-black/60 px-2.5 py-1 text-xs font-semibold text-white" x-text="(i + 1) + ' / ' + imgs.length"></span>
            </div>
        </template>
    </div>
    <div class="scroll-x mt-3" x-show="imgs.length > 1">
        <template x-for="(img, idx) in imgs" :key="idx">
            <button type="button" @click="i = idx" class="size-16 overflow-hidden rounded-xl border-2 sm:size-20" :class="i === idx ? 'border-brand' : 'border-transparent opacity-70 hover:opacity-100'" :aria-label="'Ver foto ' + (idx + 1)">
                <img :src="img.thumb" alt="" loading="lazy" class="size-full object-cover">
            </button>
        </template>
    </div>

    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-[80] flex items-center justify-center bg-black/90 p-4" role="dialog" aria-modal="true" aria-label="Galería de fotos" @click.self="open = false">
            <button type="button" class="absolute right-4 top-4 flex size-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="open = false" aria-label="Cerrar"><?= icon('xmark') ?></button>
            <button type="button" class="absolute left-4 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="prev()" aria-label="Anterior" x-show="imgs.length > 1"><?= icon('chevron-left') ?></button>
            <img :src="imgs[i].large" alt="" class="max-h-full max-w-full rounded-xl object-contain">
            <button type="button" class="absolute right-4 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="next()" aria-label="Siguiente" x-show="imgs.length > 1"><?= icon('chevron-right') ?></button>
        </div>
    </template>
</div>
<?php endif; ?>
