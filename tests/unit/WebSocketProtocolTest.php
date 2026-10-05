<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\WebSocket\ProtocolException;
use App\Libraries\WebSocket\Rfc6455;
use PHPUnit\Framework\TestCase;

/**
 * Tramas WebSocket (RFC 6455): codificación del servidor, decodificación de las tramas enmascaradas del cliente y
 * rechazo de todo lo que el protocolo prohíbe.
 */
final class WebSocketProtocolTest extends TestCase
{
    public function testAcceptKeyMatchesTheRfcExample(): void
    {
        $this->assertSame('s3pPLMBiTxaQ9kYGzzhZRbK+xOo=', Rfc6455::acceptKey('dGhlIHNhbXBsZSBub25jZQ=='));
    }

    public function testKeyMustBe16BytesOfBase64(): void
    {
        $this->assertTrue(Rfc6455::isValidKey('dGhlIHNhbXBsZSBub25jZQ=='));
        $this->assertFalse(Rfc6455::isValidKey(''));
        $this->assertFalse(Rfc6455::isValidKey('corta'));
        $this->assertFalse(Rfc6455::isValidKey('no es base64 !!!!!!!!!!!!!'));
        $this->assertFalse(Rfc6455::isValidKey(base64_encode(random_bytes(32))));
    }

    /** @return array<string, array{int}> */
    public static function sizes(): array
    {
        return ['vacío' => [0], 'corto' => [5], 'límite 125' => [125], '126' => [126], 'medio' => [1000], '65535' => [65535], '65536' => [65536]];
    }

    /**
     * @dataProvider sizes
     */
    public function testServerFramesAreUnmaskedWithTheRightLengthEncoding(int $size): void
    {
        $payload = str_repeat('a', $size);
        $frame   = Rfc6455::encode($payload);

        $this->assertSame(0x81, ord($frame[0]), 'FIN + texto.');
        $this->assertSame(0, ord($frame[1]) & 0x80, 'El servidor no enmascara.');
        $this->assertSame($payload, substr($frame, strlen($frame) - $size));
        $this->assertSame(strlen($frame) - $size, match (true) { $size < 126 => 2, $size < 65536 => 4, default => 10 });
    }

    /**
     * @dataProvider sizes
     */
    public function testMaskedClientFramesRoundTrip(int $size): void
    {
        $payload = $size === 0 ? '' : random_bytes($size);
        $decoded = Rfc6455::decode(Rfc6455::encodeMasked($payload, Rfc6455::OP_BINARY), 70000);

        $this->assertNotNull($decoded);
        $this->assertSame($payload, $decoded['payload']);
        $this->assertSame(Rfc6455::OP_BINARY, $decoded['opcode']);
        $this->assertTrue($decoded['fin']);
    }

    public function testDecodeReportsHowMuchWasConsumedSoPipelinedFramesCanBeRead(): void
    {
        $one = Rfc6455::encodeMasked('uno');
        $two = Rfc6455::encodeMasked('dos');

        $first = Rfc6455::decode($one . $two, 100);
        $this->assertSame('uno', $first['payload']);
        $this->assertSame(strlen($one), $first['consumed']);
        $this->assertSame('dos', Rfc6455::decode(substr($one . $two, $first['consumed']), 100)['payload']);
    }

    public function testIncompleteFramesAreNotAnError(): void
    {
        $frame = Rfc6455::encodeMasked(str_repeat('x', 300));

        foreach ([0, 1, 2, 3, 5, 10, strlen($frame) - 1] as $cut) {
            $this->assertNull(Rfc6455::decode(substr($frame, 0, $cut), 1000), "Con {$cut} bytes todavía falta.");
        }
        $this->assertNotNull(Rfc6455::decode($frame, 1000));
    }

    public function testUnmaskedClientFramesAreRejected(): void
    {
        $this->expectException(ProtocolException::class);
        Rfc6455::decode(Rfc6455::encode('hola'), 100);   // trama de servidor: sin máscara
    }

    public function testReservedBitsAndUnknownOpcodesAreRejected(): void
    {
        foreach ([chr(0x81 | 0x40), chr(0x81 | 0x20), chr(0x81 | 0x10), chr(0x83), chr(0x8B)] as $first) {
            try {
                Rfc6455::decode($first . chr(0x80) . 'abcd', 100);
                $this->fail('Debió rechazar la trama con primer byte ' . bin2hex($first));
            } catch (ProtocolException $e) {
                $this->assertSame(1002, $e->closeCode);
            }
        }
    }

    public function testOversizedMessagesAreRejectedBeforeTheBodyArrives(): void
    {
        // Solo la cabecera: declara 1 GiB. No debe esperar (ni reservar) nada.
        $header = chr(0x81) . chr(0x80 | 127) . pack('J', 1 << 30) . 'abcd';

        try {
            Rfc6455::decode($header, 4096);
            $this->fail('Debió rechazar el tamaño declarado.');
        } catch (ProtocolException $e) {
            $this->assertSame(1009, $e->closeCode);
        }
    }

    public function testAHugeNegative64BitLengthIsRejected(): void
    {
        $this->expectException(ProtocolException::class);
        Rfc6455::decode(chr(0x81) . chr(0x80 | 127) . str_repeat("\xFF", 8) . 'abcd', 4096);
    }

    public function testControlFramesCannotBeFragmentedOrLong(): void
    {
        foreach ([Rfc6455::encodeMasked('x', Rfc6455::OP_PING, false), Rfc6455::encodeMasked(str_repeat('x', 126), Rfc6455::OP_PING), Rfc6455::encodeMasked(str_repeat('x', 200), Rfc6455::OP_CLOSE)] as $frame) {
            try {
                Rfc6455::decode($frame, 4096);
                $this->fail('Una trama de control inválida debe rechazarse.');
            } catch (ProtocolException $e) {
                $this->assertSame(1002, $e->closeCode);
            }
        }

        $this->assertSame(Rfc6455::OP_PING, Rfc6455::decode(Rfc6455::encodeMasked(str_repeat('x', 125), Rfc6455::OP_PING), 4096)['opcode']);
    }

    public function testFragmentedDataFramesAreReportedAsNotFinal(): void
    {
        $first = Rfc6455::decode(Rfc6455::encodeMasked('ho', Rfc6455::OP_TEXT, false), 100);
        $last  = Rfc6455::decode(Rfc6455::encodeMasked('la', Rfc6455::OP_CONTINUATION, true), 100);

        $this->assertFalse($first['fin']);
        $this->assertTrue($last['fin']);
    }

    public function testCloseFrameCarriesTheCodeAndReason(): void
    {
        $frame = Rfc6455::closeFrame(1001, 'Adiós');

        $this->assertSame(0x88, ord($frame[0]));
        $this->assertSame(1001, unpack('n', substr($frame, 2, 2))[1]);
        $this->assertStringEndsWith('Adiós', $frame);
        $this->assertLessThanOrEqual(125, ord($frame[1]), 'Una trama de cierre nunca pasa de 125 bytes.');
        $this->assertLessThanOrEqual(125, ord(Rfc6455::closeFrame(1000, str_repeat('x', 500))[1]));
    }

    public function testMaskingMatchesTheRfcExample(): void
    {
        // RFC 6455, 5.7: mensaje "Hello" enmascarado con 37 fa 21 3d.
        $frame = Rfc6455::encodeMasked('Hello', Rfc6455::OP_TEXT, true, "\x37\xfa\x21\x3d");

        $this->assertSame('818537fa213d7f9f4d5158', bin2hex($frame));
    }
}
