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
        // Lo que ve cualquier visitante se guarda unos segundos: con mucho tráfico la portada no repite ~15 consultas por visita.
        // Lo propio de cada persona (favoritos, sesión) y los anuncios se resuelven fuera de la caché.
        $ttl    = (int) platform()->homeCacheSeconds;
        $blocks = $ttl > 0 ? cache()->remember('home.blocks.v1', $ttl, fn (): array => $this->blocks()) : $this->blocks();

        ['featured' => $featured, 'latest' => $latest, 'requests' => $requests, 'forSale' => $forSale, 'forRent' => $forRent, 'pros' => $pros, 'businesses' => $businesses, 'plans' => $cards] = $blocks;

        preload_favorites([...$featured, ...$latest, ...$forSale, ...$forRent]);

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

    /**
     * Contenido de la portada igual para todos los visitantes.
     *
     * @return array<string, mixed>
     */
    private function blocks(): array
    {
        $search = service('search');
        $plans  = service('plans');
        $cards  = [];
        foreach ($plans->all() as $plan) {
            $cards[] = ['plan' => $plan, 'features' => $plans->features($plan->id)];
        }

        return [
            'featured' => $search->highlights('featured', 8), 'latest' => $search->highlights('latest', 8), 'requests' => $search->highlights('requests', 4),
            'forSale' => $search->highlights('properties_sale', 4), 'forRent' => $search->highlights('properties_rent', 4),
            'pros' => service('profiles')->listProfessionals(['orden' => 'rating'], 6)['rows'], 'businesses' => service('profiles')->listBusinesses([], 3)['rows'],
            'plans' => $cards,
        ];
    }
}
