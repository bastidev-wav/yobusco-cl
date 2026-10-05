<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Vence publicaciones, cotizaciones, promociones y anuncios cuya vigencia terminó.
 */
class ExpireListingsJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $listings   = service('listings')->expireDue();
        $quotes     = service('quotes')->expireDue();
        $promotions = service('promotions')->expireDue();
        $ads        = service('ads')->endExpired();

        log_message('info', "Vencimientos: {$listings} publicaciones, {$quotes} cotizaciones, {$promotions} promociones, {$ads} anuncios.");
    }
}