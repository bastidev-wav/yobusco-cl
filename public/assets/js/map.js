/*
 * Mapas (Leaflet + OpenStreetMap). Requiere leaflet.js cargado antes.
 * Privacidad: solo se dibujan coordenadas PÚBLICAS (aproximadas). Las exactas nunca llegan al navegador
 * salvo en el asistente de publicación, donde el propio dueño las elige.
 *
 * Las teselas salen de OpenStreetMap por defecto. Su política es para uso moderado: con tráfico real se cambia el
 * proveedor SIN tocar este archivo, con `platform.mapTileUrl` en .env (el servidor la entrega en la metaetiqueta
 * `yb-map-tiles`; ver docs/OPERACION.md).
 */
(function () {
  'use strict';

  const DEFAULT_TILES = { url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', subdomains: 'abc', maxZoom: 19 };
  const TILES = (() => {
    try {
      const meta = document.querySelector('meta[name="yb-map-tiles"]');
      return meta ? Object.assign({}, DEFAULT_TILES, JSON.parse(meta.content)) : DEFAULT_TILES;
    } catch (e) { return DEFAULT_TILES; }
  })();
  const CL_CENTER = [-35.6751, -71.543];

  function ensureLeaflet() {
    if (!window.L) { console.warn('Leaflet no está cargado'); return false; }
    L.Icon.Default.imagePath = '/assets/vendor/leaflet/images/';
    return true;
  }

  function tiles(map) {
    L.tileLayer(TILES.url, { maxZoom: TILES.maxZoom, attribution: TILES.attribution, subdomains: TILES.subdomains }).addTo(map);
  }

  document.addEventListener('alpine:init', () => {
    /** Mapa de una publicación: círculo (zona aproximada) o marcador (ubicación exacta/comuna). */
    Alpine.data('staticMap', ({ lat, lng, precision = 'approximate', label = '', radius = 450 }) => ({
      init() {
        if (!ensureLeaflet() || lat === null || lng === null) return;
        const map = L.map(this.$refs.map, { scrollWheelZoom: false, zoomControl: true }).setView([lat, lng], precision === 'exact' ? 16 : 14);
        tiles(map);
        if (precision === 'exact') {
          L.marker([lat, lng]).addTo(map).bindPopup(label);
        } else {
          L.circle([lat, lng], { radius, color: '#ff8800', weight: 2, fillColor: '#ff8800', fillOpacity: 0.18 }).addTo(map);
        }
        this.map = map;
        setTimeout(() => map.invalidateSize(), 250);
      },
    }));

    /** Mapa de resultados con marcadores de las publicaciones que tienen coordenadas públicas. */
    Alpine.data('resultsMap', ({ items = [] }) => ({
      init() {
        if (!ensureLeaflet()) return;
        const map = L.map(this.$refs.map, { scrollWheelZoom: true }).setView(CL_CENTER, 5);
        tiles(map);
        const bounds = [];
        items.forEach((it) => {
          if (it.lat === null || it.lng === null) return;
          const marker = L.marker([it.lat, it.lng]).addTo(map);
          const safeTitle = String(it.title).replace(/[<>&"']/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&#39;' }[c]));
          marker.bindPopup('<a href="' + encodeURI(it.url) + '"><strong>' + safeTitle + '</strong></a><br>' + String(it.price).replace(/[<>&"']/g, ''));
          bounds.push([it.lat, it.lng]);
        });
        if (bounds.length) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 14 });
        setTimeout(() => map.invalidateSize(), 250);
      },
    }));

    /** Selector de ubicación en el asistente: clic o arrastre del marcador; recentra al cambiar de comuna. */
    Alpine.data('mapPicker', ({ communes = [], communeId = '', lat = null, lng = null, regionId = '' }) => ({
      communes,
      region: String(regionId || ''),
      commune: String(communeId || ''),
      lat,
      lng,
      map: null,
      marker: null,

      get communeOptions() {
        return this.region ? this.communes.filter((c) => String(c.region_id) === this.region) : this.communes;
      },
      get current() { return this.communes.find((c) => String(c.id) === this.commune) || null; },

      init() {
        if (!ensureLeaflet()) return;
        const start = this.lat !== null && this.lng !== null ? [this.lat, this.lng] : (this.current ? [this.current.lat, this.current.lng] : CL_CENTER);
        this.map = L.map(this.$refs.map, { scrollWheelZoom: false }).setView(start, this.lat !== null ? 15 : (this.current ? 12 : 5));
        tiles(this.map);
        if (this.lat !== null && this.lng !== null) this.place(this.lat, this.lng);
        this.map.on('click', (e) => this.place(e.latlng.lat, e.latlng.lng));
        setTimeout(() => this.map.invalidateSize(), 250);
      },
      place(la, ln) {
        this.lat = Number(la.toFixed(6));
        this.lng = Number(ln.toFixed(6));
        if (!this.marker) {
          this.marker = L.marker([la, ln], { draggable: true }).addTo(this.map);
          this.marker.on('dragend', () => { const p = this.marker.getLatLng(); this.lat = Number(p.lat.toFixed(6)); this.lng = Number(p.lng.toFixed(6)); });
        } else {
          this.marker.setLatLng([la, ln]);
        }
      },
      clearPoint() {
        this.lat = null; this.lng = null;
        if (this.marker) { this.map.removeLayer(this.marker); this.marker = null; }
      },
      onRegionChange() {
        if (this.commune && !this.communeOptions.some((c) => String(c.id) === this.commune)) this.commune = '';
      },
      onCommuneChange() {
        if (this.current && this.map) {
          this.map.setView([this.current.lat, this.current.lng], 13);
          if (this.lat !== null) this.clearPoint();
        }
      },
      locateMe() {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition((pos) => { this.map.setView([pos.coords.latitude, pos.coords.longitude], 16); this.place(pos.coords.latitude, pos.coords.longitude); },
          () => YB.toast('warning', 'No pudimos obtener tu ubicación.'));
      },
    }));

    /** Selector múltiple de comunas (cobertura de servicios). */
    Alpine.data('communePicker', ({ communes = [], selected = [] }) => ({
      communes,
      selected: selected.map(Number),
      q: '',
      get results() {
        const n = this.q.trim().toLowerCase();
        if (n.length < 2) return [];
        return this.communes.filter((c) => c.name.toLowerCase().includes(n) && !this.selected.includes(Number(c.id))).slice(0, 8);
      },
      get chips() { return this.communes.filter((c) => this.selected.includes(Number(c.id))); },
      add(c) { this.selected.push(Number(c.id)); this.q = ''; },
      remove(id) { this.selected = this.selected.filter((x) => x !== Number(id)); },
    }));
  });
})();
