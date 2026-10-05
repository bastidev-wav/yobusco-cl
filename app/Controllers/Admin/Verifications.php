<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;

/**
 * Verificaciones manuales de identidad y de empresa. Los documentos solo se muestran con el permiso
 * `users.view_sensitive` (el visor de medios lo valida y audita) y se eliminan al resolver.
 */
class Verifications extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado', 'pending'), ['pending', 'verified', 'rejected'], 'pending');
        $type   = $this->oneOf($this->query('tipo'), ['identity', 'business']);
        $db     = db_connect();

        $build = static function () use ($db, $status, $type) {
            $b = $db->table('user_verifications v')->join('users u', 'u.id = v.user_id')->whereIn('v.type', ['identity', 'business'])->where('v.status', $status);
            if ($type !== '') {
                $b->where('v.type', $type);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('v.id, v.type, v.status, v.notes, v.created_at, v.reviewed_at, v.evidence_media_id, u.id AS user_id, u.email, u.first_name, u.last_name, (u.rut_hash IS NOT NULL) AS has_rut, m.uuid AS evidence_uuid', false)
            ->join('media_assets m', 'm.id = v.evidence_media_id AND m.deleted_at IS NULL', 'left')->orderBy('v.id', $status === 'pending' ? 'ASC' : 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('verifications', 'Verificaciones', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'status' => $status, 'type' => $type,
            'params' => $this->filters(['estado', 'tipo']), 'canSensitive' => service('auth')->can('users.view_sensitive'),
        ]);
    }

    public function decide(int $id, string $decision): RedirectResponse
    {
        $approve = $decision === 'aprobar';
        $note    = mb_substr(trim(strip_tags((string) $this->request->getPost('note'))), 0, 480);

        if (! $approve && $note === '') {
            return $this->backWith('error', 'Indica por qué se rechaza: se le informará al usuario.', site_url('admin/verificaciones'));
        }

        return service('verification')->decideManualVerification($id, $approve, $this->requireUser()->id, $note ?: null)
            ? $this->backWith('success', $approve ? 'Verificación aprobada.' : 'Verificación rechazada.', site_url('admin/verificaciones'))
            : $this->backWith('warning', 'Esa solicitud ya fue resuelta.', site_url('admin/verificaciones'));
    }
}
