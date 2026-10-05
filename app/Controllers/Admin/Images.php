<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Moderación de imágenes: galería de las que requieren revisión manual, las bloqueadas
 * recientemente y los hashes bloqueados (impiden volver a subir el mismo archivo).
 */
class Images extends AdminController
{
    protected const PER_PAGE = 24;

    public function index(): string
    {
        $tab = $this->oneOf($this->query('ver', 'pendientes'), ['pendientes', 'bloqueadas', 'hashes'], 'pendientes');
        $db  = db_connect();
        $data = ['tab' => $tab, 'providers' => array_map(static fn ($p): string => $p->name(), service('imageModeration')->providers()), 'page' => $this->pageNumber(), 'params' => ['ver' => $tab]];

        if ($tab === 'hashes') {
            $total = $db->table('blocked_image_hashes')->countAllResults();
            $data['rows'] = $db->table('blocked_image_hashes h')->select('h.*, u.email AS admin_email')->join('users u', 'u.id = h.created_by', 'left')->orderBy('h.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();
        } elseif ($tab === 'bloqueadas') {
            $build = static fn () => $db->table('media_assets m')->join('users u', 'u.id = m.owner_user_id')->where('m.moderation_status', 'blocked')->where('m.deleted_at', null);
            $total = $build()->countAllResults();
            $data['rows'] = $build()->select('m.id, m.uuid, m.original_name, m.context, m.moderation_score, m.moderation_flags, m.moderated_at, u.id AS user_id, u.email')->orderBy('m.moderated_at', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();
        } else {
            $build = static fn () => $db->table('moderation_queue q')->join('media_assets m', 'm.id = q.item_id')->join('users u', 'u.id = m.owner_user_id')->where('q.item_type', 'media')->whereIn('q.status', ['pending', 'in_review', 'escalated'])->where('m.deleted_at', null);
            $total = $build()->countAllResults();
            $data['rows'] = $build()->select('q.id AS queue_id, q.reason, q.severity, q.flags, q.created_at, m.id, m.uuid, m.original_name, m.context, m.moderation_score, u.id AS user_id, u.email')->orderBy('q.created_at', 'ASC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();
        }

        $data['total'] = $total;
        $data['pages'] = $this->pages($total);

        return $this->render('images', 'Moderación de imágenes', $data);
    }

    public function decide(int $queueId): RedirectResponse
    {
        $decision = (string) $this->request->getPost('decision');
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $ok = service('moderation')->decideMedia(
            $queueId, $decision === 'approve', $this->requireUser()->id,
            mb_substr(trim(strip_tags((string) $this->request->getPost('note'))), 0, 480) ?: null,
            $decision === 'reject' && (bool) $this->request->getPost('block_hash'),
        );

        return $ok ? $this->backWith('success', $decision === 'approve' ? 'Imagen aprobada.' : 'Imagen bloqueada.', site_url('admin/imagenes'))
                   : $this->backWith('warning', 'La imagen ya fue resuelta o no existe.', site_url('admin/imagenes'));
    }
}
