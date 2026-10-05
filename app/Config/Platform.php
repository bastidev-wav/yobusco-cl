<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Configuración central de la plataforma YoBusco.
 *
 * Los valores con `env` se pueden sobrescribir en `.env` con el prefijo `platform.`
 * (ej. `platform.queueDriver = database`). Los valores editables desde el panel
 * de administración viven en la tabla `settings` (ver SettingsService), usando
 * estos valores como respaldo.
 */
class Platform extends BaseConfig
{
    // ---- Marca ------------------------------------------------------------
    public string $name        = 'YoBusco';
    public string $domain      = 'yobusco.cl';
    public string $tagline     = 'Busca. Publica. Encuentra.';
    public string $proposition = 'Tú dices qué necesitas. Nosotros te ayudamos a encontrarlo.';
    public string $primaryColor = '#FF8800';
    public string $supportEmail = 'hola@yobusco.cl';
    public string $country      = 'CL';
    public string $currency     = 'CLP';

    // ---- Claves / drivers (se leen desde .env) -----------------------------
    /** Pepper del HMAC del RUT. Obligatorio fuera de desarrollo. */
    public string $rutPepper = '';
    /** sync | database */
    public string $queueDriver = 'sync';
    /** database (FULLTEXT de MySQL) | meilisearch. */
    public string $searchEngine = 'database';
    /** Meilisearch (solo si searchEngine = meilisearch). La clave va en .env: platform.meilisearchKey */
    public string $meilisearchUrl   = 'http://127.0.0.1:7700';
    public string $meilisearchKey   = '';
    public string $meilisearchIndex = 'yobusco_listings';
    public int $meilisearchTimeout  = 5;
    /** log | smtp */
    public string $mailDriver = 'log';
    /** log (desarrollo) | proveedor real */
    public string $smsDriver = 'log';
    /** Disco de las subidas NUEVAS: local (writable/uploads) | s3 (credenciales en Config\Storage / `.env`: storage.s3*). */
    public string $storageDisk = 'local';

    // ---- Autenticación -----------------------------------------------------
    public int $passwordMinLength       = 10;
    public int $maxLoginAttempts        = 5;      // por identificador / ventana
    public int $maxLoginAttemptsPerIp   = 20;     // por IP / ventana
    public int $loginLockMinutes        = 15;
    public int $rememberDays            = 30;
    public int $emailTokenHours         = 48;
    public int $resetTokenMinutes       = 60;
    public int $smsCodeMinutes          = 10;
    public int $smsMaxAttempts          = 5;

    // ---- Publicaciones -----------------------------------------------------
    public int $titleMinLength          = 8;
    public int $titleMaxLength          = 120;
    public int $descriptionMinLength    = 30;
    public int $descriptionMaxLength    = 5000;
    public int $maxTags                 = 8;
    public int $perPage                 = 24;
    public int $newAccountDays          = 7;      // cuenta "nueva" para antifraude
    public int $newAccountDailyListings = 5;      // límite diario de publicaciones en cuentas nuevas
    public int $reportsAutoHideThreshold = 3;     // reportes distintos para pausar y revisar
    public int $similarListingsCount    = 6;

    // ---- Geoprivacidad -----------------------------------------------------
    /** Radio de desplazamiento aleatorio determinista para ubicación aproximada. */
    public int $approxRadiusMeters = 450;

    // ---- Imágenes ----------------------------------------------------------
    public int $imageMaxBytes      = 8_388_608;   // 8 MB
    public int $imageMinWidth      = 300;
    public int $imageMinHeight     = 200;
    public int $imageMaxDimension  = 8000;
    public int $imageMaxPixels     = 25_000_000;
    public int $imageQuality       = 82;
    public bool $imageAvif         = false;       // genera AVIF además de WebP (más lento)
    /** @var array<string, int> variante => lado mayor en px */
    public array $imageVariants    = ['large' => 1600, 'medium' => 800, 'thumb' => 360];
    /** @var list<string> */
    public array $imageMimes       = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    public int $fileMaxBytes       = 10_485_760;  // adjuntos de chat/cotización: 10 MB
    /** @var array<string, string> mime => extensión */
    public array $fileMimes        = [
        'application/pdf'                                                         => 'pdf',
        'application/msword'                                                      => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel'                                                => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'       => 'xlsx',
        'text/plain'                                                              => 'txt',
    ];

    // ---- Finanzas ----------------------------------------------------------
    /** Valor de la UF de respaldo; el valor vigente se edita en Admin > Configuración. */
    public float $ufValue = 39000.0;
    public float $usdValue = 950.0;

    // ---- Chat --------------------------------------------------------------
    public int $chatPollSeconds        = 4;
    public int $chatMaxBodyLength      = 2000;
    public int $chatMessagesPerMinute  = 30;

    // ---- Mapas (teselas) -----------------------------------------------------------
    /**
     * Servidor de teselas del mapa. Por defecto OpenStreetMap, cuya política de uso es para tráfico moderado: con tráfico
     * real conviene un proveedor propio o de pago (MapTiler, Stadia Maps, Mapbox, Thunderforest…). Se cambia desde `.env`:
     *   platform.mapTileUrl = 'https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=TU_CLAVE'
     * `{s}` es el subdominio (opcional), `{z}/{x}/{y}` la tesela. La CSP se ajusta sola con el dominio de esta URL.
     */
    public string $mapTileUrl = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    /** Texto de atribución (HTML) que el proveedor exige mostrar sobre el mapa. */
    public string $mapTileAttribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
    public string $mapTileSubdomains   = 'abc';
    public int $mapTileMaxZoom         = 19;

    // ---- Rendimiento ---------------------------------------------------------------
    /** Segundos que se guarda el contenido de la portada (destacados, últimas publicaciones, perfiles). 0 = sin caché. */
    public int $homeCacheSeconds = 60;
    /** Segundos que se guarda el TOTAL de una búsqueda (para paginar y reordenar sin volver a contar). 0 = sin caché. */
    public int $searchCountCacheSeconds = 60;

    // ---- Chat en tiempo real (WebSocket) -----------------------------------------
    /**
     * URL pública del WebSocket, la que usa el navegador (ej. wss://yobusco.cl/ws). Vacío = sin tiempo real: el chat
     * sigue funcionando por consultas periódicas (chatPollSeconds). Se activa con .env: platform.chatWsUrl
     */
    public string $chatWsUrl = '';
    /** Dirección en la que escucha `php spark app:chat-server` (detrás de Nginx: solo local). */
    public string $chatWsListen = 'tcp://127.0.0.1:8091';
    /** Orígenes que pueden abrir el socket, separados por coma. Vacío = el de app.baseURL. */
    public string $chatWsOrigins = '';
    /** Cabecera con la IP real del cliente cuando hay proxy delante (ej. X-Real-IP). Solo se confía si viene de 127.0.0.1. */
    public string $chatWsProxyHeader = '';
    public int $chatWsMaxConnections = 900;
    public int $chatWsMaxPerIp       = 20;
    public int $chatWsMaxPerUser     = 5;
    /** Cada cuántos milisegundos el servidor revisa si hay mensajes nuevos. */
    public int $chatWsFeedMs = 400;

    // ---- API pública ---------------------------------------------------------
    /** Solicitudes por minuto y por token. */
    public int $apiRateLimitPerMinute = 120;

    // ---- Antivirus ---------------------------------------------------------
    /** none | clamav (demonio clamd con el protocolo INSTREAM) */
    public string $antivirusDriver = 'none';
    public string $antivirusHost   = '127.0.0.1';
    public int $antivirusPort      = 3310;
    /** Socket Unix de clamd; si se define tiene prioridad sobre host/puerto. */
    public string $antivirusSocket = '';
    public int $antivirusTimeout   = 15;
    /** false (recomendado) = si clamd no responde se rechazan las subidas; true = se aceptan marcadas como "sin analizar". */
    public bool $antivirusFailOpen = false;

    // ---- Analítica / cola --------------------------------------------------
    public int $queueMaxAttempts   = 3;
    public int $queueRetryDelaySec = 60;
    public int $analyticsRetentionDays = 400;
}
