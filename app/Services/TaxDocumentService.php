<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Payment;
use App\Entities\TaxDocument;
use App\Libraries\Rut;
use App\Libraries\Text;
use App\Models\BillingProfileModel;
use App\Models\TaxDocumentModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Payments;
use Throwable;

/**
 * Documentos tributarios (boleta, factura y nota de crédito electrónicas) asociados a cada pago.
 *
 * Flujo actual (sin proveedor externo, "emisión asistida"):
 *   1. Un pago confirmado crea un documento `pending` con todos los datos listos (neto, IVA, receptor).
 *   2. Una persona del equipo lo emite en el sistema gratuito del SII y registra aquí folio + PDF (`issue`).
 *   3. El cliente recibe el aviso y descarga su documento desde Cuenta > Facturación.
 *   4. Un reembolso anula el documento pendiente o genera una nota de crédito pendiente (`onRefund`).
 *
 * Ver docs/FACTURACION.md (incluye cómo automatizar la emisión con software propio más adelante).
 */
class TaxDocumentService
{
    /** Códigos de documento del SII. */
    public const DTE_CODES = ['factura' => 33, 'boleta' => 39, 'nota_credito' => 61];

    /** El nombre de un ítem en un DTE admite hasta 80 caracteres. */
    private const ITEM_NAME_MAX = 80;

    // ------------------------------------------------------------------
    // Configuración y montos
    // ------------------------------------------------------------------

    public function enabled(): bool
    {
        return service('settings')->bool('tax.enabled', true);
    }

    public function vatRate(): float
    {
        return config(Payments::class)->vatRate;
    }

    /**
     * Separa un precio con IVA incluido en neto + IVA. Busca el neto para el que `neto + round(neto × tasa)` da
     * exactamente el precio pagado (así el documento coincide con el cobro y el SII acepta el cálculo del IVA).
     * Si no existe ese neto (ocurre en ~1 de cada 6 montos), devuelve el más cercano y `exact = false`.
     *
     * @return array{net: int, vat: int, total: int, exact: bool}
     */
    public function splitVat(int $gross, ?float $rate = null): array
    {
        $rate   ??= $this->vatRate();
        $approx   = (int) round($gross / (1 + $rate));

        foreach ([0, -1, 1, -2, 2] as $delta) {
            $net = $approx + $delta;
            $vat = (int) round($net * $rate);

            if ($net >= 0 && $net + $vat === $gross) {
                return ['net' => $net, 'vat' => $vat, 'total' => $gross, 'exact' => true];
            }
        }

        $vat = (int) round($approx * $rate);

        return ['net' => $approx, 'vat' => $vat, 'total' => $approx + $vat, 'exact' => false];
    }

    // ------------------------------------------------------------------
    // Datos de facturación del cliente
    // ------------------------------------------------------------------

    /**
     * Perfil de facturación con el RUT descifrado (solo para mostrárselo a su dueño).
     *
     * @return array<string, mixed>|null
     */
    public function profile(int $userId): ?array
    {
        $row = model(BillingProfileModel::class)->find($userId);
        if ($row === null) {
            return null;
        }

        $row['tax_id'] = service('rutVault')->decrypt($row['tax_id_encrypted'] ?? null);

        return $row;
    }

    /**
     * @param array<string, mixed> $input document_type, tax_id, legal_name, activity, address, commune_id, email
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function saveProfile(int $userId, array $input): array
    {
        $type = ($input['document_type'] ?? 'boleta') === 'factura' ? 'factura' : 'boleta';
        $model = model(BillingProfileModel::class);

        // Con boleta no se necesita ningún dato: solo se recuerda la preferencia (y se conservan los datos de factura).
        if ($type === 'boleta') {
            $model->upsert(['user_id' => $userId], ['document_type' => 'boleta']);

            return ['ok' => true, 'errors' => []];
        }

        $errors = [];
        $clean  = static fn (string $key, int $max): string => mb_substr(trim(strip_tags((string) ($input[$key] ?? ''))), 0, $max);

        $rut = Rut::normalize((string) ($input['tax_id'] ?? ''));
        if ($rut === null) {
            $errors['tax_id'] = 'Ingresa un RUT válido (por ejemplo 76.123.456-7).';
        }

        $legalName = $clean('legal_name', 160);
        if (mb_strlen($legalName) < 3) {
            $errors['legal_name'] = 'Ingresa la razón social o el nombre completo.';
        }

        $activity = $clean('activity', 120);
        if (mb_strlen($activity) < 3) {
            $errors['activity'] = 'Ingresa el giro (actividad económica).';
        }

        $address = $clean('address', 200);
        if (mb_strlen($address) < 5) {
            $errors['address'] = 'Ingresa la dirección.';
        }

        $communeId = (int) ($input['commune_id'] ?? 0);
        if (service('geo')->commune($communeId) === null) {
            $errors['commune_id'] = 'Elige la comuna.';
        }

        $email = $clean('email', 190);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Ingresa un correo válido o déjalo vacío para usar el de tu cuenta.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $model->upsert(['user_id' => $userId], [
            'document_type'    => 'factura',
            'tax_id_encrypted' => service('rutVault')->encrypt((string) $rut),
            'legal_name'       => $legalName,
            'activity'         => $activity,
            'address'          => $address,
            'commune_id'       => $communeId,
            'email'            => $email !== '' ? $email : null,
        ]);

        return ['ok' => true, 'errors' => []];
    }

    /** ¿El perfil tiene todo lo que exige una factura? */
    private function isInvoiceReady(?array $profile): bool
    {
        return $profile !== null
            && $profile['document_type'] === 'factura'
            && ! empty($profile['tax_id_encrypted']) && ! empty($profile['legal_name']) && ! empty($profile['activity'])
            && ! empty($profile['address']) && ! empty($profile['commune_id']);
    }

    // ------------------------------------------------------------------
    // Creación de documentos
    // ------------------------------------------------------------------

    /**
     * Crea (una sola vez) el documento pendiente de un pago confirmado. Es seguro llamarlo varias veces.
     */
    public function requestForPayment(Payment $payment): ?TaxDocument
    {
        if (! $this->enabled() || ! $payment->isPaid() || $payment->amount < 1) {
            return null;
        }

        $model    = model(TaxDocumentModel::class);
        $existing = $model->where('payment_id', $payment->id)->whereIn('kind', ['boleta', 'factura'])->first();
        if ($existing !== null) {
            return $existing;
        }

        $user = service('users')->find($payment->user_id);
        if ($user === null) {
            return null;
        }

        $columns = $this->documentColumns($payment, $user, model(BillingProfileModel::class)->find($payment->user_id));
        $kind    = $columns['kind'];
        $split   = ['total' => $columns['total_amount']];
        $id      = $model->insert([
            'uuid'       => Text::uuid(),
            'payment_id' => $payment->id,
            'user_id'    => $payment->user_id,
            'status'     => 'pending',
        ] + $columns, true);

        if ($id === false || $id === 0) {
            // Otra petición lo creó primero (índice único payment_id + tipo).
            return $model->where('payment_id', $payment->id)->whereIn('kind', ['boleta', 'factura'])->first();
        }

        service('audit')->log('tax_document_requested', 'tax_document', (int) $id, [], ['kind' => $kind, 'total' => $split['total']], ['payment_id' => $payment->id], $payment->user_id);

        return $model->find((int) $id);
    }

    /**
     * Qué documento corresponde a un pago según los datos de facturación del cliente: tipo, montos y receptor.
     *
     * @param array<string, mixed>|null $profile fila de billing_profiles
     *
     * @return array<string, mixed>
     */
    private function documentColumns(Payment $payment, \App\Entities\User $user, ?array $profile): array
    {
        $gross   = (int) round($payment->amount);
        $factura = $this->isInvoiceReady($profile);

        if ($factura) {
            $split   = $this->splitVat($gross);
            $commune = service('geo')->commune((int) $profile['commune_id']);
            $buyer   = [
                'buyer_name'             => $profile['legal_name'],
                'buyer_tax_id_encrypted' => $profile['tax_id_encrypted'],
                'buyer_activity'         => $profile['activity'],
                'buyer_address'          => $profile['address'],
                'buyer_commune'          => $commune['name'] ?? null,
                'buyer_email'            => $profile['email'] ?: $user->email,
            ];
        } else {
            // Boleta: el total es lo que pagó el cliente; neto e IVA son informativos (el SII los calcula).
            $net   = (int) round($gross / (1 + $this->vatRate()));
            $split = ['net' => $net, 'vat' => $gross - $net, 'total' => $gross, 'exact' => true];
            $buyer = [
                'buyer_name' => $user->fullName(), 'buyer_tax_id_encrypted' => null, 'buyer_activity' => null,
                'buyer_address' => null, 'buyer_commune' => null, 'buyer_email' => $user->email,
            ];
        }

        $kind = $factura ? 'factura' : 'boleta';

        return [
            'kind'         => $kind,
            'dte_code'     => self::DTE_CODES[$kind],
            'net_amount'   => $split['net'],
            'vat_amount'   => $split['vat'],
            'total_amount' => $split['total'],
            'vat_rate'     => $this->vatRate() * 100,
            'description'  => $this->itemName($payment),
        ] + $buyer;
    }

    /**
     * Rehace un documento que todavía no se emitió con los datos de facturación ACTUALES del cliente (p. ej. pidió
     * factura después de pagar). Un documento ya emitido no se toca: se corrige con nota de crédito en el SII.
     */
    public function refresh(int $documentId, int $staffId): bool
    {
        if (! $this->actorCan($staffId)) {
            return false;
        }

        $model = model(TaxDocumentModel::class);
        $doc   = $model->find($documentId);
        if ($doc === null || ! $doc->isPending() || $doc->isCreditNote()) {
            return false;
        }

        $payment = model(\App\Models\PaymentModel::class)->find($doc->payment_id);
        $user    = service('users')->find($doc->user_id);
        if ($payment === null || $user === null || ! $payment->isPaid()) {
            return false;
        }

        $columns = $this->documentColumns($payment, $user, model(BillingProfileModel::class)->find($doc->user_id));
        $model->update($documentId, $columns);
        service('audit')->log('tax_document_refreshed', 'tax_document', $documentId, ['kind' => $doc->kind], ['kind' => $columns['kind']], [], $staffId);

        return true;
    }
    /**
     * Un pago reembolsado: si su documento aún no se emitió se anula; si ya se emitió se genera una nota de
     * crédito pendiente que lo deja sin efecto (por el monto total).
     */
    public function onRefund(Payment $payment, string $reason): ?TaxDocument
    {
        $model = model(TaxDocumentModel::class);
        $doc   = $model->where('payment_id', $payment->id)->whereIn('kind', ['boleta', 'factura'])->first();

        if ($doc === null || $doc->status === 'voided') {
            return null;
        }

        if ($doc->isPending()) {
            $this->markVoided($doc, 'Pago reembolsado antes de emitir el documento.', null);

            return null;
        }

        $existing = $model->where(['payment_id' => $payment->id, 'kind' => 'nota_credito'])->first();
        if ($existing !== null) {
            return $existing;
        }

        $id = $model->insert([
            'uuid'         => Text::uuid(),
            'payment_id'   => $payment->id,
            'user_id'      => $doc->user_id,
            'kind'         => 'nota_credito',
            'dte_code'     => self::DTE_CODES['nota_credito'],
            'status'       => 'pending',
            'net_amount'   => $doc->net_amount,
            'vat_amount'   => $doc->vat_amount,
            'total_amount' => $doc->total_amount,
            'vat_rate'     => $doc->vat_rate,
            'description'  => mb_substr('Anula ' . mb_strtolower($doc->label()) . ' N° ' . $doc->folio, 0, 255),
            'buyer_name'   => $doc->raw('buyer_name'), 'buyer_tax_id_encrypted' => $doc->raw('buyer_tax_id_encrypted'),
            'buyer_activity' => $doc->raw('buyer_activity'), 'buyer_address' => $doc->raw('buyer_address'),
            'buyer_commune' => $doc->raw('buyer_commune'), 'buyer_email' => $doc->raw('buyer_email'),
            'reference_id' => $doc->id,
            'reason'       => mb_substr($reason, 0, 255),
        ], true);

        service('audit')->log('tax_document_requested', 'tax_document', (int) $id, [], ['kind' => 'nota_credito', 'reference' => $doc->id], ['payment_id' => $payment->id], $payment->user_id);

        return $model->find((int) $id);
    }

    /**
     * Crea los documentos de pagos confirmados que no lo tengan (por si el hook falló). Lo usa `app:maintenance`.
     *
     * @return int cantidad de documentos creados
     */
    public function backfill(int $limit = 200): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $ids = db_connect()->table('payments p')->select('p.id')
            ->join('tax_documents t', "t.payment_id = p.id AND t.kind IN ('boleta','factura')", 'left')
            ->where('p.status', 'paid')->where('p.amount >=', 1)->where('t.id IS NULL', null, false)
            ->orderBy('p.id')->limit($limit)->get()->getResultArray();

        $created = 0;
        foreach ($ids as $row) {
            $payment = model(\App\Models\PaymentModel::class)->find((int) $row['id']);
            if ($payment !== null && $this->requestForPayment($payment) !== null) {
                $created++;
            }
        }

        return $created;
    }

    // ------------------------------------------------------------------
    // Emisión (registro del documento emitido en el SII)
    // ------------------------------------------------------------------

    /**
     * Registra que el documento ya fue emitido en el SII: folio + PDF. Avisa al cliente.
     *
     * @return array{ok: bool, error?: string, document?: TaxDocument}
     */
    public function issue(int $documentId, int $folio, ?UploadedFile $pdf, int $staffId): array
    {
        if (! $this->actorCan($staffId)) {
            return ['ok' => false, 'error' => 'No tienes permiso para emitir documentos tributarios.'];
        }

        $model = model(TaxDocumentModel::class);
        $doc   = $model->find($documentId);
        if ($doc === null || ! $doc->isPending()) {
            return ['ok' => false, 'error' => 'El documento no existe o ya no está pendiente.'];
        }

        if ($folio < 1 || $folio > 2_147_483_647) {
            return ['ok' => false, 'error' => 'Ingresa el número de folio que entregó el SII.'];
        }

        if ($model->where(['dte_code' => $doc->dte_code, 'folio' => $folio])->countAllResults() > 0) {
            return ['ok' => false, 'error' => "Ya existe un documento tipo {$doc->dte_code} con el folio {$folio}."];
        }

        if ($pdf === null || ! $pdf->isValid()) {
            return ['ok' => false, 'error' => 'Sube el PDF del documento (descárgalo desde el SII).'];
        }

        if (strtolower($pdf->getClientExtension()) !== 'pdf' || (string) mime_content_type($pdf->getTempName()) !== 'application/pdf') {
            return ['ok' => false, 'error' => 'El archivo debe ser un PDF.'];
        }

        $upload = service('images')->uploadFile($pdf, $staffId, 'tax_document');
        if (! $upload['ok']) {
            return ['ok' => false, 'error' => $upload['error'] ?? 'No pudimos guardar el PDF.'];
        }

        $db = db_connect();
        $db->transStart();
        $db->query('SELECT id FROM tax_documents WHERE id = ? FOR UPDATE', [$documentId]);

        $fresh = $model->find($documentId);
        if ($fresh === null || ! $fresh->isPending()) {
            $db->transComplete();
            service('images')->deleteAsset($upload['asset']);

            return ['ok' => false, 'error' => 'Otro integrante del equipo ya resolvió este documento.'];
        }

        $model->update($documentId, [
            'status' => 'issued', 'folio' => $folio, 'media_asset_id' => $upload['asset']->id,
            'issued_at' => now_db(), 'issued_by' => $staffId,
        ]);
        $db->transComplete();

        if (! $db->transStatus()) {
            service('images')->deleteAsset($upload['asset']);

            return ['ok' => false, 'error' => 'No pudimos registrar el documento. Verifica que el folio no esté repetido.'];
        }

        $doc = $model->find($documentId);
        service('audit')->log('tax_document_issued', 'tax_document', $documentId, ['status' => 'pending'], ['status' => 'issued', 'folio' => $folio], ['dte_code' => $doc->dte_code], $staffId);
        $this->notifyBuyer($doc);

        return ['ok' => true, 'document' => $doc];
    }

    /**
     * Anula un documento que todavía no se emitió (p. ej. un pago de prueba o duplicado).
     */
    public function void(int $documentId, string $reason, int $staffId): bool
    {
        if (! $this->actorCan($staffId)) {
            return false;
        }

        $doc = model(TaxDocumentModel::class)->find($documentId);
        if ($doc === null || ! $doc->isPending() || mb_strlen(trim($reason)) < 5) {
            return false;
        }

        $this->markVoided($doc, $reason, $staffId);

        return true;
    }

    private function markVoided(TaxDocument $doc, string $reason, ?int $staffId): void
    {
        model(TaxDocumentModel::class)->update($doc->id, ['status' => 'voided', 'voided_at' => now_db(), 'reason' => mb_substr(trim($reason), 0, 255)]);
        service('audit')->log('tax_document_voided', 'tax_document', $doc->id, ['status' => 'pending'], ['status' => 'voided'], ['reason' => $reason], $staffId);
    }

    // ------------------------------------------------------------------
    // Consultas
    // ------------------------------------------------------------------

    public function find(int $id): ?TaxDocument
    {
        return model(TaxDocumentModel::class)->find($id);
    }

    /**
     * Documentos de un cliente con el UUID de su PDF (para descargarlo).
     *
     * @return list<TaxDocument>
     */
    public function forUser(int $userId): array
    {
        return model(TaxDocumentModel::class)
            ->select('tax_documents.*, m.uuid AS pdf_uuid, p.transaction_id')
            ->join('media_assets m', 'm.id = tax_documents.media_asset_id', 'left')
            ->join('payments p', 'p.id = tax_documents.payment_id', 'left')
            ->where('tax_documents.user_id', $userId)->orderBy('tax_documents.id', 'DESC')->findAll(100);
    }

    /**
     * Quién puede descargar el PDF de un documento: `owner` (el cliente), `staff` (equipo con permiso de
     * facturación) o null (nadie más: ni siquiera quien puede moderar imágenes).
     */
    public function downloadAccess(int $assetId, ?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $doc = model(TaxDocumentModel::class)->where('media_asset_id', $assetId)->first();
        if ($doc === null) {
            return null;
        }

        if ($doc->user_id === $userId) {
            return 'owner';
        }

        return $this->actorCan($userId) ? 'staff' : null;
    }

    /**
     * Listado del panel de administración.
     *
     * @param array{status?: string, kind?: string, q?: string, from?: string, to?: string} $filters
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function adminList(array $filters, int $limit, int $offset): array
    {
        $build = static function () use ($filters) {
            $b = db_connect()->table('tax_documents t')->join('users u', 'u.id = t.user_id')->join('payments p', 'p.id = t.payment_id');
            if (! empty($filters['status'])) {
                $b->where('t.status', $filters['status']);
            }
            if (! empty($filters['kind'])) {
                $b->where('t.kind', $filters['kind']);
            }
            if (! empty($filters['from'])) {
                $b->where('t.created_at >=', $filters['from'] . ' 00:00:00');
            }
            if (! empty($filters['to'])) {
                $b->where('t.created_at <=', $filters['to'] . ' 23:59:59');
            }
            if (! empty($filters['q'])) {
                $b->groupStart()->like('u.email', $filters['q'])->orLike('t.buyer_name', $filters['q'])->orLike('p.transaction_id', $filters['q']);
                if (ctype_digit($filters['q'])) {
                    $b->orWhere('t.folio', (int) $filters['q']);
                }
                $b->groupEnd();
            }

            return $b;
        };

        return [
            'total' => $build()->countAllResults(),
            'rows'  => $build()->select('t.*, u.email, u.first_name, u.last_name, p.transaction_id, p.provider')
                ->orderBy("FIELD(t.status, 'pending', 'issued', 'voided')", '', false)->orderBy('t.id', 'DESC')->limit($limit, $offset)->get()->getResultArray(),
        ];
    }

    /** @return array{pending: int, issued_month: int, net_month: int, vat_month: int} */
    public function stats(): array
    {
        $db    = db_connect();
        $month = $db->table('tax_documents')->select("COUNT(*) AS n, COALESCE(SUM(CASE WHEN kind = 'nota_credito' THEN -net_amount ELSE net_amount END),0) AS net, COALESCE(SUM(CASE WHEN kind = 'nota_credito' THEN -vat_amount ELSE vat_amount END),0) AS vat", false)
            ->where('status', 'issued')->where('issued_at >=', date('Y-m-01 00:00:00'))->get()->getRowArray();

        return [
            'pending'      => $db->table('tax_documents')->where('status', 'pending')->countAllResults(),
            'issued_month' => (int) $month['n'],
            'net_month'    => (int) $month['net'],
            'vat_month'    => (int) $month['vat'],
        ];
    }

    /**
     * Datos de facturación y documentos de un usuario para la exportación de sus datos personales.
     *
     * @return array{perfil: array<string, mixed>|null, documentos: list<array<string, mixed>>}
     */
    public function exportFor(int $userId): array
    {
        $profile = $this->profile($userId);
        if ($profile !== null) {
            $profile = ['tipo_documento' => $profile['document_type'], 'rut' => $profile['tax_id'] ? Rut::format((string) $profile['tax_id']) : null,
                'razon_social' => $profile['legal_name'], 'giro' => $profile['activity'], 'direccion' => $profile['address'], 'correo' => $profile['email']];
        }

        $documents = [];
        foreach (model(TaxDocumentModel::class)->where('user_id', $userId)->orderBy('id')->findAll() as $d) {
            $rut         = service('rutVault')->decrypt($d->raw('buyer_tax_id_encrypted'));
            $documents[] = [
                'tipo' => $d->label(), 'folio' => $d->folio, 'estado' => $d->status, 'neto' => $d->net_amount, 'iva' => $d->vat_amount, 'total' => $d->total_amount,
                'emitido' => $d->issued_at?->toDateTimeString(), 'receptor' => $d->raw('buyer_name'), 'rut_receptor' => $rut !== null ? Rut::format($rut) : null,
                'giro' => $d->raw('buyer_activity'), 'direccion' => $d->raw('buyer_address'), 'comuna' => $d->raw('buyer_commune'),
            ];
        }

        return ['perfil' => $profile, 'documentos' => $documents];
    }
    /** RUT del receptor, descifrado (solo para el equipo con permiso; el llamador debe auditar). */
    public function buyerRut(TaxDocument $doc): ?string
    {
        $rut = service('rutVault')->decrypt($doc->raw('buyer_tax_id_encrypted'));

        return $rut === null ? null : Rut::format($rut);
    }

    /**
     * CSV (separador «;» y BOM UTF-8 para Excel en español) de los documentos emitidos y anulados en un período,
     * para el contador. Las notas de crédito van con montos positivos y su documento de referencia.
     */
    public function exportCsv(string $from, string $to, int $staffId): string
    {
        $rows = db_connect()->table('tax_documents t')->select('t.*, p.transaction_id, r.folio AS ref_folio, r.dte_code AS ref_code')
            ->join('payments p', 'p.id = t.payment_id')->join('tax_documents r', 'r.id = t.reference_id', 'left')
            ->whereIn('t.status', ['issued', 'voided'])
            ->groupStart()->where('t.issued_at >=', $from . ' 00:00:00')->where('t.issued_at <=', $to . ' 23:59:59')->groupEnd()
            ->orderBy('t.dte_code')->orderBy('t.folio')->get()->getResultArray();

        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Código SII', 'Tipo', 'Folio', 'Fecha emisión', 'RUT receptor', 'Receptor', 'Neto', 'IVA', 'Total', 'Estado', 'Referencia (código)', 'Referencia (folio)', 'Pago'], ';');

        foreach ($rows as $r) {
            $rut = service('rutVault')->decrypt($r['buyer_tax_id_encrypted']);
            fputcsv($out, array_map([$this, 'csvSafe'], [
                $r['dte_code'], $r['kind'], $r['folio'], $r['issued_at'], $rut !== null ? Rut::format($rut) : '66.666.666-6', $r['buyer_name'],
                $r['net_amount'], $r['vat_amount'], $r['total_amount'], $r['status'], $r['ref_code'], $r['ref_folio'], $r['transaction_id'],
            ]), ';');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        service('audit')->log('tax_documents_exported', 'tax_document', null, [], ['from' => $from, 'to' => $to, 'rows' => count($rows)], [], $staffId);

        return $csv;
    }

    /** Evita que Excel interprete un texto como fórmula (=, +, -, @) al abrir el CSV. */
    private function csvSafe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'" . $text : $text;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function itemName(Payment $payment): string
    {
        $text = (string) ($payment->metadata['description'] ?? '');
        if ($text === '') {
            $text = match ($payment->purpose) {
                'subscription' => 'Suscripción YoBusco',
                'credits'      => 'Créditos YoBusco',
                'promotion'    => 'Promoción de publicación YoBusco',
                default        => 'Servicio YoBusco',
            };
        }

        return mb_substr($text, 0, self::ITEM_NAME_MAX);
    }

    private function actorCan(int $actorId): bool
    {
        $actor = service('users')->find($actorId);

        return $actor !== null && service('permissions')->roleHas($actor->role_id, 'billing.manage');
    }

    private function notifyBuyer(TaxDocument $doc): void
    {
        try {
            $url   = site_url('cuenta/facturacion');
            $title = $doc->label() . ' N° ' . $doc->folio . ' disponible';

            service('notifications')->notify($doc->user_id, 'payment', [
                'title' => $title, 'body' => 'Ya puedes descargarla desde Facturación en tu cuenta.', 'url' => $url,
            ], false);

            $email = (string) ($doc->raw('buyer_email') ?: service('users')->find($doc->user_id)?->email);
            if ($email !== '') {
                service('mail')->send($email, 'tax_document', [
                    'name' => (string) ($doc->raw('buyer_name') ?: 'Hola'), 'title' => $doc->label(), 'folio' => $doc->folio,
                    'total' => money($doc->total_amount), 'url' => $url,
                ]);
            }
        } catch (Throwable $e) {
            log_message('error', 'No se pudo avisar el documento tributario #' . $doc->id . ': ' . $e->getMessage());
        }
    }
}
