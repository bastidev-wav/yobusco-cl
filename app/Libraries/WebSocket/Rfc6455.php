<?php

declare(strict_types=1);

namespace App\Libraries\WebSocket;

/**
 * Codificación y decodificación de tramas WebSocket (RFC 6455). Sin estado y sin dependencias.
 *
 * El servidor solo acepta tramas ENMASCARADAS de los clientes (obligatorio por el RFC) y rechaza bits reservados,
 * opcodes desconocidos, tramas de control fragmentadas o mayores de 125 bytes y mensajes por encima del límite.
 */
final class Rfc6455
{
    public const OP_CONTINUATION = 0x0;
    public const OP_TEXT         = 0x1;
    public const OP_BINARY       = 0x2;
    public const OP_CLOSE        = 0x8;
    public const OP_PING         = 0x9;
    public const OP_PONG         = 0xA;

    private const GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';

    public static function acceptKey(string $clientKey): string
    {
        return base64_encode(sha1($clientKey . self::GUID, true));
    }

    /** Sec-WebSocket-Key válida: base64 de exactamente 16 bytes. */
    public static function isValidKey(string $key): bool
    {
        $raw = base64_decode($key, true);

        return $raw !== false && strlen($raw) === 16;
    }

    /** Trama del servidor (sin máscara). */
    public static function encode(string $payload, int $opcode = self::OP_TEXT): string
    {
        return chr(0x80 | $opcode) . self::lengthBytes(strlen($payload), 0) . $payload;
    }

    public static function closeFrame(int $code, string $reason = ''): string
    {
        return self::encode(pack('n', $code) . substr($reason, 0, 120), self::OP_CLOSE);
    }

    /**
     * Trama de un CLIENTE (enmascarada). La usan las pruebas y los clientes PHP; los navegadores la generan solos.
     */
    public static function encodeMasked(string $payload, int $opcode = self::OP_TEXT, bool $fin = true, ?string $mask = null): string
    {
        $mask ??= random_bytes(4);

        return chr(($fin ? 0x80 : 0x00) | $opcode) . self::lengthBytes(strlen($payload), 0x80) . $mask . self::applyMask($payload, $mask);
    }

    /**
     * Extrae UNA trama del inicio del búfer.
     *
     * @return array{fin: bool, opcode: int, payload: string, consumed: int}|null null si la trama aún no llegó completa
     *
     * @throws ProtocolException
     */
    public static function decode(string $buffer, int $maxPayload): ?array
    {
        $available = strlen($buffer);
        if ($available < 2) {
            return null;
        }

        $first  = ord($buffer[0]);
        $second = ord($buffer[1]);

        if (($first & 0x70) !== 0) {
            throw new ProtocolException(1002, 'Bits reservados activos.');
        }

        $opcode = $first & 0x0F;
        if (! in_array($opcode, [self::OP_CONTINUATION, self::OP_TEXT, self::OP_BINARY, self::OP_CLOSE, self::OP_PING, self::OP_PONG], true)) {
            throw new ProtocolException(1002, 'Opcode no soportado.');
        }

        if (($second & 0x80) === 0) {
            throw new ProtocolException(1002, 'Los clientes deben enmascarar sus tramas.');
        }

        $fin    = ($first & 0x80) !== 0;
        $length = $second & 0x7F;
        $offset = 2;

        if ($length === 126) {
            if ($available < 4) {
                return null;
            }
            $length = unpack('n', substr($buffer, 2, 2))[1];
            $offset = 4;
        } elseif ($length === 127) {
            if ($available < 10) {
                return null;
            }
            $length = unpack('J', substr($buffer, 2, 8))[1];
            $offset = 10;
        }

        if ($opcode >= self::OP_CLOSE && (! $fin || $length > 125)) {
            throw new ProtocolException(1002, 'Trama de control inválida.');
        }

        // Se rechaza ANTES de esperar el cuerpo: un cliente no puede hacernos reservar memoria con una longitud enorme.
        if ($length < 0 || $length > $maxPayload) {
            throw new ProtocolException(1009, 'Mensaje demasiado grande.');
        }

        $total = $offset + 4 + $length;
        if ($available < $total) {
            return null;
        }

        return [
            'fin' => $fin, 'opcode' => $opcode, 'consumed' => $total,
            'payload' => self::applyMask(substr($buffer, $offset + 4, $length), substr($buffer, $offset, 4)),
        ];
    }

    private static function lengthBytes(int $length, int $maskBit): string
    {
        if ($length < 126) {
            return chr($maskBit | $length);
        }

        return $length < 65536 ? chr($maskBit | 126) . pack('n', $length) : chr($maskBit | 127) . pack('J', $length);
    }

    private static function applyMask(string $data, string $mask): string
    {
        $length = strlen($data);
        if ($length === 0) {
            return '';
        }

        return $data ^ substr(str_repeat($mask, intdiv($length, 4) + 1), 0, $length);
    }
}
