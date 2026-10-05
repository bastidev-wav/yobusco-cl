<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Panel profesional: perfil público, portafolio, leads (solicitudes que coinciden), cotizaciones,
 * clientes, visitas, contactos, conversión, reputación e ingresos.
 */
class Professional extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Panel profesional', 'noindex' => true]);

        $profiles = service('profiles');
        $profile  = $profiles->professional($user->id);
        $gate     = service('featureGate');

        $leads = [];
        if ($profile !== null) {
            $leads = service('matching')->leadsFor($user->id, 12);
            preload_favorites([]);
        }

        $services = service('categories')->category('servicios');

        return view('account/professional', [
            'user' => $user, 'profile' => $profile, 'stats' => $profiles->stats($user->id), 'leads' => $leads, 'canLeads' => $gate->canReceiveLeads($user->id),
            'quoteGate' => $gate->canSendQuote($user->id), 'portfolio' => $profile ? $profiles->portfolio('professional', (int) $profile['id']) : [],
            'reviews' => service('reviews')->summary($user->id), 'subcategories' => $services['subs'] ?? [], 'communes' => array_values(service('geo')->communes()),
            'recentQuotes' => array_slice(service('quotes')->forProfessional($user->id, 8), 0, 8), 'canCreate' => $gate->canCreateProfessionalProfile($user->id),
            'analytics' => $gate->analyticsLevel($user->id),
        ]);
    }

    public function save(): RedirectResponse
    {
        $user     = $this->requireUser();
        $profiles = service('profiles');

        if ($profiles->professional($user->id) === null) {
            $created = $profiles->createProfessional($user, ['headline' => (string) $this->request->getPost('headline')]);
            if (! $created['ok']) {
                return $this->backWith('error', $created['error'] ?? 'No pudimos activar tu perfil.', site_url('cuenta/profesional'));
            }
            if (! $this->request->getPost('about') && ! $this->request->getPost('experience_years')) {
                return $this->backWith('success', '¡Perfil profesional activado! Completa tus datos para destacar.', site_url('cuenta/profesional'));
            }
        }

        $result = $profiles->updateProfessional($user, $this->request->getPost() ?: []);

        return $result['ok']
            ? $this->backWith('success', 'Perfil profesional actualizado.', site_url('cuenta/profesional'))
            : redirect()->back()->withInput()->with('errors', $result['errors']);
    }

    public function addPortfolio(): RedirectResponse
    {
        $user = $this->requireUser();
        $file = $this->request->getFile('image');

        if ($file === null || ! $file->isValid()) {
            return $this->backWith('error', 'Selecciona una imagen.', site_url('cuenta/profesional') . '#portafolio');
        }

        $upload = service('images')->upload($file, $user->id, 'portfolio');
        if (! $upload['ok']) {
            return $this->backWith('error', $upload['error'] ?? 'No pudimos subir la imagen.', site_url('cuenta/profesional') . '#portafolio');
        }

        $result = service('profiles')->addPortfolioItem($user, 'professional', $upload['asset']->id, (string) $this->request->getPost('title'), (string) $this->request->getPost('description'));

        return $result['ok']
            ? $this->backWith('success', 'Trabajo agregado al portafolio (se muestra tras la revisión automática de la imagen).', site_url('cuenta/profesional') . '#portafolio')
            : $this->backWith('error', $result['error'] ?? 'No pudimos agregarlo.', site_url('cuenta/profesional') . '#portafolio');
    }

    public function removePortfolio(int $id): RedirectResponse
    {
        service('profiles')->removePortfolioItem($this->requireUser(), $id);

        return $this->backWith('success', 'Elemento eliminado del portafolio.', site_url('cuenta/profesional') . '#portafolio');
    }
}
