<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Facturación: datos de facturación del cliente y documentos tributarios (boleta, factura, nota de crédito).
 * Aditiva: no toca ninguna tabla existente.
 */
class CreateTaxDocumentTables extends YoMigration
{
    protected function tableList(): array
    {
        return ['billing_profiles', 'tax_documents'];
    }

    public function up(): void
    {
        // Lo que el cliente quiere que figure en su documento (se "congela" en cada documento al crearlo).
        $this->make('billing_profiles', static function (Blueprint $t): void {
            $t->foreignId('user_id', 'users');
            $t->primary('user_id');
            $t->enum('document_type', ['boleta', 'factura'], 'boleta');
            $t->text('tax_id_encrypted');                       // RUT cifrado (igual que el RUT de la cuenta)
            $t->string('legal_name', 160, true);
            $t->string('activity', 120, true);                  // giro
            $t->string('address', 200, true);
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->string('email', 190, true);                     // correo donde avisar el documento
            $t->timestamps();
        });

        $this->make('tax_documents', static function (Blueprint $t): void {
            $t->id();
            $t->uuid();
            $t->foreignId('payment_id', 'payments', false, 'RESTRICT');
            $t->foreignId('user_id', 'users', false, 'RESTRICT');
            $t->enum('kind', ['boleta', 'factura', 'nota_credito'], 'boleta');
            $t->smallInt('dte_code');                           // código SII: 33 factura, 39 boleta, 61 nota de crédito
            $t->enum('status', ['pending', 'issued', 'voided'], 'pending');
            $t->int('folio', true, true);                       // número entregado por el SII al emitir
            $t->int('net_amount');
            $t->int('vat_amount');
            $t->int('total_amount');
            $t->decimal('vat_rate', 5, 2, false, 19);
            $t->string('description', 255);
            // Datos del receptor tal como estaban al momento del pago (no cambian si el cliente edita su perfil después).
            $t->string('buyer_name', 160, true);
            $t->text('buyer_tax_id_encrypted');
            $t->string('buyer_activity', 120, true);
            $t->string('buyer_address', 200, true);
            $t->string('buyer_commune', 100, true);
            $t->string('buyer_email', 190, true);
            $t->foreignId('reference_id', 'tax_documents', true, 'SET NULL');   // la nota de crédito apunta al documento que anula
            $t->string('reason', 255, true);
            $t->foreignId('media_asset_id', 'media_assets', true, 'SET NULL'); // PDF emitido
            $t->dateTime('issued_at');
            $t->foreignId('issued_by', 'users', true, 'SET NULL');
            $t->dateTime('voided_at');
            $t->timestamps();
            $t->unique('payment_id', 'dte_code');               // un documento de cada tipo por pago
            $t->unique('dte_code', 'folio');                    // el SII no repite folios
            $t->index('status', 'created_at');
            $t->index('user_id', 'created_at');
        });
    }
}
