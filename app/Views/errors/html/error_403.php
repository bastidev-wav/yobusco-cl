<?= view('errors/html/_shell', [
    'code' => '403', 'heading' => 'No tienes acceso a esta sección',
    'text' => $message ?? 'Tu cuenta no cuenta con los permisos necesarios para ver esta página.',
]) ?>
