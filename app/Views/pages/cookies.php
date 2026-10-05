<?php
$sections = [
    ['id' => 'que-son', 'title' => '1. Qué usamos y por qué', 'body' => '<p>Usamos únicamente almacenamiento propio (no usamos cookies publicitarias de terceros). Puedes cambiar tu elección en cualquier momento borrando la cookie <code>yb_consent</code> o usando el banner de cookies.</p>'
        . '<div class="table-wrap not-prose" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>Nombre</th><th>Tipo</th><th>Finalidad</th><th>Duración</th></tr></thead><tbody>'
        . '<tr><td><code>yb_session</code></td><td>Necesaria</td><td>Mantiene tu sesión iniciada y el token de seguridad (CSRF).</td><td>Sesión / 2 horas de inactividad</td></tr>'
        . '<tr><td><code>yb_remember</code></td><td>Necesaria (opcional para ti)</td><td>Recordar la sesión de forma segura si marcas "Recordarme".</td><td>30 días</td></tr>'
        . '<tr><td><code>yb_consent</code></td><td>Necesaria</td><td>Guarda tu elección sobre cookies.</td><td>180 días</td></tr>'
        . '<tr><td><code>yb-theme</code> (almacenamiento local)</td><td>Preferencia</td><td>Recuerda el tema claro, oscuro o del sistema.</td><td>Hasta que lo borres</td></tr>'
        . '</tbody></table></div>'],
    ['id' => 'analitica', 'title' => '2. Analítica propia', 'body' => '<p>Si aceptas la analítica, registramos eventos de uso (búsquedas, visitas a publicaciones) con identificadores anonimizados mediante hash, sin compartirlos con terceros. Si la rechazas, no se registra analítica asociada a tu navegación.</p>'],
    ['id' => 'gestion', 'title' => '3. Cómo gestionar tus preferencias', 'body' => '<p>Puedes eliminar cookies desde la configuración de tu navegador. Si bloqueas las cookies necesarias, algunas funciones (iniciar sesión, publicar, chatear) no funcionarán.</p>'],
];
echo view('pages/legal', ['title' => 'Política de cookies', 'subtitle' => 'Qué almacenamos en tu navegador y por qué.', 'sections' => $sections, 'updated' => 'octubre de 2026']);
