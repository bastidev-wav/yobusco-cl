<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Directorio administrativo de perfiles profesionales.
 */
class Professionals extends AdminController
{
    public function index(): string
    {
        $q = $this->query('q');

        $build = static function () use ($q) {
            $b = db_connect()->table('professional_profiles p')->join('users u', 'u.id = p.user_id')->join('user_profiles up', 'up.user_id = u.id', 'left')->where('u.deleted_at', null);
            if ($q !== '') {
                $b->groupStart()->like('u.first_name', $q)->orLike('u.last_name', $q)->orLike('p.headline', $q)->orLike('u.email', $q)->groupEnd();
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('p.id, p.slug, p.headline, p.is_public, p.experience_years, p.leads_count, p.created_at, u.id AS user_id, u.first_name, u.last_name, u.email, u.status, u.identity_verified_at, up.rating_avg, up.rating_count, up.deals_completed')
            ->orderBy('p.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('professionals', 'Profesionales', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['q']), 'q' => $q,
        ]);
    }
}
