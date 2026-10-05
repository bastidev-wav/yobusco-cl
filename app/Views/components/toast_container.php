<?php /** Contenedor de toasts (Alpine store). @var list<array{type:string,message:string}> $flash */ ?>
<div x-data='flashMessages(<?= json_attr($flash ?? []) ?>)' class="pointer-events-none fixed inset-x-0 top-20 z-[90] flex flex-col items-center gap-2 px-4 md:bottom-6 md:left-auto md:right-6 md:top-auto md:items-end" aria-live="polite" aria-atomic="false">
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div x-transition class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border bg-surface p-4 shadow-pop"
             :class="{ 'border-success/40': t.type === 'success', 'border-danger/40': t.type === 'error', 'border-warning/40': t.type === 'warning', 'border-line': t.type === 'info' }" role="status">
            <span class="mt-0.5" :class="{ 'text-success': t.type === 'success', 'text-danger': t.type === 'error', 'text-warning': t.type === 'warning', 'text-info': t.type === 'info' }">
                <i class="fa-solid" :class="{ 'fa-circle-check': t.type === 'success', 'fa-circle-exclamation': t.type === 'error', 'fa-triangle-exclamation': t.type === 'warning', 'fa-circle-info': t.type === 'info' }" aria-hidden="true"></i>
            </span>
            <p class="flex-1 text-sm font-medium" x-text="t.message"></p>
            <button type="button" class="text-muted hover:text-fg" @click="$store.toasts.remove(t.id)" aria-label="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
    </template>
</div>
