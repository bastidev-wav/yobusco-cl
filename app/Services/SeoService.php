<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Enums\ListingType;
use App\Libraries\Text;

/**
 * SEO por petición: título, descripción, canonical, Open Graph, Twitter Card, robots y
 * datos estructurados schema.org (JSON-LD). Los controladores configuran `seo()->set([...])`
 * y el layout imprime `seo()->head()`.
 */
class SeoService
{
    /** @var array<string, mixed> */
    private array $meta = [];

    /** @var list<array<string, mixed>> */
    private array $schemas = [];

    /**
     * @param array{title?: string, description?: string, image?: string, canonical?: string, noindex?: bool, type?: string, keywords?: string, prev?: string, next?: string} $meta
     */
    public function set(array $meta): self
    {
        $this->meta = array_merge($this->meta, array_filter($meta, static fn ($v): bool => $v !== null));

        return $this;
    }

    /** @param array<string, mixed> $schema */
    public function addSchema(array $schema): self
    {
        $this->schemas[] = $schema;

        return $this;
    }

    public function title(): string
    {
        $name  = (string) setting('site.name', 'YoBusco');
        $title = (string) ($this->meta['title'] ?? setting('seo.default_title', $name));

        if ($title === '') {
            return $name;
        }

        return str_contains($title, $name) ? $title : $title . ' | ' . $name;
    }

    public function description(): string
    {
        return Text::excerpt((string) ($this->meta['description'] ?? setting('seo.default_description', '')), 160);
    }

    public function canonical(): string
    {
        return (string) ($this->meta['canonical'] ?? current_url());
    }

    public function isNoIndex(): bool
    {
        return ! empty($this->meta['noindex']) || ! $this->indexingAllowed();
    }

    /**
     * ¿Puede el sitio ser indexado por buscadores? Se bloquea si el administrador lo desactivó o si NO es
     * producción (desarrollo, pruebas y staging nunca deben aparecer en Google; se puede permitir en un
     * staging público con `app.blockIndexingOutsideProduction = false`).
     */
    public function indexingAllowed(): bool
    {
        // env() ya convierte "false"/"true" a booleanos; también se aceptan 0/off/no.
        $raw    = env('app.blockIndexingOutsideProduction', true);
        $optOut = $raw === false || in_array(strtolower(trim((string) $raw)), ['0', 'false', 'off', 'no'], true);
        $blockedByEnvironment = ENVIRONMENT !== 'production' && ! $optOut;

        return service('settings')->bool('seo.allow_indexing', true) && ! $blockedByEnvironment;
    }

    /** HTML de <head>: meta, OG, Twitter, canonical y JSON-LD. */
    public function head(): string
    {
        $title = esc($this->title());
        $desc  = esc($this->description());
        $url   = esc($this->canonical());
        $default = base_url('assets/img/brand/og-default.png');
        $image   = (string) ($this->meta['image'] ?? (setting('seo.og_image', '') ?: $default));
        $type  = (string) ($this->meta['type'] ?? 'website');
        $name  = esc((string) setting('site.name', 'YoBusco'));

        $out  = "<title>{$title}</title>\n";
        $out .= $desc !== '' ? "<meta name=\"description\" content=\"{$desc}\">\n" : '';
        $out .= '<meta name="robots" content="' . ($this->isNoIndex() ? 'noindex,nofollow' : 'index,follow,max-image-preview:large') . "\">\n";
        $out .= "<link rel=\"canonical\" href=\"{$url}\">\n";
        $out .= ! empty($this->meta['prev']) ? '<link rel="prev" href="' . esc($this->meta['prev']) . "\">\n" : '';
        $out .= ! empty($this->meta['next']) ? '<link rel="next" href="' . esc($this->meta['next']) . "\">\n" : '';
        $out .= "<meta property=\"og:type\" content=\"" . esc($type) . "\">\n<meta property=\"og:site_name\" content=\"{$name}\">\n";
        $out .= "<meta property=\"og:title\" content=\"{$title}\">\n<meta property=\"og:description\" content=\"{$desc}\">\n<meta property=\"og:url\" content=\"{$url}\">\n";
        $out .= "<meta property=\"og:locale\" content=\"es_CL\">\n";
        if ($image !== '') {
            $out .= '<meta property="og:image" content="' . esc($image) . "\">\n";
            if ($image === $default) {
                $out .= "<meta property=\"og:image:width\" content=\"1200\">\n<meta property=\"og:image:height\" content=\"630\">\n";
            }
        }
        $out .= '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . "\">\n";
        $out .= "<meta name=\"twitter:title\" content=\"{$title}\">\n<meta name=\"twitter:description\" content=\"{$desc}\">\n";

        foreach ($this->schemas as $schema) {
            $json = json_encode(['@context' => 'https://schema.org'] + $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
            $out .= '<script type="application/ld+json">' . $json . "</script>\n";
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Schema.org
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function organizationSchema(): array
    {
        $same = array_values(array_filter([setting('social.facebook'), setting('social.instagram'), setting('social.x'), setting('social.youtube'), setting('social.linkedin'), setting('social.tiktok')]));

        return array_filter([
            '@type' => 'Organization', 'name' => setting('site.name', 'YoBusco'), 'url' => base_url(), 'logo' => base_url('assets/img/brand/logo.png'), 'slogan' => setting('site.tagline'),
            'email' => setting('site.contact_email'), 'areaServed' => 'CL', 'sameAs' => $same ?: null,
        ]);
    }

    /** @return array<string, mixed> */
    public function websiteSchema(): array
    {
        return [
            '@type' => 'WebSite', 'name' => setting('site.name', 'YoBusco'), 'url' => base_url(),
            'potentialAction' => ['@type' => 'SearchAction', 'target' => site_url('buscar') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
        ];
    }

    /**
     * @param list<array{name: string, url: string}> $items
     *
     * @return array<string, mixed>
     */
    public function breadcrumbSchema(array $items): array
    {
        $list = [];
        foreach ($items as $i => $item) {
            $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item['name'], 'item' => $item['url']];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }

    /**
     * Schema.org de una publicación según su tipo. Usa solo datos públicos (nunca ubicación exacta).
     *
     * @param array<string, mixed> $extra imagen, vendedor
     *
     * @return array<string, mixed>
     */
    public function listingSchema(Listing $listing, array $extra = []): array
    {
        $type    = $listing->typeEnum();
        $url     = $listing->url();
        $price   = $listing->price;
        $offer   = $price !== null && $price > 0 && $listing->price_mode !== 'on_request' ? array_filter([
            '@type' => 'Offer', 'price' => (string) (int) round($price), 'priceCurrency' => $listing->currency === 'UF' ? 'CLF' : $listing->currency,
            'availability' => $listing->isPublished() ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut', 'url' => $url,
        ]) : null;

        $base = array_filter([
            'name' => $listing->title, 'description' => Text::excerpt((string) $listing->description, 300), 'url' => $url,
            'image' => $extra['images'] ?? null, 'offers' => $offer,
        ]);

        return match (true) {
            $type === ListingType::PRODUCT => ['@type' => 'Product'] + $base + array_filter(['brand' => ! empty($extra['brand']) ? ['@type' => 'Brand', 'name' => $extra['brand']] : null]),
            $type === ListingType::SERVICE => ['@type' => 'Service', 'areaServed' => ['@type' => 'Place', 'name' => $extra['commune'] ?? 'Chile'], 'provider' => ['@type' => 'Person', 'name' => $extra['seller'] ?? '']] + $base,
            $type->isProperty() => ['@type' => 'RealEstateListing', 'datePosted' => $listing->raw('published_at'), 'about' => ['@type' => 'Residence', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $extra['commune'] ?? '', 'addressCountry' => 'CL']]] + $base,
            $type === ListingType::JOB => ['@type' => 'JobPosting', 'title' => $listing->title, 'datePosted' => $listing->raw('published_at'), 'validThrough' => $listing->raw('expires_at'), 'hiringOrganization' => ['@type' => 'Organization', 'name' => $extra['company'] ?? ($extra['seller'] ?? setting('site.name'))], 'jobLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $extra['commune'] ?? '', 'addressCountry' => 'CL']]] + ['description' => $base['description'] ?? '', 'url' => $url],
            $type === ListingType::BUSINESS => ['@type' => 'LocalBusiness', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $extra['commune'] ?? '', 'addressCountry' => 'CL']] + $base,
            default => ['@type' => 'WebPage'] + $base,
        };
    }

    /**
     * @param list<Listing> $listings
     *
     * @return array<string, mixed>
     */
    public function itemListSchema(array $listings): array
    {
        $items = [];
        foreach ($listings as $i => $l) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $l->url(), 'name' => $l->title];
        }

        return ['@type' => 'ItemList', 'itemListElement' => $items];
    }

    // ------------------------------------------------------------------
    // robots.txt y sitemaps
    // ------------------------------------------------------------------

    public function robotsTxt(): string
    {
        $indexable = $this->indexingAllowed();
        $lines     = ['User-agent: *'];

        if (! $indexable) {
            $lines[] = 'Disallow: /';
        } else {
            foreach (['/admin', '/cuenta', '/api', '/publicar', '/pagos', '/ingresar', '/registro', '/recuperar', '/auth', '/media/'] as $path) {
                $lines[] = 'Disallow: ' . $path;
            }
            $lines[] = 'Allow: /';
            $lines[] = '';
            $lines[] = 'Sitemap: ' . site_url('sitemap.xml');
        }

        return implode("\n", $lines) . "\n";
    }

    /** Índice de sitemaps (se parte en archivos de 5.000 URLs). */
    public function sitemapIndex(): string
    {
        $count = db_connect()->table('listings')->where('status', 'published')->where('deleted_at', null)->countAllResults();
        $pages = max((int) ceil($count / 5000), 1);
        $now   = date('c');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $xml .= '<sitemap><loc>' . site_url('sitemap-paginas.xml') . "</loc><lastmod>{$now}</lastmod></sitemap>";
        for ($i = 1; $i <= $pages; $i++) {
            $xml .= '<sitemap><loc>' . site_url("sitemap-publicaciones-{$i}.xml") . "</loc><lastmod>{$now}</lastmod></sitemap>";
        }

        return $xml . '</sitemapindex>';
    }

    /** URLs estáticas, categorías, directorios y perfiles públicos. */
    public function sitemapPages(): string
    {
        $urls = [['loc' => site_url(), 'priority' => '1.0', 'freq' => 'daily']];
        foreach (['buscar', 'servicios', 'productos', 'propiedades', 'propiedades/venta', 'propiedades/arriendo', 'solicitudes', 'profesionales', 'empresas', 'planes', 'terminos', 'privacidad', 'cookies', 'politicas-publicacion', 'politicas-moderacion'] as $path) {
            $urls[] = ['loc' => site_url($path), 'priority' => '0.8', 'freq' => 'daily'];
        }

        foreach (service('categories')->tree() as $cat) {
            $base = $this->sectionPath($cat['slug']);
            if ($base === null) {
                continue;
            }
            $urls[] = ['loc' => site_url($base), 'priority' => '0.7', 'freq' => 'daily'];
            foreach ($cat['subs'] as $sub) {
                if ($cat['slug'] === 'propiedades') {
                    foreach (['venta', 'arriendo'] as $op) {
                        $types = $sub['listing_types'] ?? null;
                        if (empty($types) || in_array($op === 'venta' ? 'PROPERTY_SALE' : 'PROPERTY_RENT', $types, true)) {
                            $urls[] = ['loc' => site_url("propiedades/{$op}/{$sub['slug']}"), 'priority' => '0.6', 'freq' => 'daily'];
                        }
                    }
                } else {
                    $urls[] = ['loc' => site_url($base . '/' . $sub['slug']), 'priority' => '0.6', 'freq' => 'daily'];
                }
            }
        }

        foreach (db_connect()->table('professional_profiles')->select('slug, updated_at')->where('is_public', 1)->limit(5000)->get()->getResultArray() as $p) {
            $urls[] = ['loc' => site_url('profesionales/' . $p['slug']), 'priority' => '0.5', 'freq' => 'weekly', 'lastmod' => $p['updated_at']];
        }
        foreach (db_connect()->table('business_profiles')->select('slug, updated_at')->where('status', 'active')->where('deleted_at', null)->limit(5000)->get()->getResultArray() as $b) {
            $urls[] = ['loc' => site_url('empresas/' . $b['slug']), 'priority' => '0.5', 'freq' => 'weekly', 'lastmod' => $b['updated_at']];
        }

        return $this->urlset($urls);
    }

    public function sitemapListings(int $page): string
    {
        $rows = db_connect()->table('listings')->select('id, slug, updated_at, featured_until')->where('status', 'published')->where('deleted_at', null)
            ->orderBy('id')->limit(5000, ($page - 1) * 5000)->get()->getResultArray();

        $urls = array_map(static fn (array $r): array => [
            'loc' => site_url('publicacion/' . ($r['slug'] ?: 'publicacion') . '-' . $r['id']), 'priority' => '0.6', 'freq' => 'weekly', 'lastmod' => $r['updated_at'],
        ], $rows);

        return $this->urlset($urls);
    }

    private function sectionPath(string $slug): ?string
    {
        return in_array($slug, ['servicios', 'productos', 'propiedades', 'trabajos', 'vehiculos', 'negocios'], true) ? $slug : null;
    }

    /**
     * @param list<array{loc: string, priority?: string, freq?: string, lastmod?: string}> $urls
     */
    private function urlset(array $urls): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml .= '<url><loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>';
            if (! empty($u['lastmod'])) {
                $xml .= '<lastmod>' . date('c', strtotime((string) $u['lastmod'])) . '</lastmod>';
            }
            $xml .= '<changefreq>' . ($u['freq'] ?? 'weekly') . '</changefreq><priority>' . ($u['priority'] ?? '0.5') . '</priority></url>';
        }

        return $xml . '</urlset>';
    }
}
