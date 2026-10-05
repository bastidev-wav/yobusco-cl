<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Documentos tributarios: cola de emisión (boletas, facturas y notas de crédito pendientes en el SII),
 * registro del folio y PDF emitidos, anulación y exportación para el contador.
 */
class TaxDocuments extends AdminController
{
    public function index(): string
    {
        $taxes   = service('taxDocuments');
        $filters = [
            'status' => $this->oneOf($this->query('estado'), ['pending', 'issued', 'voided']),
            'kind'   => $this->oneOf($this->query('tipo'), ['boleta', 'factura', 'nota_credito']),
            'q'      => $this->query('q'),
            'from'   => $this->date($this->query('desde')),
            'to'     => $this->date($this->query('hasta')),
        ];

        $list = $taxes->adminList($filters, static::PER_PAGE, $this->offset());

        return $this->render('tax_documents', 'Documentos SII', [
            'rows' => $list['rows'], 'total' => $list['total'], 'stats' => $taxes->stats(), 'filters' => $filters,
            'page' => $this->pageNumber(), 'pages' => $this->pages($list['total']),
            'params' => $this->filters(['q', 'estado', 'tipo', 'desde', 'hasta']), 'enabled' => $taxes->enabled(),
        ]);
    }

    public function show(int $id): string
    {
        $taxes = service('taxDocuments');
        $doc   = $taxes->find($id);
        if ($doc === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $payment = model(\App\Models\PaymentModel::class)->find($doc->payment_id);
        $pdf     = $doc->media_asset_id ? model(\App\Models\MediaAssetModel::class)->find($doc->media_asset_id) : null;

        // El RUT del receptor es dato sensible: cada vez que el equipo lo ve queda auditado.
        service('audit')->log('tax_document_viewed', 'tax_document', $doc->id, [], [], [], $this->requireUser()->id);

        return $this->render('tax_document_show', $doc->label() . ' #' . $doc->id, [
            'doc' => $doc, 'payment' => $payment, 'buyer' => service('users')->find($doc->user_id), 'buyerRut' => $taxes->buyerRut($doc),
            'reference' => $doc->reference_id ? $taxes->find($doc->reference_id) : null, 'pdf' => $pdf,
            'issuer' => [
                'name' => (string) setting('tax.issuer_name'), 'rut' => (string) setting('tax.issuer_rut'), 'activity' => (string) setting('tax.issuer_activity'),
                'address' => (string) setting('tax.issuer_address'), 'commune' => (string) setting('tax.issuer_commune'),
            ],
            'vatRate' => $taxes->vatRate(),
        ]);
    }

    public function issue(int $id): RedirectResponse
    {
        $result = service('taxDocuments')->issue($id, (int) $this->request->getPost('folio'), $this->request->getFile('pdf'), $this->requireUser()->id);

        return $result['ok']
            ? $this->backWith('success', 'Documento registrado y cliente avisado.', site_url('admin/documentos'))
            : $this->backWith('error', $result['error'] ?? 'No pudimos registrar el documento.', site_url('admin/documentos/' . $id));
    }

    public function refresh(int $id): RedirectResponse
    {
        return service('taxDocuments')->refresh($id, $this->requireUser()->id)
            ? $this->backWith('success', 'Documento actualizado con los datos de facturación actuales del cliente.', site_url('admin/documentos/' . $id))
            : $this->backWith('error', 'Solo se pueden actualizar documentos pendientes de un pago confirmado.', site_url('admin/documentos/' . $id));
    }

    public function void(int $id): RedirectResponse
    {
        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 250);

        return service('taxDocuments')->void($id, $reason, $this->requireUser()->id)
            ? $this->backWith('success', 'Documento anulado. No se emitirá en el SII.', site_url('admin/documentos'))
            : $this->backWith('error', 'Solo se pueden anular documentos pendientes, indicando el motivo.', site_url('admin/documentos/' . $id));
    }

    public function export(): ResponseInterface
    {
        $from = $this->date($this->query('desde')) ?: date('Y-m-01');
        $to   = $this->date($this->query('hasta')) ?: date('Y-m-d');
        $csv  = service('taxDocuments')->exportCsv($from, $to, $this->requireUser()->id);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('Content-Disposition', 'attachment; filename="documentos-' . $from . '_' . $to . '.csv"')->setBody($csv);
    }

    private function date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }
}
