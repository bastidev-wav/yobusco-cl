<?php
/**
 * Hilo de mensajes del chat (renderizado por Alpine `chat`). Debe ir dentro de `x-data="chat(...)"`.
 */
?>
<div x-ref="list" class="flex-1 space-y-1 overflow-y-auto px-4 py-5" role="log" aria-live="polite" aria-label="Mensajes">
    <template x-for="(m, i) in messages" :key="m.id">
        <div>
            <div x-show="showDay(i)" class="my-4 text-center"><span class="rounded-full bg-surface-2 px-3 py-1 text-xs font-semibold text-muted" x-text="m.day"></span></div>

            <template x-if="m.type === 'system'">
                <p class="my-3 text-center text-xs text-muted" x-text="m.body"></p>
            </template>

            <template x-if="m.type !== 'system'">
                <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[85%] sm:max-w-[70%]">
                        <div class="rounded-2xl px-4 py-2.5 text-sm shadow-sm" :class="m.mine ? 'rounded-br-md bg-brand text-on-brand' : 'rounded-bl-md border border-line bg-surface'">
                            <template x-if="m.type === 'text'"><p class="whitespace-pre-wrap break-words" x-text="m.body"></p></template>

                            <template x-if="m.type === 'image' && m.media">
                                <div>
                                    <a :href="m.media.full_url" target="_blank" rel="noopener"><img :src="m.media.url" alt="Imagen enviada" class="max-h-64 rounded-xl" loading="lazy" x-show="m.media.visible && m.media.ready"></a>
                                    <p x-show="!m.media.visible" class="text-xs italic opacity-80">Imagen en revisión</p>
                                    <p x-show="m.media.visible && !m.media.ready" class="text-xs italic opacity-80">Procesando imagen…</p>
                                    <p x-show="m.body" class="mt-1" x-text="m.body"></p>
                                </div>
                            </template>

                            <template x-if="m.type === 'file' && m.media">
                                <a :href="m.media.url" class="flex items-center gap-3 font-semibold underline-offset-2 hover:underline"><i class="fa-solid fa-file-lines text-xl" aria-hidden="true"></i><span class="min-w-0"><span class="block truncate" x-text="m.media.name"></span><span class="block text-xs opacity-80">Descargar</span></span></a>
                            </template>

                            <template x-if="m.type === 'offer'">
                                <div><p class="text-xs font-bold uppercase tracking-wide opacity-80"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> Oferta</p><p class="text-lg font-extrabold" x-text="money(m.payload.amount, m.payload.currency)"></p><p x-show="m.payload.note" class="mt-1" x-text="m.payload.note"></p></div>
                            </template>

                            <template x-if="m.type === 'date'">
                                <div><p class="text-xs font-bold uppercase tracking-wide opacity-80"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> Propuesta de fecha</p><p class="font-bold" x-text="m.body.replace('Propuesta de fecha: ', '')"></p><p x-show="m.payload.note" class="mt-1" x-text="m.payload.note"></p></div>
                            </template>

                            <template x-if="m.type === 'location'">
                                <div><p class="text-xs font-bold uppercase tracking-wide opacity-80"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Ubicación</p><p class="font-bold" x-text="m.payload.label"></p><a class="text-xs underline" target="_blank" rel="noopener" :href="'https://www.openstreetmap.org/?mlat=' + m.payload.lat + '&mlon=' + m.payload.lng + '#map=16/' + m.payload.lat + '/' + m.payload.lng">Ver en el mapa</a></div>
                            </template>

                            <template x-if="m.type === 'quote'">
                                <div><p class="text-xs font-bold uppercase tracking-wide opacity-80"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i> Cotización</p><p class="text-lg font-extrabold" x-text="money(m.payload.price, m.payload.currency)"></p></div>
                            </template>
                        </div>
                        <p x-show="m.warning && !m.mine" class="mt-1 flex items-start gap-1.5 rounded-lg bg-warning-soft px-2.5 py-1.5 text-xs text-warning"><i class="fa-solid fa-triangle-exclamation mt-0.5" aria-hidden="true"></i><span x-text="m.warning"></span></p>
                        <p class="mt-1 px-1 text-[11px] text-muted" :class="m.mine ? 'text-right' : ''"><span x-text="m.time"></span><span x-show="m.mine && m.read"> · Leído</span></p>
                    </div>
                </div>
            </template>
        </div>
    </template>
    <p x-show="messages.length === 0" class="py-10 text-center text-sm text-muted">Aún no hay mensajes. ¡Escribe el primero!</p>
</div>
