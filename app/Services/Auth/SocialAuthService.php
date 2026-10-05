<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Entities\User;
use App\Enums\RoleCode;
use App\Libraries\Text;
use App\Models\SocialAccountModel;
use App\Models\UserModel;

/**
 * Vincula identidades sociales con cuentas de YoBusco.
 *
 * Seguridad: solo se vincula por correo si el proveedor garantiza que el correo está verificado
 * (evita toma de cuentas). Las cuentas creadas por login social no tienen contraseña local
 * hasta que el usuario la defina.
 */
class SocialAuthService
{
    /**
     * @param array{id: string, email: string, email_verified: bool, first_name: string, last_name: string} $profile
     *
     * @return array{ok: bool, user?: User, error?: string, created?: bool}
     */
    public function loginOrRegister(string $provider, array $profile): array
    {
        $links = model(SocialAccountModel::class);
        $users = service('users');

        $link = $links->where(['provider' => $provider, 'provider_user_id' => $profile['id']])->first();
        if ($link !== null) {
            $user = $users->find((int) $link['user_id']);

            return $user !== null && $user->canLogin() ? ['ok' => true, 'user' => $user, 'created' => false] : ['ok' => false, 'error' => 'Esta cuenta no puede iniciar sesión.'];
        }

        if (! $profile['email_verified']) {
            return ['ok' => false, 'error' => 'Tu proveedor no confirmó tu correo electrónico. Regístrate con correo y contraseña.'];
        }

        $user    = $users->findByEmail($profile['email']);
        $created = false;

        if ($user === null) {
            $id = model(UserModel::class)->insert([
                'uuid' => Text::uuid(), 'role_id' => service('permissions')->roleId(RoleCode::USER->value), 'email' => $profile['email'],
                'email_verified_at' => now_db(), 'password_hash' => null, 'first_name' => mb_substr($profile['first_name'] ?: 'Usuario', 0, 80),
                'last_name' => mb_substr($profile['last_name'] ?: '-', 0, 80), 'status' => 'active', 'terms_accepted_at' => now_db(), 'privacy_accepted_at' => now_db(),
            ], true);
            db_connect()->table('user_profiles')->insert(['user_id' => $id, 'display_name_mode' => 'full', 'created_at' => now_db(), 'updated_at' => now_db()]);
            db_connect()->table('credits')->insert(['user_id' => $id, 'balance' => 0, 'lifetime_earned' => 0, 'lifetime_spent' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);
            $user    = $users->find((int) $id);
            $created = true;
            $users->recordConsent((int) $id, 'terms', true);
            $users->recordConsent((int) $id, 'privacy', true);
            service('audit')->log('register', 'user', (int) $id, [], ['provider' => $provider], [], (int) $id);
            service('analytics')->track('register', ['user_id' => (int) $id, 'meta' => ['provider' => $provider]]);
            service('mail')->send($user->email, 'welcome', ['name' => $user->first_name, 'url' => site_url('cuenta')]);
        } elseif (! $user->canLogin()) {
            return ['ok' => false, 'error' => 'Esta cuenta no puede iniciar sesión.'];
        } elseif (! $user->isEmailVerified()) {
            // Anti "pre-hijacking": si alguien registró antes este correo con una contraseña y nunca lo verificó, no se
            // le entrega la cuenta al proveedor social (quien la creó podría seguir entrando con esa contraseña).
            if ($user->hasPassword()) {
                return ['ok' => false, 'error' => 'Ya existe una cuenta con ese correo que no fue verificada. Confirma tu correo con el enlace que te enviamos o recupera tu contraseña.'];
            }
            model(UserModel::class)->update($user->id, ['email_verified_at' => now_db()]);
        }

        $links->insert(['user_id' => $user->id, 'provider' => $provider, 'provider_user_id' => $profile['id'], 'email' => $profile['email']]);
        service('audit')->log('social_linked', 'user', $user->id, [], ['provider' => $provider], [], $user->id);

        return ['ok' => true, 'user' => $users->find($user->id), 'created' => $created];
    }
}
