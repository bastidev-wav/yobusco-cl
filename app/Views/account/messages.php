<?= $this->extend('layouts/account') ?>

<?= $this->section('head') ?><link rel="stylesheet" href="<?= asset('vendor/leaflet/leaflet.css') ?>"><?= $this->endSection() ?>

<?= $this->section('account') ?>
<?php
/** @var list<array<string,mixed>> $conversations @var array<string,mixed>|null $active */
$me = current_user();
$activeId = $active ? $active['conversation']->id : null;
?>
<div class="grid min-h-[34rem] gap-0 overflow-hidden rounded-[var(--radius-card)] border border-line bg-surface shadow-card lg:grid-cols-[22rem_1fr]">
    <!-- Lista de conversaciones -->
    <aside class="<?= $active ? 'hidden lg:flex' : 'flex' ?> flex-col border-line lg:border-r" aria-label="Conversaciones">
        <div class="flex items-center justify-between border-b border-line p-4"><h1 class="text-lg font-extrabold">Mensajes</h1>
            <a href="<?= site_url('cuenta/mensajes') . ($archived ? '' : '?archivados=1') ?>" class="text-xs font-semibold text-muted hover:text-fg"><?= $archived ? 'Ver bandeja' : 'Archivados' ?></a></div>
        <?php if ($conversations === []): ?>
            <div class="flex flex-1 flex-col items-center justify-center p-8 text-center"><span class="mb-3 flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('comments') ?></span><p class="font-bold">Sin conversaciones</p><p class="mt-1 text-sm text-muted">Cuando contactes a alguien o te escriban, aparecerá aquí.</p><a href="<?= site_url('buscar') ?>" class="btn-primary btn-sm mt-4">Explorar</a></div>
        <?php else: ?>
            <ul class="flex-1 divide-y divide-line overflow-y-auto">
                <?php foreach ($conversations as $c): $isActive = (int) $c['id'] === $activeId; ?>
                    <li><a href="<?= site_url('cuenta/mensajes/' . (int) $c['id']) ?>" class="flex gap-3 p-4 <?= $isActive ? 'bg-brand-soft' : 'hover:bg-surface-2' ?>" <?= $isActive ? 'aria-current="true"' : '' ?>>
                        <?= component('avatar', ['uuid' => $c['avatar_uuid'] ?? null, 'name' => $c['other_name'], 'size' => 'md']) ?>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2"><p class="truncate text-sm font-bold"><?= esc($c['other_name']) ?></p><span class="shrink-0 text-[11px] text-muted"><?= $c['last_message_at'] ? esc(time_ago($c['last_message_at'])) : '' ?></span></div>
                            <?php if (! empty($c['listing_title'])): ?><p class="truncate text-xs font-semibold text-brand-ink"><?= esc($c['listing_title']) ?></p><?php endif; ?>
                            <p class="truncate text-sm <?= $c['unread'] > 0 ? 'font-bold text-fg' : 'text-muted' ?>"><?= esc((string) ($c['last_message_preview'] ?: 'Sin mensajes todavía')) ?></p>
                        </div>
                        <?php if ($c['unread'] > 0): ?><span class="badge-solid h-fit"><?= (int) $c['unread'] ?></span><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>

    <!-- Conversación -->
    <section class="<?= $active ? 'flex' : 'hidden lg:flex' ?> min-h-[34rem] flex-col" aria-label="Conversación">
        <?php if (! $active): ?>
            <div class="m-auto p-10 text-center"><span class="mx-auto mb-3 flex size-16 items-center justify-center rounded-2xl bg-surface-2 text-2xl text-muted"><?= icon('comment-dots') ?></span><p class="font-bold">Selecciona una conversación</p><p class="text-sm text-muted">Tus chats se mantienen dentro de YoBusco para proteger tus datos.</p></div>
        <?php else:
            $conv = $active['conversation']; $cp = $active['counterpart']; $listing = $active['listing'];
            $initial = array_map(static fn (array $m): array => $m, $active['messages']); ?>
            <div class="flex min-h-0 flex-1 flex-col" x-data="chat({ conversationId: <?= $conv->id ?>, messages: <?= json_attr($initial) ?>, pollUrl: '<?= site_url('api/chat/' . $conv->id . '/mensajes') ?>', sendUrl: '<?= site_url('api/chat/' . $conv->id . '/enviar') ?>', uploadUrl: '<?= site_url('api/chat/' . $conv->id . '/archivo') ?>', blockUrl: '<?= site_url('api/chat/' . $conv->id . '/bloquear') ?>', pollSeconds: <?= (int) platform()->chatPollSeconds ?><?php if (platform()->chatWsUrl !== ''): ?>, socketUrl: '<?= esc(platform()->chatWsUrl, 'attr') ?>', tokenUrl: '<?= site_url('api/chat/token') ?>'<?php endif; ?>, blocked: <?= $active['blocked'] ? 'true' : 'false' ?> })">
                <header class="flex items-center gap-3 border-b border-line p-4">
                    <a href="<?= site_url('cuenta/mensajes') ?>" class="btn-icon -ml-2 lg:hidden" aria-label="Volver"><?= icon('arrow-left') ?></a>
                    <?= component('avatar', ['uuid' => $cp['avatar_uuid'] ?? null, 'name' => $cp['name'], 'size' => 'sm']) ?>
                    <div class="min-w-0 flex-1"><p class="truncate font-bold"><a class="hover:text-brand-ink" href="<?= site_url('perfil/' . ($cp['uuid'] ?? '')) ?>"><?= esc($cp['name']) ?></a></p>
                        <div class="flex items-center gap-2 text-xs text-muted"><?= component('verified_badges', ['badges' => $cp['badges'] ?? [], 'compact' => true]) ?><?php if ($listing): ?><a class="truncate font-semibold text-brand-ink hover:underline" href="<?= esc($listing->url(), 'attr') ?>"><?= esc((string) $listing->title) ?></a><?php endif; ?></div></div>
                    <div class="relative" x-data="dropdown" @click.outside="close()"><button type="button" class="btn-icon" @click="toggle()" aria-label="Más acciones"><?= icon('ellipsis-vertical') ?></button>
                        <div x-cloak x-show="open" x-transition class="absolute right-0 z-20 mt-2 w-52 rounded-2xl border border-line bg-surface p-1.5 shadow-pop">
                            <button type="button" class="side-link w-full text-left" @click="toggleBlock(); close()"><?= icon('ban', 'w-4 text-center') ?><span x-text="blocked ? 'Desbloquear usuario' : 'Bloquear usuario'"></span></button>
                            <form action="<?= site_url('cuenta/mensajes/' . $conv->id . '/archivar') ?>" method="post"><?= csrf_field() ?><button class="side-link w-full text-left"><?= icon('box-archive', 'w-4 text-center') ?>Archivar</button></form>
                            <button type="button" class="side-link w-full text-left !text-danger" @click="$dispatch('report-user'); close()"><?= icon('flag', 'w-4 text-center') ?>Reportar conversación</button>
                        </div></div>
                </header>

                <div class="border-b border-line bg-warning-soft px-4 py-2 text-xs text-warning"><?= icon('triangle-exclamation') ?> <?= esc(config('Moderation')->safetyWarning) ?> No compartas claves ni códigos.</div>
                <?php if ($active['blockedByOther']): ?><div class="bg-danger-soft px-4 py-2 text-xs text-danger"><?= icon('ban') ?> Este usuario no puede recibir tus mensajes.</div><?php endif; ?>

                <?= component('chat_messages') ?>

                <footer class="border-t border-line p-3">
                    <p class="mb-2 text-xs font-semibold text-danger" x-show="error" x-cloak x-text="error" role="alert"></p>
                    <p class="mb-2 text-xs text-muted" x-show="blocked" x-cloak>Bloqueaste a este usuario: no podrás enviarle mensajes.</p>

                    <!-- Paneles de acciones rápidas -->
                    <div x-cloak x-show="panel === 'offer'" x-transition class="mb-3 grid gap-2 rounded-2xl bg-surface-2 p-3 sm:grid-cols-[1fr_7rem_1fr_auto]">
                        <input class="input" inputmode="decimal" placeholder="Monto" x-model="offer.amount" aria-label="Monto de la oferta"><select class="select" x-model="offer.currency" aria-label="Moneda"><option>CLP</option><option>UF</option><option>USD</option></select><input class="input" placeholder="Nota (opcional)" x-model="offer.note" maxlength="300"><button type="button" class="btn-primary" @click="sendOffer()">Enviar oferta</button></div>
                    <div x-cloak x-show="panel === 'date'" x-transition class="mb-3 grid gap-2 rounded-2xl bg-surface-2 p-3 sm:grid-cols-[1fr_1fr_auto]"><input type="datetime-local" class="input" x-model="date.datetime" aria-label="Fecha y hora"><input class="input" placeholder="Nota (opcional)" x-model="date.note" maxlength="300"><button type="button" class="btn-primary" @click="sendDate()">Proponer fecha</button></div>
                    <div x-cloak x-show="panel === 'location'" x-transition class="mb-3 grid gap-2 rounded-2xl bg-surface-2 p-3 sm:grid-cols-[1fr_auto]"><input class="input" placeholder="Nombre del punto de encuentro" x-model="place.label" maxlength="120"><button type="button" class="btn-primary" @click="shareLocation()"><?= icon('location-crosshairs') ?>Compartir mi ubicación</button></div>

                    <div class="flex items-end gap-2">
                        <div class="flex shrink-0 gap-1">
                            <label class="btn-icon cursor-pointer" title="Adjuntar imagen o archivo"><?= icon('paperclip') ?><input type="file" class="sr-only" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,image/*" @change="onFile($event)" :disabled="blocked"></label>
                            <button type="button" class="btn-icon" :class="panel === 'offer' ? '!bg-brand-soft' : ''" @click="panel = panel === 'offer' ? null : 'offer'" title="Enviar oferta" aria-label="Enviar oferta"><?= icon('hand-holding-dollar') ?></button>
                            <button type="button" class="btn-icon" :class="panel === 'date' ? '!bg-brand-soft' : ''" @click="panel = panel === 'date' ? null : 'date'" title="Proponer fecha" aria-label="Proponer fecha"><?= icon('calendar-check') ?></button>
                            <button type="button" class="btn-icon" :class="panel === 'location' ? '!bg-brand-soft' : ''" @click="panel = panel === 'location' ? null : 'location'" title="Compartir ubicación" aria-label="Compartir ubicación"><?= icon('location-dot') ?></button>
                        </div>
                        <label class="sr-only" for="msgbox">Escribe un mensaje</label>
                        <textarea id="msgbox" rows="1" class="textarea !min-h-0 flex-1 !py-2.5" placeholder="Escribe un mensaje…" x-model="body" @keydown.enter="onEnter($event)" maxlength="<?= (int) platform()->chatMaxBodyLength ?>" :disabled="blocked"></textarea>
                        <button type="button" class="btn-primary h-11 shrink-0" @click="send('text')" :disabled="sending || blocked || !body.trim()" aria-label="Enviar"><?= icon('paper-plane') ?></button>
                    </div>
                    <p class="mt-1 text-[11px] text-muted" x-show="uploading" x-cloak>Subiendo archivo…</p>
                </footer>

                <!-- Reporte de la conversación -->
                <div x-data="{ show: false, reason: 'scam', details: '', done: false, async submit() { const r = await YB.request('<?= site_url('api/reportar') ?>', { method: 'POST', body: { target_type: 'user', target_id: <?= $conv->otherParticipantId($me->id) ?>, reason: this.reason, details: this.details } }); if (r.ok) { this.done = true; } else { YB.toast('error', r.data.error || 'No pudimos enviar el reporte.'); } } }" @report-user.window="show = true; done = false">
                    <template x-teleport="body"><div x-cloak x-show="show" class="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:p-6" role="dialog" aria-modal="true" @keydown.escape.window="show = false"><div class="absolute inset-0 bg-black/60" @click="show = false"></div>
                        <div class="relative w-full max-w-md rounded-t-3xl bg-surface p-6 shadow-pop sm:rounded-3xl"><h2 class="text-lg font-bold">Reportar usuario</h2>
                            <template x-if="!done"><form @submit.prevent="submit()" class="mt-4 space-y-4"><select class="select" x-model="reason" aria-label="Motivo"><?php foreach (\App\Services\ReportService::REASONS as $k => $label): ?><option value="<?= $k ?>"><?= esc($label) ?></option><?php endforeach; ?></select><textarea class="textarea" x-model="details" placeholder="Cuéntanos qué ocurrió (opcional)" maxlength="1500"></textarea><div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="show = false">Cancelar</button><button class="btn-danger">Enviar reporte</button></div></form></template>
                            <template x-if="done"><div class="mt-4 text-center"><p class="font-bold text-success">¡Gracias! Revisaremos tu reporte.</p><button type="button" class="btn-outline mt-4" @click="show = false">Cerrar</button></div></template></div></div></template>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?><script src="<?= asset('js/chat.js') ?>" defer></script><?= $this->endSection() ?>
