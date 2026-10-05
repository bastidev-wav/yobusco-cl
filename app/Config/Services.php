<?php

namespace Config;

use CodeIgniter\Config\BaseService;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGatewayInterface;

/**
 * Registro de servicios de YoBusco (inyección de dependencias de CodeIgniter).
 * Cada servicio es compartido (singleton por petición) y reemplazable en tests con
 * Services::injectMock('nombre', $mock).
 */
class Services extends BaseService
{

    public static function settings(bool $getShared = true): \App\Services\SettingsService
    {
        return $getShared ? static::getSharedInstance('settings') : new \App\Services\SettingsService();
    }
    public static function audit(bool $getShared = true): \App\Services\AuditService
    {
        return $getShared ? static::getSharedInstance('audit') : new \App\Services\AuditService();
    }
    public static function analytics(bool $getShared = true): \App\Services\AnalyticsService
    {
        return $getShared ? static::getSharedInstance('analytics') : new \App\Services\AnalyticsService();
    }
    public static function queue(bool $getShared = true): \App\Services\QueueService
    {
        return $getShared ? static::getSharedInstance('queue') : new \App\Services\QueueService();
    }
    /** Alertas de errores en producción (Sentry, correo, webhook). */
    public static function alerts(bool $getShared = true): \App\Services\AlertService
    {
        return $getShared ? static::getSharedInstance('alerts') : new \App\Services\AlertService();
    }
    public static function mail(bool $getShared = true): \App\Services\MailService
    {
        return $getShared ? static::getSharedInstance('mail') : new \App\Services\MailService();
    }
    public static function auth(bool $getShared = true): \App\Services\AuthService
    {
        return $getShared ? static::getSharedInstance('auth') : new \App\Services\AuthService();
    }
    public static function permissions(bool $getShared = true): \App\Services\PermissionService
    {
        return $getShared ? static::getSharedInstance('permissions') : new \App\Services\PermissionService();
    }
    public static function verification(bool $getShared = true): \App\Services\VerificationService
    {
        return $getShared ? static::getSharedInstance('verification') : new \App\Services\VerificationService();
    }
    public static function users(bool $getShared = true): \App\Services\UserService
    {
        return $getShared ? static::getSharedInstance('users') : new \App\Services\UserService();
    }
    public static function rutVault(bool $getShared = true): \App\Services\RutVaultService
    {
        return $getShared ? static::getSharedInstance('rutVault') : new \App\Services\RutVaultService();
    }
    public static function notifications(bool $getShared = true): \App\Services\NotificationService
    {
        return $getShared ? static::getSharedInstance('notifications') : new \App\Services\NotificationService();
    }
    public static function plans(bool $getShared = true): \App\Services\PlanService
    {
        return $getShared ? static::getSharedInstance('plans') : new \App\Services\PlanService();
    }
    public static function featureGate(bool $getShared = true): \App\Services\FeatureGateService
    {
        return $getShared ? static::getSharedInstance('featureGate') : new \App\Services\FeatureGateService();
    }
    public static function credits(bool $getShared = true): \App\Services\CreditService
    {
        return $getShared ? static::getSharedInstance('credits') : new \App\Services\CreditService();
    }
    public static function promotions(bool $getShared = true): \App\Services\PromotionService
    {
        return $getShared ? static::getSharedInstance('promotions') : new \App\Services\PromotionService();
    }
    public static function payments(bool $getShared = true): \App\Services\PaymentService
    {
        return $getShared ? static::getSharedInstance('payments') : new \App\Services\PaymentService();
    }
    /**
     * Cliente HTTP para URLs que entregan los usuarios (webhooks): permite fijar la IP de destino (anti DNS rebinding).
     * Sin tipo de retorno a propósito: los tests inyectan un doble (como con curlrequest).
     *
     * @return \App\Libraries\PinnedCurlRequest
     */
    public static function pinnedHttp(array $options = [], bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('pinnedHttp', $options);
        }

        $config = config(\Config\App::class);

        return new \App\Libraries\PinnedCurlRequest($config, new \CodeIgniter\HTTP\URI(), new \CodeIgniter\HTTP\Response($config), $options);
    }
    public static function webhooks(bool $getShared = true): \App\Services\WebhookService
    {
        return $getShared ? static::getSharedInstance('webhooks') : new \App\Services\WebhookService();
    }
    /** Proveedor de IA según Config\Ai::$provider. */
    public static function aiProvider(bool $getShared = true): \App\Services\Ai\AiProviderInterface
    {
        if ($getShared) {
            return static::getSharedInstance('aiProvider');
        }

        return match ((string) config(\Config\Ai::class)->provider) {
            'anthropic' => new \App\Services\Ai\AnthropicProvider(),
            default     => throw new \RuntimeException('Proveedor de IA no soportado: ' . config(\Config\Ai::class)->provider . '. Implementa AiProviderInterface y regístralo aquí.'),
        };
    }
    public static function aiAssistant(bool $getShared = true): \App\Services\AiAssistantService
    {
        return $getShared ? static::getSharedInstance('aiAssistant') : new \App\Services\AiAssistantService();
    }
    public static function apiTokens(bool $getShared = true): \App\Services\ApiTokenService
    {
        return $getShared ? static::getSharedInstance('apiTokens') : new \App\Services\ApiTokenService();
    }
    public static function apiListings(bool $getShared = true): \App\Services\ApiListingService
    {
        return $getShared ? static::getSharedInstance('apiListings') : new \App\Services\ApiListingService();
    }
    public static function mfa(bool $getShared = true): \App\Services\MfaService
    {
        return $getShared ? static::getSharedInstance('mfa') : new \App\Services\MfaService();
    }
    public static function billing(bool $getShared = true): \App\Services\SubscriptionBillingService
    {
        return $getShared ? static::getSharedInstance('billing') : new \App\Services\SubscriptionBillingService();
    }
    public static function paymentMethods(bool $getShared = true): \App\Services\PaymentMethodService
    {
        return $getShared ? static::getSharedInstance('paymentMethods') : new \App\Services\PaymentMethodService();
    }
    public static function taxDocuments(bool $getShared = true): \App\Services\TaxDocumentService
    {
        return $getShared ? static::getSharedInstance('taxDocuments') : new \App\Services\TaxDocumentService();
    }
    public static function textModeration(bool $getShared = true): \App\Services\TextModerationService
    {
        return $getShared ? static::getSharedInstance('textModeration') : new \App\Services\TextModerationService();
    }
    public static function imageModeration(bool $getShared = true): \App\Services\ImageModerationService
    {
        return $getShared ? static::getSharedInstance('imageModeration') : new \App\Services\ImageModerationService();
    }
    public static function images(bool $getShared = true): \App\Services\ImageService
    {
        return $getShared ? static::getSharedInstance('images') : new \App\Services\ImageService();
    }
    /** Discos de almacenamiento de archivos subidos (local, S3). */
    public static function storage(bool $getShared = true): \App\Libraries\Storage\StorageManager
    {
        return $getShared ? static::getSharedInstance('storage') : new \App\Libraries\Storage\StorageManager();
    }
    public static function moderation(bool $getShared = true): \App\Services\ModerationService
    {
        return $getShared ? static::getSharedInstance('moderation') : new \App\Services\ModerationService();
    }
    public static function fraud(bool $getShared = true): \App\Services\FraudDetectionService
    {
        return $getShared ? static::getSharedInstance('fraud') : new \App\Services\FraudDetectionService();
    }
    public static function categories(bool $getShared = true): \App\Services\CategoryService
    {
        return $getShared ? static::getSharedInstance('categories') : new \App\Services\CategoryService();
    }
    public static function geo(bool $getShared = true): \App\Services\GeoService
    {
        return $getShared ? static::getSharedInstance('geo') : new \App\Services\GeoService();
    }
    public static function properties(bool $getShared = true): \App\Services\PropertyService
    {
        return $getShared ? static::getSharedInstance('properties') : new \App\Services\PropertyService();
    }
    public static function listingDetails(bool $getShared = true): \App\Services\ListingDetailService
    {
        return $getShared ? static::getSharedInstance('listingDetails') : new \App\Services\ListingDetailService();
    }
    public static function currency(bool $getShared = true): \App\Services\CurrencyService
    {
        return $getShared ? static::getSharedInstance('currency') : new \App\Services\CurrencyService();
    }
    public static function listings(bool $getShared = true): \App\Services\ListingService
    {
        return $getShared ? static::getSharedInstance('listings') : new \App\Services\ListingService();
    }
    public static function listingWizard(bool $getShared = true): \App\Services\ListingWizardService
    {
        return $getShared ? static::getSharedInstance('listingWizard') : new \App\Services\ListingWizardService();
    }
    public static function searchIntent(bool $getShared = true): \App\Services\SearchIntentService
    {
        return $getShared ? static::getSharedInstance('searchIntent') : new \App\Services\SearchIntentService();
    }
    public static function search(bool $getShared = true): \App\Services\SearchService
    {
        return $getShared ? static::getSharedInstance('search') : new \App\Services\SearchService();
    }
    public static function matching(bool $getShared = true): \App\Services\MatchingService
    {
        return $getShared ? static::getSharedInstance('matching') : new \App\Services\MatchingService();
    }
    public static function quotes(bool $getShared = true): \App\Services\QuoteService
    {
        return $getShared ? static::getSharedInstance('quotes') : new \App\Services\QuoteService();
    }
    public static function deals(bool $getShared = true): \App\Services\DealService
    {
        return $getShared ? static::getSharedInstance('deals') : new \App\Services\DealService();
    }
    public static function reviews(bool $getShared = true): \App\Services\ReviewService
    {
        return $getShared ? static::getSharedInstance('reviews') : new \App\Services\ReviewService();
    }
    public static function chat(bool $getShared = true): \App\Services\ChatService
    {
        return $getShared ? static::getSharedInstance('chat') : new \App\Services\ChatService();
    }
    public static function profiles(bool $getShared = true): \App\Services\ProfileService
    {
        return $getShared ? static::getSharedInstance('profiles') : new \App\Services\ProfileService();
    }
    public static function reports(bool $getShared = true): \App\Services\ReportService
    {
        return $getShared ? static::getSharedInstance('reports') : new \App\Services\ReportService();
    }
    public static function seo(bool $getShared = true): \App\Services\SeoService
    {
        return $getShared ? static::getSharedInstance('seo') : new \App\Services\SeoService();
    }
    public static function ads(bool $getShared = true): \App\Services\AdService
    {
        return $getShared ? static::getSharedInstance('ads') : new \App\Services\AdService();
    }

    /** Proveedor de SMS según platform.smsDriver (hoy solo el driver de desarrollo log). */
    public static function malwareScanner(bool $getShared = true): \App\Services\Antivirus\MalwareScannerInterface
    {
        if ($getShared) {
            return static::getSharedInstance('malwareScanner');
        }

        $config = config(Platform::class);

        return match ((string) $config->antivirusDriver) {
            'none'   => new \App\Services\Antivirus\NullScanner(),
            'clamav' => new \App\Services\Antivirus\ClamAvScanner($config->antivirusHost, $config->antivirusPort, $config->antivirusSocket, $config->antivirusTimeout),
            default  => throw new \RuntimeException('Antivirus no soportado: ' . $config->antivirusDriver . '. Implementa MalwareScannerInterface y regístralo aquí.'),
        };
    }

    public static function sms(bool $getShared = true): SmsGatewayInterface
    {
        if ($getShared) {
            return static::getSharedInstance('sms');
        }

        return match ((string) config(Platform::class)->smsDriver) {
            'log'   => new LogSmsGateway(),
            default => throw new \RuntimeException('Driver de SMS no implementado: ' . config(Platform::class)->smsDriver . '. Implementa SmsGatewayInterface y regístralo aquí.'),
        };
    }
}