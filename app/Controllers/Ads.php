<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Redirección de clics publicitarios (cuenta el clic y valida que el destino sea http/https).
 */
class Ads extends BaseController
{
    public function click(int $id): ResponseInterface
    {
        $url = service('ads')->click($id);
        if ($url === null) {
            return redirect()->to(site_url());
        }

        return redirect()->to($url);
    }
}
