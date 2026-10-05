<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php /** @var array{avg: float, count: int, histogram: array<int,int>, criteria: array<string, float|null>} $summary */ ?>
<?= component('page_header', ['title' => 'Mis reseñas', 'subtitle' => 'Lo que otras personas opinan de ti. Puedes responder públicamente a cada reseña.']) ?>

<?php if ($summary['count'] === 0): ?>
    <?= component('empty_state', ['title' => 'Todavía no tienes reseñas', 'text' => 'Se generan al completar operaciones: cotizaciones aceptadas, ventas o arriendos.', 'icon' => 'star', 'actionLabel' => 'Ver mis operaciones', 'actionHref' => site_url('cuenta/operaciones')]) ?>
<?php else: ?>
    <section class="card mb-6 grid gap-6 p-6 sm:grid-cols-[12rem_1fr_1fr]">
        <div class="text-center sm:text-left"><p class="text-5xl font-extrabold"><?= rating_label($summary['avg']) ?></p><?= component('rating', ['value' => $summary['avg'], 'size' => 'lg']) ?><p class="mt-1 text-sm text-muted"><?= plural_es($summary['count'], 'reseña', 'reseñas') ?></p></div>
        <div class="space-y-1.5" aria-label="Distribución de calificaciones">
            <?php foreach ($summary['histogram'] as $stars => $n): $pct = $summary['count'] > 0 ? (int) round($n / $summary['count'] * 100) : 0; ?>
                <div class="flex items-center gap-2 text-xs"><span class="w-6 font-semibold"><?= $stars ?> <?= icon('star', 'text-brand') ?></span><span class="h-2 flex-1 overflow-hidden rounded-full bg-surface-2"><span class="block h-full rounded-full bg-brand" x-data :style="{ width: '<?= $pct ?>%' }"></span></span><span class="w-6 text-right text-muted"><?= $n ?></span></div>
            <?php endforeach; ?>
        </div>
        <dl class="space-y-1.5 text-sm"><?php foreach (\App\Services\ReviewService::CRITERIA as $k => $label): if ($summary['criteria'][$k] === null) { continue; } ?>
            <div class="flex items-center justify-between gap-3"><dt class="text-muted"><?= esc($label) ?></dt><dd class="font-bold"><?= rating_label((float) $summary['criteria'][$k]) ?></dd></div><?php endforeach; ?></dl>
    </section>

    <div class="space-y-4">
        <?php foreach ($reviews as $r): ?>
            <article class="card p-5" x-data="{ reply: false }">
                <div class="flex flex-wrap items-center justify-between gap-2"><div class="flex items-center gap-3"><?= component('avatar', ['name' => $r['reviewer_name'], 'size' => 'sm']) ?><div><p class="text-sm font-bold"><?= esc($r['reviewer_name']) ?></p><p class="text-xs text-muted"><?= esc(date_es($r['created_at'])) ?><?php if (! empty($r['listing_title'])): ?> · <?= esc($r['listing_title']) ?><?php endif; ?></p></div></div><?= component('rating', ['value' => (float) $r['rating']]) ?></div>
                <?php if (! empty($r['comment'])): ?><p class="mt-3 whitespace-pre-line text-sm"><?= esc($r['comment']) ?></p><?php endif; ?>
                <?php if (! empty($r['reply'])): ?>
                    <div class="mt-4 rounded-xl bg-surface-2 p-4 text-sm"><p class="mb-1 text-xs font-bold text-muted"><?= icon('reply') ?> Tu respuesta · <?= esc(date_es((string) $r['replied_at'])) ?></p><?= esc($r['reply']) ?></div>
                <?php else: ?>
                    <button type="button" class="btn-ghost btn-sm mt-3" @click="reply = !reply" x-show="!reply"><?= icon('reply') ?>Responder</button>
                    <form x-cloak x-show="reply" x-transition action="<?= site_url('cuenta/resenas/' . (int) $r['id'] . '/responder') ?>" method="post" class="mt-4 space-y-3"><?= csrf_field() ?>
                        <label class="sr-only" for="reply_<?= (int) $r['id'] ?>">Tu respuesta</label><textarea id="reply_<?= (int) $r['id'] ?>" name="reply" rows="3" maxlength="800" class="textarea" placeholder="Agradece o aclara con respeto. La respuesta es pública." required></textarea>
                        <div class="flex justify-end gap-2"><button type="button" class="btn-ghost btn-sm" @click="reply = false">Cancelar</button><button class="btn-primary btn-sm">Publicar respuesta</button></div></form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
