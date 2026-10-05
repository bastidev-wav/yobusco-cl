<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\CURLRequest;

/**
 * CURLRequest que permite fijar la IP de destino de una petición (opción "resolve": ["host:puerto:ip"]).
 *
 * Se usa para llamar a URLs que entregan los usuarios (webhooks): el nombre se resuelve y valida UNA vez, y la
 * conexión se hace a esa misma IP, de modo que un servidor DNS malicioso no pueda devolver una IP pública al validar
 * y una interna al conectar (DNS rebinding / SSRF).
 */
class PinnedCurlRequest extends CURLRequest
{
    protected function setCURLOptions(array $curlOptions = [], array $config = [])
    {
        $curlOptions = parent::setCURLOptions($curlOptions, $config);

        if (! empty($config['resolve']) && is_array($config['resolve'])) {
            $curlOptions[CURLOPT_RESOLVE] = array_values($config['resolve']);
        }

        return $curlOptions;
    }
}
