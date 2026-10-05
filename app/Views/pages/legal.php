<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app py-10">
    <?= component('breadcrumb', ['items' => [['label' => $title]]]) ?>
    <header class="mt-4 max-w-3xl">
        <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl"><?= esc($title) ?></h1>
        <?php if (! empty($subtitle)): ?><p class="mt-2 text-muted"><?= esc($subtitle) ?></p><?php endif; ?>
        <p class="mt-2 text-xs text-muted">Última actualización: <?= esc($updated ?? date_es(date('Y-m-d'))) ?></p>
    </header>

    <div class="mt-6 max-w-3xl rounded-2xl border border-warning/30 bg-warning-soft p-4 text-sm" role="note">
        <p><strong>Borrador operativo.</strong> Este documento fue redactado como base de funcionamiento de la plataforma. Antes de operar en producción debe ser revisado por un asesor legal y adaptado a la normativa chilena vigente (incluida la de protección de datos personales y la de protección al consumidor).</p>
    </div>

    <div class="mt-10 grid gap-10 lg:grid-cols-[16rem_1fr]">
        <nav class="hidden lg:block" aria-label="Contenido de la página">
            <ul class="sticky top-24 space-y-1 border-l border-line pl-4 text-sm">
                <?php foreach ($sections as $s): ?><li><a class="block py-1 text-muted hover:text-fg" href="#<?= esc($s['id'], 'attr') ?>"><?= esc($s['title']) ?></a></li><?php endforeach; ?>
            </ul>
        </nav>
        <article class="prose-yb max-w-3xl">
            <?php foreach ($sections as $s): ?>
                <section id="<?= esc($s['id'], 'attr') ?>" class="scroll-mt-24">
                    <h2><?= esc($s['title']) ?></h2>
                    <?= $s['body'] ?>
                </section>
            <?php endforeach; ?>
        </article>
    </div>
</div>
<?= $this->endSection() ?>
