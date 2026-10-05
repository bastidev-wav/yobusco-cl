<?php

declare(strict_types=1);

namespace App\Controllers\Publish;

use App\Controllers\BaseController;
use App\Entities\Listing;
use App\Enums\ListingStatus;
use App\Enums\ListingType;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Asistente de publicación por pasos (producto/empleo/negocio, propiedad, servicio, solicitud).
 * Cada paso guarda en el borrador y valida en el servidor; se puede guardar y salir en cualquier momento.
 * Solo el dueño puede ver o editar un borrador (se comprueba en cada petición).
 */
class Wizard extends BaseController
{
    private const MAX_DRAFTS = 15;

    /** Paso 1 (nuevo borrador): ¿Qué quieres publicar? */
    public function start(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Publicar', 'noindex' => true]);

        $drafts = model(\App\Models\ListingModel::class, false)->where(['user_id' => $user->id, 'status' => ListingStatus::DRAFT->value])->orderBy('updated_at', 'DESC')->findAll(5);

        return view('publish/start', [
            'preselected' => strtoupper((string) $this->request->getGet('tipo')), 'q' => trim((string) $this->request->getGet('q')),
            'searchLog' => (int) $this->request->getGet('busqueda'), 'drafts' => $drafts, 'gate' => service('featureGate')->canCreateListing($user->id),
        ]);
    }

    public function create(): RedirectResponse
    {
        $user = $this->requireUser();
        $kind = strtoupper((string) $this->request->getPost('type'));

        // "PROPERTY" agrupa venta y arriendo: la operación se define dentro del asistente.
        $type = $kind === 'PROPERTY' ? ListingType::PROPERTY_SALE : ListingType::tryFrom($kind);
        if ($type === null || $type === ListingType::PROPERTY_RENT && $kind !== 'PROPERTY_RENT') {
            return $this->backWith('error', 'Selecciona qué quieres publicar.', site_url('publicar'));
        }

        $drafts = model(\App\Models\ListingModel::class, false)->where(['user_id' => $user->id, 'status' => ListingStatus::DRAFT->value])->countAllResults();
        if ($drafts >= self::MAX_DRAFTS) {
            return $this->backWith('warning', 'Tienes muchos borradores. Termina o elimina alguno antes de crear otro.', site_url('cuenta/publicaciones'));
        }

        $listing = service('listings')->createDraft($user, $type);

        // Búsqueda sin resultados convertida en solicitud: el texto buscado pasa a ser el título.
        $q = trim((string) $this->request->getPost('q'));
        if ($type === ListingType::REQUEST) {
            if (mb_strlen($q) >= platform()->titleMinLength) {
                $title = mb_substr(ucfirst($q), 0, platform()->titleMaxLength);
                model(\App\Models\ListingModel::class, false)->update($listing->id, ['title' => $title]);
            }
            if ((int) $this->request->getPost('busqueda') > 0) {
                session()->set('search_log_id', (int) $this->request->getPost('busqueda'));
            }
        }

        // El tipo ya fue elegido: en el flujo general se avanza al paso 2.
        if ($type->flow() === 'general') {
            model(\App\Models\ListingModel::class, false)->update($listing->id, ['wizard_step' => 2]);
        }

        $listing = service('listings')->find($listing->id);

        return redirect()->to(site_url('publicar/' . $listing->id . '/paso/' . service('listingWizard')->resumeKey($listing)));
    }

    public function resume(int $id): RedirectResponse
    {
        $listing = $this->owned($id);

        return redirect()->to(site_url('publicar/' . $listing->id . '/paso/' . service('listingWizard')->resumeKey($listing)));
    }

    public function step(int $id, string $stepKey): string|RedirectResponse
    {
        $listing = $this->owned($id);
        $wizard  = service('listingWizard');
        $step    = $wizard->step($listing, $stepKey);

        if ($step === null) {
            return redirect()->to(site_url('publicar/' . $listing->id));
        }

        service('seo')->set(['title' => 'Publicar · ' . $step['title'], 'noindex' => true]);

        $data = $wizard->viewData($listing, $stepKey);

        return view('publish/wizard', $data + [
            'listing' => $listing, 'step' => $step, 'steps' => $wizard->steps($listing), 'prev' => $wizard->previousKey($listing, $stepKey),
            'next' => $wizard->nextKey($listing, $stepKey), 'user' => $this->user, 'errors' => session('errors') ?? [],
        ]);
    }

    public function save(int $id, string $stepKey): RedirectResponse
    {
        $user    = $this->requireUser();
        $listing = $this->owned($id);
        $wizard  = service('listingWizard');
        $step    = $wizard->step($listing, $stepKey);

        if ($step === null) {
            return redirect()->to(site_url('publicar/' . $listing->id));
        }

        $action = (string) $this->request->getPost('action');
        $input  = $this->request->getPost() ?: [];
        $strict = $action !== 'draft';

        $result = $wizard->save($listing, $stepKey, $input, $user, $strict);
        if (! $result['ok']) {
            return redirect()->to(site_url('publicar/' . $listing->id . '/paso/' . $stepKey))->withInput()->with('errors', $result['errors']);
        }

        // Edición de una publicación ya activa: se vuelve a evaluar el contenido.
        if (in_array($listing->status, ['published', 'paused'], true)) {
            service('listings')->recheckAfterEdit($result['listing']);
        }

        if ($action === 'draft') {
            return redirect()->to(site_url('cuenta/publicaciones'))->with('success', 'Guardamos tu borrador. Puedes continuar cuando quieras.');
        }

        $next = $wizard->nextKey($listing, $stepKey);
        if ($next === null) {
            return $this->publish($listing->id);
        }

        return redirect()->to(site_url('publicar/' . $listing->id . '/paso/' . $next));
    }

    /** Último paso: valida, aplica límites del plan, modera y publica (o deja en revisión). */
    public function publish(int $id): RedirectResponse
    {
        $user    = $this->requireUser();
        $listing = $this->owned($id);

        $result = service('listings')->submit($listing, $user);

        if (! $result['ok']) {
            return redirect()->to(site_url('publicar/' . $listing->id . '/resultado'))->with('publish_errors', $result['errors']);
        }

        $logId = (int) session()->get('search_log_id');
        if ($logId > 0 && $listing->type === ListingType::REQUEST->value) {
            service('search')->markConverted($logId);
            session()->remove('search_log_id');
        }

        $notes = $result['notes'];
        $kind  = (string) $this->request->getPost('promo_kind');

        // Destacar al publicar (opcional, con créditos). Si la publicación quedó en revisión no es visible aún:
        // se avisa y se podrá destacar desde "Mis publicaciones" cuando se apruebe.
        if ($kind !== '' && $kind !== 'none') {
            $fresh = service('listings')->find($listing->id);
            if ($fresh !== null && $fresh->isPublished()) {
                $promo = service('promotions')->purchase($user->id, $fresh, $kind, (int) $this->request->getPost('promo_days'));
                $notes[] = $promo['ok']
                    ? '¡Tu publicación quedó destacada hasta el ' . date_es($promo['ends_at']) . '!'
                    : 'Publicamos tu aviso, pero no pudimos destacarlo: ' . ($promo['error'] ?? 'inténtalo desde Mis publicaciones.');
            } else {
                $notes[] = 'Podrás destacarla desde Mis publicaciones apenas se apruebe: aún no se descontó ningún crédito.';
            }
        }

        return redirect()->to(site_url('publicar/' . $listing->id . '/resultado'))->with('publish_notes', $notes);
    }

    public function result(int $id): string
    {
        $listing = $this->owned($id);
        service('seo')->set(['title' => 'Resultado de tu publicación', 'noindex' => true]);

        $appeal = $listing->status === 'rejected' ? db_connect()->table('moderation_appeals')->where(['item_type' => 'listing', 'item_id' => $listing->id])->orderBy('id', 'DESC')->get(1)->getRowArray() : null;

        return view('publish/result', [
            'listing' => $listing, 'errors' => session('publish_errors') ?? [], 'notes' => session('publish_notes') ?? [],
            'gate' => service('featureGate')->canCreateListing($listing->user_id, $listing->typeEnum(), $listing->id), 'appeal' => $appeal,
        ]);
    }

    private function owned(int $id): Listing
    {
        $listing = service('listings')->findOwned($id, $this->requireUser()->id);

        if ($listing === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $listing;
    }
}
