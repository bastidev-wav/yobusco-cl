<?php

declare(strict_types=1);

namespace App\Libraries\WebSocket;

use RuntimeException;

/** Violación del protocolo WebSocket por parte del cliente. El código es el de cierre (RFC 6455, 7.4.1). */
final class ProtocolException extends RuntimeException
{
    public function __construct(public readonly int $closeCode, string $message)
    {
        parent::__construct($message);
    }
}
