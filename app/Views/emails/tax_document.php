<h1 style="margin:0 0 12px;font-size:24px;"><?= esc($title ?? 'Tu documento tributario') ?> disponible</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>, ya emitimos tu documento por el pago que realizaste en YoBusco.</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:15px;border-top:1px solid #e6e2db;">
  <tr><td style="padding:10px 0;color:#6b6b6b;">Documento</td><td style="padding:10px 0;text-align:right;font-weight:700;"><?= esc($title ?? '') ?></td></tr>
  <tr><td style="padding:10px 0;color:#6b6b6b;border-top:1px solid #e6e2db;">N.º de folio</td><td style="padding:10px 0;text-align:right;font-weight:700;border-top:1px solid #e6e2db;"><?= esc((string) ($folio ?? '')) ?></td></tr>
  <tr><td style="padding:10px 0;color:#6b6b6b;border-top:1px solid #e6e2db;">Total</td><td style="padding:10px 0;text-align:right;font-weight:700;border-top:1px solid #e6e2db;"><?= esc((string) ($total ?? '')) ?></td></tr>
</table>
<?= view('emails/_button', ['url' => $url, 'label' => 'Descargar mi documento', 'primary' => $primary]) ?>
<p style="font-size:13px;color:#6b6b6b;margin:0;">Inicia sesión y entra a <strong>Facturación</strong> para descargar el PDF cuando quieras. Si necesitas cambiar tus datos de facturación para próximos pagos, también puedes hacerlo ahí.</p>
