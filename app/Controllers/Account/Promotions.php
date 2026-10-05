<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Features;

/**
 * Destacar / promocionar / patrocinar una publicación usando créditos.
 */
class Promotions extends BaseController
{
    public function form(int $id): string
    {
        $user    = $this->requireUser();
        $listing = $this->owned($id);
        service('seo')->set(['title' => 'Destacar publicación', 'noindex' => true]);

        $promos = service('promotions');
        $quotes = [];
        foreach (array_keys(\App\Services\PromotionService::KINDS) as $kind) {
            foreach (config(Features::class)->promotionDurations as $days) {
                $quotes[$kind][$days] = $promos->quote($user->id, $kind, $days);
            }
        }

        return view('account/promote', [
            'listing' => $listing, 'kinds' => \App\Services\PromotionService::KINDS, 'durations' => config(Features::class)->promotionDurations, 'quotes' => $quotes,
            'balance' => service('credits')->balance($user->id), 'gate' => service('featureGate')->canFeatureListing($user->id, $listing->id), 'history' => $promos->history($id),
            'discount' => service('featureGate')->promotionDiscountPercent($user->id), 'packages' => service('credits')->packages(),
        ]);
    }

    public function buy(int $id): RedirectResponse
    {
        $user    = $this->requireUser();
        $listing = $this->owned($id);

        $result = service('promotions')->purchase($user->id, $listing, (string) $this->request->getPost('kind'), (int) $this->request->getPost('days'));

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'No pudimos aplicar la promoción.', site_url('cuenta/publicaciones/' . $id . '/destacar'));
        }

        return redirect()->to(site_url('cuenta/publicaciones'))->with('success', '¡Listo! Tu publicación quedó promocionada hasta el ' . date_es($result['ends_at']) . '.');
    }

    private function owned(int $id): \App\Entities\Listing
    {
        $listing = service('listings')->findOwned($id, $this->requireUser()->id);
        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $listing;
    }
}
