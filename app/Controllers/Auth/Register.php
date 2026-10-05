<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\Phone;
use CodeIgniter\HTTP\RedirectResponse;
use Config\OAuth;

/**
 * Registro: nombre, apellidos, correo, teléfono y contraseña. El resto de los datos
 * (RUT, dirección, foto) se solicitan de forma progresiva desde la cuenta.
 */
class Register extends BaseController
{
    public function form(): string
    {
        $oauth = config(OAuth::class);

        return view('auth/register', ['google' => $oauth->googleEnabled(), 'facebook' => $oauth->facebookEnabled(), 'back' => (string) $this->request->getGet('volver')]);
    }

    public function create(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'first_name'      => 'required|min_length[2]|max_length[80]',
            'last_name'       => 'required|min_length[2]|max_length[80]',
            'email'           => 'required|valid_email|max_length[190]|is_unique[users.email]',
            'phone'           => 'required|valid_cl_phone',
            'password'        => 'required|max_length[128]|strong_password',
            'password_repeat' => 'required|matches[password]',
            'accept_terms'    => 'required',
        ], [
            'first_name' => ['required' => 'Ingresa tu nombre.', 'min_length' => 'El nombre es demasiado corto.'],
            'last_name'  => ['required' => 'Ingresa tus apellidos.', 'min_length' => 'Los apellidos son demasiado cortos.'],
            'email'      => ['required' => 'Ingresa tu correo.', 'valid_email' => 'Ingresa un correo válido.', 'is_unique' => 'Ya existe una cuenta con ese correo. ¿Quieres iniciar sesión?'],
            'phone'      => ['required' => 'Ingresa tu teléfono.'],
            'password'   => ['required' => 'Crea una contraseña.'],
            'password_repeat' => ['required' => 'Repite tu contraseña.', 'matches' => 'Las contraseñas no coinciden.'],
            'accept_terms' => ['required' => 'Debes aceptar los términos y la política de privacidad.'],
        ]);

        // El teléfono (normalizado) también debe ser único.
        if (! isset($errors['phone']) && model(\App\Models\UserModel::class)->where('phone', Phone::normalize((string) $this->request->getPost('phone')))->countAllResults() > 0) {
            $errors['phone'] = 'Ese teléfono ya está asociado a otra cuenta.';
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $user = service('users')->register([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'email' => $data['email'], 'phone' => $data['phone'],
            'password' => $data['password'], 'marketing_opt_in' => (bool) $this->request->getPost('marketing_opt_in'),
        ]);

        service('auth')->loginUser($user, false, 'register');

        return redirect()->to($this->safeReturnUrl((string) $this->request->getPost('volver'), site_url('cuenta')))
            ->with('success', '¡Bienvenido/a, ' . $user->first_name . '! Te enviamos un correo para verificar tu dirección.');
    }
}
