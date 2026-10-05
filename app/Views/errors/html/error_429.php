<?= view('errors/html/_shell', [
    'code' => '429', 'heading' => 'Demasiadas solicitudes',
    'text' => 'Detectamos muchas solicitudes seguidas. Espera ' . (int) ($retry ?? 30) . ' segundos e inténtalo de nuevo.',
]) ?>
