<?php
/**
 * Gráfico de barras en CSS puro (accesible: tabla oculta para lectores de pantalla).
 * @var list<array{label: string, value: int|float}> $series @var string|null $title @var string|null $unit @var bool|null $money
 */
$unit  = $unit ?? '';
$money = $money ?? false;
$max   = max(array_map(static fn (array $p): float => (float) $p['value'], $series) ?: [0]);
$sum   = array_sum(array_map(static fn (array $p): float => (float) $p['value'], $series));
$fmt   = static fn (float $v): string => $money ? money($v) : number_es($v) . ($unit ? ' ' . $unit : '');
?>
<figure class="w-full" role="group" aria-label="<?= esc($title ?? 'Gráfico', 'attr') ?>">
    <?php if (! empty($title)): ?><figcaption class="mb-3 flex items-baseline justify-between gap-3"><span class="text-sm font-bold"><?= esc($title) ?></span><span class="text-xs text-muted">Total: <strong class="text-fg"><?= esc($fmt($sum)) ?></strong></span></figcaption><?php endif; ?>
    <div class="flex h-36 items-end gap-[3px]" aria-hidden="true">
        <?php foreach ($series as $p): $pct = $max > 0 ? max((float) $p['value'] / $max * 100, (float) $p['value'] > 0 ? 4 : 1) : 1; ?>
            <div class="group relative flex h-full flex-1 items-end" title="<?= esc($p['label'] . ': ' . $fmt((float) $p['value']), 'attr') ?>">
                <div class="w-full rounded-t bg-brand/70 transition-colors group-hover:bg-brand" x-data :style="{ height: '<?= round($pct, 1) ?>%' }"></div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mt-1 flex justify-between text-[10px] text-muted" aria-hidden="true"><span><?= esc($series[0]['label'] ?? '') ?></span><span><?= esc($series[count($series) - 1]['label'] ?? '') ?></span></div>
    <table class="sr-only"><caption><?= esc($title ?? 'Datos del gráfico') ?></caption><tbody><?php foreach ($series as $p): ?><tr><th scope="row"><?= esc($p['label']) ?></th><td><?= esc($fmt((float) $p['value'])) ?></td></tr><?php endforeach; ?></tbody></table>
</figure>
