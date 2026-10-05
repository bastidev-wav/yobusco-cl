<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Enums\RoleCode;
use App\Libraries\Identity;
use App\Libraries\Password;
use App\Libraries\Phone;
use App\Libraries\Rut;
use App\Libraries\Text;
use App\Models\UserAddressModel;
use App\Models\UserConsentModel;
use App\Models\UserModel;
use App\Models\UserProfileModel;
use Config\Platform;
use Throwable;

/**
 * Casos de uso de usuarios: registro, perfil, privacidad, RUT, credenciales,
 * direcciones, perfil público, exportación y eliminación de datos.
 */
class UserService
{
    public const TERMS_VERSION   = '2026-10';
    public const PRIVACY_VERSION = '2026-10';

    public function __construct(private readonly ?Platform $config = null)
    {
    }

    // ------------------------------------------------------------------
    // Registro
    // ------------------------------------------------------------------

    /**
     * @param array{first_name: string, last_name: string, email: string, phone: string, password: string, marketing_opt_in?: bool|int|string|null} $data
     */
    public function register(array $data): User
    {
        $db    = db_connect();
        $users = model(UserModel::class);
        $email = mb_strtolower(trim($data['email']));
        $phone = Phone::normalize($data['phone'] ?? null);

        $db->transStart();

        $userId = $users->insert([
            'uuid'                => Text::uuid(),
            'role_id'             => service('permissions')->roleId(RoleCode::USER->value),
            'email'               => $email,
            'phone'               => $phone,
            'password_hash'       => Password::hash($data['password']),
            'password_changed_at' => now_db(),
            'first_name'          => $this->cleanName($data['first_name']),
            'last_name'           => $this->cleanName($data['last_name']),
            'status'              => 'active',
            'terms_accepted_at'   => now_db(),
            'privacy_accepted_at' => now_db(),
            'marketing_opt_in'    => ! empty($data['marketing_opt_in']) ? 1 : 0,
        ], true);

        model(UserProfileModel::class)->insert([
            'user_id'                => $userId,
            'display_name_mode'      => 'full',
            'notify_email_marketing' => ! empty($data['marketing_opt_in']) ? 1 : 0,
            'profile_completion'     => 0,
        ]);

        $db->table('credits')->insert(['user_id' => $userId, 'balance' => 0, 'lifetime_earned' => 0, 'lifetime_spent' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);

        $this->recordConsent($userId, 'terms', true);
        $this->recordConsent($userId, 'privacy', true);
        $this->recordConsent($userId, 'marketing', ! empty($data['marketing_opt_in']));

        $db->transComplete();

        $user = $this->find($userId);
        $this->refreshCompletion($user);

        service('audit')->log('register', 'user', $userId, [], ['email' => $email], [], $userId);
        service('analytics')->track('register', ['user_id' => $userId]);
        service('verification')->sendEmailVerification($user);
        service('mail')->send($email, 'welcome', ['name' => $user->first_name, 'url' => site_url('cuenta')]);

        return $user;
    }

    public function find(int $id): ?User
    {
        return model(UserModel::class)->select('users.*, roles.code AS role_code')
            ->join('roles', 'roles.id = users.role_id')->find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return model(UserModel::class)->select('users.*, roles.code AS role_code')
            ->join('roles', 'roles.id = users.role_id')->where('users.email', mb_strtolower(trim($email)))->first();
    }

    public function findByUuid(string $uuid): ?User
    {
        return model(UserModel::class)->select('users.*, roles.code AS role_code')
            ->join('roles', 'roles.id = users.role_id')->where('users.uuid', $uuid)->first();
    }

    /** @return array<string, mixed>|null */
    public function profile(int $userId): ?array
    {
        return model(UserProfileModel::class)->find($userId);
    }

    // ------------------------------------------------------------------
    // Perfil y privacidad
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data first_name, last_name, bio, website, commune_id, birth_date
     */
    public function updateProfile(User $user, array $data): void
    {
        $userFields = [];
        foreach (['first_name', 'last_name'] as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                $userFields[$key] = $this->cleanName((string) $data[$key]);
            }
        }

        if ($userFields !== []) {
            model(UserModel::class)->update($user->id, $userFields);
        }

        $profileFields = [];
        if (array_key_exists('bio', $data)) {
            $profileFields['bio'] = $this->cleanText((string) $data['bio'], 600) ?: null;
        }
        if (array_key_exists('website', $data)) {
            $profileFields['website'] = $this->cleanUrl((string) $data['website']);
        }
        if (array_key_exists('commune_id', $data)) {
            $profileFields['commune_id'] = $data['commune_id'] !== '' && $data['commune_id'] !== null ? (int) $data['commune_id'] : null;
        }
        if (array_key_exists('birth_date', $data)) {
            $profileFields['birth_date'] = $data['birth_date'] ?: null;
        }

        if ($profileFields !== []) {
            model(UserProfileModel::class)->update($user->id, $profileFields);
        }

        service('audit')->log('profile_updated', 'user', $user->id, [], array_keys($userFields + $profileFields), [], $user->id);
        $this->refreshCompletion($this->find($user->id));
    }

    /**
     * Qué se muestra públicamente. Por defecto todo lo privado permanece oculto.
     *
     * @param array<string, mixed> $prefs display_name_mode, alias, show_phone, show_email, show_commune, show_rating, show_member_since
     */
    public function updatePrivacy(User $user, array $prefs): void
    {
        $mode = in_array($prefs['display_name_mode'] ?? 'full', ['full', 'first_initial', 'alias'], true) ? $prefs['display_name_mode'] : 'full';
        $alias = $this->cleanText((string) ($prefs['alias'] ?? ''), 60);

        if ($mode === 'alias' && $alias === '') {
            $mode = 'first_initial';
        }

        model(UserProfileModel::class)->update($user->id, [
            'display_name_mode' => $mode,
            'alias'             => $alias !== '' ? $alias : null,
            'show_phone'        => ! empty($prefs['show_phone']) ? 1 : 0,
            'show_email'        => ! empty($prefs['show_email']) ? 1 : 0,
            'show_commune'      => ! empty($prefs['show_commune']) ? 1 : 0,
            'show_rating'       => ! empty($prefs['show_rating']) ? 1 : 0,
            'show_member_since' => ! empty($prefs['show_member_since']) ? 1 : 0,
        ]);

        service('audit')->log('privacy_updated', 'user', $user->id, [], $prefs, [], $user->id);
    }

    /**
     * @param array<string, mixed> $prefs
     */
    public function updateNotificationPreferences(User $user, array $prefs): void
    {
        model(UserProfileModel::class)->update($user->id, [
            'notify_email_messages'  => ! empty($prefs['notify_email_messages']) ? 1 : 0,
            'notify_email_quotes'    => ! empty($prefs['notify_email_quotes']) ? 1 : 0,
            'notify_email_matches'   => ! empty($prefs['notify_email_matches']) ? 1 : 0,
            'notify_email_marketing' => ! empty($prefs['notify_email_marketing']) ? 1 : 0,
        ]);
        model(UserModel::class)->update($user->id, ['marketing_opt_in' => ! empty($prefs['notify_email_marketing']) ? 1 : 0]);
        $this->recordConsent($user->id, 'marketing', ! empty($prefs['notify_email_marketing']));
    }

    public function setAvatar(User $user, ?int $mediaAssetId): void
    {
        model(UserProfileModel::class)->update($user->id, ['avatar_media_id' => $mediaAssetId]);
        $this->refreshCompletion($this->find($user->id));
    }

    // ------------------------------------------------------------------
    // RUT, contraseña y correo
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, error?: string}
     */
    public function setRut(User $user, string $rut): array
    {
        $vault = service('rutVault');

        if (! Rut::isValid($rut)) {
            return ['ok' => false, 'error' => 'El RUT ingresado no es válido.'];
        }

        if ($vault->isTaken($rut, $user->id)) {
            return ['ok' => false, 'error' => 'Ese RUT ya está registrado en otra cuenta.'];
        }

        $sealed  = $vault->seal($rut);
        $changed = $user->hasRut() && $user->rut_hash !== $sealed['hash'];

        $update = ['rut_enc' => $sealed['enc'], 'rut_hash' => $sealed['hash']];
        if ($changed) {
            // Un RUT distinto invalida la verificación de identidad previa.
            $update['identity_verified_at'] = null;
        }

        model(UserModel::class)->update($user->id, $update);
        service('audit')->log($changed ? 'rut_changed' : 'rut_set', 'user', $user->id, [], [], [], $user->id);
        $this->refreshCompletion($this->find($user->id));

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function changePassword(User $user, string $current, string $new): array
    {
        if (! Password::verify($current, $user->password_hash)) {
            service('audit')->log('password_change_failed', 'user', $user->id, [], [], [], $user->id);

            return ['ok' => false, 'error' => 'La contraseña actual no es correcta.'];
        }

        $error = Password::validate($new, $this->config()->passwordMinLength, ['email' => $user->email, 'first_name' => $user->first_name, 'last_name' => $user->last_name]);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $this->applyNewPassword($user, $new);
        service('mail')->send($user->email, 'password_changed', ['name' => $user->first_name]);

        return ['ok' => true];
    }

    /**
     * Completa la recuperación de contraseña con un token válido.
     *
     * @return array{ok: bool, error?: string, user?: User}
     */
    public function resetPassword(string $token, string $new): array
    {
        $verification = service('verification');
        $row          = $verification->findPasswordReset($token);

        if ($row === null) {
            return ['ok' => false, 'error' => 'El enlace no es válido o ya venció. Solicita uno nuevo.'];
        }

        $user = $this->find((int) $row['user_id']);
        if ($user === null) {
            return ['ok' => false, 'error' => 'El enlace no es válido.'];
        }

        $error = Password::validate($new, $this->config()->passwordMinLength, ['email' => $user->email, 'first_name' => $user->first_name, 'last_name' => $user->last_name]);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $this->applyNewPassword($user, $new);
        $verification->consumePasswordReset((int) $row['id']);
        // Verificó acceso a su correo: se considera verificado.
        if (! $user->isEmailVerified()) {
            model(UserModel::class)->update($user->id, ['email_verified_at' => now_db()]);
        }
        service('mail')->send($user->email, 'password_changed', ['name' => $user->first_name]);

        return ['ok' => true, 'user' => $this->find($user->id)];
    }

    /**
     * Solicitud de recuperación. Siempre responde igual (no revela si el correo existe).
     */
    public function requestPasswordReset(string $email): void
    {
        $user = $this->findByEmail($email);

        if ($user === null || ! $user->canLogin()) {
            return;
        }

        $token = service('verification')->createPasswordReset($user);
        if ($token === null) {
            return;
        }

        service('audit')->log('password_reset_requested', 'user', $user->id, [], [], [], $user->id);
        service('mail')->send($user->email, 'password_reset', [
            'name'    => $user->first_name,
            'url'     => site_url('recuperar/' . $token),
            'minutes' => $this->config()->resetTokenMinutes,
        ]);
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function requestEmailChange(User $user, string $newEmail, string $password): array
    {
        if (! Password::verify($password, $user->password_hash)) {
            return ['ok' => false, 'error' => 'La contraseña no es correcta.'];
        }

        $newEmail = mb_strtolower(trim($newEmail));
        if ($newEmail === $user->email) {
            return ['ok' => false, 'error' => 'Ese ya es tu correo actual.'];
        }

        if (model(UserModel::class)->where('email', $newEmail)->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'Ese correo ya está en uso.'];
        }

        if (! service('verification')->sendEmailVerification($user, $newEmail)) {
            return ['ok' => false, 'error' => 'Solicitaste demasiados correos. Intenta nuevamente más tarde.'];
        }

        return ['ok' => true];
    }

    // ------------------------------------------------------------------
    // Direcciones (privadas)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     */
    public function saveAddress(User $user, array $data, ?int $addressId = null): int
    {
        $model   = model(UserAddressModel::class);
        $payload = [
            'user_id'     => $user->id,
            'label'       => $this->cleanText((string) ($data['label'] ?? 'Casa'), 40) ?: 'Casa',
            'street'      => $this->cleanText((string) $data['street'], 160),
            'number'      => $this->cleanText((string) ($data['number'] ?? ''), 20) ?: null,
            'apartment'   => $this->cleanText((string) ($data['apartment'] ?? ''), 20) ?: null,
            'commune_id'  => ! empty($data['commune_id']) ? (int) $data['commune_id'] : null,
            'city'        => $this->cleanText((string) ($data['city'] ?? ''), 100) ?: null,
            'region_id'   => ! empty($data['region_id']) ? (int) $data['region_id'] : null,
            'postal_code' => $this->cleanText((string) ($data['postal_code'] ?? ''), 12) ?: null,
            'is_default'  => ! empty($data['is_default']) ? 1 : 0,
        ];

        if ($payload['commune_id'] !== null) {
            $commune = db_connect()->table('communes')->where('id', $payload['commune_id'])->get()->getRowArray();
            if ($commune !== null) {
                $payload['region_id'] ??= (int) $commune['region_id'];
                $payload['city'] ??= $commune['city'];
            }
        }

        if ($addressId !== null) {
            $owned = $model->where(['id' => $addressId, 'user_id' => $user->id])->first();
            if ($owned === null) {
                throw new \RuntimeException('Dirección no encontrada.');
            }
            $model->update($addressId, $payload);
        } else {
            $addressId = (int) $model->insert($payload, true);
        }

        if ($payload['is_default'] === 1) {
            $model->where('user_id', $user->id)->where('id !=', $addressId)->set(['is_default' => 0])->update();
        }

        service('audit')->log('address_saved', 'user_address', $addressId, [], [], [], $user->id);
        $this->refreshCompletion($this->find($user->id));

        return $addressId;
    }

    public function deleteAddress(User $user, int $addressId): void
    {
        model(UserAddressModel::class)->where(['id' => $addressId, 'user_id' => $user->id])->delete();
        service('audit')->log('address_deleted', 'user_address', $addressId, [], [], [], $user->id);
    }

    /** @return list<array<string, mixed>> */
    public function addresses(int $userId): array
    {
        return model(UserAddressModel::class)->where('user_id', $userId)->orderBy('is_default', 'DESC')->findAll();
    }

    // ------------------------------------------------------------------
    // Perfil público (minimización de datos)
    // ------------------------------------------------------------------

    /**
     * Solo expone lo que el usuario decidió publicar. Nunca RUT, dirección, email ni
     * teléfono salvo que lo haya habilitado explícitamente.
     *
     * @return array<string, mixed>|null
     */
    public function publicProfile(int|string $idOrUuid): ?array
    {
        $builder = db_connect()->table('users u')
            ->select('u.id, u.uuid, u.first_name, u.last_name, u.phone, u.email, u.created_at, u.status, '
                . 'u.email_verified_at, u.phone_verified_at, u.identity_verified_at, u.business_verified_at, '
                . 'p.display_name_mode, p.alias, p.bio, p.website, p.show_phone, p.show_email, p.show_commune, p.show_rating, p.show_member_since, '
                . 'p.rating_avg, p.rating_count, p.deals_completed, c.name AS commune_name, c.city AS commune_city, '
                . "(SELECT m.uuid FROM media_assets m WHERE m.id = p.avatar_media_id AND m.moderation_status IN ('safe','suspicious') AND m.deleted_at IS NULL) AS avatar_uuid")
            ->join('user_profiles p', 'p.user_id = u.id', 'left')
            ->join('communes c', 'c.id = p.commune_id', 'left')
            ->where('u.deleted_at', null);

        is_int($idOrUuid) ? $builder->where('u.id', $idOrUuid) : $builder->where('u.uuid', $idOrUuid);
        $row = $builder->get()->getRowArray();

        if ($row === null || in_array($row['status'], ['deleted', 'banned'], true)) {
            return null;
        }

        return [
            'id'            => (int) $row['id'],
            'uuid'          => $row['uuid'],
            'name'          => Identity::displayName($row['first_name'], $row['last_name'], $row['display_name_mode'] ?? 'full', $row['alias']),
            'avatar_uuid'   => $row['avatar_uuid'],
            'bio'           => $row['bio'],
            'website'       => $row['website'],
            'commune'       => ! empty($row['show_commune']) ? $row['commune_name'] : null,
            'city'          => ! empty($row['show_commune']) ? $row['commune_city'] : null,
            'rating_avg'    => ! empty($row['show_rating']) ? (float) $row['rating_avg'] : null,
            'rating_count'  => ! empty($row['show_rating']) ? (int) $row['rating_count'] : null,
            'deals'         => (int) $row['deals_completed'],
            'member_since'  => ! empty($row['show_member_since']) ? $row['created_at'] : null,
            'phone'         => ! empty($row['show_phone']) ? $row['phone'] : null,
            'email'         => ! empty($row['show_email']) ? $row['email'] : null,
            'badges'        => [
                'email'    => ! empty($row['email_verified_at']),
                'phone'    => ! empty($row['phone_verified_at']),
                'identity' => ! empty($row['identity_verified_at']),
                'business' => ! empty($row['business_verified_at']),
            ],
        ];
    }

    /**
     * Completitud del perfil (solicitud progresiva de datos).
     *
     * @return array{percent: int, missing: list<array{key: string, label: string, url: string}>}
     */
    public function completion(User $user): array
    {
        $profile   = $this->profile($user->id) ?? [];
        $hasAddr   = model(UserAddressModel::class)->where('user_id', $user->id)->countAllResults() > 0;
        $checklist = [
            ['email', 'Verifica tu correo', 15, $user->isEmailVerified(), site_url('cuenta/verificacion')],
            ['phone', 'Verifica tu teléfono', 15, $user->isPhoneVerified(), site_url('cuenta/verificacion')],
            ['avatar', 'Agrega una foto de perfil', 15, ! empty($profile['avatar_media_id']), site_url('cuenta/configuracion')],
            ['bio', 'Cuenta algo sobre ti', 10, ! empty($profile['bio']), site_url('cuenta/configuracion')],
            ['commune', 'Indica tu comuna', 10, ! empty($profile['commune_id']), site_url('cuenta/configuracion')],
            ['rut', 'Agrega tu RUT (privado)', 20, $user->hasRut(), site_url('cuenta/seguridad')],
            ['address', 'Guarda una dirección (privada)', 15, $hasAddr, site_url('cuenta/configuracion#direcciones')],
        ];

        $score   = 0;
        $missing = [];
        foreach ($checklist as [$key, $label, $weight, $done, $url]) {
            if ($done) {
                $score += $weight;
            } else {
                $missing[] = ['key' => $key, 'label' => $label, 'url' => $url];
            }
        }

        return ['percent' => $score, 'missing' => $missing];
    }

    public function refreshCompletion(?User $user): void
    {
        if ($user === null) {
            return;
        }

        model(UserProfileModel::class)->update($user->id, ['profile_completion' => $this->completion($user)['percent']]);
    }

    // ------------------------------------------------------------------
    // Administración de cuentas
    // ------------------------------------------------------------------

    public function changeRole(User $target, string $roleCode, User $actor): bool
    {
        $permissions = service('permissions');

        // Defensa en profundidad: la ruta ya exige el permiso, pero el servicio también lo comprueba.
        if (! $permissions->roleHas($actor->role_id, 'users.change_role')) {
            return false;
        }

        $newRoleId   = $permissions->roleId($roleCode);
        $newLevel    = $permissions->roleLevel($newRoleId);
        $actorLevel  = $permissions->roleLevel($actor->role_id);
        $targetLevel = $permissions->roleLevel($target->role_id);

        // Nadie puede asignar un rol igual o superior al propio, ni modificar a alguien de nivel igual o mayor.
        $isSuper = $actor->roleCode() === RoleCode::SUPER_ADMIN->value;
        if (! $isSuper && ($newLevel >= $actorLevel || $targetLevel >= $actorLevel)) {
            return false;
        }

        if ($target->id === $actor->id && $newLevel < $actorLevel) {
            return false; // no auto-degradarse por accidente
        }

        model(UserModel::class)->update($target->id, ['role_id' => $newRoleId]);
        service('audit')->log('role_changed', 'user', $target->id, ['role' => $target->roleCode()], ['role' => $roleCode], [], $actor->id);

        return true;
    }

    public function setStatus(User $target, string $status, User $actor, ?string $reason = null): bool
    {
        if (! in_array($status, ['active', 'suspended', 'banned'], true) || $target->id === $actor->id) {
            return false;
        }

        $permissions = service('permissions');
        if (! $permissions->roleHas($actor->role_id, 'users.suspend') || $permissions->roleLevel($target->role_id) >= $permissions->roleLevel($actor->role_id)) {
            return false;
        }

        model(UserModel::class)->update($target->id, [
            'status' => $status, 'suspended_reason' => $status === 'active' ? null : $reason,
        ]);

        if ($status !== 'active') {
            service('auth')->revokeAllRemembered($target->id);
            $this->pauseListingsForSuspension($target->id);
        } else {
            $this->restoreListingsAfterSuspension($target->id);
        }

        service('audit')->log('user_status_' . $status, 'user', $target->id, ['status' => $target->status], ['status' => $status], ['reason' => $reason], $actor->id);

        if ($status !== 'active') {
            service('notifications')->notify($target->id, 'security', [
                'title' => $status === 'suspended' ? 'Tu cuenta fue suspendida' : 'Tu cuenta fue bloqueada',
                'body'  => $reason ?: 'Revisa nuestras políticas de publicación y moderación.',
                'url'   => site_url('politicas-moderacion'),
            ], false);
        }

        return true;
    }

    /**
     * Al suspender/bloquear una cuenta sus publicaciones vigentes se pausan. Se marcan con la señal
     * `owner_suspended` para poder restituir SOLO esas (no las que el usuario pausó por su cuenta).
     */
    private function pauseListingsForSuspension(int $userId): void
    {
        $model = model(\App\Models\ListingModel::class, false);
        foreach ($model->where(['user_id' => $userId, 'status' => 'published'])->findAll() as $listing) {
            $flags   = array_values(array_filter((array) ($listing->moderation_flags ?? []), static fn ($f): bool => ($f['code'] ?? '') !== 'owner_suspended'));
            $flags[] = ['code' => 'owner_suspended', 'label' => 'Pausada por suspensión de la cuenta', 'weight' => 0];
            $model->update($listing->id, ['status' => 'paused', 'moderation_flags' => $flags]);
            service('queue')->dispatch(\App\Jobs\IndexListingJob::class, ['listing_id' => $listing->id], 'search');
        }
    }

    private function restoreListingsAfterSuspension(int $userId): void
    {
        $model = model(\App\Models\ListingModel::class, false);
        foreach ($model->where(['user_id' => $userId, 'status' => 'paused'])->findAll() as $listing) {
            $flags = (array) ($listing->moderation_flags ?? []);
            if (! in_array('owner_suspended', array_column($flags, 'code'), true)) {
                continue;
            }

            $remaining = array_values(array_filter($flags, static fn ($f): bool => ($f['code'] ?? '') !== 'owner_suspended'));
            $expired   = $listing->expires_at !== null && strtotime((string) $listing->expires_at) < time();
            $model->update($listing->id, ['status' => $expired ? 'expired' : 'published', 'moderation_flags' => $remaining ?: null]);
            service('queue')->dispatch(\App\Jobs\IndexListingJob::class, ['listing_id' => $listing->id], 'search');
        }
    }

    // ------------------------------------------------------------------
    // Consentimientos, exportación y eliminación
    // ------------------------------------------------------------------

    public function recordConsent(?int $userId, string $type, bool $granted, ?string $version = null): void
    {
        model(UserConsentModel::class)->insert([
            'user_id' => $userId, 'consent_type' => $type,
            'version' => $version ?? ($type === 'privacy' ? self::PRIVACY_VERSION : self::TERMS_VERSION),
            'granted' => $granted ? 1 : 0, 'ip' => client_ip(), 'user_agent' => client_user_agent(),
        ]);
    }

    /**
     * Exportación de datos personales (derecho de acceso/portabilidad).
     *
     * @return array<string, mixed>
     */
    public function exportData(User $user): array
    {
        $db   = db_connect();
        $rut  = service('rutVault')->decrypt($user->rut_enc);
        $own  = static fn (string $table, string $col = 'user_id'): array => $db->table($table)->where($col, $user->id)->get()->getResultArray();

        $listings = $db->table('listings')->select('id, type, status, title, description, price, currency, city, created_at, published_at')
            ->where('user_id', $user->id)->get()->getResultArray();

        $messages = $db->table('messages m')->select('m.id, m.conversation_id, m.type, m.body, m.created_at')
            ->where('m.sender_id', $user->id)->where('m.deleted_at', null)->get()->getResultArray();

        $this->audit('data_exported', $user);

        return [
            'exportado_el' => date('c'),
            'cuenta'       => [
                'uuid' => $user->uuid, 'nombre' => $user->first_name, 'apellidos' => $user->last_name,
                'email' => $user->email, 'telefono' => $user->phone, 'rut' => $rut,
                'estado' => $user->status, 'creada' => (string) $user->created_at,
                'email_verificado' => $user->isEmailVerified(), 'telefono_verificado' => $user->isPhoneVerified(),
            ],
            'perfil'        => $this->profile($user->id),
            'direcciones'   => $own('user_addresses'),
            'publicaciones' => $listings,
            'favoritos'     => $own('favorites'),
            'mensajes_enviados' => $messages,
            'cotizaciones'  => $db->table('quotes')->where('professional_id', $user->id)->get()->getResultArray(),
            'resenas_escritas'  => $own('reviews', 'reviewer_id'),
            'resenas_recibidas' => $own('reviews', 'reviewee_id'),
            'pagos'         => $db->table('payments')->select('transaction_id, purpose, provider, amount, currency, status, created_at')->where('user_id', $user->id)->get()->getResultArray(),
            'datos_facturacion' => service('taxDocuments')->exportFor($user->id),
            'consentimientos' => $own('user_consents'),
            'notificaciones'  => $db->table('notifications')->select('type, title, body, created_at')->where('user_id', $user->id)->get()->getResultArray(),
        ];
    }

    /**
     * Programa la eliminación de la cuenta (período de gracia de 15 días).
     *
     * @return array{ok: bool, error?: string}
     */
    public function requestDeletion(User $user, string $password): array
    {
        if (! Password::verify($password, $user->password_hash)) {
            return ['ok' => false, 'error' => 'La contraseña no es correcta.'];
        }

        model(UserModel::class)->update($user->id, ['status' => 'pending_deletion', 'deletion_requested_at' => now_db()]);
        db_connect()->table('listings')->where('user_id', $user->id)->whereIn('status', ['published', 'pending'])
            ->update(['status' => 'paused', 'updated_at' => now_db()]);

        service('audit')->log('account_deletion_requested', 'user', $user->id, [], [], [], $user->id);
        service('mail')->send($user->email, 'security_alert', [
            'name'    => $user->first_name,
            'message' => 'Programamos la eliminación de tu cuenta. Tienes 15 días para cancelarla iniciando sesión; después tus datos personales se eliminarán de forma definitiva.',
        ]);

        return ['ok' => true];
    }

    public function cancelDeletion(User $user): void
    {
        if ($user->status !== 'pending_deletion') {
            return;
        }

        model(UserModel::class)->update($user->id, ['status' => 'active', 'deletion_requested_at' => null]);
        service('audit')->log('account_deletion_cancelled', 'user', $user->id, [], [], [], $user->id);
    }

    /**
     * Anonimiza definitivamente a un usuario (se ejecuta al vencer el período de gracia).
     * Conserva pagos y auditoría por obligaciones legales/contables, sin datos personales.
     */
    public function anonymize(int $userId): void
    {
        $db   = db_connect();
        $user = $this->find($userId);
        if ($user === null || $user->status === 'deleted') {
            return;
        }

        $db->transStart();

        $db->table('users')->where('id', $userId)->update([
            'email' => 'eliminado+' . $userId . '@yobusco.invalid', 'phone' => null, 'password_hash' => null,
            'first_name' => 'Usuario', 'last_name' => 'eliminado', 'status' => 'deleted',
            'rut_enc' => null, 'rut_hash' => null, 'email_verified_at' => null, 'phone_verified_at' => null,
            'identity_verified_at' => null, 'business_verified_at' => null, 'suspended_reason' => null,
            'deleted_at' => now_db(), 'updated_at' => now_db(),
        ]);
        $db->table('user_profiles')->where('user_id', $userId)->update([
            'alias' => null, 'bio' => null, 'avatar_media_id' => null, 'birth_date' => null, 'website' => null,
            'commune_id' => null, 'preferences' => null, 'updated_at' => now_db(),
        ]);
        $db->table('user_addresses')->where('user_id', $userId)->delete();
        // Los datos de facturación se borran; los documentos tributarios ya emitidos se conservan (obligación legal), sin correo de contacto.
        $db->table('billing_profiles')->where('user_id', $userId)->delete();
        $db->table('tax_documents')->where('user_id', $userId)->update(['buyer_email' => null]);
        $db->table('social_accounts')->where('user_id', $userId)->delete();
        $db->table('remember_tokens')->where('user_id', $userId)->delete();
        $db->table('user_verifications')->where('user_id', $userId)->delete();
        $db->table('favorites')->where('user_id', $userId)->delete();
        $db->table('notifications')->where('user_id', $userId)->delete();
        $db->table('listings')->where('user_id', $userId)->update(['status' => 'deleted', 'deleted_at' => now_db(), 'updated_at' => now_db()]);
        $db->table('messages')->where('sender_id', $userId)->update(['body' => null, 'payload' => null, 'deleted_at' => now_db()]);

        $db->transComplete();

        try {
            service('images')->purgeUserMedia($userId);
        } catch (Throwable $e) {
            log_message('error', 'Error purgando medios del usuario ' . $userId . ': ' . $e->getMessage());
        }

        service('audit')->log('account_anonymized', 'user', $userId, [], [], [], $userId);
    }

    /**
     * Procesa cuentas cuyo período de gracia venció. Devuelve cuántas anonimizó.
     */
    public function purgeExpiredDeletions(int $graceDays = 15): int
    {
        $rows = db_connect()->table('users')->select('id')->where('status', 'pending_deletion')
            ->where('deletion_requested_at <=', now_db(-$graceDays * 86400))->get()->getResultArray();

        foreach ($rows as $row) {
            $this->anonymize((int) $row['id']);
        }

        return count($rows);
    }

    // ------------------------------------------------------------------

    private function applyNewPassword(User $user, string $plain): void
    {
        model(UserModel::class)->update($user->id, ['password_hash' => Password::hash($plain), 'password_changed_at' => now_db()]);
        service('auth')->revokeAllRemembered($user->id);
        service('audit')->log('password_changed', 'user', $user->id, [], [], [], $user->id);

        // Mantener válida la sesión actual del propio usuario; las demás quedan invalidadas.
        if (service('auth')->id() === $user->id) {
            session()->set('auth_at', time() + 1);
        }
    }

    private function audit(string $action, User $user): void
    {
        service('audit')->log($action, 'user', $user->id, [], [], [], $user->id);
    }

    private function cleanName(string $name): string
    {
        $name = preg_replace('/[^\p{L}\p{M}\s\'\-\.]/u', '', trim($name)) ?? '';

        return mb_substr(preg_replace('/\s+/', ' ', $name) ?? '', 0, 80);
    }

    private function cleanText(string $text, int $max): string
    {
        return mb_substr(trim(strip_tags($text)), 0, $max);
    }

    private function cleanUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? mb_substr($url, 0, 190) : null;
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }
}
