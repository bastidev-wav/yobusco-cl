<h1 style="margin:0 0 12px;font-size:22px;color:#c81e1e;">Alerta del sistema</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name ?? 'equipo') ?>,</p>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;"><strong><?= esc($title ?? '') ?></strong></p>
<pre style="font-size:12px;line-height:1.5;margin:0 0 12px;padding:12px;background:#f4f4f5;border-radius:6px;white-space:pre-wrap;word-break:break-word;"><?= esc($message ?? '') ?></pre>
<?php if (! empty($url)): ?><?= view('emails/_button', ['url' => $url, 'label' => 'Abrir el panel de administración', 'primary' => $primary]) ?><?php endif; ?>
<p style="font-size:13px;color:#6b6b6b;margin:0;">
    Entorno: <?= esc($environment ?? '') ?>
    <?php if (! empty($context['method'])): ?> · <?= esc($context['method']) ?> <?= esc($context['path'] ?? '') ?><?php endif; ?>
    <?php if (! empty($context['user_id'])): ?> · usuario #<?= esc($context['user_id']) ?><?php endif; ?>
    · <?= esc(date('d-m-Y H:i:s')) ?>
</p>
