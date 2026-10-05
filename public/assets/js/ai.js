/*
 * Asistente con IA: botones del asistente de publicación (mejorar texto) y del formulario de cotización (borrador).
 * Solo sugiere: copia el texto a los campos cuando el usuario lo pide y nunca envía ni publica nada.
 */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    Alpine.data('aiAssist', ({ mode, url, type = '', categoryId = 0, requestId = 0, remaining = 0, blocked = false, blockedMessage = '' }) => ({
      mode, busy: false, error: '', suggestion: null, remaining, blocked, blockedMessage,

      field(name) {
        return document.getElementById('f_' + name) || document.querySelector('[name="' + name + '"]');
      },

      /** Escribe en un campo del formulario y avisa a Alpine/validaciones (evento input). */
      apply(name, value) {
        const el = this.field(name);
        if (!el) { YB.toast('warning', 'No encontramos ese campo en esta página.'); return; }
        el.value = value;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.focus();
        YB.toast('success', 'Listo. Revisa el texto antes de continuar.', 2500);
      },

      async run() {
        this.error = '';
        let body;

        if (this.mode === 'quote') {
          const current = this.field('description');
          if (current && current.value.trim().length > 30 && !window.confirm('Esto reemplazará el texto que ya escribiste. ¿Continuar?')) return;
          body = { request_id: requestId };
        } else {
          body = { title: this.field('title')?.value || '', description: this.field('description')?.value || '', type, category_id: categoryId };
        }

        this.busy = true;
        const res = await YB.request(url, { method: 'POST', body });
        this.busy = false;

        if (!res.ok) {
          this.error = res.data.error || 'No pudimos generar la sugerencia.';
          if (res.status === 429 || res.data.reason === 'limit') { this.blocked = true; this.blockedMessage = this.error; this.error = ''; }
          return;
        }

        if (typeof res.data.remaining === 'number') this.remaining = res.data.remaining;

        if (this.mode === 'quote') {
          this.apply('description', res.data.text);
        } else {
          this.suggestion = res.data.suggestion;
        }
      },
    }));
  });
})();
