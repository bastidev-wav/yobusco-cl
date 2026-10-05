<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?= component('page_header', ['title' => 'Calificar experiencia', 'subtitle' => 'Tu opinión ayuda a otros a decidir con confianza.', 'breadcrumb' => [['label' => 'Operaciones', 'url' => site_url('cuenta/operaciones')], ['label' => 'Calificar']]]) ?>

<div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
    <form action="<?= site_url('cuenta/operaciones/' . (int) $deal->id . '/resena') ?>" method="post" class="card space-y-6 p-6 sm:p-8" novalidate><?= csrf_field() ?>
        <?= component('form_errors') ?>
        <?= component('star_input', ['name' => 'rating', 'label' => 'Calificación general', 'required' => true, 'size' => 'lg']) ?>

        <div><p class="mb-3 text-sm font-bold">Detalle <span class="font-normal text-muted">(opcional)</span></p>
            <div class="grid gap-5 sm:grid-cols-2"><?php foreach ($criteria as $key => $label): ?><?= component('star_input', ['name' => $key, 'label' => $label]) ?><?php endforeach; ?></div></div>

        <?= component('textarea', ['name' => 'comment', 'label' => 'Tu comentario', 'max' => 1500, 'rows' => 5, 'placeholder' => 'Cuenta cómo fue tu experiencia: comunicación, puntualidad, calidad…', 'hint' => 'Sé respetuoso y no incluyas datos de contacto. Los comentarios se revisan automáticamente.']) ?>

        <div class="flex flex-col gap-3 border-t border-line pt-5 sm:flex-row sm:justify-end"><a href="<?= site_url('cuenta/operaciones') ?>" class="btn-ghost">Cancelar</a><button class="btn-primary btn-lg"><?= icon('paper-plane') ?>Publicar reseña</button></div>
    </form>

    <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
        <div class="card p-5">
            <p class="mb-3 text-xs font-bold uppercase tracking-wide text-muted">Estás calificando a</p>
            <div class="flex items-center gap-3"><?= component('avatar', ['uuid' => $counterpart['avatar_uuid'] ?? null, 'name' => $counterpart['name'] ?? 'Usuario', 'size' => 'md']) ?><div class="min-w-0"><p class="truncate font-bold"><?= esc($counterpart['name'] ?? 'Usuario') ?></p><?= component('verified_badges', ['badges' => $counterpart['badges'] ?? [], 'compact' => true]) ?></div></div>
            <?php if ($listing): ?><p class="mt-4 border-t border-line pt-3 text-sm text-muted">Por: <a class="font-semibold text-fg hover:text-brand-ink" href="<?= esc($listing->url(), 'attr') ?>"><?= esc((string) $listing->title) ?></a></p><?php endif; ?>
        </div>
        <div class="rounded-2xl bg-surface-2 p-4 text-xs text-muted"><?= icon('circle-info') ?> Solo puedes calificar una vez por operación y no es posible editar la reseña después. La otra persona podrá responderla.</div>
    </aside>
</div>
<?= $this->endSection() ?>
