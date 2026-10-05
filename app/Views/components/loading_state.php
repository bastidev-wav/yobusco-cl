<?php /** Estado de carga (esqueleto). @var int|null $rows */ ?>
<div class="space-y-3" aria-busy="true" aria-live="polite">
    <?php for ($i = 0; $i < ($rows ?? 3); $i++): ?>
        <div class="flex gap-4 rounded-2xl border border-line bg-surface p-4"><div class="skeleton size-20 shrink-0"></div><div class="flex-1 space-y-2"><div class="skeleton h-4 w-2/3"></div><div class="skeleton h-3 w-1/2"></div><div class="skeleton h-3 w-1/3"></div></div></div>
    <?php endfor; ?>
    <span class="sr-only">Cargando…</span>
</div>
