<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Database\Seeds\Support\DemoArt;
use App\Database\Seeds\Support\DemoCatalog;
use App\Entities\Listing;
use App\Entities\User;
use App\Enums\ListingType;
use App\Libraries\LocalUpload;
use App\Libraries\Rut;
use App\Models\ListingAttributeModel;
use App\Models\PaymentModel;
use App\Models\ProductModel;
use App\Models\RequestModel;
use App\Models\ServiceModel;

/**
 * Datos de demostración con contexto chileno: personas, perfiles, planes, publicaciones de todos los tipos
 * con imágenes generadas, cotizaciones, operaciones, reseñas, chats, favoritos, reportes y analítica.
 *
 * Todo se crea con los mismos servicios que usa la aplicación (nada de SQL "a medida" para la lógica
 * de negocio), de modo que lo que ves en pantalla es lo que produciría un uso real.
 *
 *   php spark db:seed DemoSeeder
 *
 * - Se niega a ejecutarse en producción.
 * - Las contraseñas salen de DEMO_PASSWORD (.env); si no existe se genera una aleatoria y se muestra una vez.
 * - Los correos usan el dominio reservado `demo.yobusco.test`; los RUT y teléfonos son inventados.
 */
class DemoSeeder extends BaseSeeder
{
    private const DOMAIN = 'demo.yobusco.test';

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Listing> */
    private array $byKey = [];

    /** @var list<Listing> */
    private array $listings = [];

    private int $artSeed = 100;

    private string $password = '';

    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            $this->report('✖ DemoSeeder no se ejecuta en producción.');

            return;
        }

        if (db_connect()->table('users')->where('email', 'superadmin@' . self::DOMAIN)->countAllResults() > 0) {
            $this->report('Los datos de demostración ya están cargados. Para empezar de cero: php spark migrate:refresh --all && php spark db:seed DatabaseSeeder && php spark db:seed DemoSeeder');

            return;
        }

        helper(['app']);
        mt_srand(20261004);

        $this->password = (string) (env('DEMO_PASSWORD') ?: '');
        $generated      = false;
        if ($this->password === '') {
            $this->password = bin2hex(random_bytes(8)) . 'Aa1!';
            $generated      = true;
        }

        $this->report('→ Usuarios y perfiles');
        $this->createUsers();
        $this->report('→ Planes, créditos y pagos');
        $this->createBilling();
        $this->report('→ Perfiles profesionales y de empresa');
        $this->createProfiles();
        $this->report('→ Publicaciones (con imágenes generadas)');
        $this->createListings();
        $this->report('→ Cotizaciones, operaciones y reseñas');
        $this->createDeals();
        $this->report('→ Conversaciones, favoritos y reportes');
        $this->createEngagement();
        $this->report('→ Moderación y apelaciones');
        $this->createModerationCases();
        $this->report('→ Analítica de ejemplo');
        $this->createAnalytics();

        service('settings')->flush();
        service('categories')->flush();

        mt_srand();
        $this->report("\n✔ Datos de demostración cargados.");
        $this->report('  Correo de acceso (todos los perfiles):  <clave>@' . self::DOMAIN . '  (superadmin, admin, moderador, pro_elec, pro_foto, pro_gas, biz, realtor, u_ana, u_luis, u_sofia, u_pedro, u_isa, u_tomas)');
        $this->report($generated
            ? '  Contraseña generada para esta carga: ' . $this->password . '  (guárdala; no se vuelve a mostrar)'
            : '  Contraseña: la definida en DEMO_PASSWORD (.env)');
    }

    // ------------------------------------------------------------------
    // Usuarios
    // ------------------------------------------------------------------

    private function createUsers(): void
    {
        $service = service('users');
        $perms   = service('permissions');
        $geo     = service('geo');
        $i       = 0;

        foreach (DemoCatalog::users() as $key => [$first, $last, $role, $communeSlug, , $rutBody, $bio]) {
            $i++;
            $user = $service->register([
                'first_name' => $first, 'last_name' => $last, 'email' => $key . '@' . self::DOMAIN,
                'phone' => '+569' . (10000000 + $i * 137), 'password' => $this->password, 'marketing_opt_in' => $i % 3 === 0,
            ]);

            $update = ['email_verified_at' => now_db(), 'phone_verified_at' => now_db()];
            if ($role !== 'USER') {
                $update['role_id'] = $perms->roleId($role);
            }
            model(\App\Models\UserModel::class)->update($user->id, $update);
            $user = $service->find($user->id);

            // RUT inventado con dígito verificador válido (se guarda cifrado y nunca es público).
            $result = $service->setRut($user, Rut::format($rutBody . Rut::dv($rutBody)));
            if (! $result['ok'] && ENVIRONMENT !== 'testing') {
                $this->report('  ! RUT de ' . $key . ': ' . ($result['error'] ?? 'no se pudo guardar'));
            }

            $commune = $geo->communeBySlug($communeSlug);
            $service->updateProfile($user, ['first_name' => $first, 'last_name' => $last, 'bio' => $bio, 'commune_id' => isset($commune['id']) ? (int) $commune['id'] : null]);

            // Foto de perfil generada para algunos usuarios.
            if (in_array($key, ['pro_elec', 'pro_foto', 'biz', 'realtor', 'u_ana', 'u_tomas'], true)) {
                $asset = $this->uploadArt(mb_substr($first, 0, 1) . mb_substr($last, 0, 1), $user->id, 'avatar', $first, 600, 600);
                if ($asset !== null) {
                    $service->setAvatar($user, $asset->id);
                }
            }

            $this->users[$key] = $service->find($user->id);
        }

        // Insignias de verificación realistas.
        foreach (['pro_elec' => 'identity_verified_at', 'pro_foto' => 'identity_verified_at', 'biz' => 'business_verified_at', 'realtor' => 'business_verified_at', 'u_tomas' => 'identity_verified_at'] as $key => $column) {
            model(\App\Models\UserModel::class)->update($this->users[$key]->id, [$column => now_db()]);
        }
        $this->users['biz'] = $service->find($this->users['biz']->id);
    }

    // ------------------------------------------------------------------
    // Planes, créditos y pagos
    // ------------------------------------------------------------------

    private function createBilling(): void
    {
        $plans   = service('plans');
        $payment = model(PaymentModel::class);

        foreach (DemoCatalog::users() as $key => [, , , , $planCode]) {
            if ($planCode === 'free') {
                continue;
            }

            $plan = $plans->find($planCode);
            $user = $this->users[$key];
            $sub  = $plans->activate($user->id, $plan, 'monthly', 'mock', 'demo-' . $user->uuid);

            $payment->insert([
                'transaction_id' => bin2hex(random_bytes(16)), 'user_id' => $user->id, 'purpose' => 'subscription', 'plan_id' => $plan->id, 'subscription_id' => $sub->id,
                'provider' => 'mock', 'provider_reference' => 'DEMO-' . strtoupper(substr($user->uuid, 0, 8)), 'amount' => $plan->price_monthly, 'currency' => 'CLP',
                'status' => 'paid', 'paid_at' => now_db(-mt_rand(1, 20) * 86400), 'metadata' => ['label' => 'Plan ' . $plan->name . ' (mensual)', 'demo' => true], 'ip' => '127.0.0.1',
            ]);
        }

        // Créditos: bono de bienvenida y una compra de paquete.
        $credits = service('credits');
        foreach (['pro_elec' => 60, 'pro_foto' => 40, 'u_tomas' => 25, 'biz' => 100] as $key => $amount) {
            $credits->grant($this->users[$key]->id, $amount, 'bonus', 'Bono de bienvenida (demo)', 'demo', null, null, null);
        }

        $package = model(\App\Models\CreditPackageModel::class)->where('is_active', 1)->orderBy('position', 'ASC')->first();
        if ($package !== null) {
            $total = (int) $package['credits'] + (int) $package['bonus_credits'];
            $paymentId = (int) $payment->insert([
                'transaction_id' => bin2hex(random_bytes(16)), 'user_id' => $this->users['u_tomas']->id, 'purpose' => 'credits', 'credit_package_id' => $package['id'],
                'provider' => 'mock', 'provider_reference' => 'DEMO-CR-1', 'amount' => $package['price_clp'], 'currency' => 'CLP', 'status' => 'paid',
                'paid_at' => now_db(-3 * 86400), 'metadata' => ['label' => 'Paquete ' . $package['name'], 'credits' => $total, 'demo' => true], 'ip' => '127.0.0.1',
            ], true);
            $credits->grant($this->users['u_tomas']->id, $total, 'purchase', 'Compra: paquete ' . $package['name'], 'payment', $paymentId, $paymentId, null);
        }
    }

    // ------------------------------------------------------------------
    // Perfiles profesionales y de empresa
    // ------------------------------------------------------------------

    private function createProfiles(): void
    {
        $profiles = service('profiles');
        $geo      = service('geo');
        $cats     = service('categories');
        $servicios = $cats->category('servicios');
        $subId    = static function (string $slug) use ($cats, $servicios): int {
            return (int) ($cats->subcategoryBySlug((int) $servicios['id'], $slug)['id'] ?? 0);
        };
        $ids = fn (array $slugs): array => array_values(array_filter(array_map(fn (string $s): ?int => $this->communeId($s), $slugs)));

        $pros = [
            'pro_elec' => ['headline' => 'Electricista certificada · Santiago oriente', 'about' => 'Soy electricista certificada con 12 años de experiencia en instalaciones residenciales y comerciales. Trabajo con materiales certificados, entrego presupuesto sin costo y dejo cada obra con garantía escrita. Atiendo urgencias.', 'experience_years' => 12, 'certifications' => "Certificación SEC clase C\nCurso de seguridad eléctrica", 'languages' => "Español\nInglés", 'specialties' => [$subId('electricidad'), $subId('tecnicos')], 'coverage_communes' => $ids(['providencia', 'nunoa', 'las-condes', 'santiago']), 'rate_from' => 25000],
            'pro_foto' => ['headline' => 'Fotógrafo y videógrafo de eventos', 'about' => 'Fotografía de matrimonios, eventos y retratos con entrega rápida. Mi estilo es natural y espontáneo: me interesa que revivas el día tal como lo sentiste.', 'experience_years' => 8, 'certifications' => 'Diplomado en fotografía documental', 'languages' => "Español\nInglés", 'specialties' => [$subId('fotografia'), $subId('video')], 'coverage_communes' => $ids(['nunoa', 'providencia', 'las-condes', 'vina-del-mar', 'valparaiso']), 'rate_from' => 180000],
            'pro_gas'  => ['headline' => 'Gasfíter · Maipú y alrededores', 'about' => 'Maestro gasfíter con 15 años de experiencia. Reparación de filtraciones, destapes, instalación de calefones y grifería. Trabajo limpio y con garantía.', 'experience_years' => 15, 'languages' => 'Español', 'specialties' => [$subId('gasfiteria')], 'coverage_communes' => $ids(['maipu', 'santiago']), 'rate_from' => 20000],
            'u_luis'   => ['headline' => 'Fletes y mudanzas en Santiago', 'about' => 'Fletes y mudanzas pequeñas y medianas con camioneta cerrada y ayudante. Cuidado con tus muebles y puntualidad.', 'experience_years' => 5, 'languages' => 'Español', 'specialties' => [$subId('transporte')], 'coverage_communes' => $ids(['santiago', 'providencia', 'nunoa', 'maipu']), 'rate_from' => 35000],
        ];

        foreach ($pros as $key => $data) {
            $user    = $this->users[$key];
            $created = $profiles->createProfessional($user, ['headline' => $data['headline']]);
            if (! $created['ok']) {
                $this->report("  ! Perfil profesional de {$key}: " . ($created['error'] ?? ''));
                continue;
            }
            $user = service('users')->find($user->id);
            $this->users[$key] = $user;
            $profiles->updateProfessional($user, $data + ['coverage_type' => 'commune', 'is_public' => 1, 'social' => ['instagram' => 'https://instagram.com/demo.' . $key]]);
        }

        // Portafolio del fotógrafo.
        foreach (['Matrimonio en Viña del Mar', 'Sesión de retrato', 'Evento corporativo'] as $title) {
            $asset = $this->uploadArt($title, $this->users['pro_foto']->id, 'portfolio', 'Portafolio');
            if ($asset !== null) {
                $profiles->addPortfolioItem($this->users['pro_foto'], 'professional', $asset->id, $title, 'Trabajo de ejemplo del portafolio.');
            }
        }

        // Empresas.
        $company = [
            'biz' => ['trade_name' => 'Constructora Los Andes', 'legal_name' => 'Constructora Los Andes SpA', 'rutBody' => 76123456, 'description' => 'Más de 15 años construyendo casas, ampliaciones y remodelaciones en la Región Metropolitana. Equipo propio, cumplimiento de plazos y garantía en cada obra.', 'commune' => 'las-condes', 'phone' => '+56911112222', 'email' => 'contacto@losandes.demo.yobusco.test', 'website' => 'https://losandes.example', 'is_real_estate' => 0],
            'realtor' => ['trade_name' => 'Inmobiliaria Pacífico', 'legal_name' => 'Inmobiliaria Pacífico Ltda.', 'rutBody' => 77234567, 'description' => 'Corredores de propiedades en la Región de Valparaíso: compra, venta y arriendo de casas, departamentos y terrenos con asesoría completa.', 'commune' => 'vina-del-mar', 'phone' => '+56933334444', 'email' => 'ventas@pacifico.demo.yobusco.test', 'website' => 'https://pacifico.example', 'is_real_estate' => 1],
        ];

        foreach ($company as $key => $c) {
            $result = $profiles->saveBusiness($this->users[$key], [
                'trade_name' => $c['trade_name'], 'legal_name' => $c['legal_name'], 'rut' => Rut::format($c['rutBody'] . Rut::dv($c['rutBody'])), 'description' => $c['description'],
                'commune_id' => $this->communeId($c['commune']), 'phone' => $c['phone'], 'email' => $c['email'], 'website' => $c['website'], 'is_real_estate' => $c['is_real_estate'],
                'show_address' => 1, 'address_line' => 'Oficina central (demo)', 'social' => ['instagram' => 'https://instagram.com/demo.' . $key],
            ]);

            if (! $result['ok']) {
                $this->report("  ! Empresa de {$key}: " . implode(' ', $result['errors']));
                continue;
            }

            $this->users[$key] = service('users')->find($this->users[$key]->id);
            $profiles->saveBranch($this->users[$key], ['name' => 'Casa matriz', 'address_line' => 'Av. Principal 1234', 'commune_id' => $this->communeId($c['commune']), 'is_main' => 1]);
        }

        $profiles->inviteEmployee($this->users['biz'], 'Carolina Muñoz', 'carolina@losandes.' . self::DOMAIN, 'Jefa de proyectos');
        $profiles->inviteEmployee($this->users['biz'], 'Felipe Reyes', 'felipe@losandes.' . self::DOMAIN, 'Maestro de obra');
    }

    // ------------------------------------------------------------------
    // Publicaciones
    // ------------------------------------------------------------------

    private function createListings(): void
    {
        $now = time();

        foreach (DemoCatalog::listings() as $def) {
            $listing = $this->buildListing($def);
            if ($listing === null) {
                continue;
            }

            $status  = $def['status'] ?? 'published';
            $service = service('listings');

            if (in_array($status, ['published', 'sold', 'paused'], true)) {
                $listing = $service->publish($listing, $listing->user_id);
                if ($status !== 'published') {
                    model(\App\Models\ListingModel::class)->update($listing->id, ['status' => $status, 'closed_at' => $status === 'sold' ? now_db(-5 * 86400) : null]);
                }
            } elseif ($status === 'rejected') {
                model(\App\Models\ListingModel::class)->update($listing->id, ['status' => 'rejected', 'moderation_status' => 'rejected', 'rejection_reason' => $def['reason'] ?? 'No cumple nuestras políticas.']);
            }

            // Antigüedad y métricas verosímiles (para gráficos y ordenamientos).
            $days    = (int) ($def['days'] ?? 5);
            $created = date('Y-m-d H:i:s', $now - $days * 86400 - mt_rand(0, 40000));
            $views   = in_array($status, ['draft', 'rejected'], true) ? 0 : mt_rand(25, 420) + (6 - min($days, 5)) * 8;
            $row     = ['created_at' => $created, 'updated_at' => $created, 'views_count' => $views, 'impressions_count' => $views * mt_rand(4, 9), 'contacts_count' => (int) round($views * mt_rand(2, 9) / 100)];
            if ($status === 'published') {
                $row += ['published_at' => $created, 'expires_at' => date('Y-m-d H:i:s', strtotime($created) + 30 * 86400)];
            }
            db_connect()->table('listings')->where('id', $listing->id)->update($row);

            $listing = $service->find($listing->id);
            $this->listings[] = $listing;
            if (! empty($def['key'])) {
                $this->byKey[$def['key']] = $listing;
            }
        }

        // Una publicación destacada y otra promocionada con vigencia (muestra de la monetización).
        $featured = $this->firstOf('SERVICE', 'pro_elec');
        if ($featured !== null) {
            $result = service('promotions')->purchase($this->users['pro_elec']->id, $featured, 'featured', 7);
            if (! $result['ok'] && ENVIRONMENT !== 'testing') {
                $this->report('  ! Promoción: ' . ($result['error'] ?? ''));
            }
        }
        $promoted = $this->firstOf('SERVICE', 'pro_foto');
        if ($promoted !== null) {
            service('promotions')->purchase($this->users['pro_foto']->id, $promoted, 'promoted', 5);
        }

        service('categories')->flush();
    }

    /**
     * @param array<string, mixed> $def
     */
    private function buildListing(array $def): ?Listing
    {
        $owner = $this->users[$def['owner']];
        $type  = ListingType::from($def['type']);
        $cats  = service('categories');
        $geo   = service('geo');

        $category = $cats->category($def['cat']);
        $sub      = $category ? $cats->subcategoryBySlug((int) $category['id'], $def['sub']) : null;
        $commune  = $geo->communeBySlug($def['commune']);
        if ($category === null || $sub === null || $commune === null) {
            $this->report("  ! Categoría o comuna no encontrada para «{$def['title']}»");

            return null;
        }

        $svc     = service('listings');
        $listing = $svc->createDraft($owner, $type);

        $free  = ($def['mode'] ?? '') === 'free';
        $price = $type === ListingType::REQUEST || $type === ListingType::JOB || $type === ListingType::BUSINESS ? null : ($def['price'] ?? null);
        $mode  = $def['mode'] ?? ($price === null ? 'on_request' : 'fixed');

        $svc->update($listing, [
            'title' => $def['title'], 'description' => $def['desc'], 'category_id' => (int) $category['id'], 'subcategory_id' => (int) $sub['id'], 'commune_id' => (int) $commune['id'],
            'price' => $free ? 0 : $price, 'currency' => $def['currency'] ?? 'CLP', 'price_mode' => $free ? 'free' : $mode, 'tags' => $def['tags'] ?? [],
            'exact_lat' => round((float) $commune['lat'] + (mt_rand(-110, 110) / 10000), 7), 'exact_lng' => round((float) $commune['lng'] + (mt_rand(-110, 110) / 10000), 7),
            'location_precision' => 'approximate', 'address_private' => 'Dirección privada de demostración 123', 'wizard_step' => 99,
        ]);

        $this->details($listing->id, $type, $def, $commune);

        for ($n = 0; $n < (int) ($def['images'] ?? 0); $n++) {
            $asset = $this->uploadArt($def['title'], $owner->id, 'listing', $n === 0 ? 'Foto principal' : 'Foto ' . ($n + 1));
            if ($asset !== null) {
                service('images')->attachToListing($listing, $asset);
            }
        }

        return $svc->refreshDerived($svc->find($listing->id));
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $commune
     */
    private function details(int $listingId, ListingType $type, array $def, array $commune): void
    {
        $geo = service('geo');

        if ($type === ListingType::PRODUCT) {
            $d = $def['detail'] ?? [];
            model(ProductModel::class)->insert([
                'listing_id' => $listingId, 'deal_type' => 'sale', 'brand' => $d['brand'] ?? null, 'model' => $d['model'] ?? null, 'item_condition' => $d['item_condition'] ?? 'used',
                'quantity' => 1, 'shipping' => $d['shipping'] ?? 'pickup', 'warranty_text' => $d['warranty_text'] ?? null,
            ], false);
        }

        if ($type === ListingType::SERVICE) {
            $d = $def['detail'] ?? [];
            model(ServiceModel::class)->insert([
                'listing_id' => $listingId, 'modality' => $d['modality'] ?? 'onsite', 'price_unit' => $d['price_unit'] ?? null, 'availability_text' => $d['availability_text'] ?? null,
                'coverage_type' => 'commune', 'coverage_communes' => array_values(array_filter(array_map(fn (string $s): ?int => $this->communeId($s), $d['coverage'] ?? [$def['commune']]))),
                'experience_years' => $d['experience_years'] ?? null, 'includes' => $d['includes'] ?? null, 'response_time' => $d['response_time'] ?? null,
            ], false);
        }

        if ($type === ListingType::REQUEST) {
            $r = $def['request'];
            model(RequestModel::class)->insert([
                'listing_id' => $listingId, 'target_kind' => $r['target_kind'], 'property_operation' => $r['property_operation'] ?? null, 'budget_min' => $r['budget_min'], 'budget_max' => $r['budget_max'],
                'budget_currency' => 'CLP', 'needed_by' => date('Y-m-d', strtotime($r['needed_by'])), 'date_flexible' => 1, 'urgency' => $r['urgency'], 'requirements' => $r['requirements'], 'request_state' => 'open',
            ], false);
        }

        if ($type->isProperty()) {
            service('properties')->save($listingId, $type === ListingType::PROPERTY_RENT ? 'rent' : 'sale', $def['property'] ?? []);
            service('properties')->saveFeatures($listingId, $def['features'] ?? []);
        }

        foreach ($def['attrs'] ?? [] as $key => $value) {
            model(ListingAttributeModel::class)->insert(['listing_id' => $listingId, 'attr_key' => $key, 'attr_value' => (string) $value, 'value_num' => is_numeric($value) ? (float) $value : null], false);
        }
    }

    // ------------------------------------------------------------------
    // Cotizaciones, operaciones y reseñas
    // ------------------------------------------------------------------

    private function createDeals(): void
    {
        $quotes = service('quotes');
        $make   = function (string $reqKey, string $proKey, int $price, string $text, string $duration, array $included = [], ?int $serviceKey = null) use ($quotes) {
            $request = $this->byKey[$reqKey] ?? null;
            if ($request === null) {
                return null;
            }
            $res = $quotes->send($this->users[$proKey], $request, [
                'price' => (string) $price, 'currency' => 'CLP', 'description' => $text, 'duration_text' => $duration,
                'valid_until' => date('Y-m-d', strtotime('+10 days')), 'included_services' => implode("\n", $included),
            ]);
            if (! ($res['ok'] ?? false) && ENVIRONMENT !== 'testing') {
                $this->report("  ! Cotización {$proKey}→{$reqKey}: " . implode(' ', (array) ($res['errors'] ?? [])));
            }

            return $res['quote'] ?? null;
        };

        $accepted = $make('req_elec', 'pro_elec', 240000, 'Puedo instalar el tablero, los 12 enchufes y la iluminación de los dos dormitorios con materiales certificados. Incluye certificación TE1 y garantía de 6 meses. Visito la casa antes para afinar el presupuesto.', '3 días de trabajo', ['Tablero con protecciones', 'Certificación TE1', 'Garantía de 6 meses']);
        $make('req_elec', 'biz', 330000, 'Nuestro equipo de instalaciones puede hacerlo en dos jornadas, con supervisión de un técnico certificado y entrega de documentación para la inmobiliaria.', '2 días', ['Supervisión técnica', 'Documentación']);
        $make('req_flete', 'u_luis', 55000, 'Tengo camioneta cerrada y ayudante para el sábado en la mañana. Llevo mantas y cuerdas para proteger los muebles. El precio incluye subir y bajar por escalera.', 'Una mañana', ['Camioneta cerrada', 'Ayudante', 'Mantas de protección']);
        $make('req_foto', 'pro_foto', 260000, 'Cobertura de 6 horas con segundo fotógrafo opcional, entrega de 150 fotos editadas en una galería privada y álbum digital descargable.', 'Evento + 7 días de entrega', ['Galería privada', '150 fotos editadas', 'Álbum digital']);
        $make('req_note', 'u_luis', 295000, 'Tengo un notebook Core i5 con 16 GB de RAM y SSD de 512 GB en muy buen estado. Te lo puedo despachar a La Serena.', 'Despacho en 3 días');

        // Cotización aceptada → operación → completada → reseña (con respuesta).
        if ($accepted !== null) {
            $res  = $quotes->accept($accepted, $this->users['u_isa']->id);
            $deal = ($res['ok'] ?? false) ? model(\App\Models\DealModel::class)->where('quote_id', $accepted->id)->first() : null;
            if ($deal !== null) {
                service('deals')->complete($deal->id, $this->users['u_isa']->id);
                service('reviews')->create($this->users['u_isa']->id, $deal->id, ['rating' => 5, 'communication' => 5, 'compliance' => 5, 'quality' => 5, 'price' => 4, 'experience' => 5, 'comment' => 'Excelente trabajo: llegó puntual, explicó todo y dejó la casa impecable. Totalmente recomendable.']);
            }
        }

        // Operaciones históricas de venta/arriendo y servicios: dan reputación a los perfiles.
        $history = [
            ['SERVICE', 'pro_elec', 'u_ana', 5, 'Rápida y muy profesional. Resolvió una falla que otros electricistas no encontraron.', true],
            ['SERVICE', 'pro_elec', 'u_tomas', 5, 'Instaló cámaras y citofonía en mi edificio. Todo quedó funcionando desde el primer día.', false],
            ['SERVICE', 'pro_elec', 'u_pedro', 4, 'Buen trabajo y buen trato. Tardó un poco más de lo acordado pero el resultado es muy bueno.', false],
            ['SERVICE', 'pro_foto', 'u_sofia', 5, 'Las fotos del matrimonio quedaron preciosas. Muy atento y puntual.', true],
            ['SERVICE', 'pro_foto', 'u_ana', 5, 'Hizo la sesión de mi familia con mucha paciencia con los niños. Entregó todo antes de lo prometido.', false],
            ['SERVICE', 'pro_gas', 'u_luis', 4, 'Solucionó la filtración el mismo día. Dejó todo limpio.', false],
            ['SERVICE', 'pro_gas', 'u_isa', 3, 'Buen trabajo, aunque llegó con retraso. La solución ha funcionado bien.', false],
            ['PRODUCT', 'u_tomas', 'u_ana', 5, 'Todo tal cual la publicación. Trato muy amable y rápido.', false],
        ];

        foreach ($history as [$type, $sellerKey, $buyerKey, $rating, $comment, $reply]) {
            $listing = $this->firstOf($type, $sellerKey);
            if ($listing === null) {
                continue;
            }
            $deal = service('deals')->openForListing($listing, $this->users[$sellerKey]->id, $this->users[$buyerKey]->id, true);
            if ($deal === null) {
                continue;
            }
            $created = service('reviews')->create($this->users[$buyerKey]->id, $deal->id, ['rating' => $rating, 'communication' => $rating, 'compliance' => $rating, 'quality' => $rating, 'price' => max($rating - 1, 3), 'experience' => $rating, 'comment' => $comment]);
            if ($reply && ($created['ok'] ?? false)) {
                service('reviews')->reply($created['review']->id, $this->users[$sellerKey]->id, '¡Muchas gracias por tu comentario! Fue un gusto trabajar contigo.');
            }
        }
    }

    // ------------------------------------------------------------------
    // Conversaciones, favoritos y reportes
    // ------------------------------------------------------------------

    private function createEngagement(): void
    {
        $chat = service('chat');

        $talk = function (string $fromKey, string $toKey, ?Listing $about, array $lines) use ($chat): void {
            $conversation = $chat->start($this->users[$fromKey], $this->users[$toKey]->id, $about);
            if (! ($conversation['ok'] ?? false)) {
                return;
            }
            $conv = $conversation['conversation'];
            foreach ($lines as $i => [$who, $type, $data]) {
                $sender = $this->users[$who === 'a' ? $fromKey : $toKey];
                $chat->send($conv, $sender, $type, $data);
            }
        };

        $bike = $this->firstOf('PRODUCT', 'u_ana');
        $talk('u_luis', 'u_ana', $bike, [
            ['a', 'text', ['body' => 'Hola Ana, ¿sigue disponible la bicicleta?']],
            ['b', 'text', ['body' => '¡Hola Luis! Sí, sigue disponible. Está en Ñuñoa, puedes probarla cuando quieras.']],
            ['a', 'offer', ['amount' => '250000', 'currency' => 'CLP', 'note' => 'Si te acomoda, la retiro este sábado.']],
            ['b', 'text', ['body' => 'Podemos dejarla en $265.000 y te regalo el casco. ¿Te parece?']],
        ]);

        $apt = $this->firstOf('PROPERTY_RENT', 'realtor');
        $talk('u_isa', 'realtor', $apt, [
            ['a', 'text', ['body' => 'Buenas tardes, me interesa el departamento de Ñuñoa. ¿Aceptan perros pequeños?']],
            ['b', 'text', ['body' => 'Hola Isabel, sí, se aceptan mascotas pequeñas. ¿Te gustaría visitarlo esta semana?']],
            ['a', 'date', ['datetime' => date('Y-m-d\T18:00', strtotime('+3 days')), 'note' => 'Puedo después de las 18:00']],
            ['b', 'text', ['body' => 'Perfecto, te espero entonces. Llevo las llaves y la documentación del contrato.']],
        ]);

        $elec = $this->firstOf('SERVICE', 'pro_elec');
        $talk('u_tomas', 'pro_elec', $elec, [
            ['a', 'text', ['body' => 'Hola Camila, necesito revisar el tablero de mi departamento porque salta el automático.']],
            ['b', 'text', ['body' => 'Hola Tomás, claro. ¿Me cuentas si salta al usar algún artefacto en particular?']],
            ['a', 'text', ['body' => 'Cuando uso el horno y el microondas al mismo tiempo.']],
        ]);

        $talk('u_sofia', 'pro_foto', $this->firstOf('SERVICE', 'pro_foto'), [
            ['a', 'text', ['body' => 'Hola Matías, ¿tienes fecha libre el 14 de diciembre para un matrimonio en Viña?']],
        ]);

        // Favoritos entre usuarios.
        $favorites = [
            'u_ana' => [['PROPERTY_RENT', 'realtor'], ['SERVICE', 'pro_foto'], ['PRODUCT', 'u_tomas']],
            'u_luis' => [['PRODUCT', 'u_ana'], ['PRODUCT', 'u_pedro']],
            'u_isa' => [['PROPERTY_RENT', 'realtor'], ['PROPERTY_SALE', 'realtor'], ['SERVICE', 'pro_elec']],
            'u_sofia' => [['PRODUCT', 'u_luis'], ['SERVICE', 'pro_gas']],
            'u_tomas' => [['PROPERTY_SALE', 'u_tomas'], ['PRODUCT', 'u_ana']],
            'u_pedro' => [['SERVICE', 'pro_elec'], ['PROPERTY_SALE', 'realtor']],
        ];
        foreach ($favorites as $userKey => $items) {
            foreach ($items as [$type, $ownerKey]) {
                $listing = $this->firstOf($type, $ownerKey);
                if ($listing !== null && $listing->user_id !== $this->users[$userKey]->id) {
                    service('listings')->toggleFavorite($listing, $this->users[$userKey]->id);
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Moderación y apelaciones
    // ------------------------------------------------------------------

    private function createModerationCases(): void
    {
        $user = $this->users['u_isa'];
        $svc  = service('listings');
        $cats = service('categories');
        $cat  = $cats->category('productos');
        $sub  = $cats->subcategoryBySlug((int) $cat['id'], 'celulares');

        // Texto sospechoso enviado por el flujo normal de publicación: lo evalúa la moderación y el antifraude.
        $draft = $svc->createDraft($user, ListingType::PRODUCT);
        $svc->update($draft, [
            'title' => 'iPhone 15 Pro Max nuevo a mitad de precio solo hoy', 'category_id' => (int) $cat['id'], 'subcategory_id' => (int) $sub['id'], 'commune_id' => $this->communeId('temuco'),
            'description' => 'Vendo iPhone 15 Pro Max sellado a mitad de precio porque viajo urgente. Pago solo por transferencia anticipada, sin ver el producto. Escríbeme por WhatsApp al +56 9 8765 4321, no por la plataforma.',
            'price' => 450000, 'currency' => 'CLP', 'price_mode' => 'fixed', 'location_precision' => 'commune', 'wizard_step' => 99,
        ]);
        model(ProductModel::class)->insert(['listing_id' => $draft->id, 'deal_type' => 'sale', 'item_condition' => 'new', 'quantity' => 1, 'shipping' => 'delivery'], false);
        $asset = $this->uploadArt('Celular nuevo', $user->id, 'listing', 'Oferta');
        if ($asset !== null) {
            service('images')->attachToListing($draft, $asset);
        }

        $result = $svc->submit($svc->refreshDerived($svc->find($draft->id)), $user);
        $this->report('  · Publicación sospechosa de ejemplo → estado: ' . ($result['status'] ?? '?'));

        // Reportes de la comunidad sobre ella y sobre otra publicación.
        $target = $svc->find($draft->id);
        foreach (['u_ana' => 'scam', 'u_luis' => 'scam'] as $key => $reason) {
            service('reports')->create($this->users[$key], 'listing', $target->id, $reason, 'Pide pago anticipado y contacto por fuera de la plataforma.');
        }
        $other = $this->firstOf('PRODUCT', 'u_pedro');
        if ($other !== null) {
            service('reports')->create($this->users['u_sofia'], 'listing', $other->id, 'wrong_category', 'Creo que la categoría no corresponde con el artículo.');
        }

        // Apelación de la publicación rechazada de ejemplo.
        $rejected = db_connect()->table('listings')->where(['user_id' => $this->users['u_pedro']->id, 'status' => 'rejected'])->get()->getRowArray();
        if ($rejected !== null) {
            service('moderation')->submitAppeal($this->users['u_pedro']->id, 'listing', (int) $rejected['id'], 'Ya quité el dato de contacto externo de la descripción. Les pido revisar de nuevo la publicación por favor.');
        }

        // Una verificación de identidad pendiente (con documento generado) para la bandeja del administrador.
        $doc = $this->uploadArt('Documento de ejemplo', $this->users['u_ana']->id, 'verification', 'Verificacion', 900, 900);
        if ($doc !== null) {
            service('verification')->requestManualVerification($this->users['u_ana'], 'identity', $doc->id, 'Solicito verificar mi identidad (demostración).');
        }
    }

    // ------------------------------------------------------------------
    // Analítica de ejemplo
    // ------------------------------------------------------------------

    private function createAnalytics(): void
    {
        $db       = db_connect();
        $listings = array_values(array_filter($this->listings, static fn (Listing $l): bool => $l->status === 'published'));
        if ($listings === []) {
            return;
        }

        $events = [];
        $search = [];
        $terms  = [['electricista', 14, 1], ['bicicleta', 9, 1], ['departamento ñuñoa', 12, 1], ['fotógrafo matrimonio', 8, 1], ['gasfiter urgente', 10, 1], ['notebook', 11, 1], ['mudanza', 7, 1],
            ['plomero maipú', 9, 0], ['clases de guitarra', 6, 0], ['arriendo casa con piscina', 5, 0], ['técnico lavadora', 8, 0], ['paneles solares', 4, 0], ['jardinero providencia', 6, 0], ['contador para pyme', 5, 0], ['piano usado', 3, 0]];

        for ($d = 29; $d >= 0; $d--) {
            $base = strtotime("-{$d} days");
            $load = 0.6 + (30 - $d) / 30 * 0.8; // crecimiento gradual

            foreach (['search' => [14, 40], 'view_listing' => [40, 120], 'contact_user' => [3, 14], 'favorite' => [2, 12], 'register' => [0, 4], 'publish_listing' => [0, 3]] as $event => [$min, $max]) {
                $n = (int) round(mt_rand($min, $max) * $load);
                for ($i = 0; $i < $n; $i++) {
                    $l = $listings[array_rand($listings)];
                    $events[] = [
                        'event' => $event, 'user_id' => null, 'session_hash' => substr(md5((string) mt_rand()), 0, 16), 'listing_id' => in_array($event, ['view_listing', 'contact_user', 'favorite', 'publish_listing'], true) ? $l->id : null,
                        'category_id' => $l->category_id, 'commune_id' => $l->commune_id, 'value' => null, 'meta' => null, 'ip_hash' => substr(md5((string) mt_rand()), 0, 16),
                        'created_at' => date('Y-m-d H:i:s', $base + mt_rand(28800, 82000)),
                    ];
                }
            }

            foreach ($terms as [$term, $weight, $hasResults]) {
                if (mt_rand(1, 14) > $weight) {
                    continue;
                }
                $n = mt_rand(1, 4);
                for ($i = 0; $i < $n; $i++) {
                    $search[] = [
                        'user_id' => null, 'session_hash' => substr(md5((string) mt_rand()), 0, 16), 'query' => $term, 'normalized' => \App\Libraries\Text::normalize($term), 'filters' => json_encode([]), 'intent' => json_encode([]),
                        'results_count' => $hasResults ? mt_rand(3, 25) : 0, 'category_id' => null, 'commune_id' => null, 'converted_to_request' => ! $hasResults && mt_rand(1, 5) === 1 ? 1 : 0,
                        'created_at' => date('Y-m-d H:i:s', $base + mt_rand(28800, 82000)),
                    ];
                }
            }
        }

        foreach (array_chunk($events, 400) as $chunk) {
            $db->table('analytics_events')->insertBatch($chunk);
        }
        foreach (array_chunk($search, 400) as $chunk) {
            $db->table('search_logs')->insertBatch($chunk);
        }
    }

    // ------------------------------------------------------------------
    // Utilidades
    // ------------------------------------------------------------------

    private function communeId(string $slug): ?int
    {
        $commune = service('geo')->communeBySlug($slug);

        return $commune === null ? null : (int) $commune['id'];
    }

    private function firstOf(string $type, string $ownerKey): ?Listing
    {
        foreach ($this->listings as $listing) {
            if ($listing->type === $type && $listing->user_id === $this->users[$ownerKey]->id && in_array($listing->status, ['published', 'paused', 'sold'], true)) {
                return $listing;
            }
        }

        return null;
    }

    /** Genera una imagen de ejemplo y la sube con el mismo servicio que las subidas reales. */
    private function uploadArt(string $label, int $userId, string $context, string $caption = '', int $w = 1200, int $h = 900): ?\App\Entities\MediaAsset
    {
        $path = DemoArt::make($label, $this->artSeed++, $caption, $w, $h);

        try {
            $result = service('images')->upload(LocalUpload::fromPath($path, 'demo-' . $this->artSeed . '.jpg', 'image/jpeg'), $userId, $context);
        } finally {
            @unlink($path);
        }

        if (! ($result['ok'] ?? false)) {
            if (ENVIRONMENT !== 'testing') {
                $this->report('  ! Imagen «' . $label . '»: ' . ($result['error'] ?? 'error desconocido'));
            }

            return null;
        }

        return $result['asset'];
    }
}
