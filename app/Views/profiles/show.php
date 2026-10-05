<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app py-8">
    <header class="card mb-8 p-6 sm:p-8">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
            <?= component('avatar', ['uuid' => $profile['avatar_uuid'], 'name' => $profile['name'], 'size' => 'xl']) ?>
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl"><?= esc($profile['name']) ?></h1>
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
                    <?php if (! empty($profile['commune'])): ?><span class="inline-flex items-center gap-1.5"><?= icon('location-dot') ?><?= esc($profile['commune']) ?></span><?php endif; ?>
                    <?php if ($profile['rating_avg'] !== null && $summary['count'] > 0): ?><?= component('rating', ['value' => $summary['avg'], 'count' => $summary['count']]) ?><?php endif; ?>
                    <?php if (! empty($profile['member_since'])): ?><span>Miembro desde <?= esc(date_es($profile['member_since'])) ?></span><?php endif; ?>
                </div>
                <div class="mt-3"><?= component('verified_badges', ['badges' => $profile['badges']]) ?></div>
                <?php if (! empty($profile['bio'])): ?><p class="prose-yb mt-4 whitespace-pre-line"><?= esc($profile['bio']) ?></p><?php endif; ?>
            </div>
            <?php if (! $isMe && is_logged_in()): ?>
                <form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post"><?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="message" value="Hola, vi tu perfil en YoBusco.">
                    <button class="btn-primary"><?= icon('comments') ?>Enviar mensaje</button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($phone): ?><p class="mt-5 flex items-center gap-2 border-t border-line pt-4 text-sm"><?= icon('phone', 'text-brand-ink') ?>Teléfono público: <a class="font-bold hover:underline" href="tel:<?= esc($phone, 'attr') ?>"><?= esc(\App\Libraries\Phone::format($phone)) ?></a></p><?php endif; ?>
    </header>

    <section>
        <h2 class="mb-4 text-xl font-extrabold">Publicaciones activas</h2>
        <?php if ($listings === []): ?><?= component('empty_state', ['title' => 'Este usuario no tiene publicaciones activas', 'icon' => 'tags']) ?>
        <?php else: ?><div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($listings as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div><?php endif; ?>
    </section>

    <section class="mt-10">
        <h2 class="mb-4 text-xl font-extrabold">Reseñas</h2>
        <?= view('partials/reviews', ['reviews' => $reviews, 'summary' => $summary]) ?>
    </section>
</div>
<?= $this->endSection() ?>
