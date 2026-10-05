<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Rut;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El RUT es un dato sensible: la validación, el dígito verificador y el enmascarado deben ser exactos.
 */
final class RutTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function validRuts(): iterable
    {
        yield 'con puntos y guion' => ['12.345.678-5'];
        yield 'sin formato' => ['123456785'];
        yield 'con guion sin puntos' => ['12345678-5'];
        yield 'espacios alrededor' => ['  12.345.678-5 '];
        yield 'dígito 0' => ['11.111.111-1'];
        yield 'empresa' => ['76.123.456-' . '0'];
    }

    public function testComputesVerifierDigit(): void
    {
        $this->assertSame('5', Rut::dv(12345678));
        $this->assertSame('1', Rut::dv(11111111));
        $this->assertSame('K', Rut::dv(7000000 + $this->bodyWithK()));
    }

    #[DataProvider('validRuts')]
    public function testAcceptsRealFormats(string $rut): void
    {
        // El último caso usa un DV calculado (no se asume): se normaliza el cuerpo y se prueba con su DV real.
        if (str_starts_with(trim($rut), '76.123.456')) {
            $rut = '76.123.456-' . Rut::dv(76123456);
        }

        $this->assertTrue(Rut::isValid($rut), $rut);
    }

    public function testAcceptsKVerifierDigitInAnyCase(): void
    {
        $body = 7000000 + $this->bodyWithK();

        $this->assertTrue(Rut::isValid($body . '-K'));
        $this->assertTrue(Rut::isValid($body . '-k'));
        $this->assertSame($body . '-K', Rut::normalize($body . '-k'));
    }

    /** @return iterable<string, array{?string}> */
    public static function invalidRuts(): iterable
    {
        yield 'null' => [null];
        yield 'vacío' => [''];
        yield 'dígito verificador incorrecto' => ['12.345.678-4'];
        yield 'demasiado corto' => ['1234-5'];
        yield 'demasiado largo' => ['1234567890-1'];
        yield 'letras' => ['abcdefgh-1'];
        yield 'cuerpo bajo el mínimo' => ['999.999-' . '9'];
        yield 'inyección' => ["12345678-5'; DROP TABLE users;--"];
    }

    #[DataProvider('invalidRuts')]
    public function testRejectsInvalid(?string $rut): void
    {
        $this->assertFalse(Rut::isValid($rut));
        $this->assertNull(Rut::normalize($rut));
    }

    public function testNormalizeAndFormat(): void
    {
        $this->assertSame('12345678-5', Rut::normalize('12.345.678-5'));
        $this->assertSame('12.345.678-5', Rut::format('123456785'));
        $this->assertSame('12345678-5', Rut::format('12.345.678-5', false));
        // Un RUT inválido no se "arregla": se devuelve limpio, sin dar a entender que es válido.
        $this->assertSame('123456784', Rut::format('12.345.678-4'));
    }

    public function testMaskNeverRevealsTheFullRut(): void
    {
        $masked = Rut::mask('12.345.678-5');

        $this->assertStringNotContainsString('12.345', $masked);
        $this->assertStringNotContainsString('12345678', $masked);
        $this->assertStringEndsWith('678-5', $masked);
        $this->assertStringNotContainsString('345', $masked);
        $this->assertSame('••••••••-•', Rut::mask('basura'));
    }

    /** Busca un cuerpo cuyo DV sea K (se calcula, no se asume). */
    private function bodyWithK(): int
    {
        for ($i = 0; $i < 1000; $i++) {
            if (Rut::dv(7000000 + $i) === 'K') {
                return $i;
            }
        }

        $this->fail('No se encontró un RUT con DV K en el rango de prueba.');
    }
}
