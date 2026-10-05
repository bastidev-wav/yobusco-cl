<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Cola de moderación: publicaciones, imágenes y otros elementos marcados por las reglas automáticas,
 * el antifraude o los reportes. Las decisiones quedan auditadas.
 */
class Moderation extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado', 'pending'), ['pending', 'in_review', 'escalated', 'approved', 'rejected'], 'pending');
        $type   = $this->oneOf($this->query('tipo'), ['listing', 'media', 'message', 'user', 'review', 'profile']);
        $sev    = $this->oneOf($this->query('severidad'), ['low', 'medium', 'high', 'critical']);

        $result = service('moderation')->queue(['status' => $status, 'item_type' => $type, 'severity' => $sev], static::PER_PAGE, $this->offset());

        return $this->render('moderation', 'Cola de moderación', [
            'rows' => $this->hydrate($result['rows']), 'total' => $result['total'], 'page' => $this->pageNumber(), 'pages' => $this->pages($result['total']),
            'status' => $status, 'type' => $type, 'severity' => $sev, 'params' => $this->filters(['estado', 'tipo', 'severidad']), 'stats' => service('moderation')->stats(),
        ]);
    }

    public function decide(int $id): RedirectResponse
    {
        $item = model(\App\Models\ModerationQueueModel::class)->find($id);
        if ($item === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $actor    = $this->requireUser();
        $decision = (string) $this->request->getPost('decision');
        $note     = mb_substr(trim(strip_tags((string) $this->request->getPost('note'))), 0, 480);
        $svc      = service('moderation');
        $back     = $this->safeReturnUrl((string) $this->request->getPost('return'), site_url('admin/moderacion'));

        if ($decision === 'assign') {
            $svc->assign($id, $actor->id);

            return $this->backWith('success', 'Elemento asignado a ti.', $back);
        }

        if ($decision === 'escalate') {
            model(\App\Models\ModerationQueueModel::class)->update($id, ['status' => 'escalated', 'decision_note' => $note ?: null]);
            service('audit')->log('moderation_escalated', $item['item_type'], (int) $item['item_id'], [], ['note' => $note], ['queue_id' => $id], $actor->id);

            return $this->backWith('success', 'Elemento escalado a un administrador.', $back);
        }

        if (! in_array($decision, ['approve', 'reject'], true)) {
            return $this->backWith('error', 'Decisión no válida.', $back);
        }

        $approve = $decision === 'approve';
        if (! $approve && $note === '' && $item['item_type'] === 'listing') {
            return $this->backWith('error', 'Indica el motivo del rechazo: se le explicará al usuario.', $back);
        }

        $ok = match ($item['item_type']) {
            'listing' => $svc->decideListing($id, $approve, $actor->id, $note ?: null),
            'media'   => $svc->decideMedia($id, $approve, $actor->id, $note ?: null, ! $approve && (bool) $this->request->getPost('block_hash')),
            default   => $this->decideGeneric($id, $approve, $actor->id, $note ?: null, $item),
        };

        return $ok ? $this->backWith('success', $approve ? 'Elemento aprobado.' : 'Elemento rechazado.', $back)
                   : $this->backWith('warning', 'Ese elemento ya fue resuelto o no existe.', $back);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function decideGeneric(int $id, bool $approve, int $actorId, ?string $note, array $item): bool
    {
        if (! in_array($item['status'], ['pending', 'in_review', 'escalated'], true)) {
            return false;
        }

        service('moderation')->decide($id, $approve ? 'approved' : 'rejected', $actorId, $note);
        service('audit')->log('moderation_' . $item['item_type'] . '_' . ($approve ? 'approved' : 'rejected'), $item['item_type'], (int) $item['item_id'], [], ['note' => $note], ['queue_id' => $id], $actorId);

        // Una reseña rechazada se oculta; si se aprueba, se publica.
        if ($item['item_type'] === 'review') {
            service('reviews')->setStatus((int) $item['item_id'], $approve ? 'published' : 'hidden', $actorId);
        }

        return true;
    }

    /**
     * Agrega a cada elemento de la cola los datos mínimos para decidir sin abrir otra pantalla.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function hydrate(array $rows): array
    {
        $db = db_connect();
        foreach ($rows as &$row) {
            $row['preview'] = null;
            $id = (int) $row['item_id'];

            if ($row['item_type'] === 'listing') {
                $row['preview'] = $db->table('listings l')->select('l.id, l.title, l.type, l.status, l.description, l.user_id, u.email')->join('users u', 'u.id = l.user_id')->where('l.id', $id)->get()->getRowArray();
            } elseif ($row['item_type'] === 'media') {
                $row['preview'] = $db->table('media_assets')->select('id, uuid, original_name, context, moderation_status, moderation_score, owner_user_id')->where('id', $id)->get()->getRowArray();
            } elseif ($row['item_type'] === 'message') {
                $row['preview'] = $db->table('messages')->select('id, body, sender_id, conversation_id')->where('id', $id)->get()->getRowArray();
            } elseif ($row['item_type'] === 'review') {
                $row['preview'] = $db->table('reviews')->select('id, rating, comment, reviewer_id, reviewee_id')->where('id', $id)->get()->getRowArray();
            }
        }

        return $rows;
    }
}
