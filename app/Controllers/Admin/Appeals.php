<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;

/**
 * Apelaciones de usuarios contra decisiones de moderación (publicaciones rechazadas o imágenes bloqueadas).
 */
class Appeals extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado', 'pending'), ['pending', 'accepted', 'rejected'], 'pending');
        $db     = db_connect();

        $total = $db->table('moderation_appeals')->where('status', $status)->countAllResults();
        $rows  = $db->table('moderation_appeals a')->select('a.*, u.email, u.first_name, u.last_name')->join('users u', 'u.id = a.user_id')->where('a.status', $status)
            ->orderBy('a.id', $status === 'pending' ? 'ASC' : 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['item'] = match ($row['item_type']) {
                'listing' => $db->table('listings')->select('id, title, status, rejection_reason')->where('id', $row['item_id'])->get()->getRowArray(),
                'media'   => $db->table('media_assets')->select('id, uuid, original_name, moderation_status, moderation_score')->where('id', $row['item_id'])->get()->getRowArray(),
                default   => null,
            };
        }

        return $this->render('appeals', 'Apelaciones', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'status' => $status, 'params' => $this->filters(['estado']),
        ]);
    }

    public function decide(int $id): RedirectResponse
    {
        $decision = (string) $this->request->getPost('decision');
        $response = mb_substr(trim(strip_tags((string) $this->request->getPost('response'))), 0, 900);

        if (! in_array($decision, ['accept', 'reject'], true) || mb_strlen($response) < 5) {
            return $this->backWith('error', 'Elige una decisión y explica brevemente la respuesta al usuario.', site_url('admin/apelaciones'));
        }

        return service('moderation')->decideAppeal($id, $decision === 'accept', $this->requireUser()->id, $response)
            ? $this->backWith('success', 'Apelación resuelta y usuario notificado.', site_url('admin/apelaciones'))
            : $this->backWith('warning', 'Esa apelación ya fue resuelta.', site_url('admin/apelaciones'));
    }
}
