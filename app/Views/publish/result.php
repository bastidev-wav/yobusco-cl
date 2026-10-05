<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
/** @var \App\Entities\Listing $listing @var list<string> $errors @var list<string> $notes */
$status = $listing->status;
?>
<div class="container-app max-w-2xl py-12">
    <div class="card p-8 text-center sm:p-10">
        <?php if ($errors !== []): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-danger-soft text-3xl text-danger"><?= icon('circle-exclamation') ?></span>
            <h1 class="text-2xl font-extrabold">No pudimos publicar todavía</h1>
            <ul class="mx-auto mt-4 max-w-md space-y-2 text-left text-sm"><?php foreach ($errors as $e): ?><li class="flex gap-2"><span class="mt-0.5 text-danger"><?= icon('circle-xmark') ?></span><?= esc($e) ?></li><?php endforeach; ?></ul>
            <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row"><a href="<?= esc($listing->editUrl(), 'attr') ?>" class="btn-primary">Corregir y volver a intentar</a><?php if (! $gate->allowed && $gate->upgradeHelps): ?><a href="<?= site_url('planes') ?>" class="btn-outline">Mejorar mi plan</a><?php endif; ?></div>

        <?php elseif ($status === 'published'): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-success-soft text-3xl text-success"><?= icon('circle-check') ?></span>
            <h1 class="text-2xl font-extrabold">¡Tu publicación ya está activa!</h1>
            <p class="mt-2 text-muted">Vigente hasta el <strong><?= esc(date_es($listing->raw('expires_at'))) ?></strong>. Te avisaremos cuando alguien te escriba o cuando una solicitud coincida con lo que ofreces.</p>
            <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row"><a href="<?= esc($listing->url(), 'attr') ?>" class="btn-primary btn-lg"><?= icon('eye') ?>Ver mi publicación</a><a href="<?= site_url('cuenta/publicaciones/' . $listing->id . '/destacar') ?>" class="btn-outline btn-lg"><?= icon('star') ?><?= $listing->hasPromotion() ? 'Extender destacado' : 'Destacarla' ?></a></div>
            <div class="mt-4" x-data="copy('<?= esc($listing->url(), 'js') ?>')"><button type="button" class="btn-ghost btn-sm" @click="run()"><?= icon('link') ?><span x-text="done ? '¡Enlace copiado!' : 'Copiar enlace'"></span></button></div>

        <?php elseif ($status === 'pending'): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-warning-soft text-3xl text-warning"><?= icon('hourglass-half') ?></span>
            <h1 class="text-2xl font-extrabold">Tu publicación está en revisión</h1>
            <p class="mt-2 text-muted">Un moderador la revisará pronto y te avisaremos por notificación y correo. Mientras tanto no es visible públicamente.</p>
            <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row"><a href="<?= site_url('cuenta/publicaciones') ?>" class="btn-primary">Ir a mis publicaciones</a><a href="<?= site_url('publicar') ?>" class="btn-outline">Publicar otra</a></div>

        <?php elseif ($status === 'rejected'): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-danger-soft text-3xl text-danger"><?= icon('ban') ?></span>
            <h1 class="text-2xl font-extrabold">No pudimos publicar tu aviso</h1>
            <p class="mt-3 rounded-xl bg-surface-2 p-4 text-left text-sm"><?= esc((string) $listing->raw('rejection_reason', 'No cumple nuestras políticas de publicación.')) ?></p>
            <p class="mt-3 text-sm text-muted">Nada se borra de forma definitiva: puedes <strong>editar</strong> el contenido y volver a publicar, o <strong>apelar</strong> si crees que fue un error.</p>
            <div class="mt-6 flex flex-col justify-center gap-3 sm:flex-row"><a href="<?= esc($listing->editUrl(), 'attr') ?>" class="btn-primary">Editar y volver a publicar</a><a href="<?= site_url('cuenta/moderacion') ?>" class="btn-outline"><?= icon('scale-balanced') ?>Apelar decisión</a></div>

        <?php else: ?>
            <h1 class="text-2xl font-extrabold">Estado: <?= esc(\App\Enums\ListingStatus::from($status)->label()) ?></h1>
            <a href="<?= site_url('cuenta/publicaciones') ?>" class="btn-primary mt-6">Ir a mis publicaciones</a>
        <?php endif; ?>

        <?php foreach ($notes as $n): ?><p class="mx-auto mt-5 max-w-md rounded-xl bg-info-soft p-3 text-left text-sm text-info"><?= icon('circle-info') ?> <?= esc($n) ?></p><?php endforeach; ?>
    </div>
</div>
<?= $this->endSection() ?>
