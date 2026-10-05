<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Módulo inmobiliario: propiedades en venta y arriendo con sus datos técnicos, estado y moderación.
 */
class Properties extends AdminController
{
    public function index(): string
    {
        $q      = $this->query('q');
        $op     = $this->oneOf($this->query('operacion'), ['sale', 'rent']);
        $status = $this->oneOf($this->query('estado'), array_map(static fn (\App\Enums\ListingStatus $s): string => $s->value, \App\Enums\ListingStatus::cases()));
        $region = (int) $this->query('region');

        $build = static function () use ($q, $op, $status, $region) {
            $b = db_connect()->table('listings l')->join('properties p', 'p.listing_id = l.id')->join('users u', 'u.id = l.user_id')->join('communes c', 'c.id = l.commune_id', 'left')
                ->join('subcategories s', 's.id = l.subcategory_id', 'left')->where('l.deleted_at', null);
            if ($q !== '') {
                $b->groupStart()->like('l.title', $q)->orLike('u.email', $q);
                if (ctype_digit($q)) {
                    $b->orWhere('l.id', (int) $q);
                }
                $b->groupEnd();
            }
            if ($op !== '') {
                $b->where('p.operation', $op);
            }
            if ($status !== '') {
                $b->where('l.status', $status);
            }
            if ($region > 0) {
                $b->where('l.region_id', $region);
            }

            return $b;
        };

        $db    = db_connect();
        $total = $build()->countAllResults();
        $rows  = $build()->select('l.id, l.title, l.status, l.price, l.currency, l.price_clp, l.created_at, l.moderation_status, l.risk_score, l.views_count, l.contacts_count, p.operation, p.bedrooms, p.bathrooms, p.built_area, p.land_area, c.name AS commune, s.name AS property_type, u.id AS user_id, u.email')
            ->orderBy('l.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        $summary = $db->table('listings l')->join('properties p', 'p.listing_id = l.id')->select("p.operation, COUNT(*) AS total, AVG(CASE WHEN l.price_clp > 0 THEN l.price_clp END) AS avg_price, SUM(l.status = 'published') AS active", false)
            ->where('l.deleted_at', null)->groupBy('p.operation')->get()->getResultArray();

        return $this->render('properties', 'Propiedades', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['q', 'operacion', 'estado', 'region']),
            'q' => $q, 'op' => $op, 'status' => $status, 'region' => $region, 'regions' => service('geo')->regions(), 'summary' => array_column($summary, null, 'operation'),
        ]);
    }
}
