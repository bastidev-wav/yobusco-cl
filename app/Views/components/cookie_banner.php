<?php /** Banner de cookies: solo cookies necesarias + analítica propia opcional. */ ?>
<div x-data="cookieConsent" x-cloak x-show="visible" x-transition class="fixed inset-x-3 bottom-20 z-[80] md:bottom-6 md:left-6 md:right-auto md:max-w-md">
    <div class="card p-5" role="dialog" aria-label="Preferencias de cookies">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 text-brand-ink"><?= icon('cookie-bite') ?></span>
            <div class="text-sm">
                <p class="font-bold">Usamos cookies necesarias</p>
                <p class="mt-1 text-muted">Para iniciar sesión y recordar tu tema. Con tu permiso también medimos el uso del sitio (analítica propia, sin publicidad de terceros). <a class="font-semibold text-brand-ink underline" href="<?= site_url('cookies') ?>">Más información</a>.</p>
            </div>
        </div>
        <div x-show="panel" class="mt-3 rounded-xl bg-surface-2 p-3 text-sm" x-cloak>
            <label class="flex items-start gap-2"><input type="checkbox" checked disabled class="mt-1"><span><strong>Necesarias</strong><br><span class="text-muted">Sesión, seguridad (CSRF) y preferencias. Siempre activas.</span></span></label>
            <label class="mt-2 flex items-start gap-2"><input type="checkbox" x-model="analytics" class="mt-1"><span><strong>Analítica propia</strong><br><span class="text-muted">Búsquedas y visitas anonimizadas para mejorar YoBusco.</span></span></label>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="btn-primary btn-sm" @click="save(true)">Aceptar todo</button>
            <button type="button" class="btn-outline btn-sm" @click="save(false)">Solo necesarias</button>
            <button type="button" class="btn-ghost btn-sm" @click="panel ? save(analytics) : (panel = true)" x-text="panel ? 'Guardar elección' : 'Personalizar'"></button>
        </div>
    </div>
</div>
