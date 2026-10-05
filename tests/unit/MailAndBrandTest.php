<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MailService;
use Tests\Support\AppTestCase;

/**
 * Correos transaccionales (todas las plantillas) y logo de la marca (claro/oscuro, aislamiento de componentes).
 */
final class MailAndBrandTest extends AppTestCase
{
    /** Datos que el sistema entrega a las plantillas (uno por variable que usan). */
    private function sample(array $override = []): array
    {
        return $override + [
            'name' => 'Ana', 'title' => 'Título de prueba', 'message' => 'Mensaje de prueba', 'url' => 'https://yobusco.test/cuenta',
            'minutes' => 60, 'hours' => 48, 'concept' => 'Plan Plus (mensual)', 'amount' => '$4.990', 'transaction_id' => 'YB-TEST-0001',
        ];
    }

    public function testEveryEmailTemplateRendersWithTheBrandLayout(): void
    {
        foreach (MailService::TEMPLATES as $template => $subject) {
            $html = service('mail')->render($template, $this->sample(), $subject);

            $this->assertStringContainsString('<title>' . esc($subject) . '</title>', $html, $template);
            $this->assertStringContainsString('Ana', $html, $template . ' debe personalizarse con el nombre');
            $this->assertStringContainsString('Busca. Publica. Encuentra.', $html, $template);
            // El aviso de cambio de contraseña no lleva botón: enlaza directo a recuperar la cuenta.
            $this->assertStringContainsString($template === 'password_changed' ? '/recuperar' : 'https://yobusco.test/cuenta', $html, $template . ' debe enlazar a su acción');
        }
    }

    public function testEveryTemplateInTheCatalogHasAViewAndViceVersa(): void
    {
        $views = array_map(static fn (string $f): string => basename($f, '.php'), glob(APPPATH . 'Views/emails/*.php') ?: []);
        $views = array_values(array_filter($views, static fn (string $n): bool => ! str_starts_with($n, '_') && $n !== 'layout'));

        $this->assertEqualsCanonicalizing(array_keys(MailService::TEMPLATES), $views);
    }

    public function testEmailLogoIsAnAbsolutePngUrlSoMailClientsCanLoadIt(): void
    {
        $html = service('mail')->render('welcome', $this->sample(), 'Bienvenido');

        $this->assertMatchesRegularExpression('#<img src="https?://[^"]+/assets/img/brand/logo-main\.png"#', $html);
        $this->assertFileExists(FCPATH . 'assets/img/brand/logo-main.png');
    }

    public function testUserSuppliedTextIsEscapedInEmails(): void
    {
        $evil = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        foreach (['welcome', 'new_message', 'notification', 'payment_receipt'] as $template) {
            $html = service('mail')->render($template, $this->sample(['name' => $evil, 'message' => $evil, 'title' => $evil, 'concept' => $evil]), 'Asunto');

            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, $template);
            $this->assertStringNotContainsString('<img src=x', $html, $template);
        }
    }

    public function testSendingQueuesAndDeliversThroughTheConfiguredDriver(): void
    {
        MailService::$sent = [];

        service('mail')->send('ana@example.test', 'password_reset', $this->sample());

        $this->assertCount(1, MailService::$sent);
        $this->assertSame('ana@example.test', MailService::$sent[0]['to']);
        $this->assertSame(MailService::TEMPLATES['password_reset'], MailService::$sent[0]['subject']);
    }

    // ---------------------------------------------------------------- Logo

    public function testLogoRendersALightAndADarkImageSwitchedByTheThemeClass(): void
    {
        $html = component('logo');

        $this->assertStringContainsString('logo-main.png', $html);
        $this->assertStringContainsString('logo-main-dark.png', $html);
        $this->assertStringContainsString('dark:hidden', $html, 'La versión clara se oculta en modo oscuro.');
        $this->assertStringContainsString('hidden dark:block', $html, 'La versión oscura solo se muestra en modo oscuro.');
        $this->assertSame(1, substr_count($html, 'alt="YoBusco.cl"'), 'Solo una de las dos imágenes se anuncia a lectores de pantalla.');
    }

    public function testFullLogoVariantAndCustomClassesAreHonored(): void
    {
        $html = component('logo', ['variant' => 'full', 'class' => 'h-16 w-auto']);

        $this->assertStringContainsString('/logo.png', $html);
        $this->assertStringContainsString('/logo-dark.png', $html);
        $this->assertStringContainsString('h-16 w-auto dark:hidden', $html);
    }

    public function testAnAdminCustomLogoReplacesBothVariants(): void
    {
        service('settings')->set('site.logo_url', 'https://cdn.example.test/mi-logo.png');

        $html = component('logo');

        $this->assertSame(1, substr_count($html, '<img'), 'Un logo propio es un solo archivo para ambos temas.');
        $this->assertStringContainsString('https://cdn.example.test/mi-logo.png', $html);
        $this->assertStringNotContainsString('dark:hidden', $html);
    }

    public function testBrandAssetsExistAsPngWithTransparency(): void
    {
        foreach (['logo.png', 'logo-dark.png', 'logo-main.png', 'logo-main-dark.png', 'mark.png', 'icon-192.png', 'apple-touch-icon.png', 'favicon-32.png', 'og-default.png'] as $file) {
            $path = FCPATH . 'assets/img/brand/' . $file;
            $this->assertFileExists($path, $file);
            $this->assertSame('image/png', mime_content_type($path), $file);
        }

        foreach (['logo.png', 'logo-dark.png', 'logo-main.png', 'logo-main-dark.png', 'mark.png'] as $file) {
            $image = imagecreatefrompng(FCPATH . 'assets/img/brand/' . $file);
            $this->assertSame(127, (imagecolorat($image, 0, 0) >> 24) & 0x7F, $file . ' debe tener fondo transparente en la esquina.');
        }
    }

    /** Regresión: las variables de la página ($type, $value, $error…) no deben filtrarse a los componentes. */
    public function testComponentsDoNotInheritVariablesFromTheCallingView(): void
    {
        // Lo que dejaría una vista de página que comparte datos con el renderizador global.
        \Config\Services::renderer()->setData(['type' => \App\Enums\ListingType::PRODUCT, 'value' => 'DATO-DE-LA-PAGINA', 'error' => 'ERROR-AJENO', 'label' => 'ETIQUETA-AJENA'], 'raw');

        $html = component('input', ['name' => 'correo', 'label' => 'Correo']);

        $this->assertStringContainsString('type="text"', $html, 'El tipo por defecto no lo decide la página que llama.');
        $this->assertStringNotContainsString('DATO-DE-LA-PAGINA', $html);
        $this->assertStringNotContainsString('ERROR-AJENO', $html);
        $this->assertStringNotContainsString('ETIQUETA-AJENA', $html);
    }
}
