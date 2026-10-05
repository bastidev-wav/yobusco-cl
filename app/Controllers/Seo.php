<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * sitemap.xml (índice + páginas + publicaciones paginadas) y robots.txt dinámicos.
 */
class Seo extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->xml(service('seo')->sitemapIndex());
    }

    public function pages(): ResponseInterface
    {
        return $this->xml(service('seo')->sitemapPages());
    }

    public function listings(int $page): ResponseInterface
    {
        return $this->xml(service('seo')->sitemapListings(max($page, 1)));
    }

    public function robots(): ResponseInterface
    {
        return $this->response->setContentType('text/plain; charset=UTF-8')->setHeader('Cache-Control', 'public, max-age=3600')->setBody(service('seo')->robotsTxt());
    }

    private function xml(string $body): ResponseInterface
    {
        return $this->response->setContentType('application/xml; charset=UTF-8')->setHeader('Cache-Control', 'public, max-age=3600')->setBody($body);
    }
}
