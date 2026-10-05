<h1 style="margin:0 0 12px;font-size:24px;"><?= esc($title ?? 'Novedades en YoBusco') ?></h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name ?? '') ?>,</p>
<?php if (! empty($message)): ?><p style="font-size:15px;line-height:1.6;margin:0 0 12px;"><?= esc($message) ?></p><?php endif; ?>
<?php if (! empty($url)): ?><?= view('emails/_button', ['url' => $url, 'label' => 'Ver en YoBusco', 'primary' => $primary]) ?><?php endif; ?>
