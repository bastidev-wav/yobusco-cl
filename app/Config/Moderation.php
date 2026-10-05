<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Reglas y umbrales de moderación (texto, imágenes y antifraude).
 * Ajustables sin tocar la lógica de los servicios.
 */
class Moderation extends BaseConfig
{
    /** Proveedores de imágenes en orden, separados por coma (se lee de `.env`). */
    public string $imageProviders = 'hash,local';

    // ---- Proveedores externos de imágenes (opcionales; ver docs/INTEGRACIONES.md) ----------
    // Se activan agregando su clave a imageProviders: hash,local,google_vision  o  hash,local,rekognition
    /** Google Cloud Vision (SafeSearch): clave de API. */
    public string $googleVisionApiKey = '';
    /** AWS Rekognition: usuario IAM con SOLO rekognition:DetectModerationLabels. */
    public string $awsAccessKeyId     = '';
    public string $awsSecretAccessKey = '';
    public string $awsSessionToken    = '';
    public string $awsRegion          = 'us-east-1';
    /**
     * Contextos cuyas imágenes pueden enviarse a un proveedor externo. Chat, cotizaciones y documentos de
     * verificación NUNCA salen del servidor (no agregarlos aquí).
     */
    public string $externalContexts = 'listing,avatar,logo,portfolio';
    public int $externalTimeout     = 15;

    // ---- Texto: umbrales de decisión (0-100) --------------------------------
    public int $textReviewThreshold = 35;   // >= revisión manual
    public int $textRejectThreshold = 75;   // >= rechazo automático (apelable)

    /**
     * Categorías de texto: peso por coincidencia, tope y frases/regex.
     * Las frases se comparan sin tildes y en minúsculas.
     *
     * @var array<string, array{label: string, weight: int, cap: int, terms: list<string>}>
     */
    public array $textRules = [
        'scam' => [
            'label' => 'Posible estafa', 'weight' => 28, 'cap' => 90,
            'terms' => [
                'deposita primero', 'deposito anticipado', 'transferencia anticipada', 'pago por adelantado',
                'adelanto para reservar', 'western union', 'moneygram', 'envio solo por courier sin ver',
                'me encuentro fuera del pais', 'estoy viajando fuera', 'el envio lo cubre', 'gana dinero facil',
                'inversion garantizada', 'duplica tu dinero', 'ganaste un premio', 'premio de loteria',
                'herencia millonaria', 'clonar tarjetas', 'tarjetas clonadas', 'sin riesgo y con ganancias',
                'solo transferencia antes de ver', 'dinero rapido desde casa', 'criptomonedas garantizadas',
            ],
        ],
        'off_platform' => [
            'label' => 'Intento de sacar la conversación de la plataforma', 'weight' => 14, 'cap' => 42,
            'terms' => [
                'escribeme al whatsapp', 'escribeme por whatsapp', 'solo whatsapp', 'solo por whatsapp',
                'contactame por telegram', 'telegram', 'escribeme a mi correo', 'fuera de la plataforma',
                'no uses el chat', 'hablemos por fuera', 'llamame al', 'agregame al',
            ],
        ],
        'sexual' => [
            'label' => 'Contenido sexual', 'weight' => 40, 'cap' => 95,
            'terms' => [
                'servicios sexuales', 'escort', 'sexo oral', 'masajes eroticos', 'final feliz',
                'contenido para adultos', 'fotos intimas', 'packs de fotos hot', 'onlyfans',
            ],
        ],
        'threat' => [
            'label' => 'Amenaza', 'weight' => 50, 'cap' => 100,
            'terms' => [
                'te voy a matar', 'te voy a buscar', 'te vas a arrepentir', 'voy a ir a tu casa',
                'te mato', 'ojo con lo que haces', 'sabemos donde vives',
            ],
        ],
        'abusive' => [
            'label' => 'Lenguaje abusivo', 'weight' => 22, 'cap' => 66,
            'terms' => [
                'imbecil', 'estupido', 'idiota', 'hijo de puta', 'conchetumare', 'ctm', 'weon culiao',
                'maricon', 'asqueroso', 'basura de persona',
            ],
        ],
        'prohibited' => [
            'label' => 'Artículo o servicio no permitido', 'weight' => 45, 'cap' => 100,
            'terms' => [
                'armas de fuego sin papeles', 'venta de armas', 'cocaina', 'pasta base', 'marihuana en venta',
                'documentos falsos', 'carnet falso', 'licencia falsa', 'replica 1:1', 'material pirata',
                'cuentas robadas', 'bases de datos de personas', 'datos de tarjetas',
            ],
        ],
        'spam' => [
            'label' => 'Spam', 'weight' => 12, 'cap' => 48,
            'terms' => [
                'click aqui', 'haz clic aqui', 'link en mi perfil', 'oferta imperdible!!!', 'compra ya!!!',
                'visita mi pagina', 'suscribete', 'sigueme en', 'ultimos dias de oferta', 'whatsapp masivo',
            ],
        ],
    ];

    /** Acortadores y dominios típicamente usados en fraude. */
    public array $suspiciousDomains = [
        'bit.ly', 'tinyurl.com', 'cutt.ly', 't.co', 'goo.gl', 'is.gd', 'ow.ly', 'shorturl.at', 'rb.gy',
        'wa.me', 't.me', 'linktr.ee',
    ];

    /** Puntaje por tipo de dato personal detectado en texto público. */
    public array $piiWeights = ['phone' => 12, 'email' => 12, 'rut' => 30, 'url' => 8];

    // ---- Imágenes -----------------------------------------------------------
    /** Proporción de píxeles tono-piel que gatilla "revisión manual" (heurística local). */
    public float $skinRatioReview = 0.55;
    public float $skinRatioSuspicious = 0.40;
    /** Distancia de Hamming (de 64 bits) para considerar dos imágenes "casi iguales". */
    public int $phashMaxDistance = 5;

    // ---- Antifraude ---------------------------------------------------------
    /** Precio < X% de la mediana de la categoría => sospechoso. */
    public float $lowPriceRatio = 0.35;
    public int $minPricePeers = 5;
    public int $fraudReviewScore = 45;

    /** Advertencia estándar mostrada en publicaciones, chats y cotizaciones. */
    public string $safetyWarning = 'Nunca envíes dinero antes de verificar el producto o servicio.';
}
