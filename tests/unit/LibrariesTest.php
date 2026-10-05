<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Geo;
use App\Libraries\Identity;
use App\Libraries\MoneyInput;
use App\Libraries\Password;
use App\Libraries\Phone;
use App\Libraries\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Utilidades puras (sin base de datos): teléfono, contraseñas, dinero, texto, identidad y geografía.
 */
final class LibrariesTest extends TestCase
{
    // ---------------------------------------------------------------- Teléfono

    /** @return iterable<string, array{string, ?string}> */
    public static function phones(): iterable
    {
        yield 'móvil con espacios' => ['9 1234 5678', '+56912345678'];
        yield 'con código país' => ['+56 9 8765 4321', '+56987654321'];
        yield 'sin signo' => ['56912345678', '+56912345678'];
        yield 'con cero inicial' => ['0912345678', '+56912345678'];
        yield 'fijo Santiago' => ['2 2345 6789', '+56223456789'];
        yield 'muy corto' => ['12345', null];
        yield 'empieza con 1' => ['112345678', null];
        yield 'texto' => ['no es un número', null];
    }

    #[DataProvider('phones')]
    public function testPhoneNormalization(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
        $this->assertSame($expected !== null, Phone::isValid($input));
    }

    public function testPhoneMaskHidesMiddleDigits(): void
    {
        $this->assertSame('+56 9 •••• 5678', Phone::mask('+56912345678'));
        $this->assertSame('+56 9 1234 5678', Phone::format('912345678'));
    }

    // ---------------------------------------------------------------- Contraseñas

    public function testPasswordHashingIsSaltedAndVerifiable(): void
    {
        $a = Password::hash('Clave-Segura-2026');
        $b = Password::hash('Clave-Segura-2026');

        $this->assertNotSame($a, $b, 'Cada hash debe llevar su propia sal.');
        $this->assertStringStartsWith('$argon2id$', $a);
        $this->assertTrue(Password::verify('Clave-Segura-2026', $a));
        $this->assertFalse(Password::verify('otra-clave-2026', $a));
        $this->assertFalse(Password::verify('Clave-Segura-2026', null));
        $this->assertFalse(Password::needsRehash($a));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function passwords(): iterable
    {
        yield 'buena' => ['Rinoceronte-Azul-77', true];
        yield 'muy corta' => ['Ab1', false];
        yield 'sin números' => ['SoloLetrasLargas', false];
        yield 'sin letras' => ['1234567890123', false];
        yield 'común' => ['password123', false];
        yield 'repetida' => ['aaaaaaaaaaaa', false];
    }

    #[DataProvider('passwords')]
    public function testPasswordPolicy(string $password, bool $ok): void
    {
        $this->assertSame($ok, Password::validate($password) === null, $password);
    }

    public function testPasswordCannotContainTheUsersOwnData(): void
    {
        $this->assertNotNull(Password::validate('maria-gonzalez-2026', 10, ['first_name' => 'María', 'last_name' => 'González']));
        $this->assertNotNull(Password::validate('pedro.araya.2026x', 10, ['email' => 'pedro.araya@example.cl']));
    }

    // ---------------------------------------------------------------- Dinero

    /** @return iterable<string, array{mixed, float|false|null}> */
    public static function money(): iterable
    {
        yield 'miles con punto' => ['1.500.000', 1500000.0];
        yield 'con símbolo' => ['$ 25.990', 25990.0];
        yield 'decimal con coma' => ['1.234,50', 1234.5];
        yield 'decimal simple' => ['1500,5', 1500.5];
        yield 'UF decimal con punto' => ['3500.25', 3500.25];
        yield 'vacío' => ['', null];
        yield 'null' => [null, null];
        yield 'texto' => ['mucho', false];
        yield 'negativo' => ['-10', false];
        yield 'excede el máximo' => ['9999999999999999', false];
    }

    #[DataProvider('money')]
    public function testMoneyInput(mixed $input, float|false|null $expected): void
    {
        $this->assertSame($expected, MoneyInput::parse($input));
    }

    // ---------------------------------------------------------------- Texto

    public function testSlugAndAscii(): void
    {
        $this->assertSame('departamento-3d-2b-en-nunoa', Text::slug('Departamento 3D/2B en Ñuñoa'));
        $this->assertSame('cafe-te', Text::slug('  Café & Té!!  '));
        $this->assertSame('ano nuevo', Text::ascii('Año nuevo'));
        $this->assertSame(10, mb_strlen(Text::slug(str_repeat('abcdefghij', 20), 10)));
    }

    public function testExcerptAndUuid(): void
    {
        $this->assertSame('Texto corto', Text::excerpt('Texto corto', 50));
        $this->assertLessThanOrEqual(30, mb_strlen(Text::excerpt(str_repeat('palabra ', 40), 30)));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', Text::uuid());
        $this->assertNotSame(Text::uuid(), Text::uuid());
    }

    public function testContentHashIgnoresCaseAndSpacing(): void
    {
        $this->assertSame(Text::contentHash('Hola  Mundo', 'ÚNICO'), Text::contentHash('hola mundo', 'único'));
        $this->assertNotSame(Text::contentHash('a', 'b'), Text::contentHash('a', 'c'));
    }

    // ---------------------------------------------------------------- Identidad

    public function testDisplayNameModes(): void
    {
        $this->assertSame('María González', Identity::displayName('María', 'González', 'full'));
        $this->assertSame('María G.', Identity::displayName('María', 'González', 'first_initial'));
        $this->assertSame('Mari', Identity::displayName('María', 'González', 'alias', 'Mari'));
        $this->assertSame('María G.', Identity::displayName('María', 'González', 'alias', ''), 'Sin alias se cae al modo más privado, no al nombre completo.');
        $this->assertSame('MG', Identity::initials('María González'));
    }

    // ---------------------------------------------------------------- Geografía

    public function testDistanceBetweenKnownCities(): void
    {
        $km = Geo::distanceKm(-33.4489, -70.6693, -33.0472, -71.6127); // Santiago -> Valparaíso
        $this->assertEqualsWithDelta(100, $km, 6);
        $this->assertSame(0.0, Geo::distanceKm(-33.4, -70.6, -33.4, -70.6));
    }

    public function testApproximateLocationIsDeterministicAndBounded(): void
    {
        [$lat, $lng] = [-33.4081, -70.5675];

        $a = Geo::approximate($lat, $lng, 'listing-10', 450);
        $b = Geo::approximate($lat, $lng, 'listing-10', 450);
        $c = Geo::approximate($lat, $lng, 'listing-11', 450);

        $this->assertSame($a, $b, 'La misma publicación siempre muestra el mismo punto (no se puede promediar recargando).');
        $this->assertNotSame($a, $c);
        $this->assertNotSame([$lat, $lng], $a, 'El punto público nunca coincide con el exacto.');
        $this->assertLessThanOrEqual(0.5, Geo::distanceKm($lat, $lng, $a[0], $a[1]));
    }

    public function testBoundingBoxContainsTheRadius(): void
    {
        [$minLat, $maxLat, $minLng, $maxLng] = array_values(Geo::boundingBox(-33.45, -70.66, 10));

        $this->assertLessThan(-33.45, $minLat);
        $this->assertGreaterThan(-33.45, $maxLat);
        $this->assertLessThan(-70.66, $minLng);
        $this->assertGreaterThan(-70.66, $maxLng);
        $this->assertTrue(Geo::isInChile(-33.45, -70.66));
        $this->assertFalse(Geo::isInChile(40.4, -3.7));
    }
}
