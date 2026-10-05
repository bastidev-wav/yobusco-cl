<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app py-10">
    <header class="mx-auto max-w-3xl text-center">
        <span class="badge-brand mb-4"><?= icon('crown') ?>Planes</span>
        <h1 class="text-balance text-3xl font-extrabold tracking-tight sm:text-5xl">Empieza gratis. Paga por lo que realmente quieres potenciar.</h1>
        <p class="mt-4 text-balance text-muted sm:text-lg">No cobramos por la existencia básica de la plataforma. Los planes pagos venden <strong class="text-fg">visibilidad, herramientas, confianza, automatización, estadísticas y capacidad</strong>.</p>

        <div class="mt-8 inline-flex rounded-2xl border border-line bg-surface p-1" role="tablist" aria-label="Ciclo de facturación">
            <a href="<?= site_url('planes') ?>" class="rounded-xl px-5 py-2 text-sm font-bold <?= $cycle === 'monthly' ? 'bg-brand text-on-brand' : 'text-muted hover:text-fg' ?>" role="tab" aria-selected="<?= $cycle === 'monthly' ? 'true' : 'false' ?>">Mensual</a>
            <a href="<?= site_url('planes') ?>?ciclo=anual" class="rounded-xl px-5 py-2 text-sm font-bold <?= $cycle === 'yearly' ? 'bg-brand text-on-brand' : 'text-muted hover:text-fg' ?>" role="tab" aria-selected="<?= $cycle === 'yearly' ? 'true' : 'false' ?>">Anual <span class="badge-success ml-1">2 meses gratis</span></a>
        </div>
    </header>

    <?php if (! $paymentsAvailable): ?>
        <div class="mx-auto mt-8 max-w-3xl rounded-2xl border border-warning/40 bg-warning-soft p-4 text-sm" role="status"><?= icon('triangle-exclamation', 'mr-1.5 text-warning') ?>Los pagos aún no están habilitados en este entorno (falta configurar un proveedor de pagos). Puedes explorar los planes, pero la compra no está disponible todavía.</div>
    <?php elseif (ENVIRONMENT !== 'production' && in_array('mock', service('payments')->enabledProviders(), true)): ?>
        <div class="mx-auto mt-8 max-w-3xl rounded-2xl border border-info/40 bg-info-soft p-4 text-sm" role="status"><?= icon('flask', 'mr-1.5 text-info') ?><strong>Modo de prueba:</strong> hay una pasarela de prueba (sandbox interno) entre los medios de pago. Esa opción no realiza cobros reales.</div>
    <?php endif; ?>

    <h2 class="sr-only">Planes disponibles</h2>
    <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-5 lg:items-stretch">
        <?php foreach ($cards as $row): ?><?= component('pricing_card', ['plan' => $row['plan'], 'features' => $row['features'], 'current' => $current, 'cycle' => $cycle, 'recurring' => $recurring ?? false]) ?><?php endforeach; ?>
    </div>

    <!-- Comparación completa -->
    <section class="mt-20" aria-labelledby="cmp-title">
        <h2 id="cmp-title" class="section-title mb-6 text-center">Comparación completa</h2>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)">
            <table class="table min-w-[56rem]">
                <thead>
                    <tr><th class="w-1/3">Función</th><?php foreach ($comparison['plans'] as $plan): ?><th class="text-center <?= $plan->is_popular ? '!bg-brand-soft !text-brand-ink' : '' ?>"><?= esc($plan->name) ?><?= $plan->is_popular ? ' · Popular' : '' ?></th><?php endforeach; ?></tr>
                </thead>
                <?php foreach ($comparison['groups'] as $group => $rows): ?>
                    <tbody>
                        <tr><td colspan="<?= count($comparison['plans']) + 1 ?>" class="!bg-surface-2 text-xs font-bold uppercase tracking-wide text-muted"><?= esc($group) ?></td></tr>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="font-medium"><?= esc($row['label']) ?></td>
                                <?php foreach ($comparison['plans'] as $plan): $v = $row['values'][$plan->id]; ?>
                                    <td class="text-center">
                                        <?php if ($row['type'] === 'bool'): ?><?= $v ? '<span class="text-success">' . icon('circle-check') . '<span class="sr-only">Incluido</span></span>' : '<span class="text-line-strong">' . icon('minus') . '<span class="sr-only">No incluido</span></span>' ?>
                                        <?php elseif (! empty($row['options'])): ?><span class="text-sm font-semibold"><?= esc($row['options'][$v] ?? $v) ?></span>
                                        <?php elseif ((int) $v === -1): ?><span class="text-sm font-bold text-brand-ink">Ilimitado</span>
                                        <?php elseif ((int) $v === 0): ?><span class="text-line-strong"><?= icon('minus') ?><span class="sr-only">No incluido</span></span>
                                        <?php else: ?><span class="text-sm font-semibold"><?= (int) $v ?><?= $row['key'] === 'promotion_discount_pct' ? '%' : '' ?></span><?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </section>

    <!-- Créditos -->
    <section class="mt-20" aria-labelledby="cred-title">
        <div class="text-center"><h2 id="cred-title" class="section-title">Créditos para destacar tus publicaciones</h2><p class="mx-auto mt-2 max-w-2xl text-muted">Compra créditos sin necesidad de suscribirte y úsalos para destacar, promocionar o patrocinar tus publicaciones.</p></div>
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ($packages as $pk): ?>
                <div class="card relative p-6 text-center">
                    <?php if (! empty($pk['promo_label'])): ?><span class="badge-solid absolute -top-3 left-1/2 -translate-x-1/2"><?= esc($pk['promo_label']) ?></span><?php endif; ?>
                    <p class="text-sm font-bold text-muted"><?= esc($pk['name']) ?></p>
                    <p class="mt-2 text-4xl font-extrabold tracking-tight"><?= (int) $pk['credits'] ?></p>
                    <p class="text-xs text-muted">créditos<?= (int) $pk['bonus_credits'] > 0 ? ' + <strong class="text-success">' . (int) $pk['bonus_credits'] . ' de regalo</strong>' : '' ?></p>
                    <p class="mt-4 text-xl font-extrabold"><?= esc(money($pk['price_clp'])) ?></p>
                    <?php if (is_logged_in()): ?>
                        <form action="<?= site_url('cuenta/creditos/comprar/' . (int) $pk['id']) ?>" method="post" class="mt-4"><?= csrf_field() ?><button class="btn-outline w-full">Comprar</button></form>
                    <?php else: ?><a href="<?= site_url('registro') ?>" class="btn-outline mt-4 w-full">Crear cuenta</a><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Preguntas frecuentes -->
    <section class="mx-auto mt-20 max-w-3xl" aria-labelledby="faq-title">
        <h2 id="faq-title" class="section-title mb-6 text-center">Preguntas frecuentes</h2>
        <div class="space-y-3" x-data="{ open: 0 }">
            <?php foreach ([
                ['¿Por qué existe un plan gratis?', 'Porque la actividad es lo que hace valiosa a la plataforma. El plan Gratis te permite publicar, cotizar y conversar sin costo.'],
                ['¿Qué pasa si bajo de plan?', 'Tus publicaciones activas no se eliminan: siguen visibles hasta que venzan. Solo no podrás crear nuevas por encima del límite de tu plan.'],
                ['¿Puedo destacar mi publicación en cualquier plan?', 'Sí. Al publicar (o después, desde Mis publicaciones) puedes destacarla con créditos, incluso en el plan Gratis. Tu plan solo define cuántas destacadas simultáneas tienes y el descuento que recibes.'],
                ['¿Cómo pago?', 'A través de pasarelas de pago chilenas. YoBusco nunca almacena datos de tu tarjeta.'],
                ['¿Emiten boleta o factura?', 'Sí. Por cada pago emitimos boleta electrónica, o factura si lo pides. Si necesitas factura, ingresa tus datos en Cuenta > Facturación antes de pagar; recibirás el documento por correo y podrás descargarlo desde tu cuenta.'],
                ['¿Los créditos vencen?', 'No. Los créditos comprados se mantienen en tu cuenta hasta que los uses para destacar publicaciones.'],
                ['¿Puedo cancelar cuando quiera?', 'Sí. Cancelas desde tu panel y conservas los beneficios hasta el fin del período pagado.'],
            ] as $i => [$q, $a]): ?>
                <div class="card-flat">
                    <button type="button" class="flex w-full items-center justify-between gap-4 p-5 text-left font-bold" @click="open = open === <?= $i + 1 ?> ? 0 : <?= $i + 1 ?>" :aria-expanded="open === <?= $i + 1 ?>"><?= esc($q) ?><span class="text-muted" x-text="open === <?= $i + 1 ?> ? '−' : '+'"></span></button>
                    <p x-cloak x-show="open === <?= $i + 1 ?>" x-transition class="px-5 pb-5 text-sm text-muted"><?= esc($a) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?= $this->endSection() ?>
