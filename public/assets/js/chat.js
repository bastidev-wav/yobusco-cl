/*
 * Chat. Con `socketUrl` abre un WebSocket y el servidor solo AVISA ("hay un mensaje nuevo"); el contenido se pide por
 * HTTP con `poll()`, donde ya están la sesión y las autorizaciones. Si el socket no está disponible (no configurado,
 * caído o bloqueado por un proxy) el chat sigue funcionando exactamente igual que antes: consulta cada `pollSeconds`.
 * Con el socket conectado, la consulta periódica pasa a ser un respaldo de ~1 minuto.
 */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    Alpine.data('chat', ({ conversationId, messages = [], pollUrl, sendUrl, uploadUrl, blockUrl, pollSeconds = 4, blocked = false, socketUrl = '', tokenUrl = '' }) => ({
      messages,
      lastId: messages.length ? messages[messages.length - 1].id : 0,
      body: '',
      sending: false,
      uploading: false,
      blocked,
      panel: null, // null | 'offer' | 'date' | 'location' | 'attach'
      offer: { amount: '', currency: 'CLP', note: '' },
      date: { datetime: '', note: '' },
      place: { lat: '', lng: '', label: 'Punto de encuentro' },
      error: '',
      timer: null,
      live: false,        // el WebSocket está conectado y autenticado
      ws: null,
      wsTimer: null,
      pingTimer: null,
      attempts: 0,
      skipped: 0,
      polling: false,
      again: false,
      pending: false,     // llegó un aviso con la pestaña oculta: se pide al volver
      closed: false,
      connecting: false,

      init() {
        this.$nextTick(() => this.scrollDown(false));
        // Sin socket: cada `pollSeconds`. Con socket: solo de respaldo, una vez por minuto.
        this.timer = setInterval(() => {
          if (document.hidden || this.blocked) return;
          if (this.live && ++this.skipped < 15) return;
          this.skipped = 0;
          this.poll();
        }, Math.max(pollSeconds, 2) * 1000);
        document.addEventListener('visibilitychange', () => {
          if (document.hidden) return;
          if (this.pending || !this.live) { this.pending = false; this.poll(); }
          if (socketUrl && !this.ws && !this.closed) this.connect();
        });
        if (socketUrl && tokenUrl && 'WebSocket' in window) this.connect();
      },
      destroy() {
        this.closed = true;
        clearInterval(this.timer);
        clearTimeout(this.wsTimer);
        clearInterval(this.pingTimer);
        if (this.ws) this.ws.close();
      },

      async poll() {
        if (this.polling) { this.again = true; return; }   // un aviso durante una consulta: se repite una vez al terminar
        this.polling = true;
        try {
          const res = await YB.request(pollUrl + '?after=' + this.lastId);
          if (res.ok && Array.isArray(res.data.messages) && res.data.messages.length) this.append(res.data.messages);
        } finally {
          this.polling = false;
          if (this.again) { this.again = false; this.poll(); }
        }
      },

      // ---- Tiempo real ---------------------------------------------------
      async connect() {
        if (this.closed || this.ws || this.connecting) return;
        this.connecting = true;
        const t = await YB.request(tokenUrl);
        this.connecting = false;
        if (this.closed) return;
        if (!t.ok || !t.data.token) return this.reconnect();
        let ws;
        try { ws = new WebSocket(socketUrl); } catch (e) { return this.reconnect(); }
        this.ws = ws;
        ws.onopen = () => ws.send(JSON.stringify({ t: 'auth', token: t.data.token }));
        ws.onmessage = (ev) => {
          let m;
          try { m = JSON.parse(ev.data); } catch (e) { return; }
          if (m.t === 'ready') {
            this.live = true;
            this.attempts = 0;
            this.poll();   // por si llegó algo mientras no había conexión
            clearInterval(this.pingTimer);
            this.pingTimer = setInterval(() => { if (ws.readyState === 1) ws.send('{"t":"ping"}'); }, 25000);
          } else if (m.t === 'msg' && m.c === conversationId && m.id > this.lastId) {
            if (document.hidden) this.pending = true; else this.poll();
          }
        };
        ws.onclose = () => {
          this.live = false;
          this.ws = null;
          clearInterval(this.pingTimer);
          this.reconnect();
        };
        ws.onerror = () => { try { ws.close(); } catch (e) { /* ya cerrado */ } };
      },
      reconnect() {
        if (this.closed || document.hidden) return;   // con la pestaña oculta se reconecta al volver
        clearTimeout(this.wsTimer);
        const wait = Math.min(30000, 1000 * 2 ** Math.min(this.attempts++, 5)) + Math.random() * 1000;
        this.wsTimer = setTimeout(() => this.connect(), wait);
      },
      append(list) {
        let added = false;
        list.forEach((m) => {
          if (!this.messages.some((x) => x.id === m.id)) { this.messages.push(m); added = true; }
          this.lastId = Math.max(this.lastId, m.id);
        });
        if (added) this.$nextTick(() => this.scrollDown(true));
      },
      scrollDown(smooth) {
        const el = this.$refs.list;
        if (el) el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
      },
      async send(type = 'text', data = {}) {
        if (this.sending) return;
        this.error = '';
        this.sending = true;
        const payload = { type, ...data };
        if (type === 'text') payload.body = this.body;
        const res = await YB.request(sendUrl, { method: 'POST', body: payload });
        this.sending = false;
        if (res.ok) {
          this.append([res.data.message]);
          if (type === 'text') this.body = '';
          this.panel = null;
          this.offer = { amount: '', currency: 'CLP', note: '' };
          this.date = { datetime: '', note: '' };
        } else {
          this.error = res.data.error || 'No pudimos enviar el mensaje.';
        }
      },
      onEnter(e) { if (!e.shiftKey) { e.preventDefault(); if (this.body.trim()) this.send('text'); } },
      sendOffer() { this.send('offer', { ...this.offer }); },
      sendDate() { this.send('date', { ...this.date }); },
      shareLocation() {
        if (!navigator.geolocation) { this.error = 'Tu navegador no permite obtener la ubicación.'; return; }
        navigator.geolocation.getCurrentPosition((pos) => this.send('location', { lat: pos.coords.latitude, lng: pos.coords.longitude, label: this.place.label }),
          () => { this.error = 'No pudimos obtener tu ubicación.'; });
      },
      async onFile(e) {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) return;
        this.uploading = true;
        this.error = '';
        const form = new FormData();
        form.append('file', file);
        const res = await YB.request(uploadUrl, { method: 'POST', body: form });
        this.uploading = false;
        if (res.ok) this.append([res.data.message]);
        else this.error = res.data.error || 'No pudimos subir el archivo.';
      },
      async toggleBlock() {
        const msg = this.blocked ? '¿Desbloquear a este usuario?' : '¿Bloquear a este usuario? No podrá enviarte mensajes.';
        if (!window.confirm(msg)) return;
        const res = await YB.request(blockUrl, { method: 'POST', body: { block: !this.blocked } });
        if (res.ok) { this.blocked = !!res.data.blocked; YB.toast('success', this.blocked ? 'Usuario bloqueado' : 'Usuario desbloqueado'); }
        else YB.toast('error', res.data.error || 'No se pudo completar la acción.');
      },
      showDay(i) { return i === 0 || this.messages[i - 1].day !== this.messages[i].day; },
      money(n, c) { return YB.money(n, c); },
    }));
  });
})();
