<?= view('errors/html/_shell', [
    'code' => '503', 'heading' => 'Estamos en mantenimiento',
    'text' => $message ?? 'Estamos mejorando YoBusco. Volvemos en unos minutos.',
]) ?>
