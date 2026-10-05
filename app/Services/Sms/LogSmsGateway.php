<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * Driver de DESARROLLO: no envía SMS reales; registra el mensaje en writable/logs y
 * en `LogSmsGateway::$sent` (útil en tests). Para producción implemente
 * SmsGatewayInterface con su proveedor y regístrelo en Config\Services::sms().
 */
class LogSmsGateway implements SmsGatewayInterface
{
    /** @var list<array{to: string, message: string}> */
    public static array $sent = [];

    public function send(string $to, string $message): void
    {
        self::$sent[] = ['to' => $to, 'message' => $message];
        log_message('info', "[SMS simulado] a {$to}: {$message}");
    }

    public function name(): string
    {
        return 'log';
    }
}
