<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Perfil: datos básicos, foto, direcciones privadas y preferencias de comunicaciones.
 */
class Settings extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Perfil y configuración', 'noindex' => true]);

        $profile = service('users')->profile($user->id) ?? [];

        return view('account/settings', [
            'user' => $user, 'profile' => $profile, 'public' => service('users')->publicProfile($user->id), 'addresses' => service('users')->addresses($user->id),
            'regions' => service('geo')->regions(), 'communes' => array_values(service('geo')->communes()), 'completion' => service('users')->completion($user),
        ]);
    }

    public function profile(): RedirectResponse
    {
        $user = $this->requireUser();
        [$data, $errors] = $this->validateInput([
            'first_name' => 'required|min_length[2]|max_length[80]', 'last_name' => 'required|min_length[2]|max_length[80]',
            'bio' => 'permit_empty|max_length[600]', 'website' => 'permit_empty|max_length[190]', 'commune_id' => 'permit_empty|is_natural_no_zero',
            'birth_date' => 'permit_empty|valid_date[Y-m-d]',
        ], ['first_name' => ['required' => 'Ingresa tu nombre.'], 'last_name' => ['required' => 'Ingresa tus apellidos.']]);

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        service('users')->updateProfile($user, $data);

        return $this->backWith('success', 'Perfil actualizado.', site_url('cuenta/configuracion'));
    }

    public function avatar(): RedirectResponse
    {
        $user = $this->requireUser();
        $file = $this->request->getFile('avatar');

        if ($file === null || ! $file->isValid()) {
            return $this->backWith('error', 'Selecciona una imagen para tu foto de perfil.', site_url('cuenta/configuracion'));
        }

        $result = service('images')->upload($file, $user->id, 'avatar');
        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'No pudimos subir la foto.', site_url('cuenta/configuracion'));
        }

        service('users')->setAvatar($user, $result['asset']->id);

        return $this->backWith('success', 'Actualizamos tu foto. Si requiere revisión, se mostrará al ser aprobada.', site_url('cuenta/configuracion'));
    }

    public function notifications(): RedirectResponse
    {
        $user = $this->requireUser();
        service('users')->updateNotificationPreferences($user, $this->request->getPost() ?: []);

        return $this->backWith('success', 'Guardamos tus preferencias de comunicación.', site_url('cuenta/configuracion') . '#comunicaciones');
    }

    public function saveAddress(): RedirectResponse
    {
        $user = $this->requireUser();
        [$data, $errors] = $this->validateInput([
            'street' => 'required|max_length[160]', 'number' => 'permit_empty|max_length[20]', 'apartment' => 'permit_empty|max_length[20]',
            'commune_id' => 'required|is_natural_no_zero', 'postal_code' => 'permit_empty|max_length[12]', 'label' => 'permit_empty|max_length[40]',
        ], ['street' => ['required' => 'Ingresa la calle.'], 'commune_id' => ['required' => 'Selecciona la comuna.']]);

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $id = (int) $this->request->getPost('address_id') ?: null;
        service('users')->saveAddress($user, $data + ['is_default' => $this->request->getPost('is_default')], $id);

        return $this->backWith('success', 'Dirección guardada (es privada: nunca se muestra públicamente).', site_url('cuenta/configuracion') . '#direcciones');
    }

    public function deleteAddress(int $id): RedirectResponse
    {
        service('users')->deleteAddress($this->requireUser(), $id);

        return $this->backWith('success', 'Dirección eliminada.', site_url('cuenta/configuracion') . '#direcciones');
    }
}
