<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
/**
 * ¿Cómo quieres pagar? Un botón por pasarela disponible (habilitada y con credenciales).
 *
 * @var list<array{code: string, label: string, hint: string, recurring: bool}> $options
 * @var string $title @var string $summary @var string $action @var array<string, string> $hidden @var string $backUrl @var bool $recurring
 */
$icons = ['webpay' => 'credit-card', 'flow' => 'wallet', 'mercadopago' => 'handshake', 'mock' => 'flask'];
?>
<div class="container-app max-w-xl py-12">
    <div class="card p-6 sm:p-8">
        <h1 class="text-2xl font-extrabold">¿Cómo quieres pagar?</h1>
        <p class="mt-2 text-sm text-muted"><?= esc($title) ?><?php if ($summary !== ''): ?> · <strong class="text-fg"><?= esc($summary) ?></strong><?php endif; ?></p>

        <?php if (! empty($recurring)): ?>
            <p class="mt-3 rounded-xl bg-surface-2 p-3 text-xs text-muted"><?= icon('rotate') ?> Elegiste renovar automáticamente: solo se muestran los medios que permiten guardar tu tarjeta de forma segura para cobrar cada período.</p>
        <?php endif; ?>

        <form action="<?= esc($action, 'attr') ?>" method="post" class="mt-6 grid gap-3">
            <?= csrf_field() ?>
            <?php foreach ($hidden as $name => $value): ?><input type="hidden" name="<?= esc((string) $name, 'attr') ?>" value="<?= esc((string) $value, 'attr') ?>"><?php endforeach; ?>

            <?php foreach ($options as $option): ?>
                <button type="submit" name="provider" value="<?= esc($option['code'], 'attr') ?>" class="flex w-full items-center gap-4 rounded-2xl border border-line bg-surface p-4 text-left transition hover:border-brand hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-brand">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-xl text-brand-ink" aria-hidden="true"><?= icon($icons[$option['code']] ?? 'credit-card') ?></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-bold"><?= esc($option['label']) ?></span>
                        <span class="block text-xs text-muted"><?= esc($option['hint']) ?></span>
                    </span>
                    <span class="text-muted" aria-hidden="true"><?= icon('chevron-right') ?></span>
                </button>
            <?php endforeach; ?>
        </form>

        <p class="mt-5 text-xs text-muted"><?= icon('lock') ?> Pagas en el sitio del proveedor. YoBusco nunca ve ni guarda el número de tu tarjeta.</p>
        <a href="<?= esc($backUrl, 'attr') ?>" class="btn-ghost mt-4 w-full">Volver</a>
    </div>
</div>
<?= $this->endSection() ?>
