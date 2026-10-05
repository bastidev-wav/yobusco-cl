<h1 style="margin:0 0 12px;font-size:24px;color:#c81e1e;">Alerta de seguridad</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>,</p>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;"><?= esc($message ?? ($title ?? 'Detectamos actividad importante en tu cuenta.')) ?></p>
<?php if (! empty($url)): ?><?= view('emails/_button', ['url' => $url, 'label' => 'Revisar mi cuenta', 'primary' => $primary]) ?><?php endif; ?>
<p style="font-size:13px;color:#6b6b6b;margin:0;">Si no reconoces esta actividad, cambia tu contraseña y contáctanos.</p>
