# YoBusco.cl · *Busca. Publica. Encuentra.*

Marketplace chileno donde cualquiera puede **publicar lo que necesita** (una solicitud) o **lo que ofrece**
(producto, servicio, trabajo, vehículo, propiedad, negocio…) y encontrar coincidencias reales, con cotizaciones,
chat en tiempo real, reseñas, planes de suscripción con renovación automática, créditos, destacados, API pública con
webhooks, asistente con IA y un panel de administración completo (con verificación en dos pasos).

> **Tú dices qué necesitas. Nosotros te ayudamos a encontrarlo.**

- Backend: **CodeIgniter 4.7** · PHP 8.2+ · MySQL 8 / MariaDB 10.6+
- Frontend: **Tailwind CSS v4** · **Alpine.js** · Font Awesome · Leaflet (mapas) — librerías autoalojadas, sin CDN
  (solo las teselas del mapa se piden a un servidor externo: OpenStreetMap por defecto, configurable)
- Marca: naranja `#FF8800`, modo claro / oscuro / sistema
- Idioma: español de Chile (CLP, UF, RUT, 346 comunas, 16 regiones)

Documentación adicional:

| Documento | Contenido |
|---|---|
| [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md) | Capas, módulos, base de datos, seguridad, búsqueda, colas, extensión |
| [`docs/PAGOS.md`](docs/PAGOS.md) | Webpay, Flow y Mercado Pago (cada botón aparece solo con sus credenciales), retorno y webhooks, sandbox, renovación automática |
| [`docs/API.md`](docs/API.md) | API pública `/api/v1` (tokens, publicaciones, búsqueda) y webhooks firmados, con ejemplos |
| [`docs/INTEGRACIONES.md`](docs/INTEGRACIONES.md) | Chat en tiempo real, Meilisearch, ClamAV, moderación de imágenes externa, IA y 2FA: activación y pruebas de humo |
| [`docs/FACTURACION.md`](docs/FACTURACION.md) | Boleta y factura electrónica (SII) sin proveedor externo: emisión asistida hoy y automatización a futuro |
| [`docs/OPERACION.md`](docs/OPERACION.md) | Puesta en producción, cron, colas, respaldos, checklist de seguridad |

---

## 1. Requisitos

| Componente | Versión |
|---|---|
| PHP | 8.2 o superior (probado en 8.5) |
| Extensiones PHP | `intl`, `mbstring`, `mysqli`, `gd` (con JPEG, PNG y WebP), `curl`, `openssl`, `fileinfo`, y `password_hash` con **Argon2id** |
| Base de datos | MySQL 8+ o MariaDB 10.6+ (FULLTEXT sobre InnoDB, `utf8mb4`) |
| Composer | 2.x |
| Node.js | 18+ (solo para compilar CSS y copiar las dependencias de front) |

Verifica Argon2id con: `php -r "echo defined('PASSWORD_ARGON2ID') ? 'ok' : 'falta';"`.

## 2. Instalación (desarrollo)

```bash
# 1) Dependencias
composer install
npm install

# 2) Front: copia Alpine / Font Awesome / Leaflet / Inter a public/assets y compila Tailwind
npm run build

# 3) Entorno
cp .env.example .env
```

Edita `.env` (ver [§3](#3-variables-de-entorno)) y genera las claves **una sola vez**:

```bash
php spark key:generate                                    # escribe encryption.key en .env
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"         # pégalo en platform.rutPepper
```

Crea las bases de datos vacías (`yobusco` y `yobusco_test`) y luego:

```bash
php spark migrate                     # 62 tablas
php spark db:seed DatabaseSeeder      # regiones, provincias y 346 comunas, roles/permisos, categorías, planes, ajustes
php spark app:create-admin tu@correo.cl Nombre Apellido --generate   # administrador; muestra la contraseña UNA vez
php spark serve --port 8090           # http://localhost:8090
```

> `app.baseURL` en `.env` debe coincidir con la URL/puerto que uses (los enlaces de correo, el login social y
> los sitemaps se construyen con él).

### Datos de demostración (solo desarrollo)

```bash
php spark db:seed DemoSeeder
```

Crea personas, profesionales, empresas, publicaciones de todos los tipos (con imágenes generadas), cotizaciones,
operaciones, reseñas, chats y reportes usando **los mismos servicios que la app** (no hay SQL "a medida").
Los correos usan el dominio reservado `demo.yobusco.test`; la contraseña sale de `DEMO_PASSWORD` en `.env`
(si no existe, se genera una aleatoria y se muestra una vez). El seeder **se niega a correr en producción**.

### Comandos útiles

| Comando | Para qué |
|---|---|
| `npm run build` / `npm run build:css` | Copia dependencias de front / recompila Tailwind (tras cambiar vistas o `resources/css/app.css`) |
| `npm run dev` | Tailwind en modo *watch* |
| `php spark app:create-admin <correo> [nombre] [apellido] [--role=SUPER_ADMIN\|ADMIN\|MODERATOR] [--generate]` | Crea o promueve un administrador |
| `php spark queue:work [--once] [--queue=x] [--sleep=3] [--max-jobs=0]` | Procesa la cola (con `platform.queueDriver = database`) |
| `php spark app:maintenance [--only=expire\|renewals\|subscriptions\|billing\|deletions\|cleanup]` | Vencimientos, **cobro de renovaciones automáticas**, estados de suscripción, documentos tributarios, eliminación de cuentas y limpieza |
| `php spark app:chat-server [--listen tcp://127.0.0.1:8091]` | Servidor WebSocket del chat (proceso de larga duración; opcional) |
| `php spark search:reindex` | Reconstruye el índice de búsqueda (base de datos o Meilisearch) |
| `php spark app:antivirus-check` | Comprueba que ClamAV responde y detecta la firma de prueba EICAR |
| `php spark app:reset-2fa <correo>` | Quita la verificación en dos pasos de una cuenta (hay que configurarla de nuevo) |
| `php spark app:health-check [--notify] [--json]` | Revisa base de datos, cola, mantención, pagos, almacenamiento, disco y servicios; con `--notify` alerta si algo falla (cron cada 5 min). Salida 0/1/2 |
| `php spark app:alert-test` | Envía una alerta de prueba a Sentry / correo / webhook y dice cuál funcionó |
| `php spark app:storage-check [--disk s3]` | Comprueba que un disco de almacenamiento guarda, lee y borra |
| `php spark app:storage-migrate --to s3 [--delete-source] [--dry-run]` | Mueve los archivos subidos de un disco a otro (local ↔ S3) |
| `GET /api/health` | Comprobación de salud para monitoreo (200 `ok` / 503 `degraded`) |
| `php scripts/make-brand-assets.php` | Regenera logos PNG claro/oscuro, favicons y OG desde `resources/brand/logo-original.webp` |
| `php vendor/bin/phpunit` | Corre los tests |

## 3. Variables de entorno

Todas están documentadas en [`.env.example`](.env.example). **Nunca** subas `.env` al repositorio.

| Variable | Descripción |
|---|---|
| `CI_ENVIRONMENT` | `development` · `testing` · `production` |
| `app.baseURL` | URL pública con `/` final |
| `database.default.*` / `database.tests.*` | Conexión principal y base exclusiva para tests |
| `encryption.key` | Cifra datos sensibles (RUT). **Si se cambia, los RUT cifrados dejan de poder leerse.** |
| `platform.rutPepper` | "Pepper" del HMAC del RUT (detecta duplicados sin guardar el RUT en claro). Obligatorio fuera de desarrollo |
| `platform.queueDriver` | `sync` (inmediato) o `database` (requiere `queue:work`) |
| `platform.searchEngine` | `database` (FULLTEXT) o `meilisearch` (+ `platform.meilisearchUrl/Key/Index`) |
| `platform.chatWsUrl` | URL pública del WebSocket del chat (vacío = sin tiempo real, el chat consulta cada 4 s). Ver `docs/INTEGRACIONES.md` |
| `platform.antivirusDriver` | `none` o `clamav` (+ `antivirusHost/Port/Socket/FailOpen`) |
| `platform.apiRateLimitPerMinute` | Límite de la API pública por token (120) |
| `platform.mailDriver` | `log` (guarda el HTML en `writable/mail/`) o `smtp` (+ `email.*`) |
| `platform.smsDriver` | `log` (desarrollo). Para SMS real implementar `SmsGatewayInterface` |
| `platform.storageDisk` | `local` (`writable/uploads`) o `s3` (bucket S3 o compatible; `storage.s3*`, ver `docs/OPERACION.md` §10) |
| `monitoring.sentryDsn` · `monitoring.alertEmail` · `monitoring.alertWebhook` | Destinos de las alertas de errores (opcionales; ver `docs/OPERACION.md` §8) |
| `payments.driver` | Lista de pasarelas habilitadas: `webpay,flow,mercadopago` (por defecto). Cada una se ofrece solo si tiene sus credenciales. `mock` (sandbox) solo fuera de producción |
| `payments.webpay*` · `payments.flow*` · `payments.mercadopago*` | Credenciales y entorno de cada proveedor — ver `docs/PAGOS.md` §4 |
| `payments.webhookSecret` | Secreto HMAC del webhook de la pasarela de prueba |
| `moderation.imageProviders` | Proveedores de moderación de imágenes en orden: `hash,local` (+ `google_vision`, `rekognition`) |
| `moderation.googleVisionApiKey` · `moderation.aws*` | Credenciales de los proveedores externos de imágenes (opcionales) |
| `ai.apiKey` · `ai.model` | Clave del proveedor de IA (Anthropic) para el asistente de redacción; sin clave queda apagado |
| `oauth.googleClientId/Secret` | Login con Google (opcional) |
| `oauth.facebookAppId/Secret` | Login con Facebook (opcional) |
| `cache.handler` | `file` o `redis` |
| `DEMO_PASSWORD` | Contraseña de las cuentas demo (solo `DemoSeeder`) |

## 4. Login con Google y Facebook

Los botones de cada proveedor **se activan solos** cuando sus credenciales existen en `.env`; si faltan, el botón
aparece deshabilitado (no se inventan ni simulan credenciales).

**URIs de redirección** (reemplaza el dominio por tu `app.baseURL`):

| Proveedor | URI autorizada |
|---|---|
| Google | `http://localhost:8090/auth/google/callback` |
| Facebook | `http://localhost:8090/auth/facebook/callback` |

**Google** — [Google Cloud Console](https://console.cloud.google.com/apis/credentials) → *Credenciales* → *ID de
cliente OAuth* (aplicación web). Pega el ID y el secreto en `oauth.googleClientId` y `oauth.googleClientSecret`.

**Facebook** — [Meta for Developers](https://developers.facebook.com/apps/) → crea una app (caso de uso
*Autenticar y solicitar datos a usuarios con Inicio de sesión con Facebook*) → *Inicio de sesión con Facebook* →
*URI de redireccionamiento de OAuth válidos*. Permisos: `public_profile` y `email`. Pega el ID y el secreto en
`oauth.facebookAppId` y `oauth.facebookAppSecret`. La app debe estar en modo *Activo* para usuarios que no sean
administradores/probadores de la app.

Reglas de seguridad aplicadas (ver `SocialAuthService`):

- Solo se confía en el correo del proveedor si viene **verificado** (Google: `email_verified`; Facebook: correo
  devuelto por la API). Si no hay correo verificable no se crea ni vincula nada.
- Si el correo ya pertenece a una cuenta **verificada**, se vincula a ella. Si pertenece a una cuenta **sin
  verificar** (posible *pre-hijacking*), se rechaza el ingreso social.
- Cuentas suspendidas o bloqueadas no pueden entrar por esta vía.
- El `state` OAuth se valida en cada retorno; el secreto nunca viaja al navegador; Facebook se consulta con
  `appsecret_proof`.

## 5. Estructura del proyecto

```
app/
  Commands/        Comandos spark (cola, mantención, reindexado, crear admin, chat en tiempo real, 2FA, antivirus, salud, alertas, almacenamiento)
  Config/          Platform, Features, Roles, Moderation, Payments, OAuth, Routes, Filters…
  Controllers/     Delgados: validan, llaman a un servicio y devuelven vista/JSON (Account/, Admin/, Auth/, Api/, Publish/)
  Database/        Migraciones (67 tablas) y seeders (base y demo)
  Entities/ Models/ Acceso a datos
  Enums/           ListingType, ListingStatus, RoleCode, ModerationVerdict
  Filters/         Auth, Guest, Permission, Verified, Mfa, ApiAuth, Throttle, SecurityHeaders (CSP), Maintenance
  Jobs/            Trabajos de cola (correo, notificación, imágenes, indexado, matching, vencimientos)
  Libraries/       Utilidades puras: Rut, Password, Totp, Geo, ImageHash, Text, MoneyInput… y WebSocket/, Realtime/
  Services/        Toda la lógica de negocio (ver docs/ARQUITECTURA.md)
  Views/           Layouts, páginas, cuenta, administración, correos, componentes
public/            Único directorio expuesto al servidor web (index.php + assets)
resources/         Fuente del CSS (Tailwind) y del logo original
scripts/           copy-vendor.mjs, make-brand-assets.php
tests/             unit/ (servicios y librerías) y feature/ (HTTP, seguridad)
writable/          Logs, caché, sesiones, correos de desarrollo y subidas (fuera de public/)
```

## 6. Roles y permisos

Siete roles (`USER`, `PROFESSIONAL`, `BUSINESS`, `REAL_ESTATE`, `MODERATOR`, `ADMIN`, `SUPER_ADMIN`) con permisos
granulares definidos en [`app/Config/Roles.php`](app/Config/Roles.php) y cargados a la base con
`RolePermissionSeeder`. La autorización se evalúa **en el servidor**: en los filtros de ruta y de nuevo dentro de
los servicios (un moderador no puede cambiar roles aunque llame al servicio directamente). Ocultar un botón nunca
es el control.

## 7. Planes y monetización

| Plan | Precio mensual | Publicaciones activas |
|---|---|---|
| Free | $0 | 3 |
| Plus | $4.990 | 20 |
| PRO (*Más popular*) | $9.990 | Ilimitadas |
| Empresa | $24.990 | Ilimitadas (3 sucursales y 5 miembros de equipo) |
| Business+ | A medida | A medida |

Todo límite vive en la tabla `plan_features` y se edita desde **Admin → Planes** (ningún controlador codifica
límites). **Destacar** una publicación se ofrece **al publicar, en todos los planes**: el último paso del asistente
muestra el precio calculado según el plan del usuario (los planes pagos tienen descuento) y los créditos
disponibles; también se puede destacar después desde *Mis publicaciones*.

**Renovación automática**: si alguna pasarela disponible soporta cobro recurrente (Flow; Webpay con Oneclick), el cliente puede marcar «Renovar
automáticamente» al contratar (o activarla después). Se guarda solo el token del proveedor (cifrado), se cobra al
vencer, un rechazo se reintenta a los +3 y +7 días conservando los beneficios, y nunca se cobra dos veces. Ver
[`docs/PAGOS.md`](docs/PAGOS.md) §7.

## 8. Tests

```bash
php vendor/bin/phpunit                       # todo
php vendor/bin/phpunit tests/unit            # servicios y librerías
php vendor/bin/phpunit tests/feature         # HTTP / seguridad
php vendor/bin/phpunit --filter SocialAuth   # un caso
```

Usan la base `yobusco_test` (se recrea con migraciones y seeders base al inicio de la corrida; cada test corre en
una transacción que se revierte). Correo y SMS se capturan en memoria, las colas son síncronas y los tests de
login social **ignoran las credenciales reales de tu `.env`** y usan un cliente HTTP simulado: no tocan la red.

## 9. Privacidad y cumplimiento

- **RUT**: cifrado con `encryption.key` + hash HMAC con *pepper* para unicidad. Se valida el dígito verificador y
  nunca se muestra completo a otros usuarios; solo `users.view_sensitive` lo ve en administración.
- **Ubicación**: se guarda el punto exacto de forma privada y se publica uno aproximado (desplazamiento
  determinista de hasta `approxRadiusMeters`). Las tarjetas públicas no exponen columnas privadas.
- **Imágenes**: tipo real por contenido (no por extensión), recodificación con GD (elimina EXIF/GPS y cualquier
  *payload*), variantes WebP, moderación por hash + heurística local y cola de revisión.
- **Documentos de verificación**: solo el dueño y quien tenga `users.view_sensitive`; se sirven por controlador con
  control de acceso (nunca como archivo público).
- **Cuenta**: exportación de datos y eliminación programada (con período de gracia y posterior anonimización).
- **Analítica**: solo con consentimiento de cookies (`yb_consent`); los eventos transaccionales son la excepción.
- **Cabeceras**: CSP con *nonce*, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS en HTTPS.
- **Indexación**: `robots.txt` bloquea todo fuera de producción.

## 10. Puesta en producción

Resumen (detalle en [`docs/OPERACION.md`](docs/OPERACION.md)):

1. El *document root* del servidor web apunta **solo** a `public/`.
2. `CI_ENVIRONMENT = production`, `app.forceGlobalSecureRequests = true`, `cookie.secure = true`.
3. Claves propias: `encryption.key` y `platform.rutPepper` (guárdalas en un gestor de secretos y respáldalas).
4. Credenciales de al menos un proveedor **real** en `.env` (Webpay, Flow o Mercado Pago; el `mock` se desactiva solo en producción) y, en Mercado Pago, la clave de sus webhooks.
5. `platform.mailDriver = smtp` con credenciales reales; `platform.queueDriver = database`.
6. `php spark migrate` y `php spark db:seed DatabaseSeeder` (nunca `DemoSeeder`).
7. Programar:

   ```cron
   * * * * *    cd /ruta/yobusco && php spark queue:work --once   # o un worker con supervisor/systemd
   */10 * * * * cd /ruta/yobusco && php spark app:maintenance
   */5  * * * * cd /ruta/yobusco && php spark app:health-check --notify   # alertas de salud
   ```
8. `npm run build` en el servidor de *build* y desplegar `public/assets`.
9. Respaldos diarios de la base y de los archivos subidos (`writable/uploads`, o el versionado del bucket si usas S3).

## 11. Estado y límites conocidos

Todo lo que se pidió está construido y probado con pruebas automáticas (`php vendor/bin/phpunit`). Lo que sigue son
las **dependencias externas**: piezas que necesitan credenciales, cuentas o servicios de terceros que no se pueden
simular como si fueran reales, y por eso se activan con configuración y traen una *prueba de humo* a hacer con el
servicio verdadero ([`docs/INTEGRACIONES.md`](docs/INTEGRACIONES.md)).

**Pendientes de tu lado (credenciales y decisiones):**

- **Credenciales de las pasarelas**: Webpay, Flow y Mercado Pago están implementados y habilitados; cada botón de pago
  aparece solo cuando sus credenciales están en `.env` (hoy, en producción, ninguno hasta que las pongas). Falta la
  *prueba de humo* con los entornos de prueba reales de cada proveedor (`docs/PAGOS.md` §4). Mercado Pago no ofrece
  renovación automática; Webpay la ofrece solo si contratas Oneclick con Transbank.
- **Emisión automática de boleta/factura ante el SII**: hoy hay *emisión asistida* (cada pago crea un documento
  pendiente con todo calculado; el equipo lo emite en el sistema gratuito del SII y registra folio + PDF; los
  reembolsos generan notas de crédito). Automatizarlo requiere certificado digital y folios de la empresa
  (`docs/FACTURACION.md`).
- **SMS real**: `SmsGatewayInterface` + `LogSmsGateway` (desarrollo). Conecta tu proveedor implementando la interfaz.
- **Correo (SMTP) real**, textos legales revisados por un abogado y claves propias de producción (checklist en
  `docs/OPERACION.md`).

**Construido y opcional (se activa con configuración):**

| Función | Se activa con | Si el servicio externo falla |
|---|---|---|
| Chat en tiempo real (WebSocket propio, sin dependencias) | `platform.chatWsUrl` + `app:chat-server` | El chat sigue por consultas periódicas |
| Buscador Meilisearch | `platform.searchEngine = meilisearch` | Cae a la búsqueda en base de datos |
| Antivirus ClamAV para todo archivo subido | `platform.antivirusDriver = clamav` | Rechaza la subida (o la acepta marcada «sin analizar» con `antivirusFailOpen`) |
| Moderación de imágenes con AWS Rekognition / Google Vision | `moderation.imageProviders` + credenciales | La imagen queda en revisión manual |
| Asistente con IA (mejorar publicaciones, redactar cotizaciones) | `ai.apiKey` + plan con `can_use_ai` | Los botones no se muestran |
| API pública y webhooks | Plan con `api_access` (tokens en *Cuenta → API*) | — |
| Verificación en dos pasos | Ajuste en Admin (activo por defecto en producción para el personal) | — |

**Qué tienen de real y qué de simulado las pruebas.** Cada integración se prueba contra un servicio externo
**simulado** (protocolo, firmas, errores, reintentos, límites) y, en el caso del chat, contra sockets reales dentro de
la suite. La conversación con el proveedor verdadero (Meilisearch, ClamAV, Anthropic, Rekognition, Vision, tu pasarela)
solo se puede confirmar con sus credenciales: hazlo con la prueba de humo de cada sección antes de abrir al público.

- **Login social**: funcionan Google y Facebook; se activan al poner las credenciales en `.env`.

## Licencia

MIT (ver [`LICENSE`](LICENSE)). CodeIgniter 4 © CodeIgniter Foundation.
