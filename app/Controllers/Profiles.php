<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Search\SearchCriteria;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Perfil público de un usuario: solo lo que decidió publicar (nombre, comuna, reputación,
 * insignias y sus publicaciones). Jamás RUT, dirección ni teléfono privado.
 */
class Profiles extends BaseController
{
    public function show(string $uuid): string
    {
        if (! preg_match('/^[a-f0-9\-]{36}$/', $uuid)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $profile = service('users')->publicProfile($uuid);
        if ($profile === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $criteria          = new SearchCriteria();
        $criteria->userId  = (int) $profile['id'];
        $criteria->perPage = 12;
        $criteria->sort    = 'recent';
        $listings          = service('search')->search($criteria)->items;
        preload_favorites($listings);

        service('seo')->set(['title' => 'Perfil de ' . $profile['name'], 'description' => 'Publicaciones y reputación de ' . $profile['name'] . ' en YoBusco.', 'noindex' => true]);

        return view('profiles/show', [
            'profile' => $profile, 'listings' => $listings, 'summary' => service('reviews')->summary((int) $profile['id']),
            'reviews' => service('reviews')->forUser((int) $profile['id'], 6), 'isMe' => $this->user !== null && $this->user->id === (int) $profile['id'],
            'phone' => ($this->user !== null && ! empty($profile['phone'])) ? $profile['phone'] : null,
        ]);
    }
}
