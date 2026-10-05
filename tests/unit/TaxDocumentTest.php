<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Entities\Payment;
use App\Entities\TaxDocument;
use App\Entities\User;
use App\Libraries\LocalUpload;
use App\Libraries\Rut;
use App\Models\CreditPackageModel;
use App\Services\MailService;
use Tests\Support\AppTestCase;

/**
 * Documentos tributarios (boleta, factura, nota de crédito): montos, creación automática por pago, perfil de
 * facturación, emisión asistida (folio + PDF), reembolsos, acceso a los PDF, exportación y privacidad.
 */
final class TaxDocumentTest extends AppTestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        // Los PDF subidos por los tests viven en disco: se borran antes de que la transacción se revierta.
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

    // ---------------------------------------------------------------- Ayudas

    private function paid(User $user, string $plan = 'plus'): Payment
    {
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find($plan))['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');

        return service('payments')->find($payment->transaction_id);
    }

    private function docFor(Payment $payment, string $kind = 'boleta'): ?TaxDocument
    {
        return model(\App\Models\TaxDocumentModel::class)->where(['payment_id' => $payment->id, 'kind' => $kind])->first();
    }

    private function staff(string $role = 'ADMIN'): User
    {
        return $this->makeUser([], $role);
    }

    private function pdf(string $name = 'boleta.pdf', string $content = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"): LocalUpload
    {
        $path = tempnam(sys_get_temp_dir(), 'yb');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return LocalUpload::fromPath($path, $name);
    }

    private function validRut(int $body = 76123456): string
    {
        return $body . '-' . Rut::dv($body);
    }

    /** @return array<string, string> */
    private function invoiceProfile(array $override = []): array
    {
        return $override + [
            'document_type' => 'factura', 'tax_id' => $this->validRut(), 'legal_name' => 'Comercial Los Aromos SpA', 'activity' => 'Venta al por menor de flores',
            'address' => 'Av. Providencia 1234, of. 56', 'commune_id' => (string) $this->communeId('Providencia'), 'email' => 'facturas@losaromos.test',
        ];
    }

    // ---------------------------------------------------------------- Montos

    public function testVatSplitMatchesTheSiiRoundingRuleForEveryAmount(): void
    {
        $service = service('taxDocuments');
        $rate    = $service->vatRate();
        $exact   = 0;

        for ($gross = 1; $gross <= 30000; $gross++) {
            $s = $service->splitVat($gross);

            $this->assertSame($s['net'] + $s['vat'], $s['total'], "bruto {$gross}");
            $this->assertSame((int) round($s['net'] * $rate), $s['vat'], "El IVA de {$gross} debe ser round(neto × tasa), como lo valida el SII.");
            $this->assertLessThanOrEqual(1, abs($s['total'] - $gross), "bruto {$gross}");

            if ($s['exact']) {
                $this->assertSame($gross, $s['total']);
                $exact++;
            }
        }

        $this->assertGreaterThan(24000, $exact, 'La gran mayoría de los montos tiene un neto que cuadra exacto.');
    }

    public function testEveryPlanAndCreditPackagePriceSplitsExactly(): void
    {
        $service = service('taxDocuments');
        $prices  = array_map(static fn ($p): int => (int) $p->price_monthly, array_filter(service('plans')->all(), static fn ($p): bool => ! $p->isFree() && ! $p->is_custom_price));
        $prices  = [...$prices, ...array_map(static fn (array $r): int => (int) $r['price_clp'], model(CreditPackageModel::class)->findAll())];

        $this->assertNotEmpty($prices);
        foreach ($prices as $price) {
            $this->assertTrue($service->splitVat($price)['exact'], "El precio \${$price} debe separarse en neto + IVA sin diferencias.");
        }

        $this->assertSame(['net' => 4193, 'vat' => 797, 'total' => 4990, 'exact' => true], $service->splitVat(4990));
    }

    // ---------------------------------------------------------------- Creación por pago

    public function testAConfirmedPaymentCreatesAPendingBoletaWithTheVatBreakdown(): void
    {
        $user    = $this->makeUser(['first_name' => 'Ana', 'last_name' => 'Pérez']);
        $payment = $this->paid($user);

        $doc = $this->docFor($payment);

        $this->assertNotNull($doc);
        $this->assertSame('boleta', $doc->kind);
        $this->assertSame(39, $doc->dte_code);
        $this->assertSame('pending', $doc->status);
        $this->assertSame((int) $payment->amount, $doc->total_amount);
        $this->assertSame($doc->total_amount, $doc->net_amount + $doc->vat_amount);
        $this->assertSame($user->email, $doc->raw('buyer_email'));
        $this->assertNull($doc->raw('buyer_tax_id_encrypted'), 'La boleta no lleva RUT del receptor.');
        $this->assertStringContainsString('Plus', (string) $doc->description);
        $this->assertLessThanOrEqual(80, mb_strlen((string) $doc->description), 'El nombre del ítem de un DTE admite 80 caracteres.');
    }

    public function testFailedOrPendingPaymentsNeverCreateDocuments(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['payment'];
        $this->assertNull(service('taxDocuments')->requestForPayment($payment), 'Pendiente de pago: no hay documento.');

        service('payments')->settle($payment->transaction_id, 'failed');
        $this->assertNull($this->docFor($payment));
        $this->assertSame(0, model(\App\Models\TaxDocumentModel::class)->countAllResults());
    }

    public function testDocumentCreationIsIdempotent(): void
    {
        $payment = $this->paid($this->makeUser());

        service('taxDocuments')->requestForPayment($payment);
        service('payments')->settle($payment->transaction_id, 'paid');   // notificación repetida del proveedor
        service('taxDocuments')->requestForPayment($payment);

        $this->assertSame(1, model(\App\Models\TaxDocumentModel::class)->where('payment_id', $payment->id)->countAllResults());
    }

    public function testFacturaIsUsedWhenTheCustomerHasACompleteInvoiceProfile(): void
    {
        $user = $this->makeUser();
        $this->assertTrue(service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile())['ok']);

        $doc = $this->docFor($this->paid($user, 'pro'), 'factura');

        $this->assertNotNull($doc);
        $this->assertSame(33, $doc->dte_code);
        $this->assertSame('Comercial Los Aromos SpA', $doc->raw('buyer_name'));
        $this->assertSame('Providencia', $doc->raw('buyer_commune'));
        $this->assertSame('facturas@losaromos.test', $doc->raw('buyer_email'));
        $this->assertSame(9990, $doc->total_amount);
        $this->assertSame(8395 + 1595, $doc->net_amount + $doc->vat_amount);
        $this->assertSame(Rut::format($this->validRut()), service('taxDocuments')->buyerRut($doc));
    }

    public function testTheRutIsNeverStoredInClearText(): void
    {
        $user = $this->makeUser();
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());
        $doc = $this->docFor($this->paid($user), 'factura');

        $profileRow = db_connect()->table('billing_profiles')->where('user_id', $user->id)->get()->getRowArray();
        foreach ([$profileRow['tax_id_encrypted'], $doc->raw('buyer_tax_id_encrypted')] as $stored) {
            $this->assertNotEmpty($stored);
            $this->assertStringNotContainsString('76123456', (string) $stored);
        }
    }

    public function testAnIncompleteInvoiceProfileFallsBackToBoleta(): void
    {
        $user = $this->makeUser();
        db_connect()->table('billing_profiles')->insert(['user_id' => $user->id, 'document_type' => 'factura', 'legal_name' => 'Sin RUT ni giro', 'created_at' => now_db(), 'updated_at' => now_db()]);

        $payment = $this->paid($user);

        $this->assertNull($this->docFor($payment, 'factura'));
        $this->assertNotNull($this->docFor($payment, 'boleta'), 'Sin los datos que exige una factura se emite boleta.');
    }

    public function testBuyerDataIsFrozenAtPaymentTime(): void
    {
        $user = $this->makeUser();
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());
        $doc = $this->docFor($this->paid($user), 'factura');

        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile(['legal_name' => 'Otra Razón Social SpA']));

        $this->assertSame('Comercial Los Aromos SpA', service('taxDocuments')->find($doc->id)->raw('buyer_name'));
    }

    public function testTheSettingCanTurnDocumentCreationOffAndBackfillCatchesUp(): void
    {
        service('settings')->set('tax.enabled', false);
        $payment = $this->paid($this->makeUser());

        $this->assertNull($this->docFor($payment));
        $this->assertSame(0, service('taxDocuments')->backfill());

        service('settings')->set('tax.enabled', true);
        $this->assertSame(1, service('taxDocuments')->backfill(), 'El mantenimiento crea lo que faltó.');
        $this->assertSame(0, service('taxDocuments')->backfill(), 'Y no lo repite.');
        $this->assertNotNull($this->docFor($payment));
    }

    // ---------------------------------------------------------------- Perfil de facturación

    public function testInvoiceProfileFieldsAreValidated(): void
    {
        $user = $this->makeUser();

        $bad = service('taxDocuments')->saveProfile($user->id, ['document_type' => 'factura', 'tax_id' => '11.111.111-2', 'legal_name' => 'A', 'activity' => '', 'address' => 'x', 'commune_id' => '0', 'email' => 'no-es-correo']);

        $this->assertFalse($bad['ok']);
        $this->assertEqualsCanonicalizing(['tax_id', 'legal_name', 'activity', 'address', 'commune_id', 'email'], array_keys($bad['errors']));
        $this->assertNull(service('taxDocuments')->profile($user->id), 'Con errores no se guarda nada.');
    }

    public function testChoosingBoletaKeepsTheSavedInvoiceData(): void
    {
        $user = $this->makeUser();
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());

        $this->assertTrue(service('taxDocuments')->saveProfile($user->id, ['document_type' => 'boleta'])['ok']);

        $profile = service('taxDocuments')->profile($user->id);
        $this->assertSame('boleta', $profile['document_type']);
        $this->assertSame('Comercial Los Aromos SpA', $profile['legal_name'], 'Volver a boleta no borra los datos de factura.');
        $this->assertNotNull($this->docFor($this->paid($user), 'boleta'));
    }

    public function testProfileTextIsStrippedOfMarkup(): void
    {
        $user = $this->makeUser();
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile(['legal_name' => '<script>alert(1)</script>Mi Empresa SpA']));

        $this->assertStringNotContainsString('<script>', (string) service('taxDocuments')->profile($user->id)['legal_name']);
    }

    public function testAPendingBoletaCanBeRebuiltAsFacturaWhenTheCustomerAsksAfterPaying(): void
    {
        $user  = $this->makeUser();
        $admin = $this->staff();
        $doc   = $this->docFor($this->paid($user, 'pro'));
        $this->assertSame('boleta', $doc->kind);

        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());
        $this->assertTrue(service('taxDocuments')->refresh($doc->id, $admin->id));

        $rebuilt = service('taxDocuments')->find($doc->id);
        $this->assertSame(['factura', 33, 9990, 8395, 1595], [$rebuilt->kind, $rebuilt->dte_code, $rebuilt->total_amount, $rebuilt->net_amount, $rebuilt->vat_amount]);
        $this->assertSame('Comercial Los Aromos SpA', $rebuilt->raw('buyer_name'));
        $this->assertSame('pending', $rebuilt->status);
        $this->assertSame(1, model(\App\Models\TaxDocumentModel::class)->where('payment_id', $doc->payment_id)->countAllResults(), 'Sigue habiendo un solo documento para el pago.');
    }

    public function testRefreshIsOnlyForBillingStaffAndPendingDocuments(): void
    {
        $user  = $this->makeUser();
        $admin = $this->staff();
        $doc   = $this->docFor($this->paid($user));

        $this->assertFalse(service('taxDocuments')->refresh($doc->id, $this->staff('MODERATOR')->id), 'Un moderador no puede.');

        service('taxDocuments')->issue($doc->id, 90, $this->pdf(), $admin->id);
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());
        $this->assertFalse(service('taxDocuments')->refresh($doc->id, $admin->id), 'Lo ya emitido no se modifica.');
        $this->assertSame('boleta', service('taxDocuments')->find($doc->id)->kind);
    }
    // ---------------------------------------------------------------- Reembolsos

    public function testRefundBeforeIssuingVoidsTheDocument(): void
    {
        $user    = $this->makeUser();
        $payment = $this->paid($user);

        service('payments')->refund($payment, $this->staff()->id, 'Cliente lo pidió');

        $doc = $this->docFor($payment);
        $this->assertSame('voided', $doc->status);
        $this->assertNull($this->docFor($payment, 'nota_credito'), 'Lo que nunca se emitió no necesita nota de crédito.');
    }

    public function testRefundAfterIssuingCreatesACreditNoteForTheSameAmounts(): void
    {
        $user    = $this->makeUser();
        $admin   = $this->staff();
        $payment = $this->paid($user);
        $doc     = $this->docFor($payment);
        $this->assertTrue(service('taxDocuments')->issue($doc->id, 1001, $this->pdf(), $admin->id)['ok']);

        service('payments')->refund(service('payments')->find($payment->transaction_id), $admin->id, 'Cobro duplicado');
        service('taxDocuments')->onRefund(service('payments')->find($payment->transaction_id), 'otra vez');   // no duplica

        $note = $this->docFor($payment, 'nota_credito');
        $this->assertNotNull($note);
        $this->assertSame(61, $note->dte_code);
        $this->assertSame('pending', $note->status);
        $this->assertSame($doc->id, $note->reference_id);
        $this->assertSame([$doc->net_amount, $doc->vat_amount, $doc->total_amount], [$note->net_amount, $note->vat_amount, $note->total_amount]);
        $this->assertStringContainsString('1001', (string) $note->description);
        $this->assertSame(1, model(\App\Models\TaxDocumentModel::class)->where(['payment_id' => $payment->id, 'kind' => 'nota_credito'])->countAllResults());
    }

    // ---------------------------------------------------------------- Emisión asistida

    public function testIssuingRegistersFolioAndPdfAndNotifiesTheBuyer(): void
    {
        $user    = $this->makeUser(['email' => 'cliente@example.test']);
        $admin   = $this->staff();
        $doc     = $this->docFor($this->paid($user));
        MailService::$sent = [];

        $result = service('taxDocuments')->issue($doc->id, 4521, $this->pdf(), $admin->id);

        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));
        $issued = service('taxDocuments')->find($doc->id);
        $this->assertSame('issued', $issued->status);
        $this->assertSame(4521, $issued->folio);
        $this->assertSame($admin->id, $issued->issued_by);
        $this->assertNotNull($issued->issued_at);

        $asset = model(\App\Models\MediaAssetModel::class)->find($issued->media_asset_id);
        $this->assertSame('tax_document', $asset->context);
        $this->assertSame('application/pdf', $asset->mime);

        $this->assertCount(1, MailService::$sent);
        $this->assertSame('cliente@example.test', MailService::$sent[0]['to']);
        $this->assertSame('tax_document', MailService::$sent[0]['template']);
        $this->assertSame(1, db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'payment'])->like('title', 'N° 4521')->countAllResults());
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'tax_document_issued', 'entity_id' => $doc->id])->countAllResults());
    }

    public function testOnlyBillingStaffCanIssueOrVoid(): void
    {
        $doc = $this->docFor($this->paid($this->makeUser()));

        foreach (['USER', 'MODERATOR'] as $role) {
            $someone = $this->makeUser([], $role);
            $this->assertFalse(service('taxDocuments')->issue($doc->id, 1, $this->pdf(), $someone->id)['ok'], $role);
            $this->assertFalse(service('taxDocuments')->void($doc->id, 'No corresponde', $someone->id), $role);
        }

        $this->assertSame('pending', service('taxDocuments')->find($doc->id)->status);
        $this->assertTrue(service('permissions')->roleHas(service('permissions')->roleId('ADMIN'), 'billing.manage'));
        $this->assertTrue(service('permissions')->roleHas(service('permissions')->roleId('SUPER_ADMIN'), 'billing.manage'));
        $this->assertFalse(service('permissions')->roleHas(service('permissions')->roleId('MODERATOR'), 'billing.manage'));
    }

    public function testIssueRejectsBadFoliosFilesAndRepeatedSubmissions(): void
    {
        $admin = $this->staff();
        $one   = $this->docFor($this->paid($this->makeUser()));
        $two   = $this->docFor($this->paid($this->makeUser()));
        $taxes = service('taxDocuments');

        $this->assertFalse($taxes->issue($one->id, 0, $this->pdf(), $admin->id)['ok'], 'Folio 0');
        $this->assertFalse($taxes->issue($one->id, 5, null, $admin->id)['ok'], 'Sin PDF');
        $this->assertFalse($taxes->issue($one->id, 5, $this->pdf('boleta.pdf', 'esto no es un pdf'), $admin->id)['ok'], 'Contenido que no es PDF');
        $this->assertFalse($taxes->issue($one->id, 5, $this->pdf('boleta.txt'), $admin->id)['ok'], 'Extensión que no es PDF');
        $this->assertSame('pending', $taxes->find($one->id)->status, 'Los intentos fallidos no cambian nada.');

        $this->assertTrue($taxes->issue($one->id, 77, $this->pdf(), $admin->id)['ok']);
        $this->assertFalse($taxes->issue($one->id, 78, $this->pdf(), $admin->id)['ok'], 'Ya no está pendiente.');
        $this->assertFalse($taxes->issue($two->id, 77, $this->pdf(), $admin->id)['ok'], 'El folio 77 de boletas ya existe.');
        $this->assertTrue($taxes->issue($two->id, 78, $this->pdf(), $admin->id)['ok']);
    }

    public function testTheSameFolioIsAllowedForDifferentDocumentTypes(): void
    {
        $admin   = $this->staff();
        $buyer   = $this->makeUser();
        $boleta  = $this->docFor($this->paid($this->makeUser()));
        service('taxDocuments')->saveProfile($buyer->id, $this->invoiceProfile());
        $factura = $this->docFor($this->paid($buyer), 'factura');

        $this->assertTrue(service('taxDocuments')->issue($boleta->id, 10, $this->pdf(), $admin->id)['ok']);
        $this->assertTrue(service('taxDocuments')->issue($factura->id, 10, $this->pdf(), $admin->id)['ok'], 'Cada tipo de documento tiene su propia numeración.');
    }

    public function testVoidingNeedsAReasonAndAPendingDocument(): void
    {
        $admin = $this->staff();
        $doc   = $this->docFor($this->paid($this->makeUser()));
        $taxes = service('taxDocuments');

        $this->assertFalse($taxes->void($doc->id, 'ok', $admin->id), 'Motivo demasiado corto');
        $this->assertTrue($taxes->void($doc->id, 'Pago de prueba', $admin->id));
        $this->assertSame('voided', $taxes->find($doc->id)->status);
        $this->assertFalse($taxes->void($doc->id, 'Pago de prueba', $admin->id), 'Ya está anulado');
        $this->assertFalse($taxes->issue($doc->id, 9, $this->pdf(), $admin->id)['ok'], 'Un documento anulado no se emite');
    }

    // ---------------------------------------------------------------- Acceso a los PDF

    public function testOnlyTheBuyerAndBillingStaffCanDownloadAnIssuedPdf(): void
    {
        $buyer = $this->makeUser();
        $admin = $this->staff();
        $doc   = $this->docFor($this->paid($buyer));
        service('taxDocuments')->issue($doc->id, 1, $this->pdf(), $admin->id);
        $assetId = service('taxDocuments')->find($doc->id)->media_asset_id;
        $taxes   = service('taxDocuments');

        $this->assertSame('owner', $taxes->downloadAccess($assetId, $buyer->id));
        $this->assertSame('staff', $taxes->downloadAccess($assetId, $admin->id));
        $this->assertNull($taxes->downloadAccess($assetId, $this->makeUser()->id), 'Otro cliente');
        $this->assertNull($taxes->downloadAccess($assetId, $this->staff('MODERATOR')->id), 'Poder moderar imágenes no da acceso a las facturas');
        $this->assertNull($taxes->downloadAccess($assetId, null), 'Anónimo');
    }

    // ---------------------------------------------------------------- Exportación para el contador

    public function testCsvExportListsIssuedDocumentsAndIsSafeForSpreadsheets(): void
    {
        $admin = $this->staff();
        $buyer = $this->makeUser();
        service('taxDocuments')->saveProfile($buyer->id, $this->invoiceProfile(['legal_name' => '=HYPERLINK("http://malo.test")']));
        $factura = $this->docFor($this->paid($buyer), 'factura');
        $boleta  = $this->docFor($this->paid($this->makeUser()));
        $pendingPayment = $this->paid($this->makeUser());
        service('taxDocuments')->issue($factura->id, 200, $this->pdf(), $admin->id);
        service('taxDocuments')->issue($boleta->id, 300, $this->pdf(), $admin->id);

        $csv = service('taxDocuments')->exportCsv(date('Y-m-01'), date('Y-m-d'), $admin->id);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM UTF-8 para que Excel respete las tildes.');
        $this->assertStringContainsString('"Código SII";Tipo;Folio', $csv);
        $this->assertStringContainsString('33;factura;200;', $csv);
        $this->assertStringContainsString('39;boleta;300;', $csv);
        $this->assertStringContainsString(Rut::format($this->validRut()), $csv);
        $this->assertStringContainsString('66.666.666-6', $csv, 'La boleta sin receptor usa el RUT genérico del SII.');
        $this->assertStringNotContainsString(';=HYPERLINK', $csv, 'Un texto que empieza con = se neutraliza.');
        $this->assertStringNotContainsString($pendingPayment->transaction_id, $csv, 'Lo pendiente no se exporta.');
        $this->assertCount(3, array_filter(explode("\n", trim($csv))), 'Cabecera + 2 documentos emitidos (el pendiente no va).');
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'tax_documents_exported')->countAllResults());
    }

    // ---------------------------------------------------------------- Privacidad

    public function testPersonalDataExportIncludesBillingDataAndAnonymizationKeepsLegalRecords(): void
    {
        $user = $this->makeUser();
        service('taxDocuments')->saveProfile($user->id, $this->invoiceProfile());
        $doc = $this->docFor($this->paid($user), 'factura');

        $export = service('users')->exportData($user);
        $this->assertSame(Rut::format($this->validRut()), $export['datos_facturacion']['perfil']['rut']);
        $this->assertSame('Comercial Los Aromos SpA', $export['datos_facturacion']['documentos'][0]['receptor']);

        service('users')->anonymize($user->id);

        $this->assertNull(service('taxDocuments')->profile($user->id), 'Los datos de facturación se borran.');
        $kept = service('taxDocuments')->find($doc->id);
        $this->assertNotNull($kept, 'El documento tributario se conserva por obligación legal.');
        $this->assertSame('Comercial Los Aromos SpA', $kept->raw('buyer_name'));
        $this->assertNull($kept->raw('buyer_email'), 'Pero sin el correo de contacto.');
    }
}
