/* Envía solo los formularios marcados con data-autosubmit (redirección por POST a una pasarela de pago). */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('form[data-autosubmit]');
    if (form) { form.submit(); }
  });
})();
