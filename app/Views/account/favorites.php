<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?= component('page_header', ['title' => 'Mis favoritos', 'subtitle' => $total > 0 ? plural_es($total, 'publicación guardada', 'publicaciones guardadas') . '.' : 'Guarda lo que te interesa para verlo después.']) ?>

<?php if ($items === []): ?>
    <?= component('empty_state', ['title' => 'Todavía no tienes favoritos', 'text' => 'Toca el corazón en cualquier publicación para guardarla aquí.', 'icon' => 'heart', 'actionLabel' => 'Explorar publicaciones', 'actionHref' => site_url('buscar')]) ?>
<?php else: ?>
    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3"><?php foreach ($items as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('cuenta/favoritos'), 'params' => []]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
