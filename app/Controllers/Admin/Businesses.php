<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Directorio administrativo de empresas (perfiles de negocio e inmobiliarias).
 */
class Businesses extends AdminController
{
    public function index(): string
    {
        $q      = $this->query('q');
        $status = $this->oneOf($this->query('estado'), ['active', 'pending', 'suspended']);

        $build = static function () use ($q, $status) {
            $b = db_connect()->table('business_profiles b')->join('users u', 'u.id = b.owner_user_id')->where('b.deleted_at', null);
            if ($q !== '') {
                $b->groupStart()->like('b.trade_name', $q)->orLike('b.legal_name', $q)->orLike('u.email', $q)->groupEnd();
            }
            if ($status !== '') {
                $b->where('b.status', $status);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('b.id, b.slug, b.trade_name, b.legal_name, b.status, b.is_real_estate, b.created_at, b.leads_count, b.impressions, (b.rut_hash IS NOT NULL) AS has_rut, u.id AS user_id, u.email, u.business_verified_at, '
            . '(SELECT COUNT(*) FROM listings l WHERE l.user_id = b.owner_user_id AND l.deleted_at IS NULL AND l.status = \'published\') AS listings_count, '
            . '(SELECT COUNT(*) FROM business_branches br WHERE br.business_id = b.id) AS branches_count', false)
            ->orderBy('b.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('businesses', 'Empresas', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['q', 'estado']), 'q' => $q, 'status' => $status,
        ]);
    }
}
