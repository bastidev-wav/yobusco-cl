# Operación y puesta en producción

Guía para desplegar y mantener YoBusco.cl. Complementa el [`README`](../README.md) (instalación) y
[`ARQUITECTURA.md`](ARQUITECTURA.md) (diseño).

## 1. Topología recomendada

```
 Internet ─► CDN/Proxy (opcional) ─► Nginx (HTTPS) ─► PHP-FPM ─► MySQL 8 / MariaDB 10.6+
                                          │                          
                                          └─ document root = public/        cron + worker de cola (spark)
                                                                            writable/ (logs, uploads, sesiones)
   Opcionales: app:chat-server (WebSocket) · Meilisearch · ClamAV (clamd)  → ver INTEGRACIONES.md
```

- Un solo servidor basta para empezar. Escala separando base de datos, archivos subidos (disco S3: ver §10) y
  sesiones/caché (Redis).
- **Solo `public/` debe ser accesible por web.** `app/`, `vendor/`, `writable/`, `.env` y `tests/` nunca.

## 2. Servidor

### PHP (`php.ini` / pool de PHP-FPM)

```ini
expose_php = Off
memory_limit = 256M            ; el procesamiento de imágenes (GD) lo necesita
upload_max_filesize = 12M      ; imágenes 8 MB, adjuntos 10 MB (Config\Platform)
post_max_size = 24M            ; varias imágenes por petición
max_execution_time = 60
opcache.enable = 1
opcache.validate_timestamps = 0   ; en producción; reinicia FPM al desplegar
session.cookie_httponly = 1
```

Extensiones: `intl`, `mbstring`, `mysqli`, `gd` (JPEG/PNG/WebP), `curl`, `openssl`, `fileinfo`.

### Nginx (ejemplo)

```nginx
server {
    listen 443 ssl http2;
    server_name yobusco.cl www.yobusco.cl;
    root /var/www/yobusco/public;
    index index.php;

    client_max_body_size 24m;

    # Estáticos con caché larga (los assets llevan ?v=timestamp)
    location ~* \.(css|js|png|jpg|jpeg|webp|svg|ico|woff2)$ { expires 30d; access_log off; try_files $uri =404; }

    location / { try_files $uri $uri/ /index.php?$args; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;   # ajusta a tu versión
    }

    location ~ /\.(?!well-known) { deny all; }

    # Chat en tiempo real (solo si activas app:chat-server; ver INTEGRACIONES.md §1)
    location /ws {
        proxy_pass http://127.0.0.1:8091;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_read_timeout 120s;
    }
}
server { listen 80; server_name yobusco.cl www.yobusco.cl; return 301 https://yobusco.cl$request_uri; }
```

**Apache**: apunta el `DocumentRoot` a `public/` (ya incluye `public/.htaccess` con la reescritura a `index.php`) y
habilita `mod_rewrite`.

## 3. Primer despliegue

```bash
git clone <repositorio> /var/www/yobusco && cd /var/www/yobusco
composer install --no-dev --optimize-autoloader
npm ci && npm run build            # o compila en CI y sube public/assets
cp .env.example .env               # y edita (ver §4)
php spark key:generate             # encryption.key (solo si .env aún no la tiene)
php spark migrate
php spark db:seed DatabaseSeeder   # NUNCA DemoSeeder en producción
php spark app:create-admin tu@correo.cl Nombre Apellido --generate
chown -R www-data:www-data writable && chmod -R u+rwX,go-rwx writable
```

Comprueba `https://tu-dominio/api/health` → `{"status":"ok"}`.

## 4. `.env` de producción

```ini
CI_ENVIRONMENT = production
app.baseURL = 'https://yobusco.cl/'
app.forceGlobalSecureRequests = true
cookie.secure = true

database.default.hostname = ...        ; usuario con permisos SOLO sobre la base `yobusco`
database.default.database = yobusco
database.default.username = yobusco_app
database.default.password = <clave fuerte>

encryption.key = <generada una vez, respaldada>
platform.rutPepper = <64 hex, respaldado>

platform.queueDriver = database
platform.mailDriver  = smtp
email.protocol = smtp
email.SMTPHost = ...   email.SMTPUser = ...   email.SMTPPass = ...   email.SMTPPort = 587   email.SMTPCrypto = tls
email.fromEmail = no-reply@yobusco.cl

payments.driver = webpay,flow,mercadopago     ; habilitados; cada uno se ofrece solo si tiene sus credenciales (el mock se bloquea en producción)
payments.webpayCommerceCode = ...   payments.webpayApiKey = ...   payments.webpayEnvironment = production
payments.flowApiKey = ...   payments.flowSecretKey = ...   payments.flowEnvironment = production
payments.mercadopagoAccessToken = ...   payments.mercadopagoWebhookSecret = ...
; (Webpay Oneclick, solo si lo contrataste: payments.webpayOneclickCommerceCode / ApiKey / ChildCode)

oauth.googleClientId = ...   oauth.googleClientSecret = ...      ; opcionales
oauth.facebookAppId = ...    oauth.facebookAppSecret = ...

logger.threshold = 3          ; errores y críticos

; --- Opcionales (todo apagado por defecto; detalle y pruebas de humo en INTEGRACIONES.md) ---
; platform.chatWsUrl = 'wss://yobusco.cl/ws'          ; chat en tiempo real (+ servicio app:chat-server)
; platform.chatWsProxyHeader = 'X-Real-IP'
; platform.searchEngine = meilisearch                  ; + platform.meilisearchUrl / meilisearchKey
; platform.antivirusDriver = clamav                    ; + antivirusHost / antivirusPort
; moderation.imageProviders = 'hash,local,rekognition' ; + moderation.aws* o moderation.googleVisionApiKey
; ai.apiKey = 'sk-ant-…'                               ; asistente con IA
```

> En producción, guardar o verificar un RUT lanza un error explícito si falta `platform.rutPepper`, y
> CodeIgniter exige `encryption.key` para cifrar. No hay valores "por defecto" inseguros: si ves un error al
> registrar o validar un RUT, revisa esas dos variables.

### Detrás de un proxy o CDN (Cloudflare, balanceador)

Sin configuración, todas las visitas parecen venir de la IP del proxy: el *throttle* y el bloqueo de intentos de
login afectarían a **todos** a la vez. Declara los proxies de confianza en `app/Config/App.php`:

```php
public array $proxyIPs = [
    '10.0.1.200'     => 'X-Forwarded-For',      // tu balanceador
    '173.245.48.0/20' => 'CF-Connecting-IP',    // ejemplo Cloudflare: usa los rangos oficiales vigentes
];
```

## 5. Tareas programadas y cola

Con `platform.queueDriver = database` los correos, notificaciones, procesamiento de imágenes, indexado y *matching*
se hacen en segundo plano; **sin worker, nada de eso ocurre**.

**Worker permanente (systemd)** — `/etc/systemd/system/yobusco-queue.service`:

```ini
[Unit]
Description=YoBusco queue worker
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/yobusco
ExecStart=/usr/bin/php spark queue:work --sleep=3 --max-jobs=500
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

`--max-jobs` hace que el proceso termine cada cierto número de trabajos y systemd lo reinicie (libera memoria).
Alternativa sin systemd: cron cada minuto con `php spark queue:work --once`.

Los **webhooks** salientes (API) se entregan por esta misma cola (`webhooks`): sin worker no se envían ni se reintentan.

**Chat en tiempo real (opcional)** — proceso aparte, `/etc/systemd/system/yobusco-chat.service`:

```ini
[Unit]
Description=YoBusco chat en tiempo real
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/yobusco
ExecStart=/usr/bin/php spark app:chat-server
Restart=always
RestartSec=2

[Install]
WantedBy=multi-user.target
```

Si se detiene, el chat sigue funcionando por consultas periódicas (más lento). Configuración, límites y escala en
[`INTEGRACIONES.md`](INTEGRACIONES.md) §1.

**Mantención periódica (cron)**:

```cron
*/10 * * * * cd /var/www/yobusco && php spark app:maintenance >> writable/logs/maintenance.log 2>&1
```

Hace: vencer publicaciones/cotizaciones/promociones/anuncios, **cobrar las renovaciones automáticas** (y reintentar
las rechazadas a los +3 y +7 días), avisos y estados de suscripciones, crear los documentos
tributarios que falten de pagos confirmados, anonimizar cuentas
cuya eliminación programada venció y limpiar tablas técnicas (intentos de login > 30 días, tokens vencidos,
trabajos terminados > 7 días, analítica > 400 días). Si alguna tarea falla, las demás igual corren y el comando
termina con código de error (útil para alertas). Deja un «latido» que `app:health-check` usa para avisarte si el cron
deja de correr (§8.3), que se programa junto a este:

```cron
*/5 * * * * cd /var/www/yobusco && php spark app:health-check --notify >> writable/logs/health.log 2>&1
```

## 6. Despliegue de nuevas versiones

1. (Opcional) Activa **Admin → Configuración → Modo mantenimiento**: el público ve un 503 amable; el personal, los
   webhooks de pago y `/api/health` siguen funcionando.
2. `git pull` · `composer install --no-dev -o` · `npm run build` si cambió el front.
3. `php spark migrate` (las migraciones son aditivas; revisa su `down()` antes de usar `migrate:rollback`).
4. Reinicia PHP-FPM (por `opcache.validate_timestamps = 0`) y los procesos de larga duración:
   `systemctl restart php8.3-fpm yobusco-queue yobusco-chat` (este último solo si usas el tiempo real).
5. Si cambiaste el motor/estructura de búsqueda: `php spark search:reindex`.
6. Desactiva el modo mantenimiento y verifica `/api/health`.

**Nunca** uses `migrate:refresh` ni `migrate:rollback` en producción: borran datos.

## 7. Respaldos

| Qué | Cómo | Frecuencia |
|---|---|---|
| Base de datos | `mysqldump --single-transaction --routines yobusco \| gzip` | Diario + antes de cada despliegue |
| Archivos subidos | `rsync`/snapshot de `writable/uploads` (con disco S3: versionado del bucket, ver §10) | Diario |
| Secretos | `.env` (en un gestor de secretos), en especial `encryption.key` y `platform.rutPepper` | Al cambiarlos |

- **Sin `encryption.key` no se pueden descifrar los RUT**, y sin `platform.rutPepper` se pierde la detección de RUT
  duplicados. Guárdalas aparte de la base de datos.
- Prueba la restauración periódicamente en un entorno aparte.
- Respalda todo `writable/uploads`: los originales (`originals/`) son lo irremplazable; las variantes (WebP en
  distintos tamaños) son derivadas de ellos.

## 8. Monitoreo y alertas

Cuatro capas, de la más simple a la más completa. Las tres primeras vienen incluidas; ninguna manda nada a nadie hasta
que configuras un destino en `.env`.

### 8.1 Qué mirar a mano

- **Salud**: `GET /api/health` (200 `ok` / 503 `degraded`). Conéctalo a UptimeRobot, Better Stack o tu balanceador:
  es el único aviso que sigue funcionando aunque el servidor entero se caiga.
- **Logs**: `writable/logs/log-AAAA-MM-DD.log` (rota con `logrotate` o purga archivos viejos). Errores de pagos,
  colas y correo se registran ahí.
- **Auditoría de negocio**: tabla `audit_logs` y Admin → Registros (accesos, cambios de rol, decisiones de
  moderación, pagos, reembolsos…).
- **Cola**: trabajos fallidos con
  `SELECT id, job_class, attempts, last_error, finished_at FROM jobs WHERE status = 'failed' ORDER BY id DESC;`
  Para reintentar uno: `UPDATE jobs SET status='pending', attempts=0, available_at=NOW() WHERE id = ?;`
- **Cobros automáticos**: pagos `YBR-…` en `failed` o `pending` más de 15 minutos; suscripciones `past_due`
  (`SELECT id, user_id, renewal_attempts, next_renewal_attempt_at FROM subscriptions WHERE status = 'past_due';`).
- **Webhooks**: `SELECT status, COUNT(*) FROM webhook_deliveries WHERE created_at > NOW() - INTERVAL 1 DAY GROUP BY status;`
  Destinos desactivados por fallos repetidos: el cliente lo ve en *Cuenta → API e integraciones*.
- **Tiempo real**: `curl http://127.0.0.1:8091/health` → `ok`; el proceso deja en el log conexiones y memoria cada 5 min.
- **Antivirus**: `php spark app:antivirus-check` (debe detectar el archivo de prueba EICAR).

### 8.2 Alertas de errores (Sentry, correo, webhook)

Cada error que la aplicación registra (`log_message('error' | 'critical' …)`) puede avisarte al instante. Eso cubre las
excepciones no controladas (500) **y** los errores que el código captura y anota: pagos, correo, cola, almacenamiento,
antivirus… Se configura en `.env`; con uno, dos o los tres destinos a la vez:

```ini
# Sentry (o GlitchTip / Bugsink, que hablan el mismo protocolo): el DSN de tu proyecto
monitoring.sentryDsn = https://CLAVE@oXXXX.ingest.sentry.io/PROYECTO
# Correo(s) que reciben el aviso, separados por coma (usa el mismo SMTP del sitio)
monitoring.alertEmail = tu@correo.cl, otra@correo.cl
# Webhook de entrada de Slack, Mattermost, Discord o Teams (debe ser https://)
monitoring.alertWebhook = https://hooks.slack.com/services/XXX/YYY/ZZZ
# Opcionales
monitoring.release = 2026.10.05-a1b2c3d
monitoring.minLevel = error
monitoring.dedupeMinutes = 15
monitoring.maxPerHour = 30
monitoring.ignore = texto a ignorar|otro texto
```

Cómo se comporta:

- **Sin repeticiones**: un mismo error (el texto sin números: «Job #12» y «Job #13» son el mismo) avisa una vez cada
  `dedupeMinutes`; el siguiente aviso dice cuántas veces se repitió. Hay un tope de `maxPerHour` avisos entre todos los
  errores, para que una avalancha no llene tu correo ni la cuota de Sentry.
- **No frena a nadie**: en la web el aviso se envía *después* de entregar la respuesta (PHP-FPM) y con un tiempo máximo
  de `monitoring.timeout` segundos por destino. Si un destino falla, los demás igual lo reciben y el sitio sigue normal;
  un error al alertar nunca provoca otra alerta.
- **Privacidad**: lo que sale del servidor es el texto del error ya depurado (correos, RUT, teléfonos, tarjetas, tokens y
  contraseñas se reemplazan por una marca), el método, la ruta *sin parámetros* y el id numérico del usuario. Nunca
  cookies, cabeceras ni formularios. La depuración es una red de seguridad, no una garantía: no pongas datos personales
  en mensajes de error. **Si activas un servicio externo, menciónalo en la política de privacidad** (y elige región/plan según
  tus necesidades; GlitchTip o Bugsink propios mantienen todo en tu infraestructura).
- **Prueba**: `php spark app:alert-test` envía una alerta de prueba a cada destino y dice cuál funcionó y cuál no.
  Hazlo al configurar, y de vez en cuando.
- No es el SDK oficial de Sentry: no captura el historial de migas de pan, el contexto del navegador ni la traza
  estructurada (la traza va dentro del texto). Si necesitas eso, instala `sentry/sentry` y mantén el manejador de logs.

### 8.3 Revisión de salud programada (`app:health-check`)

```cron
*/5 * * * * cd /var/www/yobusco && php spark app:health-check --notify >> writable/logs/health.log 2>&1
```

Revisa: base de datos (y su latencia), cola (¿hay trabajos esperando hace más de
`monitoring.healthQueueStuckMinutes` = el worker no corre; ¿fallaron algunos en 24 h?), que `app:maintenance` siga
ejecutándose, pagos atascados en `pending`, almacenamiento (escribe, lee y borra un archivo de prueba en el disco
configurado, local o S3), espacio libre en disco, Meilisearch, antivirus y el servidor WebSocket (los tres solo si los usas).

- Código de salida como Nagios: `0` todo bien · `1` avisos · `2` fallos. `--json` entrega el resultado para máquinas.
- Con `--notify` avisa por los destinos de §8.2 **cuando aparece un problema**, lo repite cada
  `monitoring.healthRepeatMinutes` (60) mientras siga, y avisa **cuando se recupera**. Sin destinos configurados lo dice.
- Cubre lo que no genera un error (el worker detenido, el cron muerto, el disco llenándose). Para vigilar que ESTE cron
  siga vivo, mantén además el monitor externo sobre `/api/health`.

### 8.4 Prueba de carga

Antes de abrir al público (y tras cambios grandes), mide con tus propios números: `docs/RENDIMIENTO.md` explica cómo
generar datos sintéticos y correr `scripts/perf/loadtest.php` (o k6). Las cifras de un equipo Windows de desarrollo son
solo relativas: repítela en un servidor parecido al de producción.

## 9. Mapas (OpenStreetMap)

Por defecto las teselas del mapa se piden a `tile.openstreetmap.org`. La
[política de uso de teselas](https://operations.osmfoundation.org/policies/tiles/) de OSM es para uso moderado y
sin garantías: **con tráfico real conviene un proveedor de teselas** (MapTiler, Stadia Maps, Mapbox, Thunderforest,
Carto… o un servidor propio). Se cambia **solo desde `.env`**, sin tocar código:

```ini
platform.mapTileUrl = 'https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=TU_CLAVE'
platform.mapTileAttribution = '&copy; <a href="https://www.maptiler.com/copyright/">MapTiler</a> &copy; OpenStreetMap'
# platform.mapTileSubdomains = ''      ; solo si la URL usa {s}
# platform.mapTileMaxZoom = 20
```

- La **clave** de la URL llega al navegador (es normal en mapas): crea una clave **restringida a tu dominio** en el panel
  del proveedor y revisa su cuota gratuita y su precio por mil teselas.
- La **atribución** que el proveedor exige se muestra sobre el mapa (acepta HTML).
- La política CSP (`img-src`) se ajusta sola al dominio de `platform.mapTileUrl` (solo `https://`; `{s}` = cualquier
  subdominio). Si cambias de proveedor no hay que tocar nada más.
- Los mapas usan Leaflet (teselas *raster* de 256 px). Estilos vectoriales (MapLibre) no están soportados.

## 10. Almacenamiento de archivos (disco local o S3)

Las fotos, los adjuntos y los PDF de boletas/facturas se guardan en un **disco**. Por defecto es `local`
(`writable/uploads`, fuera de `public/`), suficiente para un solo servidor. Para varios servidores, para delegar la
durabilidad y los respaldos, o para poner un CDN delante, usa un **bucket S3 o compatible** (Amazon S3, Cloudflare R2,
Backblaze B2, DigitalOcean Spaces, Wasabi, MinIO…). Qué disco recibe las subidas **nuevas** lo decide
`platform.storageDisk`; cada archivo recuerda dónde quedó (`media_assets.disk`), así que ambos discos pueden convivir
mientras migras.

```ini
# Amazon S3 (URL de host virtual: bucket.s3.REGION.amazonaws.com)
storage.s3Bucket = yobusco-prod
storage.s3Region = sa-east-1
storage.s3AccessKey = AKIA...
storage.s3SecretKey = ...
# Si compartes el bucket entre ambientes:
# storage.s3Prefix = produccion/
# Cifrado en reposo (algunos proveedores ya cifran siempre y no lo aceptan):
# storage.s3ServerSideEncryption = AES256

# Otro proveedor: agrega su endpoint (usa URL de ruta: https://endpoint/bucket/clave)
# Cloudflare R2 (región: auto):
# storage.s3Endpoint = https://CUENTA.r2.cloudflarestorage.com
# Backblaze B2:
# storage.s3Endpoint = https://s3.us-west-004.backblazeb2.com
# MinIO:
# storage.s3Endpoint = http://minio:9000

# Actívalo DESPUÉS de probar y migrar (ver abajo)
platform.storageDisk = s3
```

**El bucket debe ser privado** (activa «bloquear todo el acceso público»): los archivos se entregan a través de la
aplicación (`/media/...`), que valida quién puede verlos (documentos de identidad, tributarios, chats…). Crea un usuario
de acceso **solo para este bucket**. En AWS, su política IAM necesita:

```json
{ "Version": "2012-10-17", "Statement": [
  { "Effect": "Allow", "Action": ["s3:PutObject", "s3:GetObject", "s3:DeleteObject"], "Resource": "arn:aws:s3:::yobusco-prod/*" },
  { "Effect": "Allow", "Action": "s3:ListBucket", "Resource": "arn:aws:s3:::yobusco-prod" }
] }
```

`s3:ListBucket` hace que S3 responda *404* (y no *403*) cuando un archivo no existe; sin él, una foto que todavía no
terminó de procesarse se vería como un error de permisos.

**Poner en marcha, en este orden:**

1. `php spark app:storage-check --disk s3` → debe mostrar ✔ escritura, lectura y borrado. Si falla, el mensaje trae el
   código de S3 (`AccessDenied`, `SignatureDoesNotMatch`, `NoSuchBucket`…).
2. `php spark app:storage-migrate --to s3 --dry-run` → cuántos medios y MB se moverían (no cambia nada).
3. `php spark app:storage-migrate --to s3` → copia todo a S3 y recién entonces cambia el disco de cada medio. El
   origen **se conserva**; es seguro repetirlo y retomarlo si se interrumpe.
4. `platform.storageDisk = s3` en `.env` (las subidas nuevas ya van a S3).
5. Comprueba el sitio (fotos de publicaciones, adjuntos de un chat, un PDF de factura). Cuando estés conforme,
   `php spark app:storage-migrate --to s3 --delete-source` libera `writable/uploads` (solo borra lo ya copiado).

Para volver atrás: `php spark app:storage-migrate --to local` (con `platform.storageDisk = local`).

**Qué hay que saber:**

- Las imágenes se sirven *a través de PHP* (`Cache-Control: public, max-age=31536000, immutable` en las públicas).
  Con tráfico real pon un **CDN delante de `/media/`** (Cloudflare, etc.): así S3 y PHP reciben una fracción de las
  visitas. Si S3 no responde, `/media/...` entrega **503** con `Retry-After` (no 404) y el navegador reintenta.
- Si S3 está caído al subir, el usuario ve «No pudimos guardar la imagen. Intenta de nuevo en unos minutos» y no
  queda registro a medias. Si cae mientras se generan las variantes, el trabajo de la cola se reintenta solo.
- Borrar una foto con S3 caído **no** falla para el usuario: el medio queda borrado y el archivo huérfano se anota en el
  log (`queda huérfano`). `scripts/uploads-orphans.php` revisa solo el disco local; en S3 puedes usar una regla de
  ciclo de vida o comparar el log.
- Los archivos viajan enteros por memoria (límites: fotos `platform.imageMaxBytes`, adjuntos `platform.fileMaxBytes`).
- **Respaldos**: en S3 activa el *versionado* del bucket (y, si quieres, replicación a otra región); no hace falta
  `rsync`. La base de datos se respalda aparte como siempre.
- **Qué está probado**: la firma contra los ejemplos oficiales de AWS, todas las operaciones contra un S3 simulado
  (en memoria y por HTTP real) y los flujos completos (subir, procesar, moderar, servir, borrar, migrar). **No** contra una
  cuenta real de AWS/R2/B2: por eso el paso 1 existe. Úsalo siempre antes de activar `s3`.

## 11. Checklist de seguridad antes de abrir al público

- [ ] `CI_ENVIRONMENT = production`, HTTPS forzado, `cookie.secure = true`
- [ ] Solo `public/` expuesto; `.env` fuera del alcance web (`curl https://dominio/.env` → 404)
- [ ] `encryption.key` y `platform.rutPepper` propios y respaldados
- [ ] Usuario de base de datos con privilegios mínimos (no `root`)
- [ ] Contraseña del administrador cambiada/generada con `--generate`; sin cuentas demo (`demo.yobusco.test`)
- [ ] Credenciales de **producción** de las pasarelas que vayas a ofrecer (Admin → Pagos muestra cuáles están visibles y qué falta); un pago de ida y vuelta probado con cada una, incluido el rechazo y el abandono
- [ ] En Mercado Pago: webhook registrado (`https://tu-dominio/pagos/webhook/mercadopago`, evento Pagos) y su clave en `payments.mercadopagoWebhookSecret`
- [ ] SMTP real probado (registro → correo de verificación; recuperación de contraseña)
- [ ] Worker de cola y cron de mantención activos (la renovación automática de planes y los webhooks dependen de ellos)
- [ ] **Verificación en dos pasos** exigida al personal (Admin → Configuración → Seguridad; activa por defecto en
      producción) y cada administrador con la suya configurada; códigos de recuperación guardados
- [ ] Integraciones opcionales que actives, con su **prueba de humo** hecha (chat en tiempo real, Meilisearch,
      ClamAV, moderación externa, IA): ver `INTEGRACIONES.md`
- [ ] Si activas un proveedor externo de imágenes, la IA o Sentry, mencionarlo en la política de privacidad
- [ ] **Alertas de errores** configuradas y probadas (`php spark app:alert-test`), `app:health-check --notify` en el cron y un
      monitor externo sobre `/api/health` (§8)
- [ ] `robots.txt` correcto (`https://dominio/robots.txt` no debe bloquear todo en producción)
- [ ] Respaldos automáticos y restauración probada (incluye `writable/uploads`, o el versionado del bucket S3: ahí viven los PDF de boletas y facturas)
- [ ] Si usas S3: bucket **privado**, usuario de acceso solo a ese bucket y `php spark app:storage-check --disk s3` en verde (§10)
- [ ] Datos del emisor completos en Admin ► Configuración ► Facturación (SII) y flujo de emisión probado con tu contador (`docs/FACTURACION.md`)
- [ ] Proxies de confianza (`proxyIPs`) configurados si hay CDN/balanceador
- [ ] Login social: URIs de redirección de producción registradas en Google/Facebook
- [ ] Páginas legales revisadas por un abogado (Términos, Privacidad, Cookies, Políticas) — **los textos incluidos son
      una base y no constituyen asesoría legal**; aplican la normativa chilena de datos personales (Ley 19.628 y la
      nueva Ley 21.719) y la Ley del Consumidor

## 12. Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| Página en blanco / 500 | Permisos de `writable/` o error de PHP | Revisa `writable/logs/`; `chown` y `chmod` de `writable` |
| Los enlaces de correo apuntan a `localhost` | `app.baseURL` mal configurado | Corrige `.env` y recarga PHP-FPM |
| No llegan correos | `platform.mailDriver = log` o cola sin worker | Usa `smtp`; revisa `jobs` fallidos y el worker |
| Las fotos no se procesan / quedan "en revisión" | Worker de cola detenido | `systemctl status yobusco-queue`; ver `jobs` |
| "Demasiados intentos" para todos | IP del proxy vista como la del cliente | Configura `proxyIPs` |
| Búsqueda no encuentra publicaciones nuevas | Índice FULLTEXT de InnoDB solo ve filas confirmadas, o falta reindexar | `php spark search:reindex` |
| Login social: `redirect_uri_mismatch` | URI de retorno no registrada | Registra `…/auth/google/callback` o `…/auth/facebook/callback` exactos |
| Botones de compra deshabilitados | Ningún proveedor tiene sus credenciales en `.env` | Revisa Admin → Pagos: indica qué variable falta (ver `PAGOS.md` §4) |
| El cliente paga pero el plan no se activa | El retorno o el webhook no pudo confirmar con el proveedor | Revisa `writable/logs` («Retorno de …»); el pago queda `pending` y se puede reabrir `/pagos/retorno/{transacción}`; en Mercado Pago/Flow revisa que el webhook sea una URL pública con HTTPS |
| Mapas sin teselas | CSP o bloqueo de OSM | Revisa `imageSrc` de la CSP y la política de uso de OSM |
| El chat tarda unos segundos en mostrar mensajes | El WebSocket no conecta y funciona el respaldo por consultas | Revisa `app:chat-server` (`/health`), el bloque `location /ws` de Nginx y `platform.chatWsUrl`; en la consola del navegador busca errores de `WebSocket`/CSP |
| El WebSocket se cierra a los ~60 s | El proxy corta conexiones inactivas | Sube `proxy_read_timeout` (el navegador manda un latido cada 25 s) |
| Un administrador quedó fuera por la verificación en dos pasos | Perdió el dispositivo y los códigos | `php spark app:reset-2fa correo@dominio.cl` (o desde su ficha, con permiso `roles.assign_admin`) |
| Los webhooks no llegan | Falta el worker de cola, URL no pública o sin `https` | Revisa `webhook_deliveries.response_excerpt`, el worker y que la URL resuelva a una IPv4 pública |
| Las subidas fallan con «no pudimos analizar el archivo» | `clamd` caído (fail-closed) | `php spark app:antivirus-check`; levanta `clamd` o, con criterio, `platform.antivirusFailOpen = true` |
| Un plan con renovación automática pasó a «pago pendiente» | Tarjeta rechazada | Normal: se reintenta a los +3 y +7 días y se avisa al cliente; puede cambiar la tarjeta en *Cuenta → Plan* |
