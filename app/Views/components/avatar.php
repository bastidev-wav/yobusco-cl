<?php
/**
 * Avatar. @var string|null $uuid @var string $name @var string $size xs|sm|md|lg|xl
 */
$size = $size ?? 'md';
$px   = ['xs' => 'size-6 text-[10px]', 'sm' => 'size-9 text-xs', 'md' => 'size-12 text-sm', 'lg' => 'size-20 text-xl', 'xl' => 'size-28 text-3xl'][$size] ?? 'size-12 text-sm';
$name = (string) ($name ?? '');
?>
<?php if (! empty($uuid)): ?>
    <img src="<?= esc(media_url($uuid, 'thumb', 'avatar'), 'attr') ?>" alt="<?= esc($name, 'attr') ?>" loading="lazy" decoding="async" class="<?= $px ?> shrink-0 rounded-full border border-line bg-surface-2 object-cover">
<?php else: ?>
    <span class="<?= $px ?> inline-flex shrink-0 items-center justify-center rounded-full bg-brand-soft font-bold text-brand-ink" aria-label="<?= esc($name, 'attr') ?>"><?= esc(\App\Libraries\Identity::initials($name)) ?></span>
<?php endif; ?>
