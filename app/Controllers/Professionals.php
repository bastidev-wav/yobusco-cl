<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\ListingType;
use App\Services\Search\SearchCriteria;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Directorio de profesionales y su perfil público.
 */
class Professionals extends BaseController
{
    public function index(): string
    {
        $get     = $this->request->getGet();
        $filters = [
            'q' => trim((string) ($get['q'] ?? '')), 'subcategoria' => (int) ($get['subcategoria'] ?? 0), 'comuna' => (int) ($get['comuna'] ?? 0),
            'region' => (int) ($get['region'] ?? 0), 'orden' => in_array($get['orden'] ?? '', ['rating', 'recientes', 'experiencia'], true) ? $get['orden'] : 'rating',
        ];
        $page   = max((int) ($get['page'] ?? 1), 1);
        $per    = 24;
        $data   = service('profiles')->listProfessionals($filters, $per, ($page - 1) * $per);
        $services = service('categories')->category('servicios');

        service('seo')->set([
            'title' => 'Profesionales verificados en Chile', 'description' => 'Encuentra fotógrafos, técnicos, diseñadores, abogados y más. Compara reputación y pide cotizaciones.',
            'noindex' => $filters['q'] !== '' || $filters['comuna'] > 0 || $filters['subcategoria'] > 0 || $page > 1, 'canonical' => site_url('profesionales'),
        ]);

        return view('professionals/index', [
            'rows' => $data['rows'], 'total' => $data['total'], 'page' => $page, 'pages' => (int) ceil($data['total'] / $per), 'filters' => $filters,
            'subcategories' => $services['subs'] ?? [], 'regions' => service('geo')->regions(), 'communes' => array_values(service('geo')->communes()),
            'params' => array_filter(['q' => $filters['q'], 'subcategoria' => $filters['subcategoria'], 'comuna' => $filters['comuna'], 'region' => $filters['region'], 'orden' => $filters['orden'] !== 'rating' ? $filters['orden'] : null]),
        ]);
    }

    public function show(string $slug): string
    {
        $data = service('profiles')->publicProfessional($slug);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $criteria          = new SearchCriteria();
        $criteria->userId  = (int) $data['user']['id'];
        $criteria->types   = [ListingType::SERVICE->value];
        $criteria->perPage = 12;
        $criteria->sort    = 'recent';
        $services          = service('search')->search($criteria)->items;
        preload_favorites($services);

        $name = $data['user']['name'];
        service('seo')->set(['title' => $name . ' · ' . ($data['profile']['headline'] ?: 'Profesional en YoBusco'), 'description' => \App\Libraries\Text::excerpt((string) ($data['profile']['about'] ?: $data['profile']['headline']), 155), 'canonical' => site_url('profesionales/' . $slug)]);
        service('seo')->addSchema(array_filter([
            '@type' => 'Person', 'name' => $name, 'jobTitle' => $data['profile']['headline'], 'url' => site_url('profesionales/' . $slug), 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $data['user']['commune'], 'addressCountry' => 'CL'],
            'aggregateRating' => $data['summary']['count'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $data['summary']['avg'], 'reviewCount' => $data['summary']['count']] : null,
        ]));

        $conversation = null;
        if ($this->user !== null && $this->user->id !== (int) $data['user']['id']) {
            $conversation = true;
        }

        return view('professionals/show', $data + ['services' => $services, 'canContact' => $conversation !== null, 'isMe' => $this->user !== null && $this->user->id === (int) $data['user']['id']]);
    }
}
