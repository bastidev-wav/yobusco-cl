/* Panel de administración: selección masiva y utilidades de tablas. */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    Alpine.data('bulkSelect', () => ({
      all: false,
      toggleAll() {
        this.$root.querySelectorAll('input[data-row]').forEach((c) => (c.checked = this.all));
      },
      get count() {
        return this.$root.querySelectorAll('input[data-row]:checked').length;
      },
    }));

    Alpine.data('adminTabs', (initial) => ({
      tab: initial,
      select(t) { this.tab = t; history.replaceState(null, '', '#' + t); },
      init() { const h = location.hash.replace('#', ''); if (h) this.tab = h; },
    }));
  });
})();
