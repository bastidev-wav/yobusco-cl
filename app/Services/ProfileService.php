<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Enums\RoleCode;
use App\Libraries\Identity;
use App\Libraries\Phone;
use App\Libraries\Rut;
use App\Libraries\Text;
use App\Models\BusinessBranchModel;
use App\Models\BusinessEmployeeModel;
use App\Models\BusinessProfileModel;
use App\Models\PortfolioItemModel;
use App\Models\ProfessionalProfileModel;
use App\Models\UserModel;

/**
 * Perfiles profesionales y de empresa: creación, edición, portafolio, sucursales, equipo
 * y directorios públicos. Los datos legales (razón social, RUT) nunca se exponen públicamente.
 */
class ProfileService
{
    // ------------------------------------------------------------------
    // Perfil profesional
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function professional(int $userId): ?array
    {
        return model(ProfessionalProfileModel::class)->where('user_id', $userId)->first();
    }

    /**
     * Activa el perfil profesional (y el rol PROFESSIONAL si es un usuario común).
     *
     * @return array{ok: bool, error?: string, profile?: array<string, mixed>}
     */
    public function createProfessional(User $user, array $input = []): array
    {
        if (! service('featureGate')->canCreateProfessionalProfile($user->id)) {
            return ['ok' => false, 'error' => 'Tu plan actual no incluye perfil profesional.'];
        }

        $existing = $this->professional($user->id);
        if ($existing !== null) {
            return ['ok' => true, 'profile' => $existing];
        }

        $slug = $this->uniqueSlug('professional_profiles', trim($user->first_name . ' ' . $user->last_name));
        $id   = model(ProfessionalProfileModel::class)->insert([
            'user_id' => $user->id, 'slug' => $slug, 'headline' => mb_substr(trim(strip_tags((string) ($input['headline'] ?? ''))), 0, 160) ?: null,
            'is_public' => 1, 'coverage_type' => 'commune',
        ], true);

        if ($user->roleCode() === RoleCode::USER->value) {
            model(UserModel::class)->update($user->id, ['role_id' => service('permissions')->roleId(RoleCode::PROFESSIONAL->value)]);
            service('auth')->refresh();
        }

        service('audit')->log('professional_profile_created', 'professional_profile', (int) $id, [], [], [], $user->id);

        return ['ok' => true, 'profile' => model(ProfessionalProfileModel::class)->find($id)];
    }

    /**
     * @param array<string, mixed> $input headline, about, experience_years, certifications, languages, specialties[], coverage_type, coverage_radius_km, coverage_communes[], rate_from, website, social[], is_public
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function updateProfessional(User $user, array $input): array
    {
        $profile = $this->professional($user->id);
        if ($profile === null) {
            return ['ok' => false, 'errors' => ['_' => 'Primero activa tu perfil profesional.']];
        }

        $errors = [];
        $years  = ($input['experience_years'] ?? '') === '' ? null : (int) $input['experience_years'];
        if ($years !== null && ($years < 0 || $years > 70)) {
            $errors['experience_years'] = 'Los años de experiencia deben estar entre 0 y 70.';
        }

        $coverage = $input['coverage_type'] ?? 'commune';
        if (! in_array($coverage, ['commune', 'region', 'country', 'radius'], true)) {
            $errors['coverage_type'] = 'Cobertura no válida.';
        }

        $radius = $coverage === 'radius' ? (int) ($input['coverage_radius_km'] ?? 0) : null;
        if ($coverage === 'radius' && ($radius < 1 || $radius > 2000)) {
            $errors['coverage_radius_km'] = 'Indica un radio entre 1 y 2000 km.';
        }

        $website = $this->url((string) ($input['website'] ?? ''));
        if (($input['website'] ?? '') !== '' && $website === null) {
            $errors['website'] = 'El sitio web no es una URL válida.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $about = trim(strip_tags((string) ($input['about'] ?? '')));
        $about = service('textModeration')->maskPii(mb_substr($about, 0, 3000));
        $communes = array_values(array_filter(array_map('intval', (array) ($input['coverage_communes'] ?? [])), static fn (int $id): bool => service('geo')->commune($id) !== null));
        $specialties = array_values(array_unique(array_map('intval', (array) ($input['specialties'] ?? []))));

        model(ProfessionalProfileModel::class)->update($profile['id'], [
            'headline' => mb_substr(trim(strip_tags((string) ($input['headline'] ?? ''))), 0, 160) ?: null,
            'about' => $about ?: null, 'experience_years' => $years,
            'certifications' => $this->lines($input['certifications'] ?? '', 10, 120), 'languages' => $this->lines($input['languages'] ?? '', 8, 40),
            'specialties' => $specialties ?: null, 'coverage_type' => $coverage, 'coverage_radius_km' => $radius,
            'coverage_communes' => $communes ?: null,
            'rate_from' => ($input['rate_from'] ?? '') !== '' ? max((float) preg_replace('/[^\d.]/', '', str_replace('.', '', (string) $input['rate_from'])), 0) : null,
            'website' => $website, 'social' => $this->social((array) ($input['social'] ?? [])), 'is_public' => ! empty($input['is_public']) ? 1 : 0,
        ]);

        return ['ok' => true, 'errors' => []];
    }

    // ------------------------------------------------------------------
    // Portafolio
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, error?: string}
     */
    public function addPortfolioItem(User $user, string $owner, int $mediaAssetId, string $title, ?string $description = null, ?string $url = null): array
    {
        $title = trim(strip_tags($title));
        if ($title === '' || mb_strlen($title) > 160) {
            return ['ok' => false, 'error' => 'Escribe un título (máximo 160 caracteres).'];
        }

        $asset = model(\App\Models\MediaAssetModel::class)->where(['id' => $mediaAssetId, 'owner_user_id' => $user->id])->first();
        if ($asset === null) {
            return ['ok' => false, 'error' => 'La imagen no es válida.'];
        }

        $professional = $this->professional($user->id);
        $business     = $this->business($user->id);
        if ($owner === 'business' ? $business === null : $professional === null) {
            return ['ok' => false, 'error' => 'No tienes ese perfil activo.'];
        }

        model(PortfolioItemModel::class)->insert([
            'professional_id' => $owner === 'business' ? null : $professional['id'], 'business_id' => $owner === 'business' ? $business['id'] : null,
            'title' => $title, 'description' => $description ? mb_substr(trim(strip_tags($description)), 0, 1000) : null,
            'media_asset_id' => $mediaAssetId, 'url' => $this->url((string) $url), 'position' => 0,
        ]);

        return ['ok' => true];
    }

    public function removePortfolioItem(User $user, int $itemId): bool
    {
        $item = model(PortfolioItemModel::class)->find($itemId);
        if ($item === null) {
            return false;
        }

        $professional = $this->professional($user->id);
        $business     = $this->business($user->id);
        $owns         = ($professional !== null && (int) $item['professional_id'] === (int) $professional['id'])
            || ($business !== null && (int) $item['business_id'] === (int) $business['id']);
        if (! $owns) {
            return false;
        }

        model(PortfolioItemModel::class)->delete($itemId);

        return true;
    }

    /** @return list<array<string, mixed>> */
    public function portfolio(string $owner, int $profileId): array
    {
        return db_connect()->table('portfolio_items pi')->select('pi.id, pi.title, pi.description, pi.url, m.uuid')
            ->join('media_assets m', "m.id = pi.media_asset_id AND m.deleted_at IS NULL AND m.moderation_status IN ('safe','suspicious')")
            ->where($owner === 'business' ? 'pi.business_id' : 'pi.professional_id', $profileId)->orderBy('pi.position')->orderBy('pi.id', 'DESC')->get()->getResultArray();
    }

    // ------------------------------------------------------------------
    // Empresa
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function business(int $userId): ?array
    {
        return model(BusinessProfileModel::class)->where('owner_user_id', $userId)->first();
    }

    /**
     * Crea o actualiza el perfil de empresa. El RUT de empresa se valida, cifra y no se duplica.
     *
     * @param array<string, mixed> $input trade_name, legal_name, rut, description, address_line, show_address, commune_id, phone, email, website, social[], is_real_estate
     *
     * @return array{ok: bool, errors: array<string, string>, profile?: array<string, mixed>}
     */
    public function saveBusiness(User $user, array $input): array
    {
        $existing = $this->business($user->id);

        if ($existing === null && ! service('featureGate')->canCreateBusinessProfile($user->id)) {
            return ['ok' => false, 'errors' => ['_' => 'El perfil de empresa está disponible desde el plan Empresa.']];
        }

        $errors = [];
        $name   = trim(strip_tags((string) ($input['trade_name'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            $errors['trade_name'] = 'Indica el nombre comercial (2 a 160 caracteres).';
        }

        $rutData = [];
        $rut     = trim((string) ($input['rut'] ?? ''));
        if ($rut !== '') {
            if (! Rut::isValid($rut)) {
                $errors['rut'] = 'El RUT de la empresa no es válido.';
            } elseif (service('rutVault')->isTaken($rut, null, $existing['id'] ?? null)) {
                $errors['rut'] = 'Ese RUT ya está registrado.';
            } else {
                $sealed  = service('rutVault')->seal($rut);
                $rutData = ['rut_enc' => $sealed['enc'], 'rut_hash' => $sealed['hash']];
            }
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && ! Phone::isValid($phone)) {
            $errors['phone'] = 'Ingresa un teléfono chileno válido.';
        }
        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'El correo de contacto no es válido.';
        }
        $website = $this->url((string) ($input['website'] ?? ''));
        if (($input['website'] ?? '') !== '' && $website === null) {
            $errors['website'] = 'El sitio web no es una URL válida.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $communeId = ! empty($input['commune_id']) && service('geo')->commune((int) $input['commune_id']) !== null ? (int) $input['commune_id'] : null;
        $isRealEstate = ! empty($input['is_real_estate']);

        $data = [
            'trade_name' => $name, 'legal_name' => mb_substr(trim(strip_tags((string) ($input['legal_name'] ?? ''))), 0, 190) ?: null,
            'description' => service('textModeration')->maskPii(mb_substr(trim(strip_tags((string) ($input['description'] ?? ''))), 0, 3000)) ?: null,
            'address_line' => mb_substr(trim(strip_tags((string) ($input['address_line'] ?? ''))), 0, 255) ?: null,
            'show_address' => ! empty($input['show_address']) ? 1 : 0, 'commune_id' => $communeId,
            'phone' => $phone !== '' ? Phone::normalize($phone) : null, 'email' => $email !== '' ? mb_strtolower($email) : null,
            'website' => $website, 'social' => $this->social((array) ($input['social'] ?? [])), 'is_real_estate' => $isRealEstate ? 1 : 0,
        ] + $rutData;

        if ($existing === null) {
            $id = model(BusinessProfileModel::class)->insert($data + ['owner_user_id' => $user->id, 'slug' => $this->uniqueSlug('business_profiles', $name), 'status' => 'active'], true);
            $this->promoteBusinessRole($user, $isRealEstate);
            service('audit')->log('business_profile_created', 'business_profile', (int) $id, [], ['trade_name' => $name], [], $user->id);
        } else {
            $id = (int) $existing['id'];
            model(BusinessProfileModel::class)->update($id, $data);
            service('audit')->log('business_profile_updated', 'business_profile', $id, [], ['trade_name' => $name], [], $user->id);
            if ($isRealEstate && $user->roleCode() === RoleCode::BUSINESS->value) {
                $this->promoteBusinessRole($user, true);
            }
        }

        return ['ok' => true, 'errors' => [], 'profile' => model(BusinessProfileModel::class)->find($id)];
    }

    /**
     * @param array<string, mixed> $input name, address_line, commune_id, phone, lat, lng, is_main
     *
     * @return array{ok: bool, error?: string}
     */
    public function saveBranch(User $user, array $input, ?int $branchId = null): array
    {
        $business = $this->business($user->id);
        if ($business === null) {
            return ['ok' => false, 'error' => 'Primero crea el perfil de tu empresa.'];
        }

        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Indica el nombre de la sucursal.'];
        }

        $model = model(BusinessBranchModel::class);
        if ($branchId === null) {
            $max   = service('featureGate')->maxBranches($user->id);
            $count = $model->where('business_id', $business['id'])->countAllResults();
            if ($max !== -1 && $count >= $max) {
                return ['ok' => false, 'error' => $max === 0 ? 'Tu plan no incluye sucursales.' : "Tu plan permite hasta {$max} sucursales."];
            }
        }

        $lat = is_numeric($input['lat'] ?? null) ? (float) $input['lat'] : null;
        $lng = is_numeric($input['lng'] ?? null) ? (float) $input['lng'] : null;
        $communeId = ! empty($input['commune_id']) ? (int) $input['commune_id'] : null;
        if (($lat === null || $lng === null) && $communeId !== null && ($commune = service('geo')->commune($communeId)) !== null) {
            [$lat, $lng] = [(float) $commune['lat'], (float) $commune['lng']];
        }

        $data = [
            'business_id' => $business['id'], 'name' => mb_substr($name, 0, 120), 'address_line' => mb_substr(trim(strip_tags((string) ($input['address_line'] ?? ''))), 0, 255) ?: null,
            'commune_id' => $communeId, 'phone' => Phone::normalize($input['phone'] ?? null), 'lat' => $lat, 'lng' => $lng, 'is_main' => ! empty($input['is_main']) ? 1 : 0,
        ];

        if ($branchId !== null) {
            if ($model->where(['id' => $branchId, 'business_id' => $business['id']])->first() === null) {
                return ['ok' => false, 'error' => 'Sucursal no encontrada.'];
            }
            $model->update($branchId, $data);
        } else {
            $branchId = (int) $model->insert($data, true);
        }

        if ($data['is_main'] === 1) {
            $model->where('business_id', $business['id'])->where('id !=', $branchId)->set(['is_main' => 0])->update();
        }

        return ['ok' => true];
    }

    public function deleteBranch(User $user, int $branchId): bool
    {
        $business = $this->business($user->id);

        return $business !== null && model(BusinessBranchModel::class)->where(['id' => $branchId, 'business_id' => $business['id']])->delete() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function branches(int $businessId): array
    {
        return db_connect()->table('business_branches b')->select('b.*, c.name AS commune_name')->join('communes c', 'c.id = b.commune_id', 'left')
            ->where('b.business_id', $businessId)->orderBy('b.is_main', 'DESC')->get()->getResultArray();
    }

    /**
     * Invita un integrante al equipo (se vincula a su cuenta si ya existe).
     *
     * @return array{ok: bool, error?: string}
     */
    public function inviteEmployee(User $owner, string $name, string $email, ?string $jobTitle): array
    {
        $business = $this->business($owner->id);
        if ($business === null) {
            return ['ok' => false, 'error' => 'Primero crea el perfil de tu empresa.'];
        }

        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || trim($name) === '') {
            return ['ok' => false, 'error' => 'Indica un nombre y un correo válidos.'];
        }

        $max   = service('featureGate')->maxTeamMembers($owner->id);
        $count = model(BusinessEmployeeModel::class)->where('business_id', $business['id'])->where('status !=', 'removed')->countAllResults();
        if ($max !== -1 && $count >= $max) {
            return ['ok' => false, 'error' => $max === 0 ? 'Tu plan no incluye equipo.' : "Tu plan permite hasta {$max} integrantes."];
        }

        if (model(BusinessEmployeeModel::class)->where(['business_id' => $business['id'], 'email' => $email])->where('status !=', 'removed')->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'Ese correo ya está en tu equipo.'];
        }

        $linked = model(UserModel::class)->where('email', $email)->first();
        model(BusinessEmployeeModel::class)->insert([
            'business_id' => $business['id'], 'user_id' => $linked?->id, 'name' => mb_substr(trim(strip_tags($name)), 0, 120),
            'email' => $email, 'job_title' => $jobTitle ? mb_substr(trim(strip_tags($jobTitle)), 0, 120) : null, 'status' => $linked ? 'active' : 'invited',
        ]);

        return ['ok' => true];
    }

    public function removeEmployee(User $owner, int $employeeId): bool
    {
        $business = $this->business($owner->id);

        return $business !== null && model(BusinessEmployeeModel::class)->where(['id' => $employeeId, 'business_id' => $business['id']])->set(['status' => 'removed'])->update() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function employees(int $businessId): array
    {
        return model(BusinessEmployeeModel::class)->where('business_id', $businessId)->where('status !=', 'removed')->orderBy('id')->findAll();
    }

    // ------------------------------------------------------------------
    // Directorios públicos
    // ------------------------------------------------------------------

    /**
     * @param array{q?: string, subcategoria?: int, comuna?: int, region?: int, orden?: string} $filters
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function listProfessionals(array $filters, int $limit = 24, int $offset = 0): array
    {
        $build = function () use ($filters) {
            $b = db_connect()->table('professional_profiles pp')
                ->join('users u', 'u.id = pp.user_id')->join('user_profiles p', 'p.user_id = u.id', 'left')->join('communes c', 'c.id = p.commune_id', 'left')
                ->where('pp.is_public', 1)->where('u.status', 'active')->where('u.deleted_at', null);

            if (! empty($filters['q'])) {
                $like = $filters['q'];
                $b->groupStart()->like('pp.headline', $like)->orLike('pp.about', $like)->orLike('u.first_name', $like)->orLike('u.last_name', $like)->groupEnd();
            }
            if (! empty($filters['comuna'])) {
                $b->where('p.commune_id', (int) $filters['comuna']);
            }
            if (! empty($filters['region'])) {
                $b->where('c.region_id', (int) $filters['region']);
            }
            if (! empty($filters['subcategoria'])) {
                $b->where('EXISTS (SELECT 1 FROM listings l WHERE l.user_id = pp.user_id AND l.type = \'SERVICE\' AND l.status = \'published\' AND l.deleted_at IS NULL AND l.subcategory_id = ' . (int) $filters['subcategoria'] . ')', null, false);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $order = match ($filters['orden'] ?? 'rating') {
            'recientes' => ['pp.id', 'DESC'], 'experiencia' => ['pp.experience_years', 'DESC'], default => ['p.rating_avg', 'DESC'],
        };

        $rows = $build()->select('pp.id, pp.slug, pp.headline, pp.experience_years, pp.rate_from, u.id AS user_id, u.first_name, u.last_name, u.uuid, '
            . 'u.email_verified_at, u.phone_verified_at, u.identity_verified_at, p.display_name_mode, p.alias, p.rating_avg, p.rating_count, p.deals_completed, c.name AS commune_name, '
            . "(SELECT m.uuid FROM media_assets m WHERE m.id = p.avatar_media_id AND m.moderation_status IN ('safe','suspicious') AND m.deleted_at IS NULL) AS avatar_uuid, "
            . "(SELECT COUNT(*) FROM listings l WHERE l.user_id = pp.user_id AND l.type = 'SERVICE' AND l.status = 'published' AND l.deleted_at IS NULL) AS services_count")
            ->orderBy($order[0], $order[1])->orderBy('pp.id', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['display_name'] = Identity::displayName($row['first_name'], $row['last_name'], $row['display_name_mode'] ?? 'full', $row['alias'] ?? null);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function publicProfessional(string $slug): ?array
    {
        $pp = model(ProfessionalProfileModel::class)->where(['slug' => $slug, 'is_public' => 1])->first();
        if ($pp === null) {
            return null;
        }

        $user = service('users')->publicProfile((int) $pp['user_id']);
        if ($user === null) {
            return null;
        }

        return [
            'profile' => $pp, 'user' => $user, 'portfolio' => $this->portfolio('professional', (int) $pp['id']),
            'reviews' => service('reviews')->forUser((int) $pp['user_id'], 6), 'summary' => service('reviews')->summary((int) $pp['user_id']),
        ];
    }

    /**
     * @param array{q?: string, comuna?: int, region?: int, inmobiliaria?: bool} $filters
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function listBusinesses(array $filters, int $limit = 24, int $offset = 0): array
    {
        $build = function () use ($filters) {
            $b = db_connect()->table('business_profiles b')->join('users u', 'u.id = b.owner_user_id')->join('communes c', 'c.id = b.commune_id', 'left')
                ->where('b.status', 'active')->where('b.deleted_at', null)->where('u.status', 'active');
            if (! empty($filters['q'])) {
                $b->groupStart()->like('b.trade_name', $filters['q'])->orLike('b.description', $filters['q'])->groupEnd();
            }
            if (! empty($filters['comuna'])) {
                $b->where('b.commune_id', (int) $filters['comuna']);
            }
            if (! empty($filters['region'])) {
                $b->where('c.region_id', (int) $filters['region']);
            }
            if (! empty($filters['inmobiliaria'])) {
                $b->where('b.is_real_estate', 1);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('b.id, b.slug, b.trade_name, b.description, b.is_real_estate, b.website, c.name AS commune_name, u.business_verified_at, '
            . "(SELECT m.uuid FROM media_assets m WHERE m.id = b.logo_media_id AND m.moderation_status IN ('safe','suspicious') AND m.deleted_at IS NULL) AS logo_uuid, "
            . "(SELECT COUNT(*) FROM listings l WHERE l.user_id = b.owner_user_id AND l.status = 'published' AND l.deleted_at IS NULL) AS listings_count, "
            . '(SELECT p.rating_avg FROM user_profiles p WHERE p.user_id = b.owner_user_id) AS rating_avg, (SELECT p.rating_count FROM user_profiles p WHERE p.user_id = b.owner_user_id) AS rating_count')
            ->orderBy('u.business_verified_at IS NULL', 'ASC', false)->orderBy('b.id', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Vista pública de la empresa: SIN RUT, razón social ni dirección salvo que el dueño la haya habilitado.
     *
     * @return array<string, mixed>|null
     */
    public function publicBusiness(string $slug): ?array
    {
        $b = model(BusinessProfileModel::class)->where(['slug' => $slug, 'status' => 'active'])->first();
        if ($b === null) {
            return null;
        }

        $owner = service('users')->publicProfile((int) $b['owner_user_id']);
        if ($owner === null) {
            return null;
        }

        $commune = service('geo')->commune($b['commune_id'] !== null ? (int) $b['commune_id'] : null);
        $logo    = $b['logo_media_id'] !== null ? model(\App\Models\MediaAssetModel::class)->find((int) $b['logo_media_id']) : null;

        $public = [
            'id' => (int) $b['id'], 'slug' => $b['slug'], 'name' => $b['trade_name'], 'description' => $b['description'], 'website' => $b['website'],
            'phone' => $b['phone'], 'email' => $b['email'], 'social' => $b['social'] ?? [], 'is_real_estate' => (bool) $b['is_real_estate'],
            'address' => ! empty($b['show_address']) ? $b['address_line'] : null, 'commune' => $commune['name'] ?? null,
            'logo_uuid' => $logo !== null && $logo->isPubliclyVisible() ? $logo->uuid : null, 'verified' => ! empty($owner['badges']['business']),
        ];

        return [
            'business' => $public, 'owner' => $owner, 'branches' => array_map(static fn (array $br): array => ['name' => $br['name'], 'address' => $br['address_line'], 'commune' => $br['commune_name'], 'lat' => $br['lat'], 'lng' => $br['lng'], 'is_main' => (bool) $br['is_main']], $this->branches((int) $b['id'])),
            'portfolio' => $this->portfolio('business', (int) $b['id']), 'summary' => service('reviews')->summary((int) $b['owner_user_id']),
        ];
    }

    // ------------------------------------------------------------------
    // Paneles
    // ------------------------------------------------------------------

    /**
     * Métricas del panel profesional / empresa.
     *
     * @return array<string, mixed>
     */
    public function stats(int $userId): array
    {
        $db = db_connect();
        $pp = $this->professional($userId) ?? [];

        $totals = $db->table('listings')->select('COALESCE(SUM(views_count),0) AS views, COALESCE(SUM(contacts_count),0) AS contacts, COALESCE(SUM(impressions_count),0) AS impressions, COALESCE(SUM(favorites_count),0) AS favorites, COUNT(*) AS listings')
            ->where('user_id', $userId)->where('deleted_at', null)->whereIn('status', ['published', 'paused', 'sold', 'rented', 'expired'])->get()->getRowArray();

        $quotes = $db->table('quotes')->select('COUNT(*) AS sent, SUM(status = \'accepted\') AS accepted, COALESCE(SUM(CASE WHEN status = \'accepted\' THEN price END),0) AS accepted_value')
            ->where('professional_id', $userId)->get()->getRowArray();

        $income = $db->table('deals')->select('COALESCE(SUM(amount),0) AS total')->where(['seller_id' => $userId])->whereIn('status', ['open', 'completed'])->get()->getRowArray();
        $clients = $db->table('deals')->select('COUNT(DISTINCT buyer_id) AS total')->where('seller_id', $userId)->get()->getRowArray();

        $views    = (int) $totals['views'];
        $contacts = (int) $totals['contacts'];

        return [
            'views' => $views, 'contacts' => $contacts, 'impressions' => (int) $totals['impressions'], 'favorites' => (int) $totals['favorites'], 'listings' => (int) $totals['listings'],
            'quotes_sent' => (int) ($quotes['sent'] ?? 0), 'quotes_accepted' => (int) ($quotes['accepted'] ?? 0),
            'conversion' => $views > 0 ? round($contacts / $views * 100, 1) : 0.0,
            'quote_conversion' => ($quotes['sent'] ?? 0) > 0 ? round((int) $quotes['accepted'] / (int) $quotes['sent'] * 100, 1) : 0.0,
            'income' => (float) ($income['total'] ?? 0), 'clients' => (int) ($clients['total'] ?? 0), 'leads' => (int) ($pp['leads_count'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------

    private function promoteBusinessRole(User $user, bool $realEstate): void
    {
        $current = $user->roleCode();
        if (in_array($current, [RoleCode::MODERATOR->value, RoleCode::ADMIN->value, RoleCode::SUPER_ADMIN->value], true)) {
            return;
        }

        $target = $realEstate ? RoleCode::REAL_ESTATE : RoleCode::BUSINESS;
        if ($current !== $target->value) {
            model(UserModel::class)->update($user->id, ['role_id' => service('permissions')->roleId($target->value)]);
            service('auth')->refresh();
        }
    }

    private function uniqueSlug(string $table, string $base): string
    {
        $slug = Text::slug($base, 60);
        $try  = $slug;
        $i    = 1;

        while (db_connect()->table($table)->where('slug', $try)->countAllResults() > 0) {
            $try = $slug . '-' . (++$i);
        }

        return $try;
    }

    private function url(string $url): ?string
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

    /**
     * @return list<string>|null
     */
    private function lines(mixed $value, int $max, int $length): ?array
    {
        $items = is_array($value) ? $value : preg_split('/\r\n|\r|\n|,/', (string) $value);
        $items = array_values(array_filter(array_map(static fn ($l): string => mb_substr(trim(strip_tags((string) $l)), 0, $length), $items ?: []), static fn (string $l): bool => $l !== ''));

        return $items === [] ? null : array_slice($items, 0, $max);
    }

    /**
     * @param array<string, mixed> $social
     *
     * @return array<string, string>|null
     */
    private function social(array $social): ?array
    {
        $out = [];
        foreach (['facebook', 'instagram', 'x', 'youtube', 'linkedin', 'tiktok'] as $network) {
            $url = $this->url((string) ($social[$network] ?? ''));
            if ($url !== null) {
                $out[$network] = $url;
            }
        }

        return $out === [] ? null : $out;
    }
}
