<?php
/** Botón de correo. @var string $url @var string $label @var string $primary */
$bg = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($primary ?? '')) ? $primary : '#FF8800';   // validado: se imprime tal cual (los clientes de correo no decodifican entidades en style)
?>
<table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0;"><tr><td style="background:<?= $bg ?>;border-radius:12px;">
  <a href="<?= esc($url) ?>" style="display:inline-block;padding:14px 26px;font-weight:700;font-size:15px;color:#1a0f00;text-decoration:none;"><?= esc($label) ?></a>
</td></tr></table>
