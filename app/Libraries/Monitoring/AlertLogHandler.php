<?php

declare(strict_types=1);

namespace App\Libraries\Monitoring;

use CodeIgniter\Log\Handlers\HandlerInterface;

/**
 * Manejador de logs que convierte los errores en alertas (AlertService). Se registra en Config\Logger después del
 * manejador de archivo: el error siempre queda en el log, y además —si hay destinos configurados— se avisa.
 */
final class AlertLogHandler implements HandlerInterface
{
    /** @var list<string> */
    private array $handles;

    /** @param array<string, mixed> $config */
    public function __construct(array $config = [])
    {
        $this->handles = (array) ($config['handles'] ?? ['error', 'critical', 'alert', 'emergency']);
    }

    public function handle($level, $message): bool
    {
        try {
            service('alerts')->capture((string) $level, (string) $message);
        } catch (\Throwable) {
            // Registrar un error jamás debe causar otro.
        }

        return true;   // false detendría a los demás manejadores
    }

    public function canHandle(string $level): bool
    {
        return in_array($level, $this->handles, true);
    }

    public function setDateFormat(string $format): static
    {
        return $this;
    }
}
