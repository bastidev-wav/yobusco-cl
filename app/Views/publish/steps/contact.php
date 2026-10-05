<?php
/**
 * Paso: contacto (propiedades y servicios). Por defecto el contacto es por el chat.
 * @var \App\Entities\Listing $listing @var \App\Entities\User $user @var array $attributes
 */
?>
<div class="space-y-6">
    <input type="hidden" name="_contact" value="1">
    <div class="rounded-2xl bg-surface-2 p-5 text-sm">
        <p class="flex items-start gap-3"><?= icon('user-shield', 'mt-0.5 text-brand-ink') ?><span><strong>Tu privacidad primero.</strong> Quienes te contacten lo harán por el chat de YoBusco. Tu nombre se muestra según lo que elijas en <a class="font-semibold text-brand-ink underline" href="<?= site_url('cuenta/privacidad') ?>" target="_blank">Privacidad</a>, y tu RUT, dirección y teléfono privado nunca se publican.</span></p>
    </div>

    <label class="flex items-start gap-3 rounded-2xl border border-line p-5 text-sm <?= $user->isPhoneVerified() ? '' : 'opacity-60' ?>">
        <input type="checkbox" name="show_phone" value="1" class="mt-1" <?= $listing->raw('show_phone') ? 'checked' : '' ?> <?= $user->isPhoneVerified() ? '' : 'disabled' ?>>
        <span><strong>Mostrar mi teléfono</strong> a usuarios con sesión iniciada
            <?php if (! $user->isPhoneVerified()): ?><span class="mt-1 block text-xs text-muted">Verifica tu teléfono en <a class="font-semibold text-brand-ink underline" href="<?= site_url('cuenta/verificacion') ?>" target="_blank">Verificaciones</a> para habilitar esta opción.</span><?php endif; ?></span>
    </label>
    <?php if ($e = field_error('show_phone', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>

    <?php if ($listing->isProperty()): ?>
        <?= component('input', ['name' => 'visit_availability', 'label' => 'Disponibilidad para visitas (opcional)', 'value' => old('visit_availability', $attributes['visit_availability'] ?? ''), 'placeholder' => 'Ej: Lunes a viernes después de las 18:00, sábados todo el día', 'attrs' => 'maxlength="200"']) ?>
    <?php endif; ?>
</div>
