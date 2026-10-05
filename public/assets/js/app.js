/*
 * YoBusco — núcleo de JavaScript.
 * Helpers globales (window.YB) y componentes Alpine reutilizables.
 * Se carga con `defer` ANTES de Alpine para registrar los componentes en `alpine:init`.
 */
(function () {
  'use strict';

  const meta = (name) => document.querySelector('meta[name="' + name + '"]')?.getAttribute('content') || '';

  /** Cliente HTTP con CSRF, JSON y manejo uniforme de errores (401/403/419/429). */
  const YB = {
    csrf: () => meta('csrf-token'),
    csrfHeader: () => meta('csrf-header') || 'X-CSRF-TOKEN',

    async request(url, { method = 'GET', body = null, headers = {}, signal } = {}) {
      const opts = {
        method,
        credentials: 'same-origin',
        signal,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...headers },
      };
      if (method !== 'GET') opts.headers[YB.csrfHeader()] = YB.csrf();
      if (body instanceof FormData) {
        opts.body = body;
      } else if (body !== null) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
      }

      let res;
      try {
        res = await fetch(url, opts);
      } catch (e) {
        if (e.name === 'AbortError') throw e;
        return { ok: false, status: 0, data: { error: 'No pudimos conectar. Revisa tu conexión.' } };
      }

      let data = null;
      try { data = await res.json(); } catch (e) { data = null; }

      if (res.status === 401) {
        window.location.href = (data && data.login) || '/ingresar?volver=' + encodeURIComponent(location.pathname + location.search);
      }
      if (res.status === 419 || (res.status === 403 && data && data.error && /token|csrf/i.test(data.error))) {
        YB.toast('warning', 'Tu sesión expiró. Recarga la página para continuar.');
      }
      return { ok: res.ok && (!data || data.ok !== false), status: res.status, data: data || {} };
    },

    toast(type, message, timeout = 5000) {
      if (window.Alpine && Alpine.store('toasts')) Alpine.store('toasts').push(type, message, timeout);
    },

    /** Debounce simple. */
    debounce(fn, wait = 200) {
      let t;
      return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), wait); };
    },

    /** Formato de dinero chileno. */
    money(n, currency = 'CLP') {
      if (n === null || n === undefined || n === '') return '';
      const v = Number(n);
      if (currency === 'UF') return 'UF ' + v.toLocaleString('es-CL', { maximumFractionDigits: 2 });
      if (currency === 'USD') return 'US$ ' + v.toLocaleString('es-CL', { maximumFractionDigits: 0 });
      return '$' + v.toLocaleString('es-CL', { maximumFractionDigits: 0 });
    },

    /** Formatea un RUT mientras se escribe: 12.345.678-5 (la validación real es del servidor). */
    formatRut(value) {
      const clean = String(value || '').replace(/[^0-9kK]/g, '').toUpperCase().slice(0, 9);
      if (clean.length <= 1) return clean;
      const body = clean.slice(0, -1).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
      return body + '-' + clean.slice(-1);
    },
  };
  window.YB = YB;

  document.addEventListener('alpine:init', () => {
    // ---------------- Tema ----------------
    Alpine.store('theme', {
      mode: localStorage.getItem('yb-theme') || 'system',
      set(mode) {
        this.mode = mode;
        try { localStorage.setItem('yb-theme', mode); } catch (e) { /* sin persistencia */ }
        this.apply();
      },
      apply() {
        const dark = this.mode === 'dark' || (this.mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.theme = this.mode;
      },
      init() {
        matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => { if (this.mode === 'system') this.apply(); });
      },
    });

    // ---------------- Toasts ----------------
    Alpine.store('toasts', {
      items: [],
      seq: 0,
      push(type, message, timeout = 5000) {
        const id = ++this.seq;
        this.items.push({ id, type, message });
        if (timeout > 0) setTimeout(() => this.remove(id), timeout);
      },
      remove(id) { this.items = this.items.filter((t) => t.id !== id); },
    });

    // Mensajes flash enviados por el servidor
    Alpine.data('flashMessages', (messages = []) => ({
      init() { messages.forEach((m) => this.$store.toasts.push(m.type, m.message, m.type === 'error' ? 8000 : 5000)); },
    }));

    // ---------------- Favoritos ----------------
    Alpine.data('favorite', ({ id, active = false, count = null, loggedIn = false }) => ({
      active, count, busy: false,
      async toggle() {
        if (!loggedIn) { window.location.href = '/ingresar?volver=' + encodeURIComponent(location.pathname + location.search); return; }
        if (this.busy) return;
        this.busy = true;
        const prev = this.active;
        this.active = !prev; // optimista
        const res = await YB.request('/api/favoritos/' + id, { method: 'POST' });
        this.busy = false;
        if (res.ok) {
          this.active = !!res.data.favorited;
          if (res.data.count !== undefined) this.count = res.data.count;
          YB.toast('success', this.active ? 'Guardado en tus favoritos' : 'Quitado de tus favoritos', 2500);
        } else {
          this.active = prev;
          YB.toast('error', res.data.error || 'No pudimos actualizar tus favoritos.');
        }
      },
    }));

    // ---------------- Campana de notificaciones ----------------
    Alpine.data('notifBell', ({ count = 0, url }) => ({
      count,
      init() {
        setInterval(async () => {
          if (document.hidden) return;
          const res = await YB.request(url);
          if (res.ok && typeof res.data.count === 'number') this.count = res.data.count;
        }, 60000);
      },
    }));

    // ---------------- Dropdown / Modal genéricos ----------------
    Alpine.data('dropdown', () => ({
      open: false,
      toggle() { this.open = !this.open; },
      close() { this.open = false; },
    }));

    Alpine.data('modal', (opened = false) => ({
      open: opened,
      show() { this.open = true; this.$nextTick(() => this.$refs.focus?.focus()); },
      hide() { this.open = false; },
    }));

    // ---------------- Confirmación de formularios destructivos ----------------
    Alpine.data('confirmForm', (message = '¿Confirmas esta acción?') => ({
      submit(e) { if (!window.confirm(message)) e.preventDefault(); },
    }));

    // ---------------- Contador de caracteres ----------------
    Alpine.data('counter', (initial = '', max = 0) => ({
      value: initial,
      max,
      get len() { return (this.value || '').length; },
    }));

    // ---------------- Dinero con separador de miles mientras se escribe ----------------
    Alpine.data('moneyInput', (initial = '') => ({
      display: initial,
      format() {
        const digits = String(this.display).replace(/[^\d]/g, '');
        this.display = digits === '' ? '' : Number(digits).toLocaleString('es-CL');
      },
    }));

    // ---------------- Banner de cookies ----------------
    Alpine.data('cookieConsent', () => ({
      visible: false, panel: false, analytics: true,
      init() {
        try { this.visible = !document.cookie.includes('yb_consent='); } catch (e) { this.visible = false; }
      },
      save(analytics) {
        this.analytics = analytics;
        const value = encodeURIComponent(JSON.stringify({ necessary: true, analytics: analytics, ts: Date.now() }));
        document.cookie = 'yb_consent=' + value + '; max-age=' + 60 * 60 * 24 * 180 + '; path=/; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
        this.visible = false;
        YB.request('/cookies/consentimiento', { method: 'POST', body: { analytics } });
      },
    }));

    // ---------------- Pestañas ----------------
    Alpine.data('tabs', (initial = '') => ({
      tab: initial,
      select(t) { this.tab = t; },
    }));

    // ---------------- Copiar al portapapeles ----------------
    Alpine.data('copy', (text) => ({
      done: false,
      async run() {
        try { await navigator.clipboard.writeText(text); this.done = true; setTimeout(() => (this.done = false), 2000); } catch (e) { YB.toast('error', 'No se pudo copiar.'); }
      },
    }));
  });
})();
