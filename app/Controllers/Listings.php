<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\ListingType;
use App\Libraries\ListingPresenter;
use App\Models\ConversationModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Detalle público de una publicación: /publicacion/{slug}-{id}.
 * Nunca expone datos privados del propietario ni la ubicación exacta.
 */
class Listings extends BaseController
{
    /** @return string|RedirectResponse */
    public function show(string $slugId)
    {
        if (! preg_match('/^(?:.*-)?(\d+)$/', $slugId, $m)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $id       = (int) $m[1];
        $service  = service('listings');
        $listing  = $service->findCard($id);

        if ($listing === null || ! $service->canView($listing, $this->user)) {
            throw PageNotFoundException::forPageNotFound();
        }

        // URL canónica (slug actualizado) con redirección permanente.
        $canonical = $listing->url();
        if (rtrim(current_url(), '/') !== rtrim($canonical, '/')) {
            return redirect()->to($canonical, 301);
        }

        $isOwner  = $this->user !== null && $listing->isOwnedBy($this->user->id);
        $isStaff  = $this->user !== null && (service('auth')->can('listings.moderate') || service('auth')->can('listings.manage'));
        $service->recordView($listing, $this->user?->id);

        $details   = service('listingDetails')->load($listing);
        $images    = service('images')->listingImages($listing->id, ! ($isOwner || $isStaff));
        $seller    = service('users')->publicProfile($listing->user_id);
        $type      = $listing->typeEnum();
        $category  = $listing->category_id ? service('categories')->category($listing->category_id, false) : null;
        $sub       = $listing->subcategory_id ? service('categories')->subcategory($listing->subcategory_id, false) : null;
        $similar   = $listing->isPublished() ? service('search')->similarTo($listing, platform()->similarListingsCount) : [];
        $facts     = ListingPresenter::facts($listing, $details);
        $features  = ListingPresenter::featureGroups($details['features']);
        $summary   = service('reviews')->summary($listing->user_id);
        $warnings  = service('fraud')->warningsFor($listing);
        $professional = service('profiles')->professional($listing->user_id);

        preload_favorites([$listing, ...$similar]);

        // Estado del visitante respecto a la publicación (conversación y cotización previas).
        $conversation = null;
        $myQuote      = null;
        if ($this->user !== null && ! $isOwner) {
            $conversation = model(ConversationModel::class)->where('listing_id', $listing->id)->groupStart()
                ->groupStart()->where('initiator_id', $this->user->id)->where('recipient_id', $listing->user_id)->groupEnd()->groupEnd()->first();
            if ($type === ListingType::REQUEST) {
                $myQuote = model(QuoteModel::class)->where(['request_id' => $listing->id, 'professional_id' => $this->user->id])->first();
            }
        }

        // SEO: descripción, imagen (absoluta), JSON-LD y migas de pan.
        $seo   = service('seo');
        $cover = $images !== [] ? media_url($images[0]['uuid'], 'large') : null;
        $seo->set([
            'title' => $this->seoTitle((string) $listing->title, (string) $listing->raw('commune_name')),
            'description' => \App\Libraries\Text::excerpt((string) $listing->description, 155), 'canonical' => $canonical, 'image' => $cover,
            'type' => in_array($type, [ListingType::PRODUCT], true) ? 'product' : 'website', 'noindex' => ! $listing->isPublished(),
        ]);
        $seo->addSchema($seo->listingSchema($listing, [
            'images' => array_map(static fn (array $i): string => media_url($i['uuid'], 'large'), array_slice($images, 0, 5)), 'commune' => $listing->raw('commune_name'),
            'seller' => $seller['name'] ?? '', 'brand' => $details['product']['brand'] ?? null, 'company' => $details['attributes']['company'] ?? null,
        ]));

        $crumbs = [];
        $section = $this->sectionOf($listing);
        $crumbs[] = ['label' => $section['label'], 'url' => $section['url']];
        if ($category !== null && $category['slug'] !== $section['slug']) {
            $crumbs[] = ['label' => $category['name'], 'url' => site_url($category['slug'])];
        }
        if ($sub !== null) {
            $crumbs[] = ['label' => $sub['name'], 'url' => $this->subUrl($listing, $sub)];
        }
        $crumbs[] = ['label' => (string) $listing->title];
        $schemaCrumbs = [['name' => 'Inicio', 'url' => site_url()]];
        foreach ($crumbs as $c) {
            $schemaCrumbs[] = ['name' => $c['label'], 'url' => $c['url'] ?? $canonical];
        }
        $seo->addSchema($seo->breadcrumbSchema($schemaCrumbs));

        return view('listings/show', [
            'listing' => $listing, 'type' => $type, 'details' => $details, 'images' => $images, 'seller' => $seller, 'facts' => $facts, 'features' => $features,
            'similar' => $similar, 'summary' => $summary, 'warnings' => $warnings, 'isOwner' => $isOwner, 'isStaff' => $isStaff, 'breadcrumb' => $crumbs,
            'conversation' => $conversation, 'myQuote' => $myQuote, 'professional' => $professional, 'reasons' => \App\Services\ReportService::REASONS,
            'canQuote' => $this->user !== null && service('permissions')->roleHas($this->user->role_id, 'quotes.send'),
            'phone' => ($listing->raw('show_phone') && $this->user !== null && $listing->raw('contact_phone')) ? $listing->raw('contact_phone') : null,
            'ad' => service('ads')->forSlot('listing_sidebar'),
        ]);
    }

    /** @return array{label: string, url: string, slug: string} */
    /** «Título en Comuna», sin repetir la comuna si el título ya la menciona (p. ej. «… en Providencia»). */
    private function seoTitle(string $title, string $commune): string
    {
        if ($commune === '' || str_contains(\App\Libraries\Text::normalize($title), \App\Libraries\Text::normalize($commune))) {
            return $title;
        }

        return $title . ' en ' . $commune;
    }

    private function sectionOf(\App\Entities\Listing $listing): array
    {
        return match ($listing->type) {
            'PROPERTY_SALE' => ['label' => 'Propiedades en venta', 'url' => site_url('propiedades/venta'), 'slug' => 'propiedades'],
            'PROPERTY_RENT' => ['label' => 'Propiedades en arriendo', 'url' => site_url('propiedades/arriendo'), 'slug' => 'propiedades'],
            'REQUEST'       => ['label' => 'Solicitudes', 'url' => site_url('solicitudes'), 'slug' => '_requests'],
            'SERVICE'       => ['label' => 'Servicios', 'url' => site_url('servicios'), 'slug' => 'servicios'],
            'JOB'           => ['label' => 'Trabajo', 'url' => site_url('trabajos'), 'slug' => 'trabajos'],
            'BUSINESS'      => ['label' => 'Negocios', 'url' => site_url('negocios'), 'slug' => 'negocios'],
            default         => ['label' => 'Productos', 'url' => site_url('productos'), 'slug' => 'productos'],
        };
    }

    /** @param array<string, mixed> $sub */
    private function subUrl(\App\Entities\Listing $listing, array $sub): ?string
    {
        if ($listing->type === 'PROPERTY_SALE') {
            return site_url('propiedades/venta/' . $sub['slug']);
        }
        if ($listing->type === 'PROPERTY_RENT') {
            return site_url('propiedades/arriendo/' . $sub['slug']);
        }
        if ($listing->type === 'REQUEST') {
            return null;
        }

        return site_url(($sub['category_slug'] ?? 'productos') . '/' . $sub['slug']);
    }
}
