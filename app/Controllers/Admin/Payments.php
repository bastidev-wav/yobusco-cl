<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Pagos: historial, estados y reembolsos (la devolución del dinero ocurre en la pasarela).
 */
class Payments extends AdminController
{
    public function index(): string
    {
        $q       = $this->query('q');
        $status  = $this->oneOf($this->query('estado'), ['pending', 'authorized', 'paid', 'failed', 'cancelled', 'refunded']);
        $purpose = $this->oneOf($this->query('concepto'), ['subscription', 'credits', 'promotion', 'other']);
        $from    = $this->query('desde') ?: date('Y-m-01');
        $to      = $this->query('hasta') ?: date('Y-m-d');
        $from    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-01');
        $to      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');

        $build = static function () use ($q, $status, $purpose, $from, $to) {
            $b = db_connect()->table('payments p')->join('users u', 'u.id = p.user_id')->where('p.created_at >=', $from . ' 00:00:00')->where('p.created_at <=', $to . ' 23:59:59');
            if ($q !== '') {
                $b->groupStart()->like('p.transaction_id', $q)->orLike('p.provider_reference', $q)->orLike('u.email', $q)->groupEnd();
            }
            if ($status !== '') {
                $b->where('p.status', $status);
            }
            if ($purpose !== '') {
                $b->where('p.purpose', $purpose);
            }

            return $b;
        };

        $total  = $build()->countAllResults();
        $rows   = $build()->select('p.*, u.email, u.first_name, u.last_name')->orderBy('p.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();
        $totals = $build()->select("COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.amount END),0) AS paid, COALESCE(SUM(CASE WHEN p.status = 'refunded' THEN p.amount END),0) AS refunded, SUM(p.status = 'paid') AS paid_count, SUM(p.status = 'failed') AS failed_count", false)->get()->getRowArray();

        foreach ($rows as &$row) {
            $row['metadata'] = json_decode((string) $row['metadata'], true) ?: [];
        }

        return $this->render('payments', 'Pagos', [
            'rows' => $rows, 'total' => $total, 'totals' => $totals, 'page' => $this->pageNumber(), 'pages' => $this->pages($total),
            'params' => $this->filters(['q', 'estado', 'concepto', 'desde', 'hasta']), 'q' => $q, 'status' => $status, 'purpose' => $purpose, 'from' => $from, 'to' => $to,
            'providers' => service('payments')->providerStatus(), 'canRefund' => service('auth')->can('subscriptions.manage'),
        ]);
    }

    public function refund(int $id): RedirectResponse
    {
        $payment = model(\App\Models\PaymentModel::class)->find($id);
        if ($payment === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 250);
        if (mb_strlen($reason) < 5) {
            return $this->backWith('error', 'Indica el motivo del reembolso.', site_url('admin/pagos'));
        }

        return service('payments')->refund($payment, $this->requireUser()->id, $reason)
            ? $this->backWith('success', 'Pago marcado como reembolsado. Recuerda devolver el dinero desde la pasarela de pago.', site_url('admin/pagos'))
            : $this->backWith('error', 'Solo se pueden reembolsar pagos confirmados.', site_url('admin/pagos'));
    }
}
