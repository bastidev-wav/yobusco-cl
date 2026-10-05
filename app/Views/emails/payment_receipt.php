<h1 style="margin:0 0 12px;font-size:24px;">Recibimos tu pago</h1>
<p style="font-size:15px;line-height:1.6;margin:0 0 12px;">Hola <?= esc($name) ?>, ¡gracias! Este es el detalle de tu compra:</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:15px;border-top:1px solid #e6e2db;">
  <tr><td style="padding:10px 0;color:#6b6b6b;">Concepto</td><td style="padding:10px 0;text-align:right;font-weight:700;"><?= esc($concept ?? '') ?></td></tr>
  <tr><td style="padding:10px 0;color:#6b6b6b;border-top:1px solid #e6e2db;">Monto</td><td style="padding:10px 0;text-align:right;font-weight:700;border-top:1px solid #e6e2db;"><?= esc($amount ?? '') ?></td></tr>
  <tr><td style="padding:10px 0;color:#6b6b6b;border-top:1px solid #e6e2db;">N.º de transacción</td><td style="padding:10px 0;text-align:right;font-family:monospace;border-top:1px solid #e6e2db;"><?= esc($transaction_id ?? '') ?></td></tr>
</table>
<?= view('emails/_button', ['url' => $url, 'label' => 'Ver mi plan y créditos', 'primary' => $primary]) ?>
