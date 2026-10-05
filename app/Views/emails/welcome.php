<h1 style="margin:0 0 12px;font-size:24px;">¡Bienvenido/a a <?= esc($siteName) ?>, <?= esc($name) ?>!</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Tu cuenta está lista. Con YoBusco puedes <strong>buscar</strong> lo que necesitas, <strong>publicar</strong> lo que ofreces y <strong>encontrar</strong> a quien lo necesita.</p>
<ul style="font-size:15px;line-height:1.8;padding-left:20px;margin:0 0 8px;">
  <li>Publica gratis hasta 3 avisos activos.</li>
  <li>Cuéntanos qué buscas y recibe cotizaciones.</li>
  <li>Completa tu perfil y verifica tu correo para generar confianza.</li>
</ul>
<?= view('emails/_button', ['url' => $url, 'label' => 'Ir a mi cuenta', 'primary' => $primary]) ?>
