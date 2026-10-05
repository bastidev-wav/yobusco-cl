/* Buscador: autocompletado, filtros móviles y mapa de resultados. */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    /**
     * Autocompletado accesible (combobox): flechas, Enter, Escape y clic fuera.
     */
    Alpine.data('searchSuggest', ({ url, value = '' }) => ({
      q: value,
      items: [],
      open: false,
      active: -1,
      loading: false,
      controller: null,

      init() {
        this.fetchSuggestions = YB.debounce(this._fetch.bind(this), 180);
      },
      onInput() {
        if (this.q.trim().length < 2) { this.items = []; this.open = false; return; }
        this.fetchSuggestions();
      },
      async _fetch() {
        this.controller?.abort();
        this.controller = new AbortController();
        this.loading = true;
        try {
          const res = await YB.request(url + '?q=' + encodeURIComponent(this.q.trim()), { signal: this.controller.signal });
          this.items = res.ok ? (res.data.items || []) : [];
          this.open = this.items.length > 0;
          this.active = -1;
        } catch (e) { /* petición cancelada */ }
        this.loading = false;
      },
      move(dir) {
        if (!this.open) return;
        this.active = (this.active + dir + this.items.length) % this.items.length;
      },
      choose() {
        if (this.active >= 0 && this.items[this.active]) {
          window.location.href = this.items[this.active].url;
          return true;
        }
        return false;
      },
      onEnter(e) { if (this.choose()) e.preventDefault(); },
      close() { this.open = false; this.active = -1; },
      iconFor(type) {
        return { categoria: 'fa-solid fa-folder-tree', comuna: 'fa-solid fa-location-dot', busqueda: 'fa-solid fa-clock-rotate-left', publicacion: 'fa-solid fa-tag' }[type] || 'fa-solid fa-magnifying-glass';
      },
    }));

    /** Panel de filtros (drawer en móvil, panel fijo en escritorio). */
    Alpine.data('filterPanel', ({ regions = [], communes = [], region = '', commune = '' }) => ({
      open: false,
      region: String(region || ''),
      commune: String(commune || ''),
      regions,
      communes,
      get communeOptions() {
        return this.region ? this.communes.filter((c) => String(c.region_id) === this.region) : this.communes;
      },
      onRegionChange() {
        if (this.commune && !this.communeOptions.some((c) => String(c.id) === this.commune)) this.commune = '';
      },
    }));

    /** Geolocalización para "cerca de mí" (solo si el usuario lo pide). */
    Alpine.data('nearMe', () => ({
      busy: false,
      locate() {
        if (!navigator.geolocation) { YB.toast('warning', 'Tu navegador no permite obtener la ubicación.'); return; }
        this.busy = true;
        navigator.geolocation.getCurrentPosition(
          (pos) => {
            const url = new URL(window.location.href);
            url.searchParams.set('lat', pos.coords.latitude.toFixed(5));
            url.searchParams.set('lng', pos.coords.longitude.toFixed(5));
            url.searchParams.set('orden', 'distance');
            url.searchParams.delete('page');
            window.location.href = url.toString();
          },
          () => { this.busy = false; YB.toast('warning', 'No pudimos obtener tu ubicación. Revisa los permisos del navegador.'); },
          { enableHighAccuracy: false, timeout: 8000 },
        );
      },
    }));
  });
})();
