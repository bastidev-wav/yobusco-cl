<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Operaciones (cotización aceptada o venta/arriendo) y reputación: solo se puede calificar a la
 * contraparte de una operación completada, una vez por operación.
 */
class Deals extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Operaciones', 'noindex' => true]);

        return view('account/deals', ['deals' => service('deals')->forUser($user->id), 'userId' => $user->id]);
    }

    public function complete(int $id): RedirectResponse
    {
        $user = $this->requireUser();

        return service('deals')->complete($id, $user->id)
            ? $this->backWith('success', 'Operación completada. Ya pueden calificarse mutuamente.', site_url('cuenta/operaciones'))
            : $this->backWith('error', 'No se pudo completar la operación.', site_url('cuenta/operaciones'));
    }

    public function reviewForm(int $dealId): string|RedirectResponse
    {
        $user  = $this->requireUser();
        $check = service('reviews')->canReview($user->id, $dealId);
        if (! $check['ok']) {
            return $this->backWith('warning', $check['error'], site_url('cuenta/operaciones'));
        }

        service('seo')->set(['title' => 'Calificar', 'noindex' => true]);
        $deal        = $check['deal'];
        $counterpart = service('users')->publicProfile($deal->counterpartOf($user->id));
        $listing     = $deal->listing_id ? service('listings')->find((int) $deal->listing_id) : null;

        return view('account/review_form', ['deal' => $deal, 'counterpart' => $counterpart, 'listing' => $listing, 'criteria' => \App\Services\ReviewService::CRITERIA]);
    }

    public function review(int $dealId): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('reviews')->create($user->id, $dealId, $this->request->getPost() ?: []);

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('errors', $result['errors']);
        }

        return $this->backWith('success', '¡Gracias por tu reseña! Ayuda a que otros usuarios decidan con confianza.', site_url('cuenta/operaciones'));
    }

    public function received(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Mis reseñas', 'noindex' => true]);

        return view('account/reviews', ['reviews' => service('reviews')->forUser($user->id, 50), 'summary' => service('reviews')->summary($user->id)]);
    }

    public function reply(int $reviewId): RedirectResponse
    {
        $user = $this->requireUser();
        if (! service('reviews')->reply($reviewId, $user->id, (string) $this->request->getPost('reply'))) {
            return $this->backWith('error', 'No pudimos publicar tu respuesta.', site_url('cuenta/resenas'));
        }

        return $this->backWith('success', 'Respuesta publicada.', site_url('cuenta/resenas'));
    }
}
