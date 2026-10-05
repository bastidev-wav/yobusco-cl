<h1 style="margin:0 0 12px;font-size:24px;">Restablece tu contraseña</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>, recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>
<?= view('emails/_button', ['url' => $url, 'label' => 'Crear nueva contraseña', 'primary' => $primary]) ?>
<p style="font-size:13px;color:#6b6b6b;line-height:1.6;margin:0;">El enlace vence en <?= (int) ($minutes ?? 60) ?> minutos y solo puede usarse una vez. Si no fuiste tú, ignora este correo: tu contraseña no cambiará.</p>
