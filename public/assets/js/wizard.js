/*
 * Asistente de publicación: carga de fotos (arrastrar y soltar, reordenar, eliminar, principal),
 * selector de categoría y utilidades de formulario.
 */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    /**
     * Cargador de imágenes. Endpoints (JSON, con CSRF):
     *   POST   {base}               multipart (campo "image")           -> {ok, image}
     *   POST   {base}/orden         {order: [mediaId, ...]}
     *   POST   {base}/{id}/principal
     *   POST   {base}/{id}/eliminar
     *   GET    {statusBase}/{uuid}/estado  -> {ready, status}
     */
    Alpine.data('photoUploader', ({ base, statusBase, images = [], max = 10, role = 'photo' }) => ({
      items: images.map((i) => ({ ...i, uploading: false, progress: 100, error: '' })),
      max,
      dragging: false,
      dragIndex: null,
      busy: false,

      init() {
        this.items.filter((i) => !i.ready).forEach((i) => this.poll(i));
      },
      get remaining() { return Math.max(this.max - this.items.length, 0); },

      onDrop(e) {
        this.dragging = false;
        this.addFiles(e.dataTransfer?.files || []);
      },
      onPick(e) {
        this.addFiles(e.target.files);
        e.target.value = '';
      },
      addFiles(fileList) {
        const files = Array.from(fileList).filter((f) => f.type.startsWith('image/'));
        if (files.length === 0 && fileList.length > 0) YB.toast('warning', 'Solo puedes subir imágenes (JPG, PNG, WebP o GIF).');
        files.slice(0, this.remaining).forEach((f) => this.upload(f));
        if (files.length > this.remaining) YB.toast('warning', 'Tu plan permite hasta ' + this.max + ' fotos por publicación.');
      },
      upload(file) {
        const tmp = { tmpId: 't' + Math.random().toString(36).slice(2), name: file.name, uploading: true, progress: 0, error: '', preview: URL.createObjectURL(file), ready: false };
        this.items.push(tmp);
        const form = new FormData();
        form.append('image', file);
        form.append('role', role);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', base);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader(YB.csrfHeader(), YB.csrf());
        xhr.upload.onprogress = (ev) => { if (ev.lengthComputable) tmp.progress = Math.round((ev.loaded / ev.total) * 100); };
        xhr.onload = () => {
          let data = {};
          try { data = JSON.parse(xhr.responseText); } catch (e) { /* respuesta no JSON */ }
          const idx = this.items.indexOf(tmp);
          if (xhr.status >= 200 && xhr.status < 300 && data.ok) {
            const item = { ...data.image, uploading: false, progress: 100, error: '' };
            this.items.splice(idx, 1, item);
            if (!item.ready) this.poll(item);
          } else {
            tmp.uploading = false;
            tmp.error = data.error || 'No pudimos subir la imagen.';
            YB.toast('error', tmp.error);
          }
        };
        xhr.onerror = () => { tmp.uploading = false; tmp.error = 'Error de conexión.'; };
        xhr.send(form);
      },
      /** Si el servidor procesa en cola, consulta hasta que existan las variantes. */
      async poll(item, tries = 0) {
        if (tries > 30) return;
        await new Promise((r) => setTimeout(r, 1500));
        const res = await YB.request(statusBase + '/' + item.uuid + '/estado');
        const live = this.items.find((i) => i.uuid === item.uuid);
        if (!live) return;
        if (res.ok) {
          live.status = res.data.status;
          live.ready = res.data.ready;
          live.url = res.data.url || live.url;
          if (!res.data.ready) this.poll(live, tries + 1);
        }
      },

      async remove(item) {
        if (!window.confirm('¿Eliminar esta foto?')) return;
        if (item.tmpId) { this.items = this.items.filter((i) => i !== item); return; }
        const res = await YB.request(base + '/' + item.id + '/eliminar', { method: 'POST' });
        if (res.ok) { this.items = this.items.filter((i) => i !== item); if (res.data.primary_id) this.items.forEach((i) => (i.primary = i.id === res.data.primary_id)); }
        else YB.toast('error', res.data.error || 'No pudimos eliminar la foto.');
      },
      async makePrimary(item) {
        const res = await YB.request(base + '/' + item.id + '/principal', { method: 'POST' });
        if (res.ok) this.items.forEach((i) => (i.primary = i.id === item.id));
        else YB.toast('error', res.data.error || 'No pudimos cambiar la foto principal.');
      },
      async saveOrder() {
        const order = this.items.filter((i) => i.id).map((i) => i.id);
        await YB.request(base + '/orden', { method: 'POST', body: { order } });
      },
      move(index, dir) {
        const j = index + dir;
        if (j < 0 || j >= this.items.length) return;
        const [it] = this.items.splice(index, 1);
        this.items.splice(j, 0, it);
        this.saveOrder();
      },
      onDragStart(i) { this.dragIndex = i; },
      onDragOver(e) { e.preventDefault(); },
      onDropItem(i) {
        if (this.dragIndex === null || this.dragIndex === i) return;
        const [it] = this.items.splice(this.dragIndex, 1);
        this.items.splice(i, 0, it);
        this.dragIndex = null;
        this.saveOrder();
      },
      thumb(i) { return i.preview || i.url; },
    }));

    /** Categoría -> subcategorías dependientes. */
    Alpine.data('categoryPicker', ({ subs = {}, category = '', subcategory = '' }) => ({
      subs,
      category: String(category || ''),
      subcategory: String(subcategory || ''),
      get options() { return this.subs[this.category] || []; },
      onCategoryChange() {
        if (!this.options.some((s) => String(s.id) === this.subcategory)) this.subcategory = '';
      },
    }));

    /** Moneda y modo de precio. */
    Alpine.data('priceForm', ({ mode = 'fixed', currency = 'CLP', price = '', ufValue = 0, usdValue = 0 }) => ({
      mode,
      currency,
      price: price ? Number(price).toLocaleString('es-CL') : '',
      ufValue,
      usdValue,
      get needsPrice() { return ['fixed', 'from', 'negotiable'].includes(this.mode); },
      get raw() { return Number(String(this.price).replace(/[^\d]/g, '')) || 0; },
      get clpEquivalent() {
        if (this.currency === 'UF' && this.ufValue) return YB.money(this.raw * this.ufValue);
        if (this.currency === 'USD' && this.usdValue) return YB.money(this.raw * this.usdValue);
        return '';
      },
      format() {
        const digits = String(this.price).replace(/[^\d]/g, '');
        this.price = digits === '' ? '' : Number(digits).toLocaleString('es-CL');
      },
    }));

    /** Lista dinámica de líneas (requisitos, certificaciones, servicios incluidos). */
    Alpine.data('lineList', ({ lines = [], max = 10 }) => ({
      lines: lines.length ? lines : [''],
      max,
      add() { if (this.lines.length < this.max) this.lines.push(''); },
      remove(i) { this.lines.splice(i, 1); if (this.lines.length === 0) this.lines.push(''); },
      get joined() { return this.lines.map((l) => l.trim()).filter(Boolean).join('\n'); },
    }));
  });
})();
