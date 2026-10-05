<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $name = $user['name']; ?>
<div class="container-app py-8">
    <div class="mb-4"><?= component('breadcrumb', ['items' => [['label' => 'Profesionales', 'url' => site_url('profesionales')], ['label' => $name]]]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-8">
            <header class="card p-6 sm:p-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <?= component('avatar', ['uuid' => $user['avatar_uuid'], 'name' => $name, 'size' => 'xl']) ?>
                    <div class="min-w-0">
                        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl"><?= esc($name) ?></h1>
                        <?php if (! empty($profile['headline'])): ?><p class="mt-1 text-lg text-muted"><?= esc($profile['headline']) ?></p><?php endif; ?>
                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                            <?php if ($summary['count'] > 0): ?><?= component('rating', ['value' => $summary['avg'], 'count' => $summary['count'], 'size' => 'lg']) ?><?php else: ?><span class="text-muted">Sin reseñas aún</span><?php endif; ?>
                            <?php if (! empty($user['commune'])): ?><span class="inline-flex items-center gap-1.5 text-muted"><?= icon('location-dot') ?><?= esc($user['commune']) ?></span><?php endif; ?>
                            <?php if (! empty($profile['experience_years'])): ?><span class="inline-flex items-center gap-1.5 text-muted"><?= icon('award') ?><?= (int) $profile['experience_years'] ?> años de experiencia</span><?php endif; ?>
                        </div>
                        <div class="mt-3"><?= component('verified_badges', ['badges' => $user['badges']]) ?></div>
                    </div>
                </div>
                <?php if (! empty($profile['about'])): ?><div class="prose-yb mt-6 whitespace-pre-line border-t border-line pt-6"><?= esc($profile['about']) ?></div><?php endif; ?>
                <?php if (! empty($profile['certifications'])): ?><p class="mt-4 flex flex-wrap gap-2"><?php foreach ($profile['certifications'] as $c): ?><span class="badge-success"><?= icon('certificate', 'text-[0.7em]') ?><?= esc($c) ?></span><?php endforeach; ?></p><?php endif; ?>
            </header>

            <section>
                <h2 class="mb-4 text-xl font-extrabold">Servicios</h2>
                <?php if ($services === []): ?><?= component('empty_state', ['title' => 'Sin servicios publicados', 'icon' => 'screwdriver-wrench']) ?>
                <?php else: ?><div class="grid gap-5 sm:grid-cols-2"><?php foreach ($services as $l): ?><?= component('service_card', ['listing' => $l]) ?><?php endforeach; ?></div><?php endif; ?>
            </section>

            <?php if ($portfolio !== []): ?>
                <section>
                    <h2 class="mb-4 text-xl font-extrabold">Portafolio</h2>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <?php foreach ($portfolio as $item): ?>
                            <figure class="group overflow-hidden rounded-2xl border border-line bg-surface">
                                <img src="<?= esc(media_url($item['uuid'], 'medium'), 'attr') ?>" alt="<?= esc($item['title'], 'attr') ?>" loading="lazy" class="aspect-[4/3] w-full object-cover transition-transform duration-500 group-hover:scale-105">
                                <figcaption class="p-3 text-sm font-semibold"><?= esc($item['title']) ?></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section>
                <h2 class="mb-4 text-xl font-extrabold">Reseñas <span class="text-base font-medium text-muted">(<?= (int) $summary['count'] ?>)</span></h2>
                <?= view('partials/reviews', ['reviews' => $reviews, 'summary' => $summary]) ?>
            </section>
        </div>

        <aside class="space-y-5 lg:sticky lg:top-24 lg:self-start">
            <div class="card space-y-4 p-5">
                <?php if ($isMe): ?>
                    <a href="<?= site_url('cuenta/profesional') ?>" class="btn-primary"><?= icon('pen') ?>Editar mi perfil</a>
                <?php elseif (is_logged_in()): ?>
                    <form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                        <label class="label" for="pm">Escríbele a <?= esc(explode(' ', $name)[0]) ?></label>
                        <textarea id="pm" name="message" rows="3" class="textarea !min-h-24" maxlength="1000" required>Hola, vi tu perfil y me gustaría cotizar un servicio.</textarea>
                        <button type="submit" class="btn-primary w-full"><?= icon('comments') ?>Enviar mensaje</button>
                    </form>
                <?php else: ?>
                    <p class="text-sm text-muted">Inicia sesión para contactar a este profesional.</p>
                    <a href="<?= site_url('ingresar') . '?volver=' . rawurlencode('/profesionales/' . $profile['slug']) ?>" class="btn-primary">Ingresar</a>
                <?php endif; ?>
                <p class="flex items-start gap-2 border-t border-line pt-4 text-xs text-muted"><?= icon('user-shield', 'mt-0.5') ?>Tu conversación ocurre dentro de YoBusco. Nunca pagues por adelantado fuera de la plataforma.</p>
            </div>
            <?php if (! empty($profile['website'])): ?><a href="<?= esc($profile['website'], 'attr') ?>" class="btn-outline w-full" target="_blank" rel="noopener nofollow"><?= icon('globe') ?>Sitio web</a><?php endif; ?>
            <?php if (! empty($profile['languages'])): ?><div class="card-flat p-4 text-sm"><p class="font-bold">Idiomas</p><p class="mt-1 text-muted"><?= esc(implode(' · ', $profile['languages'])) ?></p></div><?php endif; ?>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>
