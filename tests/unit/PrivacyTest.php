<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Rut;
use Tests\Support\AppTestCase;

/**
 * Datos personales: RUT cifrado y único, perfil público minimizado, exportación y eliminación de cuenta.
 */
final class PrivacyTest extends AppTestCase
{
    public function testRutIsEncryptedAndNeverStoredInClear(): void
    {
        $user = $this->makeUser();

        $result = service('users')->setRut($user, '12.345.678-5');
        $this->assertTrue($result['ok']);

        $row = db_connect()->table('users')->where('id', $user->id)->get()->getRowArray();
        $this->assertNotEmpty($row['rut_enc']);
        $this->assertStringNotContainsString('12345678', (string) $row['rut_enc']);
        $this->assertStringNotContainsString('12.345.678', (string) $row['rut_enc']);
        $this->assertSame(64, strlen((string) $row['rut_hash']), 'Hash HMAC para detectar duplicados sin descifrar.');
        $this->assertSame('12345678-5', service('rutVault')->decrypt($row['rut_enc']));
    }

    public function testInvalidRutIsRejected(): void
    {
        $user = $this->makeUser();

        $this->assertFalse(service('users')->setRut($user, '12.345.678-4')['ok']);
        $this->assertFalse(service('users')->setRut($user, 'abc')['ok']);
        $this->assertNull(db_connect()->table('users')->where('id', $user->id)->get()->getRow('rut_enc'));
    }

    public function testSameRutCannotBeUsedByTwoAccountsInAnyFormat(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();

        $this->assertTrue(service('users')->setRut($a, '12.345.678-5')['ok']);

        $this->assertFalse(service('users')->setRut($b, '123456785')['ok']);
        $this->assertFalse(service('users')->setRut($b, '12345678-5')['ok']);
    }

    public function testRutHashDependsOnTheServerPepper(): void
    {
        $hash = service('rutVault')->hash('12345678-5');

        $this->assertNotSame(hash('sha256', '12345678-5'), $hash, 'Sin la sal/pepper, el hash no se puede reconstruir con una tabla de RUT.');
        $this->assertSame($hash, service('rutVault')->hash('12345678-5'));
    }

    public function testPublicProfileOnlyShowsWhatTheUserAllowed(): void
    {
        $user = $this->makeUser(['first_name' => 'María', 'last_name' => 'González', 'phone' => '+56912345678']);
        service('users')->setRut($user, '12.345.678-5');

        $profile = service('users')->publicProfile($user->id);

        $this->assertSame('María González', $profile['name']);
        $this->assertNull($profile['phone']);
        $this->assertNull($profile['email']);
        $encoded = json_encode($profile);
        $this->assertStringNotContainsString('12345678', $encoded);
        $this->assertStringNotContainsString('rut', strtolower($encoded));

        service('users')->updatePrivacy($user, ['display_name_mode' => 'first_initial', 'show_phone' => 1, 'show_commune' => 1]);
        $profile = service('users')->publicProfile($user->id);

        $this->assertSame('María G.', $profile['name']);
        $this->assertSame('+56912345678', $profile['phone']);
        $this->assertNull($profile['email']);
    }

    public function testAliasModeFallsBackToInitialWhenAliasIsEmpty(): void
    {
        $user = $this->makeUser(['first_name' => 'Pedro', 'last_name' => 'Araya']);

        service('users')->updatePrivacy($user, ['display_name_mode' => 'alias', 'alias' => '']);

        $this->assertSame('Pedro A.', service('users')->publicProfile($user->id)['name']);
    }

    public function testDataExportContainsOwnDataButNeverSecrets(): void
    {
        $user = $this->makeUser();
        service('users')->setRut($user, '12.345.678-5');
        $this->makeListing($user);

        $export = service('users')->exportData($user);
        $json   = json_encode($export, JSON_UNESCAPED_UNICODE);

        $this->assertNotEmpty($export);
        $this->assertStringContainsString($user->email, $json);
        $this->assertStringNotContainsString($user->password_hash, $json, 'La exportación jamás incluye el hash de contraseña.');
        $this->assertStringNotContainsString('rut_hash', $json);
        $this->assertStringNotContainsString('remember', strtolower($json));
    }

    public function testAccountDeletionNeedsPasswordAndCanBeCancelled(): void
    {
        $user = $this->makeUser(['password' => 'Clave-Segura-2026']);

        $this->assertFalse(service('users')->requestDeletion($user, 'incorrecta-123')['ok']);
        $this->assertSame('active', service('users')->find($user->id)->status);

        $this->assertTrue(service('users')->requestDeletion($user, 'Clave-Segura-2026')['ok']);
        $this->assertSame('pending_deletion', service('users')->find($user->id)->status);

        service('users')->cancelDeletion(service('users')->find($user->id));
        $this->assertSame('active', service('users')->find($user->id)->status);
    }

    public function testAnonymizationRemovesPersonalDataAndClosesListings(): void
    {
        $user    = $this->makeUser(['email' => 'borrar@example.test', 'first_name' => 'Borrar', 'last_name' => 'Persona']);
        $listing = $this->makeListing($user);
        service('users')->setRut($user, '12.345.678-5');

        service('users')->anonymize($user->id);

        $row = db_connect()->table('users')->where('id', $user->id)->get()->getRowArray();
        $this->assertSame('deleted', $row['status']);
        $this->assertStringNotContainsString('borrar@example.test', (string) $row['email']);
        $this->assertNotSame('Borrar', $row['first_name']);
        $this->assertNull($row['password_hash']);
        $this->assertEmpty($row['rut_enc']);
        $this->assertNotSame('published', service('listings')->find($listing->id)?->status ?? 'deleted');
    }

    public function testExpiredDeletionRequestsArePurgedAfterTheGracePeriod(): void
    {
        $old = $this->makeUser();
        $new = $this->makeUser();
        db_connect()->table('users')->where('id', $old->id)->update(['status' => 'pending_deletion', 'deletion_requested_at' => now_db(-20 * 86400)]);
        db_connect()->table('users')->where('id', $new->id)->update(['status' => 'pending_deletion', 'deletion_requested_at' => now_db(-2 * 86400)]);

        $this->assertSame(1, service('users')->purgeExpiredDeletions(15));
        $this->assertSame('deleted', db_connect()->table('users')->where('id', $old->id)->get()->getRow('status'));
        $this->assertSame('pending_deletion', service('users')->find($new->id)->status);
    }

    public function testRutHelperMaskUsedInUiNeverShowsFullNumber(): void
    {
        $this->assertStringNotContainsString('12.345', Rut::mask('12.345.678-5'));
    }
}
