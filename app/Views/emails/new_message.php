<h1 style="margin:0 0 12px;font-size:24px;"><?= esc($title ?? 'Tienes un nuevo mensaje') ?></h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>,</p>
<?php if (! empty($message)): ?><blockquote style="margin:0 0 12px;padding:12px 16px;background:#f4f2ee;border-radius:12px;font-size:15px;line-height:1.6;"><?= esc($message) ?></blockquote><?php endif; ?>
<?= view('emails/_button', ['url' => $url, 'label' => 'Responder en YoBusco', 'primary' => $primary]) ?>
<p style="font-size:13px;color:#6b6b6b;margin:0;">Responde siempre dentro de la plataforma para mantener tu conversación protegida.</p>
