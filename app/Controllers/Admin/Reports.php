<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Reportes de la comunidad sobre publicaciones, usuarios, mensajes, reseñas e imágenes.
 */
class Reports extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado', 'open'), ['open', 'reviewing', 'resolved', 'dismissed'], 'open');
        $target = $this->oneOf($this->query('tipo'), \App\Services\ReportService::TARGETS);
        $reason = $this->oneOf($this->query('motivo'), array_keys(\App\Services\ReportService::REASONS));

        $build = static function () use ($status, $target, $reason) {
            $b = db_connect()->table('reports r')->join('users u', 'u.id = r.reporter_id', 'left')->where('r.status', $status);
            if ($target !== '') {
                $b->where('r.target_type', $target);
            }
            if ($reason !== '') {
                $b->where('r.reason', $reason);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('r.*, u.email AS reporter_email')->orderBy('r.id', $status === 'open' ? 'ASC' : 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        // Cuántos reportes abiertos acumula cada objetivo (prioriza los más reportados).
        $db = db_connect();
        foreach ($rows as &$row) {
            $row['same_target'] = $db->table('reports')->where(['target_type' => $row['target_type'], 'target_id' => $row['target_id']])->whereIn('status', ['open', 'reviewing'])->countAllResults();
            $row['target_label'] = $this->targetLabel($row['target_type'], (int) $row['target_id']);
        }

        return $this->render('reports', 'Reportes', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'status' => $status, 'target' => $target, 'reason' => $reason,
            'params' => $this->filters(['estado', 'tipo', 'motivo']), 'openCounts' => service('reports')->openCounts(),
        ]);
    }

    public function resolve(int $id): RedirectResponse
    {
        $status = (string) $this->request->getPost('status');
        $note   = mb_substr(trim(strip_tags((string) $this->request->getPost('note'))), 0, 900);

        if (! in_array($status, ['resolved', 'dismissed', 'reviewing'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $ok = service('reports')->resolve($id, $status, $this->requireUser()->id, $note ?: null, (bool) $this->request->getPost('take_action'));

        return $ok ? $this->backWith('success', 'Reporte actualizado.', site_url('admin/reportes'))
                   : $this->backWith('error', 'No pudimos actualizar el reporte.', site_url('admin/reportes'));
    }

    private function targetLabel(string $type, int $id): array
    {
        $db = db_connect();

        return match ($type) {
            'listing' => ['label' => (string) ($db->table('listings')->select('title')->where('id', $id)->get()->getRow('title') ?? 'Publicación eliminada'), 'url' => site_url('admin/publicaciones/' . $id)],
            'user'    => ['label' => 'Usuario #' . $id, 'url' => site_url('admin/usuarios/' . $id)],
            default   => ['label' => ucfirst($type) . ' #' . $id, 'url' => null],
        };
    }
}
