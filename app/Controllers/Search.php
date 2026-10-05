<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Buscador central: interpreta lenguaje natural, aplica filtros y ordena.
 * Si no hay resultados, ofrece publicar una solicitud (convierte demanda en oferta).
 */
class Search extends BaseController
{
    public function index(): string
    {
        $data = service('search')->searchFromRequest($this->request->getGet(), $this->user?->id);

        /** @var \App\Services\Search\SearchCriteria $criteria */
        $criteria = $data['criteria'];
        $result   = $data['result'];

        preload_favorites($result->items);

        $title = $data['original_query'] !== '' ? 'Resultados para «' . $data['original_query'] . '»' : 'Buscar en YoBusco';

        $seo = service('seo');
        $seo->set(['title' => $title, 'description' => 'Busca productos, servicios, propiedades y solicitudes en todo Chile.', 'noindex' => $data['original_query'] !== '' || $criteria->hasFilters(), 'canonical' => site_url('buscar')]);

        $params = $criteria->toQueryParams();
        if ($data['interpreted'] && $data['original_query'] !== '') {
            // Los chips y la paginación conservan el texto original del usuario.
            $params['q'] = $data['original_query'];
        }

        $mapItems = [];
        if ($this->request->getGet('vista') === 'mapa') {
            foreach ($result->items as $l) {
                if ($l->lat !== null && $l->lng !== null) {
                    $mapItems[] = ['lat' => (float) $l->lat, 'lng' => (float) $l->lng, 'title' => (string) $l->title, 'url' => $l->url(), 'price' => price_label($l)];
                }
            }
        }

        return view('search/results', [
            'criteria' => $criteria, 'result' => $result, 'title' => $title, 'subtitle' => null, 'breadcrumb' => [['label' => 'Buscar']],
            'mode' => 'search', 'action' => site_url('buscar'), 'fixed' => [], 'categories' => service('categories')->tree(), 'subnav' => [],
            'intent' => $data['intent'], 'fallback' => $data['fallback'], 'originalQuery' => $data['original_query'], 'logId' => $data['log_id'],
            'queryParams' => $params, 'mapMode' => $this->request->getGet('vista') === 'mapa', 'mapItems' => $mapItems, 'requestPrefill' => $data['original_query'],
        ]);
    }

    /** Sugerencias del autocompletado (JSON). */
    public function suggest(): ResponseInterface
    {
        $items = service('search')->suggest((string) $this->request->getGet('q'));

        return $this->json(['ok' => true, 'items' => $items])->setHeader('Cache-Control', 'private, max-age=30');
    }
}
