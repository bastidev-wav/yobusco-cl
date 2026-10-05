/* Aplica el tema (claro | oscuro | sistema) ANTES de pintar para evitar el parpadeo. Sin dependencias. */
(function () {
  try {
    var mode = localStorage.getItem('yb-theme') || 'system';
    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.dataset.theme = mode;
  } catch (e) {
    /* localStorage bloqueado: se usa el tema del sistema */
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      document.documentElement.classList.add('dark');
    }
  }
})();
