<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Models\ListingModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Mis solicitudes ("Estoy buscando") y las ofertas que coinciden con cada una.
 */
class Requests extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Mis solicitudes', 'noindex' => true]);

        $requests = model(ListingModel::class, false)->cardQuery()->where('listings.user_id', $user->id)->where('listings.type', 'REQUEST')
            ->whereIn('listings.status', ['published', 'pending', 'draft', 'paused', 'expired', 'rejected'])->orderBy('listings.updated_at', 'DESC')->findAll(100);

        return view('account/requests', ['requests' => $requests]);
    }

    public function matches(int $id): string
    {
        $user    = $this->requireUser();
        $request = service('listings')->findOwned($id, $user->id);
        if ($request === null || ! $request->isRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }

        service('seo')->set(['title' => 'Coincidencias de tu solicitud', 'noindex' => true]);
        $matches = service('matching')->offersForRequest($request, 20);
        preload_favorites(array_map(static fn (array $m) => $m['listing'], $matches));

        return view('account/matches', ['request' => $request, 'matches' => $matches, 'weights' => service('matching')->weights()]);
    }
}
