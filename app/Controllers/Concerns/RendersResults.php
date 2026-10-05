<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Services\Search\SearchCriteria;

/**
 * Renderiza páginas de resultados de publicaciones (secciones, categorías, propiedades,
 * solicitudes) con la misma vista y los mismos filtros, forzando los criterios fijos de
 * cada sección (tipo, categoría, operación) para que no puedan ser manipulados por URL.
 */
trait RendersResults
{
    /**
     * @param array{
     *   title: string, subtitle?: string, breadcrumb?: list<array{label:string,url?:string}>, types?: list<string>, categoryId?: ?int, subcategoryId?: ?int,
     *   operation?: ?string, mode?: string, action: string, fixed?: array<string,mixed>, seo?: array<string,mixed>, subnav?: list<array<string,mixed>>,
     *   emptyCta?: array<string,string>, hero?: ?string, requestPrefill?: ?string
     * } $opts
     */
    protected function results(array $opts): string
    {
        $criteria = SearchCriteria::fromArray($this->request->getGet(), platform()->perPage);

        if (isset($opts['types'])) {
            $criteria->types = $opts['types'];
        }
        if (array_key_exists('categoryId', $opts) && $opts['categoryId'] !== null) {
            $criteria->categoryId = $opts['categoryId'];
        }
        if (array_key_exists('subcategoryId', $opts) && $opts['subcategoryId'] !== null) {
            $criteria->subcategoryId = $opts['subcategoryId'];
        }
        if (array_key_exists('operation', $opts) && $opts['operation'] !== null) {
            $criteria->operation = $opts['operation'];
        }

        $result = service('search')->search($criteria);

        $logId = null;
        if ($criteria->page === 1 && $criteria->query !== '') {
            $logId = service('search')->log($criteria->query, $criteria, null, $result->total, $this->user?->id);
        }

        preload_favorites($result->items);

        $params = $criteria->toQueryParams();
        foreach (array_keys($opts['fixed'] ?? []) as $k) {
            unset($params[$k]);
        }

        $seo = service('seo');
        $seo->set(($opts['seo'] ?? []) + ['title' => $opts['title']]);
        if ($criteria->hasFilters() || $criteria->hasTextQuery() || $criteria->page > 1) {
            $seo->set(['noindex' => $criteria->hasTextQuery() || $criteria->hasFilters(), 'canonical' => $opts['action']]);
        }
        $seo->addSchema($seo->itemListSchema($result->items));
        if (! empty($opts['breadcrumb'])) {
            $crumbs = [['name' => 'Inicio', 'url' => site_url()]];
            foreach ($opts['breadcrumb'] as $b) {
                $crumbs[] = ['name' => $b['label'], 'url' => $b['url'] ?? current_url()];
            }
            $seo->addSchema($seo->breadcrumbSchema($crumbs));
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
            'criteria' => $criteria, 'result' => $result, 'title' => $opts['title'], 'subtitle' => $opts['subtitle'] ?? null,
            'breadcrumb' => $opts['breadcrumb'] ?? [], 'mode' => $opts['mode'] ?? 'search', 'action' => $opts['action'],
            'fixed' => $opts['fixed'] ?? [], 'categories' => service('categories')->tree(), 'subnav' => $opts['subnav'] ?? [],
            'intent' => null, 'fallback' => false, 'originalQuery' => $criteria->query, 'logId' => $logId,
            'emptyCta' => $opts['emptyCta'] ?? null, 'hero' => $opts['hero'] ?? null, 'queryParams' => $params,
            'mapMode' => $this->request->getGet('vista') === 'mapa', 'mapItems' => $mapItems,
            'requestPrefill' => $opts['requestPrefill'] ?? $criteria->query,
        ]);
    }
}
