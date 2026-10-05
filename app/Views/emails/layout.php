<?php
/**
 * Layout de correos (estilos en línea para compatibilidad con clientes de correo).
 * @var string $subject @var string $siteName @var string $primary @var string $footerText @var string $baseUrl @var string $body
 */
$primary = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $primary) ? $primary : '#FF8800';
?>
<!doctype html>
<html lang="es-CL">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($subject) ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f2ee;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f2ee;padding:24px 12px;">
  <tr><td align="center">
    <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;">
      <tr><td style="padding:0 4px 16px 4px;">
        <a href="<?= esc($baseUrl) ?>" style="text-decoration:none;color:#1c1917;font-size:24px;font-weight:800;letter-spacing:-0.5px;">
          <img src="<?= esc(rtrim($baseUrl, '/')) ?>/assets/img/brand/logo-main.png" alt="YoBusco.cl" width="170" height="36" style="display:block;border:0;height:36px;width:auto;max-width:200px;color:#1c1917;font-size:22px;font-weight:800;">
        </a>
      </td></tr>
      <tr><td style="background:#ffffff;border:1px solid #e6e2db;border-radius:18px;padding:32px 28px;">
        <?= $body ?>
      </td></tr>
      <tr><td style="padding:18px 8px;font-size:12px;color:#6b6b6b;text-align:center;line-height:1.6;">
        <?= esc((string) $footerText) ?><br>
        <?= esc($siteName) ?> · Busca. Publica. Encuentra.<br>
        <span style="color:#a05a00;">Nunca envíes dinero antes de verificar el producto o servicio.</span>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
