<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Portada: buscador central, categorías, solicitudes recientes, destacados,
 * propiedades (venta/arriendo), profesionales, empresas, cómo funciona y planes.
 */
class Home extends BaseController
{
    public function index(): string
    {
        $search = service('search');

        $featured   = $search->highlights('featured', 8);
        $latest     = $search->highlights('latest', 8);
        $requests   = $search->highlights('requests', 4);
        $forSale    = $search->highlights('properties_sale', 4);
        $forRent    = $search->highlights('properties_rent', 4);
        $pros       = service('profiles')->listProfessionals(['orden' => 'rating'], 6)['rows'];
        $businesses = service('profiles')->listBusinesses([], 3)['rows'];

        preload_favorites([...$featured, ...$latest, ...$forSale, ...$forRent]);

        $plans = service('plans');
        $cards = [];
        foreach ($plans->all() as $plan) {
            $cards[] = ['plan' => $plan, 'features' => $plans->features($plan->id)];
        }

        $seo = service('seo');
        $seo->set([
            'title' => (string) setting('seo.default_title'), 'description' => (string) setting('seo.default_description'), 'canonical' => site_url(),
        ]);
        $seo->addSchema($seo->organizationSchema());
        $seo->addSchema($seo->websiteSchema());

        service('analytics');

        return view('home/index', [
            'categories' => service('categories')->tree(), 'featured' => $featured, 'latest' => $latest, 'requests' => $requests,
            'forSale' => $forSale, 'forRent' => $forRent, 'pros' => $pros, 'businesses' => $businesses, 'plans' => $cards,
            'majors' => service('geo')->majors(8), 'ad' => service('ads')->forSlot('home_banner'),
        ]);
    }
}
