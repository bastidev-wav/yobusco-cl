<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\Payment;
use App\Entities\User;
use App\Libraries\LocalUpload;
use App\Libraries\Rut;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

/**
 * Facturación por HTTP: datos del cliente, sus documentos, el panel de emisión y la descarga controlada de PDF.
 */
final class BillingHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'b1c2d3e4f5a60718293a4b5c6d7e8f90';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach (db_connect()->table('media_assets')->where('context', 'tax_document')->get()->getResultArray() as $row) {
            $asset = model(\App\Models\MediaAssetModel::class)->find((int) $row['id']);
            if ($asset !== null) {
                service('images')->deleteAsset($asset);
            }
        }
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function session(?User $user = null): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');   // el token CSRF de la petición anterior no debe sobrevivir entre tests
    }

    private function httpStatus(string $method, string $uri, array $params = []): int
    {
        try {
            return (int) $this->call($method, $uri, $params)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        } catch (SecurityException) {
            return 403;
        }
    }

    /** HTML tal como lo envía el servidor (TestResponse::getBody() lo re-serializa y pierde atributos como @click), con entidades decodificadas. */
    private function raw(TestResponse $response): string
    {
        return html_entity_decode((string) $response->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function submit(string $uri, array $params = []): TestResponse
    {
        return $this->call('post', $uri, $params + ['csrf_test_name' => self::CSRF]);
    }

    private function paid(User $user): Payment
    {
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');

        return service('payments')->find($payment->transaction_id);
    }

    private function issued(User $buyer, User $admin, int $folio = 501): \App\Entities\TaxDocument
    {
        $doc  = model(\App\Models\TaxDocumentModel::class)->where('payment_id', $this->paid($buyer)->id)->first();
        $path = tempnam(sys_get_temp_dir(), 'yb');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        $this->tempFiles[] = $path;

        $result = service('taxDocuments')->issue($doc->id, $folio, LocalUpload::fromPath($path, 'boleta.pdf'), $admin->id);
        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));

        return service('taxDocuments')->find($doc->id);
    }

    // ---------------------------------------------------------------- Cliente

    public function testBillingPageRequiresLogin(): void
    {
        $this->session();
        $response = $this->get('/cuenta/facturacion');

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('ingresar', (string) $response->getRedirectUrl());
    }

    public function testCustomerSeesTheFormAndOnlyTheirOwnDocuments(): void
    {
        $me    = $this->makeUser();
        $other = $this->makeUser();
        $admin = $this->makeUser([], 'ADMIN');
        $mine  = $this->issued($me, $admin, 11);
        $this->paid($me);                       // segundo pago: queda "En emisión"
        $theirs = $this->issued($other, $admin, 12);

        $this->session($me);
        $html = $this->raw($this->get('/cuenta/facturacion'));

        $this->assertStringContainsString('¿Boleta o factura?', $html);
        $this->assertStringContainsString('N° 11', $html);
        $this->assertStringNotContainsString('N° 12', $html, 'Los documentos de otros clientes no se ven.');
        $this->assertStringContainsString('En emisión', $html);
        $this->assertStringContainsString('/media/' . $this->pdfUuid($mine) . '/download', $html);
        $this->assertStringNotContainsString($this->pdfUuid($theirs), $html);
    }

    public function testCustomerCanSaveInvoiceDataAndGetsClearErrors(): void
    {
        $user = $this->makeUser();

        $this->session($user);
        $bad = $this->submit('/cuenta/facturacion', ['document_type' => 'factura', 'tax_id' => '1', 'legal_name' => '']);
        $this->assertTrue($bad->isRedirect());
        $this->assertNull(service('taxDocuments')->profile($user->id), 'Con datos inválidos no se guarda nada.');

        $this->session($user);
        $ok = $this->submit('/cuenta/facturacion', [
            'document_type' => 'factura', 'tax_id' => '76123456-' . Rut::dv(76123456), 'legal_name' => 'Mi Empresa SpA', 'activity' => 'Servicios de consultoría',
            'address' => 'Av. Apoquindo 3000', 'commune_id' => (string) $this->communeId('Las Condes'), 'email' => '',
        ]);

        $this->assertTrue($ok->isRedirect());
        $this->assertStringContainsString('/cuenta/facturacion', (string) $ok->getRedirectUrl());
        $this->assertSame('Mi Empresa SpA', service('taxDocuments')->profile($user->id)['legal_name']);
    }

    public function testBillingPostsNeedTheCsrfToken(): void
    {
        $this->session($this->makeUser());

        $this->assertSame(403, $this->httpStatus('post', '/cuenta/facturacion', ['document_type' => 'boleta']));
    }

    // ---------------------------------------------------------------- Panel de administración

    public function testBillingAdminPagesAreOnlyForStaffWithTheBillingPermission(): void
    {
        $buyer = $this->makeUser();
        $doc   = model(\App\Models\TaxDocumentModel::class)->where('payment_id', $this->paid($buyer)->id)->first();
        $urls  = ['/admin/documentos', '/admin/documentos/' . $doc->id, '/admin/documentos/exportar'];

        $this->session();
        foreach ($urls as $url) {
            $this->assertContains($this->httpStatus('get', $url), [302, 401, 403], 'Anónimo: ' . $url);
        }

        foreach (['USER', 'MODERATOR'] as $role) {
            $this->session($this->makeUser([], $role));
            foreach ($urls as $url) {
                $this->assertContains($this->httpStatus('get', $url), [302, 403], "{$role}: {$url}");
            }
        }

        $this->session($this->makeUser([], 'ADMIN'));
        foreach ($urls as $url) {
            $this->assertSame(200, $this->httpStatus('get', $url), 'Admin: ' . $url);
        }
    }

    public function testAdminListHighlightsPendingDocumentsAndSandboxPayments(): void
    {
        $this->paid($this->makeUser(['first_name' => 'Camila', 'last_name' => 'Rojas']));

        $this->session($this->makeUser([], 'ADMIN'));
        $html = $this->raw($this->get('/admin/documentos'));

        $this->assertStringContainsString('Por emitir', $html);
        $this->assertStringContainsString('Camila Rojas', $html);
        $this->assertStringContainsString('Pago de prueba', $html, 'Un pago de la pasarela sandbox no debe emitirse en el SII.');
    }

    public function testAdminDetailShowsCopyableDataAndAuditsTheView(): void
    {
        $buyer = $this->makeUser();
        service('taxDocuments')->saveProfile($buyer->id, ['document_type' => 'factura', 'tax_id' => '76123456-' . Rut::dv(76123456), 'legal_name' => 'Comercial Los Aromos SpA',
            'activity' => 'Venta de flores', 'address' => 'Av. Providencia 1234', 'commune_id' => (string) $this->communeId('Providencia'), 'email' => '']);
        $doc   = model(\App\Models\TaxDocumentModel::class)->where('payment_id', $this->paid($buyer)->id)->first();
        $admin = $this->makeUser([], 'ADMIN');

        $this->session($admin);
        $html = $this->raw($this->get('/admin/documentos/' . $doc->id));

        $this->assertStringContainsString('Datos para emitir en el SII', $html);
        $this->assertStringContainsString('76.123.456-' . Rut::dv(76123456), $html);
        $this->assertStringContainsString('Comercial Los Aromos SpA', $html);
        $this->assertStringContainsString('data-v="4193"', $html, 'Monto neto listo para copiar.');
        $this->assertStringContainsString('data-v="797"', $html, 'IVA listo para copiar.');
        $this->assertStringContainsString('Registrar emisión', $html);
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'tax_document_viewed', 'entity_id' => $doc->id])->countAllResults(), 'Ver el RUT del receptor queda auditado.');
    }

    public function testAdminCanVoidAPendingDocumentOverHttp(): void
    {
        $doc = model(\App\Models\TaxDocumentModel::class)->where('payment_id', $this->paid($this->makeUser())->id)->first();

        $this->session($this->makeUser([], 'ADMIN'));
        $this->submit('/admin/documentos/' . $doc->id . '/anular', ['reason' => 'Pago de prueba']);

        $this->assertSame('voided', service('taxDocuments')->find($doc->id)->status);
    }

    public function testExportDownloadsACsvFile(): void
    {
        $admin = $this->makeUser([], 'ADMIN');
        $this->issued($this->makeUser(), $admin, 321);

        $this->session($admin);
        $response = $this->get('/admin/documentos/exportar?desde=' . date('Y-m-01') . '&hasta=' . date('Y-m-d'));

        $this->assertStringContainsString('text/csv', $response->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment', $response->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('39;boleta;321;', $this->raw($response));
    }

    // ---------------------------------------------------------------- Descarga de PDF

    private function pdfUuid(\App\Entities\TaxDocument $doc): string
    {
        return (string) model(\App\Models\MediaAssetModel::class)->find($doc->media_asset_id)->uuid;
    }

    public function testPdfDownloadIsRestrictedToTheBuyerAndBillingStaff(): void
    {
        $buyer = $this->makeUser();
        $admin = $this->makeUser([], 'ADMIN');
        $url   = '/media/' . $this->pdfUuid($this->issued($buyer, $admin)) . '/download';

        $this->session($buyer);
        $own = $this->get($url);
        $this->assertSame(200, $own->response()->getStatusCode());
        $this->assertStringStartsWith('application/pdf', $own->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment', $own->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $this->raw($own));

        $this->session($admin);
        $this->assertSame(200, $this->httpStatus('get', $url), 'El equipo de facturación sí puede.');
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'tax_document_downloaded')->countAllResults(), 'Y queda auditado.');

        foreach ([null, $this->makeUser(), $this->makeUser([], 'MODERATOR')] as $who) {
            $this->session($who);
            $this->assertSame(404, $this->httpStatus('get', $url), 'Nadie más (ni siquiera moderadores): ' . ($who?->email ?? 'anónimo'));
        }
    }
}
