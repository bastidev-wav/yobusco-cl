<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Alertas de errores y revisión de salud en producción. Todo es opcional y se configura en `.env`
 * (docs/OPERACION.md §8). Sin ningún destino configurado no se envía nada a nadie.
 *
 * Qué dispara una alerta: cualquier `log_message('error' | 'critical' | 'alert' | 'emergency', …)`. Eso incluye las
 * excepciones no controladas (el framework las registra como `critical`) y los errores que el código captura y
 * registra (pagos, correo, cola, almacenamiento…).
 *
 * Privacidad: lo que sale del servidor es el texto del error ya depurado (correos, RUT, teléfonos, números de tarjeta y
 * tokens se reemplazan por una marca), la ruta (sin parámetros), el método HTTP y el id numérico del usuario. Nunca se
 * envían cookies, cabeceras, formularios ni el RUT. Si activas un servicio externo, menciónalo en la política de privacidad.
 */
class Monitoring extends BaseConfig
{
    // ---- Destinos ------------------------------------------------------------
    /**
     * DSN de Sentry (o de un servicio compatible: GlitchTip, Bugsink…): `https://CLAVE@oXXXX.ingest.sentry.io/PROYECTO`.
     * Vacío = no se envía a Sentry.
     */
    public string $sentryDsn = '';
    /** Correos que reciben las alertas, separados por coma. Vacío = sin correo (se usa el mismo envío que el resto del sitio). */
    public string $alertEmail = '';
    /**
     * URL de un webhook de entrada de Slack, Mattermost, Discord o Microsoft Teams (Workflows). Se envía un JSON con
     * `text` y `content`. Debe ser `https://`. Vacío = sin webhook.
     */
    public string $alertWebhook = '';

    // ---- Qué y cuánto ----------------------------------------------------------
    /** Nivel mínimo que alerta: `error` (por defecto) o `critical` (solo excepciones no controladas y fallos graves). */
    public string $minLevel = 'error';
    /** Una misma alerta (mismo texto, sin números) no se repite antes de estos minutos; las repeticiones se cuentan y se informan en la siguiente. */
    public int $dedupeMinutes = 15;
    /** Tope de alertas por hora entre todas las clases de error (protege el correo y la cuota de Sentry de una avalancha). */
    public int $maxPerHour = 30;
    /** Textos que se ignoran (cualquier alerta que contenga alguno), separados por `|`. */
    public string $ignore = '';
    /** Nombre de la versión desplegada (aparece en Sentry), p. ej. el hash del commit. Vacío = `yobusco`. */
    public string $release = '';
    /** Entorno mostrado en las alertas. Vacío = el de CI_ENVIRONMENT. */
    public string $environment = '';
    /** Segundos máximos por destino al enviar una alerta. */
    public int $timeout = 4;

    // ---- app:health-check ------------------------------------------------------
    /** Un trabajo pendiente más antiguo que esto (min) significa que el worker de la cola no está corriendo. */
    public int $healthQueueStuckMinutes = 15;
    /** Pagos en `pending` por más de estos minutos se consideran atascados. */
    public int $healthPaymentPendingMinutes = 60;
    /** `app:maintenance` debería haberse ejecutado dentro de estos minutos (el cron corre cada 10-15). */
    public int $healthMaintenanceMinutes = 45;
    /** Espacio libre mínimo del disco de `writable/` (porcentaje): aviso bajo este valor, falla bajo la mitad. */
    public int $healthDiskFreePercent = 10;
    /** Con `--notify`, mientras el problema siga se repite el aviso cada tantos minutos. */
    public int $healthRepeatMinutes = 60;
}
