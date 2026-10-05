<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Enums\ListingStatus;
use App\Enums\ListingType;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Gestión de todas las publicaciones: búsqueda, ficha de revisión y acciones de moderación.
 */
class Listings extends AdminController
{
    public function index(): string
    {
        $q      = $this->query('q');
        $type   = $this->oneOf($this->query('tipo'), array_map(static fn (ListingType $t): string => $t->value, ListingType::cases()));
        $status = $this->oneOf($this->query('estado'), array_map(static fn (ListingStatus $s): string => $s->value, ListingStatus::cases()));
        $mod    = $this->oneOf($this->query('moderacion'), ['not_reviewed', 'approved', 'flagged', 'rejected']);

        $build = static function () use ($q, $type, $status, $mod) {
            $b = db_connect()->table('listings l')->join('users u', 'u.id = l.user_id')->join('categories c', 'c.id = l.category_id', 'left')->where('l.deleted_at', null);
            if ($q !== '') {
                $b->groupStart()->like('l.title', $q);
                if (ctype_digit($q)) {
                    $b->orWhere('l.id', (int) $q);
                }
                $b->orLike('u.email', $q)->groupEnd();
            }
            foreach (['l.type' => $type, 'l.status' => $status, 'l.moderation_status' => $mod] as $col => $value) {
                if ($value !== '') {
                    $b->where($col, $value);
                }
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('l.id, l.title, l.slug, l.type, l.status, l.moderation_status, l.risk_score, l.reports_count, l.price, l.currency, l.created_at, l.published_at, u.id AS user_id, u.email, u.first_name, u.last_name, c.name AS category_name')
            ->orderBy('l.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('listings', 'Publicaciones', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['q', 'tipo', 'estado', 'moderacion']),
            'q' => $q, 'type' => $type, 'status' => $status, 'mod' => $mod,
        ]);
    }

    public function show(int $id): string
    {
        $listing = service('listings')->find($id);
        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $db = db_connect();

        return $this->render('listing_show', 'Publicación #' . $id, [
            'listing' => $listing, 'owner' => service('users')->find($listing->user_id),
            'images' => $db->table('listing_images li')->select('li.id, li.is_primary, m.uuid, m.moderation_status, m.moderation_score')->join('media_assets m', 'm.id = li.media_asset_id')->where('li.listing_id', $id)->orderBy('li.position')->get()->getResultArray(),
            'attributes' => $db->table('listing_attributes')->where('listing_id', $id)->get()->getResultArray(),
            'queue' => $db->table('moderation_queue')->where('item_type', 'listing')->where('item_id', $id)->orderBy('id', 'DESC')->limit(10)->get()->getResultArray(),
            'reports' => $db->table('reports')->where('target_type', 'listing')->where('target_id', $id)->orderBy('id', 'DESC')->limit(10)->get()->getResultArray(),
            'audit' => $db->table('audit_logs')->where('entity_type', 'listing')->where('entity_id', $id)->orderBy('id', 'DESC')->limit(12)->get()->getResultArray(),
            'category' => $listing->category_id ? service('categories')->category((int) $listing->category_id, false) : null,
            'canModerate' => service('auth')->can('listings.moderate'),
        ]);
    }

    public function action(int $id, string $action): RedirectResponse
    {
        $listing = service('listings')->find($id);
        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $actor  = $this->requireUser();
        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 480);
        $back   = site_url('admin/publicaciones/' . $id);

        switch ($action) {
            case 'aprobar':
                service('listings')->approve($listing, $actor->id);
                $msg = 'Publicación aprobada.';
                break;
            case 'rechazar':
                if ($reason === '') {
                    return $this->backWith('error', 'Indica el motivo del rechazo: se le explicará al usuario.', $back);
                }
                service('listings')->reject($listing, $reason, $actor->id);
                $msg = 'Publicación rechazada y usuario notificado.';
                break;
            case 'pausar':
                if (! service('listings')->pause($listing, $listing->user_id)) {
                    return $this->backWith('warning', 'Solo se pueden pausar publicaciones que estén publicadas.', $back);
                }
                service('audit')->log('listing_paused_by_staff', 'listing', $id, [], ['reason' => $reason], [], $actor->id);
                $msg = 'Publicación pausada.';
                break;
            case 'eliminar':
                service('listings')->delete($listing, $actor->id, true);
                service('audit')->log('listing_deleted_by_staff', 'listing', $id, [], ['reason' => $reason], [], $actor->id);

                return $this->backWith('success', 'Publicación eliminada.', site_url('admin/publicaciones'));
            default:
                throw PageNotFoundException::forPageNotFound();
        }

        return $this->backWith('success', $msg, $back);
    }
}
