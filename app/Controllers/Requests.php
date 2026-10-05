<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\RendersResults;
use App\Enums\ListingType;

/**
 * Solicitudes públicas ("Estoy buscando"): los profesionales las encuentran y cotizan.
 */
class Requests extends BaseController
{
    use RendersResults;

    public function index(): string
    {
        return $this->results([
            'title' => 'Solicitudes: personas que buscan lo que tú ofreces',
            'subtitle' => 'Encuentra clientes. Responde con una cotización y gana reputación.',
            'breadcrumb' => [['label' => 'Solicitudes']], 'types' => [ListingType::REQUEST->value], 'mode' => 'requests', 'action' => site_url('solicitudes'),
            'seo' => ['title' => 'Solicitudes: personas que buscan servicios y productos', 'description' => 'Mira lo que necesitan las personas en Chile y envía tu cotización. Fotógrafos, técnicos, propiedades y más.'],
        ]);
    }
}
