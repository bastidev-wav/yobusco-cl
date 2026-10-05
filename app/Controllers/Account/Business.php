<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Panel de empresa: perfil comercial, sucursales, equipo, publicaciones, leads, cotizaciones y estadísticas.
 * Requiere un plan con perfil de empresa (FeatureGate::canCreateBusinessProfile).
 */
class Business extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Panel de empresa', 'noindex' => true]);

        $profiles = service('profiles');
        $business = $profiles->business($user->id);
        $gate     = service('featureGate');

        $rut = $business && ! empty($business['rut_enc']) ? \App\Libraries\Rut::mask((string) service('rutVault')->decrypt($business['rut_enc'])) : null;

        return view('account/business', [
            'user' => $user, 'business' => $business, 'rutMasked' => $rut, 'canCreate' => $gate->canCreateBusinessProfile($user->id),
            'branches' => $business ? $profiles->branches((int) $business['id']) : [], 'employees' => $business ? $profiles->employees((int) $business['id']) : [],
            'stats' => $profiles->stats($user->id), 'maxBranches' => $gate->maxBranches($user->id), 'maxTeam' => $gate->maxTeamMembers($user->id),
            'canCampaigns' => $gate->canRunCampaigns($user->id), 'communes' => array_values(service('geo')->communes()), 'leads' => $business ? service('matching')->leadsFor($user->id, 6) : [],
            'recentQuotes' => service('quotes')->forProfessional($user->id, 6), 'analytics' => $gate->analyticsLevel($user->id),
            'promotions' => db_connect()->table('listing_promotions lp')->select('lp.*, l.title')->join('listings l', 'l.id = lp.listing_id')->where('lp.user_id', $user->id)->orderBy('lp.id', 'DESC')->limit(6)->get()->getResultArray(),
        ]);
    }

    public function save(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('profiles')->saveBusiness($user, $this->request->getPost() ?: []);

        return $result['ok']
            ? $this->backWith('success', 'Perfil de empresa guardado.', site_url('cuenta/empresa'))
            : redirect()->back()->withInput()->with('errors', $result['errors']);
    }

    public function logo(): RedirectResponse
    {
        $user     = $this->requireUser();
        $business = service('profiles')->business($user->id);
        $file     = $this->request->getFile('logo');

        if ($business === null || $file === null || ! $file->isValid()) {
            return $this->backWith('error', 'Primero crea el perfil y selecciona una imagen.', site_url('cuenta/empresa'));
        }

        $upload = service('images')->upload($file, $user->id, 'logo');
        if (! $upload['ok']) {
            return $this->backWith('error', $upload['error'] ?? 'No pudimos subir el logo.', site_url('cuenta/empresa'));
        }

        model(\App\Models\BusinessProfileModel::class)->update($business['id'], ['logo_media_id' => $upload['asset']->id]);

        return $this->backWith('success', 'Logo actualizado.', site_url('cuenta/empresa'));
    }

    public function saveBranch(): RedirectResponse
    {
        $result = service('profiles')->saveBranch($this->requireUser(), $this->request->getPost() ?: [], (int) $this->request->getPost('branch_id') ?: null);

        return $result['ok'] ? $this->backWith('success', 'Sucursal guardada.', site_url('cuenta/empresa') . '#sucursales') : $this->backWith('error', $result['error'] ?? 'No pudimos guardar la sucursal.', site_url('cuenta/empresa') . '#sucursales');
    }

    public function deleteBranch(int $id): RedirectResponse
    {
        service('profiles')->deleteBranch($this->requireUser(), $id);

        return $this->backWith('success', 'Sucursal eliminada.', site_url('cuenta/empresa') . '#sucursales');
    }

    public function invite(): RedirectResponse
    {
        $result = service('profiles')->inviteEmployee($this->requireUser(), (string) $this->request->getPost('name'), (string) $this->request->getPost('email'), (string) $this->request->getPost('job_title'));

        return $result['ok'] ? $this->backWith('success', 'Integrante agregado al equipo.', site_url('cuenta/empresa') . '#equipo') : $this->backWith('error', $result['error'] ?? 'No pudimos agregarlo.', site_url('cuenta/empresa') . '#equipo');
    }

    public function removeEmployee(int $id): RedirectResponse
    {
        service('profiles')->removeEmployee($this->requireUser(), $id);

        return $this->backWith('success', 'Integrante eliminado del equipo.', site_url('cuenta/empresa') . '#equipo');
    }
}
