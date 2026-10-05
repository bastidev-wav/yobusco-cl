<h1 style="margin:0 0 12px;font-size:24px;">Confirma tu correo</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>, confirma tu dirección de correo para poder publicar y recibir avisos en <?= esc($siteName) ?>.</p>
<?= view('emails/_button', ['url' => $url, 'label' => 'Confirmar mi correo', 'primary' => $primary]) ?>
<p style="font-size:13px;color:#6b6b6b;line-height:1.6;margin:0;">El enlace vence en <?= (int) ($hours ?? 48) ?> horas. Si no creaste esta cuenta, ignora este mensaje.<br>Si el botón no funciona, copia y pega esta dirección en tu navegador:<br><span style="word-break:break-all;"><?= esc($url) ?></span></p>
