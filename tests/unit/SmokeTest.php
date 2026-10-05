<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\AppTestCase;

final class SmokeTest extends AppTestCase
{
    public function testBaseDataIsSeeded(): void
    {
        $this->assertGreaterThan(100, count(service('geo')->communes()));
        $this->assertNotEmpty(service('categories')->tree());
        $this->assertSame('free', service('plans')->freePlan()->code);
        $this->assertTrue(service('permissions')->roleHas(service('permissions')->roleId('SUPER_ADMIN'), 'admin.access'));
    }

    public function testRegisterCreatesUserAndSendsEmails(): void
    {
        $user = service('users')->register([
            'first_name' => 'Sergio', 'last_name' => 'Campos', 'email' => 'Sergio@Example.Test',
            'phone' => '9 1234 5678', 'password' => 'Clave-Segura-2026',
        ]);

        $this->assertSame('sergio@example.test', $user->email);
        $this->assertSame('+56912345678', $user->phone);
        $this->assertNotSame('Clave-Segura-2026', $user->password_hash);
        $this->assertFalse($user->isEmailVerified());
        $templates = array_column(\App\Services\MailService::$sent, 'template');
        $this->assertContains('verify_email', $templates);
        $this->assertContains('welcome', $templates);
    }
}