<?php
/** Banner publicitario (siempre etiquetado como publicidad). @var array<string,mixed> $ad */
?>
<aside aria-label="Publicidad" class="relative overflow-hidden rounded-2xl border border-line bg-surface">
    <a href="<?= site_url('ads/' . (int) $ad['id'] . '/ir') ?>" rel="sponsored noopener" target="_blank" class="block">
        <img src="<?= esc(media_url($ad['image_uuid'], 'large'), 'attr') ?>" alt="<?= esc((string) ($ad['alt_text'] ?: $ad['title']), 'attr') ?>" loading="lazy" class="max-h-40 w-full object-cover">
    </a>
    <span class="absolute right-2 top-2 rounded-md bg-black/60 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Publicidad</span>
</aside>
