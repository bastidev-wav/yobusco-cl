<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Entities\Listing;
use App\Enums\ListingStatus;
use App\Models\ListingModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Mis publicaciones: listado por estado y acciones (pausar, reanudar, cerrar, renovar, eliminar).
 * Cada acción valida que la publicación pertenezca al usuario.
 */
class Listings extends BaseController
{
    private const TABS = [
        'activas'    => ['Activas', ['published']],
        'pendientes' => ['En revisión', ['pending']],
        'borradores' => ['Borradores', ['draft']],
        'pausadas'   => ['Pausadas', ['paused']],
        'cerradas'   => ['Cerradas', ['sold', 'rented', 'expired']],
        'rechazadas' => ['Rechazadas', ['rejected']],
    ];

    public function index(): string
    {
        $user = $this->requireUser();
        $tab  = (string) ($this->request->getGet('estado') ?? 'activas');
        $tab  = isset(self::TABS[$tab]) ? $tab : 'activas';
        service('seo')->set(['title' => 'Mis publicaciones', 'noindex' => true]);

        $counts = [];
        foreach (db_connect()->table('listings')->select('status, COUNT(*) AS total')->where('user_id', $user->id)->where('deleted_at', null)->groupBy('status')->get()->getResultArray() as $r) {
            $counts[$r['status']] = (int) $r['total'];
        }

        $page     = max((int) $this->request->getGet('page'), 1);
        $statuses = self::TABS[$tab][1];
        $listings = model(ListingModel::class, false)->cardQuery()->where('listings.user_id', $user->id)->whereIn('listings.status', $statuses)->orderBy('listings.updated_at', 'DESC')->findAll(20, ($page - 1) * 20);
        $total    = array_sum(array_map(static fn (string $s): int => $counts[$s] ?? 0, $statuses));

        // Interesados para "marcar como vendida/arrendada".
        $partners = [];
        if ($tab === 'activas' || $tab === 'pausadas') {
            foreach (db_connect()->table('conversations c')->select('c.listing_id, u.id AS user_id, u.first_name, u.last_name')
                ->join('users u', 'u.id = IF(c.initiator_id = ' . (int) $user->id . ', c.recipient_id, c.initiator_id)')
                ->where('c.recipient_id', $user->id)->whereIn('c.listing_id', array_map(static fn (Listing $l): int => $l->id, $listings) ?: [0])->get()->getResultArray() as $row) {
                $partners[(int) $row['listing_id']][] = ['id' => (int) $row['user_id'], 'name' => trim($row['first_name'] . ' ' . mb_substr($row['last_name'], 0, 1) . '.')];
            }
        }

        $tabs = [];
        foreach (self::TABS as $key => [$label, $sts]) {
            $tabs[] = ['label' => $label, 'url' => site_url('cuenta/publicaciones') . '?estado=' . $key, 'active' => $key === $tab, 'count' => array_sum(array_map(static fn (string $s): int => $counts[$s] ?? 0, $sts))];
        }

        return view('account/listings', [
            'listings' => $listings, 'tabs' => $tabs, 'tab' => $tab, 'page' => $page, 'pages' => (int) ceil($total / 20), 'partners' => $partners,
            'gate' => service('featureGate')->canCreateListing($user->id), 'plan' => service('plans')->planFor($user->id),
        ]);
    }

    public function action(int $id, string $action): RedirectResponse
    {
        $user    = $this->requireUser();
        $listing = service('listings')->findOwned($id, $user->id);
        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $service = service('listings');
        $back    = site_url('cuenta/publicaciones');

        switch ($action) {
            case 'pausar':
                return $service->pause($listing, $user->id) ? $this->backWith('success', 'Publicación pausada.', $back) : $this->backWith('error', 'No se pudo pausar.', $back);
            case 'reanudar':
                $r = $service->resume($listing, $user->id);

                return $r['ok'] ? $this->backWith('success', 'Publicación reanudada.', $back) : $this->backWith('error', $r['error'], $back);
            case 'cerrar':
                $buyer = (int) $this->request->getPost('buyer_id') ?: null;
                // Solo se puede registrar como contraparte a alguien que conversó sobre la publicación.
                if ($buyer !== null && db_connect()->table('conversations')->where('listing_id', $listing->id)->groupStart()->where('initiator_id', $buyer)->orWhere('recipient_id', $buyer)->groupEnd()->countAllResults() === 0) {
                    $buyer = null;
                }

                return $service->close($listing, $user->id, $buyer)
                    ? $this->backWith('success', $buyer ? 'Marcada como cerrada. Ambos podrán calificarse desde Operaciones.' : 'Publicación cerrada.', $back)
                    : $this->backWith('error', 'No se pudo cerrar la publicación.', $back);
            case 'renovar':
                $r = $service->renew($listing, $user->id);

                return $r['ok'] ? $this->backWith('success', 'Publicación renovada.', $back) : $this->backWith('error', $r['error'], $back);
            case 'eliminar':
                $service->delete($listing, $user->id);

                return $this->backWith('success', 'Publicación eliminada.', $back);
        }

        throw PageNotFoundException::forPageNotFound();
    }

    /** Estadísticas de una publicación (el nivel de detalle depende del plan). */
    public function stats(int $id): string
    {
        $user    = $this->requireUser();
        $listing = service('listings')->findOwned($id, $user->id);
        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        service('seo')->set(['title' => 'Estadísticas', 'noindex' => true]);
        $level = service('featureGate')->analyticsLevel($user->id);
        $from  = date('Y-m-d 00:00:00', strtotime('-29 days'));
        $to    = date('Y-m-d 23:59:59');

        $series = [];
        if ($level >= 1) {
            foreach (['view_listing' => 'Visitas', 'contact_user' => 'Contactos', 'favorite' => 'Favoritos'] as $event => $label) {
                $rows = db_connect()->table('analytics_events')->select('DATE(created_at) AS day, COUNT(*) AS total')->where(['listing_id' => $id, 'event' => $event])
                    ->where('created_at >=', $from)->where('created_at <=', $to)->groupBy('DATE(created_at)')->get()->getResultArray();
                $series[$label] = array_column($rows, 'total', 'day');
            }
        }

        return view('account/listing_stats', ['listing' => $listing, 'level' => $level, 'series' => $series, 'promotions' => service('promotions')->history($id), 'days' => 30]);
    }
}
