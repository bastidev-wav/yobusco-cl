<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Search\SearchCriteria;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Directorio de empresas e inmobiliarias. Los datos legales (razón social, RUT) nunca se exponen.
 */
class Businesses extends BaseController
{
    public function index(): string
    {
        $get     = $this->request->getGet();
        $filters = ['q' => trim((string) ($get['q'] ?? '')), 'comuna' => (int) ($get['comuna'] ?? 0), 'region' => (int) ($get['region'] ?? 0), 'inmobiliaria' => ! empty($get['inmobiliaria'])];
        $page    = max((int) ($get['page'] ?? 1), 1);
        $per     = 24;
        $data    = service('profiles')->listBusinesses($filters, $per, ($page - 1) * $per);

        service('seo')->set([
            'title' => 'Empresas e inmobiliarias en Chile', 'description' => 'Directorio de negocios e inmobiliarias verificadas. Conoce sus publicaciones y contáctalas.',
            'noindex' => $filters['q'] !== '' || $filters['comuna'] > 0 || $page > 1, 'canonical' => site_url('empresas'),
        ]);

        return view('businesses/index', [
            'rows' => $data['rows'], 'total' => $data['total'], 'page' => $page, 'pages' => (int) ceil($data['total'] / $per), 'filters' => $filters,
            'regions' => service('geo')->regions(), 'communes' => array_values(service('geo')->communes()),
            'params' => array_filter(['q' => $filters['q'], 'comuna' => $filters['comuna'], 'region' => $filters['region'], 'inmobiliaria' => $filters['inmobiliaria'] ? 1 : null]),
        ]);
    }

    public function show(string $slug): string
    {
        $data = service('profiles')->publicBusiness($slug);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $criteria          = new SearchCriteria();
        $criteria->userId  = (int) $data['owner']['id'];
        $criteria->perPage = 12;
        $criteria->sort    = 'recent';
        $listings          = service('search')->search($criteria)->items;
        preload_favorites($listings);

        $b = $data['business'];
        service('seo')->set(['title' => $b['name'], 'description' => \App\Libraries\Text::excerpt((string) $b['description'], 155), 'canonical' => site_url('empresas/' . $slug)]);
        service('seo')->addSchema(array_filter([
            '@type' => $b['is_real_estate'] ? 'RealEstateAgent' : 'LocalBusiness', 'name' => $b['name'], 'url' => site_url('empresas/' . $slug), 'telephone' => $b['phone'], 'email' => $b['email'],
            'address' => ['@type' => 'PostalAddress', 'addressLocality' => $b['commune'], 'addressCountry' => 'CL'],
            'aggregateRating' => $data['summary']['count'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $data['summary']['avg'], 'reviewCount' => $data['summary']['count']] : null,
        ]));

        return view('businesses/show', $data + ['listings' => $listings, 'isMe' => $this->user !== null && $this->user->id === (int) $data['owner']['id']]);
    }
}
