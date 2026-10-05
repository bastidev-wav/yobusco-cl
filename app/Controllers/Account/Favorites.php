<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Models\ListingModel;

/**
 * Favoritos del usuario (solo publicaciones aún visibles).
 */
class Favorites extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Mis favoritos', 'noindex' => true]);

        $page  = max((int) $this->request->getGet('page'), 1);
        $total = db_connect()->table('favorites f')->join('listings l', 'l.id = f.listing_id')->where('f.user_id', $user->id)->where('l.deleted_at', null)->countAllResults();

        $items = model(ListingModel::class, false)->cardQuery()
            ->join('favorites fav', 'fav.listing_id = listings.id AND fav.user_id = ' . (int) $user->id)
            ->whereIn('listings.status', ['published', 'sold', 'rented', 'paused'])->orderBy('fav.created_at', 'DESC')->findAll(24, ($page - 1) * 24);

        preload_favorites($items);

        return view('account/favorites', ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 24)]);
    }
}
