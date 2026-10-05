<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Database\Seeds\DatabaseSeeder;
use App\Database\Seeds\Support\DemoArt;
use App\Entities\Listing;
use App\Entities\MediaAsset;
use App\Entities\User;
use App\Enums\ListingType;
use App\Libraries\LocalUpload;
use App\Libraries\Password;
use App\Libraries\Text;
use App\Models\ListingModel;
use App\Services\MailService;
use App\Services\Sms\LogSmsGateway;
use CodeIgniter\Config\Services;
use CodeIgniter\Session\Handlers\ArrayHandler;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockSession;
use Config\Database;
use Config\Session as SessionConfig;

/**
 * Base de los tests de YoBusco.
 *
 * - La base `yobusco_test` se recrea UNA vez por corrida (migraciones + seeders base).
 * - Cada test corre dentro de una transacción que se revierte al terminar (aislamiento).
 *   Los tests de búsqueda FULLTEXT desactivan `$useTransactions` (InnoDB solo indexa al
 *   confirmar) y limpian sus tablas manualmente.
 * - Sesión simulada en memoria; colas síncronas; correos y SMS capturados en memoria.
 */
abstract class AppTestCase extends CIUnitTestCase
{
    protected bool $useTransactions = true;

    private static bool $booted = false;

    /** @var list<MediaAsset> imágenes creadas por el test (sus archivos se borran al terminar) */
    protected array $createdAssets = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! self::$booted) {
            self::bootDatabase();
            self::$booted = true;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        MailService::$sent     = [];
        LogSmsGateway::$sent   = [];
        $config                = new SessionConfig();
        Services::injectMock('session', new MockSession(new ArrayHandler($config, '0.0.0.0'), $config));
        $this->flushCaches();
        // Las cachés de rendimiento se prueban a propósito; el resto de las pruebas espera datos al instante.
        config(\Config\Platform::class)->homeCacheSeconds        = 0;
        config(\Config\Platform::class)->searchCountCacheSeconds = 0;

        if ($this->useTransactions) {
            Database::connect()->transStart();
        }
    }

    protected function tearDown(): void
    {
        $db = Database::connect();

        // Los archivos subidos no se revierten con la transacción: se eliminan explícitamente.
        foreach ($this->createdAssets as $asset) {
            try {
                service('images')->deleteAsset($asset);
            } catch (\Throwable) {
            }
        }
        $this->createdAssets = [];

        if ($this->useTransactions) {
            $db->transRollback();
        } else {
            $this->truncateDynamicTables();
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Fábricas
    // ------------------------------------------------------------------

    /**
     * Crea un usuario activo con correo verificado.
     *
     * @param array<string, mixed> $overrides
     */
    protected function makeUser(array $overrides = [], string $role = 'USER'): User
    {
        static $n = 0;
        $n++;

        $id = model(\App\Models\UserModel::class)->insert([
            'uuid' => Text::uuid(), 'role_id' => service('permissions')->roleId($role),
            'email' => $overrides['email'] ?? "usuario{$n}-" . bin2hex(random_bytes(3)) . '@example.test',
            'phone' => $overrides['phone'] ?? '+569' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password_hash' => Password::hash($overrides['password'] ?? 'Clave-Segura-2026'), 'password_changed_at' => now_db(),
            'first_name' => $overrides['first_name'] ?? 'Usuario', 'last_name' => $overrides['last_name'] ?? 'Prueba' . $n, 'status' => $overrides['status'] ?? 'active',
            'email_verified_at' => array_key_exists('email_verified_at', $overrides) ? $overrides['email_verified_at'] : now_db(),
            'phone_verified_at' => $overrides['phone_verified_at'] ?? null, 'terms_accepted_at' => now_db(), 'privacy_accepted_at' => now_db(),
            'created_at' => $overrides['created_at'] ?? now_db(-30 * 86400),
        ], true);

        db_connect()->table('user_profiles')->insert(['user_id' => $id, 'display_name_mode' => 'full', 'created_at' => now_db(), 'updated_at' => now_db()]);
        db_connect()->table('credits')->insert(['user_id' => $id, 'balance' => 0, 'lifetime_earned' => 0, 'lifetime_spent' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);

        return service('users')->find((int) $id);
    }

    /**
     * Crea y publica una publicación mínima válida.
     *
     * @param array<string, mixed> $overrides
     */
    protected function makeListing(User $owner, array $overrides = [], ListingType $type = ListingType::PRODUCT): Listing
    {
        $communeId   = $overrides['commune_id'] ?? $this->communeId('Concepción');
        $subcategory = $overrides['subcategory_id'] ?? null;
        $categoryId  = $overrides['category_id'] ?? null;

        if ($categoryId === null) {
            $slug = match ($type) {
                ListingType::SERVICE => 'servicios', ListingType::PROPERTY_SALE, ListingType::PROPERTY_RENT => 'propiedades', ListingType::JOB => 'trabajos', default => 'productos',
            };
            $category   = service('categories')->category($slug);
            $categoryId = (int) $category['id'];
            $subcategory ??= (int) $category['subs'][0]['id'];
        }

        $title = $overrides['title'] ?? 'Cámara Sony A7III con lente 28-70 en excelente estado';

        $id = model(ListingModel::class)->insert([
            'user_id' => $owner->id, 'type' => $type->value, 'status' => $overrides['status'] ?? 'published', 'category_id' => $categoryId, 'subcategory_id' => $subcategory,
            'title' => $title, 'description' => $overrides['description'] ?? 'Muy buen estado, siempre con funda y poco uso. Incluye cargador y dos baterías originales para sesiones largas.',
            'price' => $overrides['price'] ?? 899990, 'currency' => $overrides['currency'] ?? 'CLP', 'price_mode' => $overrides['price_mode'] ?? 'fixed',
            'commune_id' => $communeId, 'location_precision' => 'approximate', 'published_at' => now_db(), 'expires_at' => now_db(30 * 86400),
            'moderation_status' => 'approved', 'wizard_step' => 99, 'tags' => $overrides['tags'] ?? null,
        ], true);

        $listing = service('listings')->find((int) $id);
        $listing = service('listings')->refreshDerived($listing);
        service('search')->index($listing->id);

        return $listing;
    }


    /**
     * Sube una imagen real (generada con GD) por el mismo servicio que usan los usuarios: valida MIME,
     * re-codifica, crea variantes y la modera. Sirve para probar publicaciones que exigen fotos.
     */
    protected function makeImageAsset(User $owner, string $context = 'listing', int $seed = 1): MediaAsset
    {
        $path   = DemoArt::make('Foto de prueba', $seed + random_int(1, 100000), 'test', 800, 600);
        $result = service('images')->upload(LocalUpload::fromPath($path, 'foto.jpg', 'image/jpeg'), $owner->id, $context);
        @unlink($path);

        $this->assertTrue($result['ok'], (string) ($result['error'] ?? 'No se pudo crear la imagen de prueba.'));
        $this->createdAssets[] = $result['asset'];

        return $result['asset'];
    }

    /** Activa un plan de pago para el usuario (simula un pago confirmado). */
    protected function givePlan(User $user, string $planCode): void
    {
        service('plans')->activate($user->id, service('plans')->find($planCode), 'monthly', 'mock', 'test-' . $user->id);
    }

    protected function communeId(string $name): int
    {
        foreach (service('geo')->communes() as $c) {
            if ($c['name'] === $name) {
                return (int) $c['id'];
            }
        }

        throw new \RuntimeException("Comuna de prueba inexistente: {$name}");
    }

    /** Inicia sesión como el usuario dado (para servicios que usan service('auth')). */
    protected function actingAs(User $user): void
    {
        session()->set(['user_id' => $user->id, 'auth_at' => time() + 1]);
        service('auth')->refresh();
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private static function bootDatabase(): void
    {
        $db = Database::connect();
        $db->disableForeignKeyChecks();
        foreach ($db->listTables() as $table) {
            $db->query('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $db->enableForeignKeyChecks();
        $db->resetDataCache(); // listTables() queda en caché: sin esto el runner cree que `migrations` aún existe

        $migrations = Services::migrations();
        $migrations->setNamespace('App')->latest();

        $seeder = Database::seeder();
        $seeder->setSilent(true);
        $seeder->call(DatabaseSeeder::class);
    }

    private function flushCaches(): void
    {
        try {
            cache()->clean();
        } catch (\Throwable) {
        }

        foreach (['settings', 'categories', 'geo', 'permissions', 'plans', 'auth', 'featureGate'] as $name) {
            Services::resetSingle($name);
        }
    }

    /** Vacía las tablas que modifican los tests no transaccionales (conserva datos base). */
    private function truncateDynamicTables(): void
    {
        $db     = Database::connect();
        $tables = ['listing_images', 'listing_attributes', 'products', 'services', 'requests', 'properties', 'property_features', 'listing_promotions', 'favorites', 'messages',
            'conversations', 'quote_attachments', 'quotes', 'reviews', 'deals', 'reports', 'moderation_queue', 'notifications', 'search_logs', 'analytics_events', 'jobs',
            'audit_logs', 'listings', 'media_assets', 'user_verifications', 'login_attempts', 'remember_tokens', 'user_consents', 'credit_transactions', 'payments',
            'subscription_items', 'subscriptions', 'payment_methods', 'credits', 'user_profiles', 'professional_profiles', 'business_profiles', 'tax_documents', 'billing_profiles',
            'api_tokens', 'webhook_deliveries', 'webhook_endpoints', 'user_mfa', 'ai_usage', 'users'];

        $db->disableForeignKeyChecks();
        foreach ($tables as $table) {
            $db->query('DELETE FROM `' . $table . '`');
        }
        $db->enableForeignKeyChecks();
    }
}
