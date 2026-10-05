<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Registro de auditoría: quién hizo qué, cuándo y desde dónde. Los valores sensibles ya vienen
 * enmascarados (AuditService::scrub); esta pantalla es de solo lectura.
 */
class Logs extends AdminController
{
    protected const PER_PAGE = 40;

    public function index(): string
    {
        $action = $this->query('accion');
        $entity = $this->query('entidad');
        $actor  = (int) $this->query('actor');
        $from   = $this->query('desde');
        $to     = $this->query('hasta');

        $build = static function () use ($action, $entity, $actor, $from, $to) {
            $b = db_connect()->table('audit_logs a')->join('users u', 'u.id = a.actor_id', 'left');
            if ($action !== '') {
                $b->like('a.action', $action);
            }
            if ($entity !== '') {
                $b->where('a.entity_type', $entity);
            }
            if ($actor > 0) {
                $b->where('a.actor_id', $actor);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                $b->where('a.created_at >=', $from . ' 00:00:00');
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                $b->where('a.created_at <=', $to . ' 23:59:59');
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('a.*, u.email AS actor_email, u.first_name, u.last_name')->orderBy('a.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        foreach ($rows as &$row) {
            foreach (['old_values', 'new_values', 'metadata'] as $col) {
                $row[$col] = $row[$col] !== null ? (json_decode((string) $row[$col], true) ?: null) : null;
            }
        }

        $entities = array_column(db_connect()->table('audit_logs')->select('entity_type')->where('entity_type IS NOT NULL', null, false)->distinct()->orderBy('entity_type')->get()->getResultArray(), 'entity_type');

        return $this->render('logs', 'Auditoría', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['accion', 'entidad', 'actor', 'desde', 'hasta']),
            'action' => $action, 'entity' => $entity, 'actor' => $actor, 'from' => $from, 'to' => $to, 'entities' => $entities,
        ]);
    }
}
