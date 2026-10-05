# Arquitectura de YoBusco.cl

Este documento explica **cómo está construido** el sistema, por qué, y dónde enchufar cambios. Para instalar y
operar, ver el [`README`](../README.md) y [`OPERACION.md`](OPERACION.md).

## 1. Visión general

Monolito modular en CodeIgniter 4 con capas claras. El objetivo es que **cada regla de negocio exista en un solo
lugar** (un servicio) y que los puntos de variación (pagos, búsqueda, moderación, SMS, almacenamiento) estén detrás
de **interfaces**, para cambiar de proveedor sin tocar el resto.

```
 Navegador ── Filtros ──► Controller (delgado) ──► Service ──► Model/Entity ──► MySQL
   ▲  (CSRF, CSP,           valida entrada,        reglas de      acceso a        67 tablas
   │   auth, permisos,      llama a UN servicio,   negocio,       datos
   │   throttle)            responde vista/JSON    permisos,
   │                                               transacciones
   └──── Vistas (Tailwind + Alpine)         Jobs ◄── cola (jobs) ◄── Services (trabajo diferible)
```

| Capa | Dónde | Regla |
|---|---|---|
| Rutas | `app/Config/Routes.php` | Auto-routing **desactivado**: solo existe lo declarado. Cada grupo declara sus filtros |
| Filtros | `app/Filters` | Autenticación, permisos, verificación, *throttle*, cabeceras de seguridad, mantención |
| Controladores | `app/Controllers` | Sin lógica de negocio. Validan, delegan, responden |
| Servicios | `app/Services` | Toda la lógica. Se obtienen con `service('nombre')`; repiten las verificaciones de permiso |
| Modelos / Entidades | `app/Models`, `app/Entities` | Acceso a datos y valores derivados. Sin reglas de negocio |
| Librerías | `app/Libraries` | Utilidades **puras** y sin estado (RUT, contraseñas, geo, hash de imagen…) |
| Jobs | `app/Jobs` | Trabajo diferible; implementan `JobInterface` |
| Config | `app/Config` | `Platform`, `Features`, `Roles`, `Moderation`, `Payments`, `OAuth`, `Ai`: valores por defecto; lo editable vive en `settings` |
| Vistas | `app/Views` | Layouts (`public`, `account`, `admin`), componentes reutilizables en `components/` |

### Convenciones

- **Controladores delgados, servicios gruesos.** Un controlador nunca consulta tablas ni decide permisos "a mano".
- **Los permisos se verifican en el servidor**, en el filtro de ruta *y otra vez dentro del servicio*. Un botón
  oculto no es un control de acceso.
- **Nada de límites codificados**: los límites de plan salen de `plan_features` vía `FeatureGateService`.
- **Configuración administrable** en la tabla `settings` (`SettingsService`, definiciones en `SettingDefinitions`),
  con los valores de `Config\Platform` como respaldo.
- **Errores visibles**: las excepciones se registran y el usuario recibe un mensaje útil; no se tragan errores.
- **Idempotencia** en lo que toca dinero o cupos (pagos, canje de promociones, aceptación de cotización).
- Los componentes de vista se invocan con `component('nombre', $datos)`; cada uno se renderiza con un renderer
  limpio para que sus variables no se filtren a la vista que los llama.

## 2. Módulos y servicios

| Módulo | Servicios principales | Notas |
|---|---|---|
| Autenticación | `AuthService`, `MfaService`, `Auth/SocialAuthService`, `Auth/{Google,Facebook}OAuthProvider` | Argon2id, bloqueo por intentos (por cuenta e IP), *remember me* con token hasheado, anti *pre-hijacking* en login social, verificación en dos pasos (TOTP) |
| Usuarios y perfil | `UserService`, `ProfileService`, `RutVaultService`, `VerificationService` | RUT cifrado + hash HMAC; verificación de correo, teléfono (SMS) y documento |
| Permisos | `PermissionService`, `Config\Roles` | 7 roles, 32 permisos, asignados en `role_permissions` |
| Catálogo | `CategoryService`, `GeoService`, `PropertyService` | Categorías/subcategorías administrables; 16 regiones, 56 provincias, 346 comunas |
| Publicaciones | `ListingService`, `ListingWizardService`, `ListingDetailService` | 8 tipos y 9 estados (ver §4), asistente por pasos con borrador |
| Búsqueda | `SearchService`, `SearchIntentService`, `Search/*` | FULLTEXT (por defecto) o Meilisearch + interpretación de intención por reglas |
| Matching | `MatchingService`, `MatchListingJob` | Cruza solicitudes con ofertas y avisa a quien corresponde |
| Imágenes | `ImageService`, `ImageModerationService`, `Moderation/Image/*`, `Antivirus/*`, `LocalUpload` | Recodificación GD, variantes WebP, moderación en cola (local + Rekognition/Vision), antivirus ClamAV |
| Almacenamiento | `Libraries/Storage/*` (`StorageDisk`, `LocalDisk`, `S3Disk`, `StorageManager`), `Config\Storage`, comandos `app:storage-check` y `app:storage-migrate` | Los archivos viven en un disco (`local` o `s3`, sin SDK, firma SigV4 propia); cada medio guarda su disco en `media_assets.disk`; ver `OPERACION.md` §10 |
| Moderación | `TextModerationService`, `FraudDetectionService`, `ModerationService`, `ReportService` | Texto + antifraude + cola de revisión + apelaciones |
| Mensajería | `ChatService`, `Libraries/Realtime/*`, `Libraries/WebSocket/*` | Conversaciones por publicación, adjuntos, bloqueo de usuarios, antifraude en mensajes; avisos en tiempo real por WebSocket (§10) |
| Cotizaciones y operaciones | `QuoteService`, `DealService`, `ReviewService` | Comparar/aceptar/rechazar cotizaciones; cerrar operación; reseñas bidireccionales |
| Monetización | `PlanService`, `FeatureGateService`, `CreditService`, `PromotionService`, `AdService`, `PaymentService`, `SubscriptionBillingService`, `PaymentMethodService`, `TaxDocumentService` | Planes SaaS, créditos, destacados, anuncios, pagos desacoplados, renovación automática, documentos tributarios |
| API e integraciones | `ApiTokenService`, `ApiListingService`, `WebhookService`, `AiAssistantService`, `Ai/*` | API REST `/api/v1` con tokens, webhooks firmados, asistente con IA (ver [`API.md`](API.md) e [`INTEGRACIONES.md`](INTEGRACIONES.md)) |
| Comunicación | `NotificationService`, `MailService`, `Sms/*` | Notificación en app + correo según preferencias del usuario |
| Plataforma | `SettingsService`, `AuditService`, `AnalyticsService`, `SeoService`, `QueueService`, `CurrencyService` | |
| Monitoreo | `AlertService`, `Libraries/Monitoring/*` (`AlertLogHandler`, `SentryClient`, `Scrubber`), `Config\Monitoring`, comandos `app:health-check` y `app:alert-test` | Cada `log_message('error'…)` puede avisar por Sentry/correo/webhook (con deduplicación, tope por hora y datos personales depurados); revisión de salud para cron. Ver `OPERACION.md` §8 |

## 3. Base de datos (67 tablas)

Migraciones en `app/Database/Migrations` (orden por dependencias):

| Migración | Tablas |
|---|---|
| `…000001_CreateGeoTables` | `regions`, `communes` (con provincia, ciudad, lat/lng, *slug*) |
| `…000002_CreateAuthTables` | `roles`, `permissions`, `role_permissions`, `users`, `media_assets`, `user_profiles`, `user_addresses`, `user_verifications`, `social_accounts`, `remember_tokens`, `login_attempts`, `user_consents`, `user_blocks` |
| `…000003_CreateCatalogTables` | `categories`, `subcategories` |
| `…000004_CreateListingTables` | `listings`, `listing_images`, `listing_attributes`, `products`, `services`, `requests`, `properties`, `property_features`, `listing_promotions` |
| `…000005_CreateEngagementTables` | `favorites`, `conversations`, `messages`, `quotes`, `quote_attachments`, `deals`, `reviews`, `reports` |
| `…000006_CreateBillingTables` | `plans`, `plan_features`, `credit_packages`, `subscriptions`, `subscription_items`, `payments`, `credits`, `credit_transactions`, `promo_codes`, `promo_redemptions` |
| `…000007_CreatePlatformTables` | `notifications`, `audit_logs`, `moderation_queue`, `moderation_appeals`, `blocked_image_hashes`, `settings`, `analytics_events`, `search_logs`, `jobs`, `ads`, `professional_profiles`, `business_profiles`, `business_branches`, `business_employees`, `portfolio_items` |
| `…000008_AddFacebookSocialProvider` | Agrega `facebook` al enum `social_accounts.provider` (aditiva: conserva las cuentas ya vinculadas) |
| `…000009_CreateTaxDocumentTables` | `billing_profiles`, `tax_documents` (boletas, facturas y notas de crédito) |
| `…000010_AddTaxDocumentMediaContext` | Agrega el contexto `tax_document` a `media_assets` (PDF privados de documentos tributarios) |
| `…000011_CreateUserMfaTable` | `user_mfa` (secreto TOTP cifrado, códigos de recuperación como huella, último paso usado) |
| `…000012_CreateApiTables` | `api_tokens` (solo la huella SHA-256 del token), `webhook_endpoints` (secreto cifrado), `webhook_deliveries` |
| `…000013_CreateAiUsageTable` | `ai_usage` (uso del asistente por usuario/función/tokens, sin guardar los textos) |
| `…000014_AddRecurringBilling` | `payment_methods` (token del proveedor cifrado + marca y últimos 4) y columnas de renovación automática en `subscriptions` |

Criterios de diseño:

- `utf8mb4_unicode_ci`, claves foráneas con `ON DELETE` explícito, índices para cada filtro público (estado + vencimiento,
  comuna, categoría, tipo, precio).
- `listings` es la tabla central; los datos específicos del tipo van en tablas 1-a-1 (`properties`, `requests`…) o
  en `listing_attributes` (atributos dinámicos definidos en `Libraries/AttributeSchema`).
- Columnas **derivadas para filtrar** (p. ej. `price_clp`, que convierte UF a CLP) se recalculan en
  `ListingService::refreshDerived()`.
- El FULLTEXT usa una columna de texto indexable construida por `SearchDocumentBuilder` (título con más peso,
  descripción, categoría, comuna, atributos) y normalizada sin tildes.
- Datos personales sensibles: RUT cifrado (`rut_encrypted`) y su hash HMAC (`rut_hash`) para unicidad; la
  dirección exacta y el punto exacto del mapa nunca se incluyen en las consultas públicas (`ListingModel::cardQuery`).

## 4. Publicaciones

**Tipos** (`ListingType`): `PRODUCT`, `SERVICE`, `REQUEST` (necesidad), `JOB`, `PROPERTY_SALE`, `PROPERTY_RENT`,
`BUSINESS`, `OTHER`.

**Estados** (`ListingStatus`) y transiciones:

```
 draft ──publicar──► pending ──aprobada──► published ◄──reanudar── paused
   │                    │                    │  │  │                 ▲
   │                    └──rechazada──► rejected │  └──pausar─────────┘
   │                                  (apelable) ├──vendida/arrendada──► sold / rented
   │                                             └──vence──► expired ──renovar──► published
   └──eliminar──► deleted   (desde cualquier estado, por el dueño o un administrador)
```

Al publicar: validación → moderación de texto → antifraude → si el riesgo es bajo se publica; si es medio pasa a
revisión manual (`pending`); si es alto se rechaza con motivo y se puede apelar. Cada transición escribe en
`audit_logs` y dispara los *jobs* correspondientes (indexar, avisar coincidencias).

**Destacar al publicar.** El último paso del asistente (`publish/_final_options.php`) ofrece destacar la
publicación en **todos los planes**. El precio sale de `PromotionService::quote()` (costo en créditos × días, con
el descuento del plan). `Wizard::publish()` envía la publicación y, solo si quedó publicada, aplica la promoción
con `PromotionService::purchase()`, que descuenta créditos de forma atómica. Si no alcanzan los créditos, la
publicación se publica igual y se informa por qué no se pudo destacar. Si la publicación quedó en revisión
manual (aún no es visible), **no se descuenta nada** y se avisa que podrá destacarla al aprobarse.

**Ubicación aproximada.** `exact_lat/exact_lng` y `address_private` se guardan solo para el dueño. Lo público
usa `lat/lng` derivados (`Libraries/Geo`): desplazamiento **determinista** (mismo punto siempre, no se puede
"promediar" recargando) dentro de `approxRadiusMeters`, o el centro de la comuna, según `location_precision`.

## 5. Búsqueda

```
 q = "depto 2 dormitorios arriendo ñuñoa hasta 600 mil"
        │
        ▼
 SearchIntentService (RuleBasedIntentParser)
   → tipo/operación, comuna, categoría, dormitorios, baños, presupuesto, ¿quiere publicar?
        │
        ▼
 SearchCriteria (filtros + texto)  ──►  SearchEngineInterface::search()  ──►  SearchResult
        ▲                                   └─ DatabaseSearchEngine (FULLTEXT + ranking)
        └── filtros del formulario (siempre mandan sobre la interpretación)
```

- **Ranking** (orden por defecto): relevancia FULLTEXT (el título pesa más) + un bono por promoción activa
  (`promoted`/`sponsored` pesan 3, `featured` 1,5); a igualdad, la más reciente primero. También se puede ordenar
  por más recientes, precio, valoración del anunciante, distancia o destacadas.
- **Interpretación estricta con respaldo**: si la interpretación estructurada no encuentra nada, se reintenta con el
  texto original (evita "cero resultados" por interpretar de más).
- Solo se buscan publicaciones `published` y no vencidas. Los parámetros desconocidos se ignoran (no son errores)
  y los operadores de FULLTEXT se neutralizan.
- Las búsquedas se registran en `search_logs` (también las que dieron 0 resultados, que alimentan el análisis de
  demanda y la conversión "buscó → publicó una solicitud").
- **Motores**: `DatabaseSearchEngine` (FULLTEXT, por defecto) y `MeilisearchSearchEngine`
  (`platform.searchEngine = meilisearch` + `php spark search:reindex`; si Meilisearch no responde, la búsqueda cae a la
  base de datos). Para otro motor (OpenSearch…): implementar `SearchEngineInterface` (`search`, `index`, `remove`,
  `reindexAll`) y registrarlo en `SearchEngineFactory`. `SearchDocumentBuilder::build()` entrega el documento a indexar y
  `IndexListingJob` mantiene el índice sincronizado en segundo plano.

## 6. Moderación y antifraude

1. **Texto** (`TextModerationService`): reglas por categoría en `Config\Moderation::$textRules` (estafa, sacar la
   conversación de la plataforma, contenido sexual, amenazas…) con puntaje 0-100; ≥ `textReviewThreshold` va a
   revisión, ≥ `textRejectThreshold` se rechaza (apelable).
2. **Antifraude** (`FraudDetectionService`): señales de riesgo del contenido y del autor (cuenta nueva, muchas
   publicaciones en poco tiempo, precios fuera de rango, contenido duplicado (propio o de otras cuentas), spam y enlaces…). Genera advertencias
   visibles en la publicación (`warningsFor`).
3. **Imágenes** (`ImageModerationService`): proveedores en cadena, `moderation.imageProviders`
   (`hash` = huellas bloqueadas por administración; `local` = heurísticas propias; `google_vision` y `rekognition` =
   proveedores externos opcionales, ver [`INTEGRACIONES.md`](INTEGRACIONES.md)). El resultado es el más severo de la
   cadena; si un proveedor falla, la imagen va a revisión manual. Otro proveedor: `ImageModerationInterface::analyze()`.
4. **Cola de revisión** (`ModerationService`, `moderation_queue`): asignación a moderadores, decisión con nota,
   bloqueo de huella al rechazar una imagen.
5. **Apelaciones** (`moderation_appeals`): el usuario apela una decisión desde *Cuenta → Moderación*; un
   administrador acepta o rechaza con respuesta; la decisión restablece o confirma el estado.
6. **Reportes** (`ReportService`): cualquier usuario reporta; con `reportsAutoHideThreshold` reportes distintos la
   publicación se pausa y entra a revisión.

## 7. Seguridad

| Amenaza | Defensa |
|---|---|
| Contraseñas | Argon2id; mínimo 10 caracteres; lista de contraseñas comunes rechazadas |
| Fuerza bruta | Bloqueo por cuenta e IP (`login_attempts`), *throttle* por ruta |
| Robo de sesión | Cookies `HttpOnly`/`SameSite`/`Secure` (en HTTPS), regeneración del ID de sesión al autenticar, expiración por inactividad (2 h, `Config\Session::$expiration`) |
| CSRF | Token de CodeIgniter en todos los POST (`csrf_field()` / meta `csrf-token` para AJAX); el webhook de pagos se exceptúa y se firma con HMAC |
| XSS | Escape por defecto (`esc()`); **CSP con nonce**; descripciones se sanitizan al guardar |
| Clickjacking / MIME / referrer | `X-Frame-Options: DENY`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, HSTS en HTTPS |
| Inyección SQL | Query Builder y *binding*; la búsqueda FULLTEXT neutraliza operadores |
| IDOR | Cada servicio verifica pertenencia/permiso; los medios se sirven por `Media::show` con control de acceso |
| Archivos subidos | Tipo real (finfo), límites de tamaño/dimensiones/píxeles, **antivirus** opcional (ClamAV, rechaza si no responde), **recodificación** con GD (borra EXIF y cualquier *payload*), nombres aleatorios, fuera de `public/` |
| Cuentas de administración | **Verificación en dos pasos** (TOTP RFC 6238; cada código se acepta una sola vez; recuperación con códigos de un uso), exigida al personal del panel (`security.require_2fa_staff`, activa por defecto en producción) |
| API pública | Tokens personales `ybk_…` (solo se guarda su SHA-256), ámbito de lectura/escritura, límite por token, sin sesión ni cookies, mismas reglas de plan y moderación que la web |
| SSRF (webhooks) | Solo IPv4 públicas, nombre re-resuelto en cada envío y conexión fijada a la IP validada, sin redirecciones; entregas firmadas con HMAC-SHA256 y marca de tiempo |
| Medios de pago | Nunca se guarda la tarjeta: solo el token del proveedor, cifrado; no se copia a metadatos ni a pantallas |
| WebSocket del chat | Pase de 60 s y un solo uso, validación de Origin, límites de conexiones/tramas/tamaño, el socket solo avisa (no transporta mensajes) |
| Pre-hijacking / OAuth | `state` de un solo uso, correo del proveedor verificado, cuentas sin verificar no se vinculan |
| Carreras | `SELECT … FOR UPDATE` al aceptar una cotización; canje de promociones atómico; `settle()` de pagos idempotente |
| Datos personales | RUT cifrado + HMAC; exportación y eliminación de cuenta; consentimientos registrados; analítica solo con consentimiento |
| Enumeración de usuarios | Mensajes genéricos en login y recuperación de contraseña |
| Indexación accidental | `robots.txt` y `noindex` fuera de producción (`SeoService::indexingAllowed()`) |

## 8. Colas y trabajos

`QueueService::dispatch()` guarda el trabajo en la tabla `jobs` y, según `platform.queueDriver`:

- `sync` — lo ejecuta de inmediato (desarrollo y tests).
- `database` — lo deja `pending`; lo procesa `php spark queue:work` (con reintentos y `max_attempts`).

Jobs: `SendEmailJob`, `SendNotificationJob`, `ResizeImageJob`, `ModerateImageJob`, `IndexListingJob`,
`MatchListingJob`, `ExpireListingsJob`, `DeliverWebhookJob` (cola `webhooks`). Para crear uno: implementar `JobInterface::handle(array $payload)` y
despacharlo con `service('queue')->dispatch(MiJob::class, [...], 'cola')`.

Tareas periódicas (`php spark app:maintenance`): vencer publicaciones/cotizaciones/promociones/anuncios, **cobrar las
renovaciones automáticas** (tarea `renewals`), avisos y estados de suscripciones, documentos tributarios faltantes,
eliminación definitiva de cuentas cuyo plazo venció, y limpieza de tablas técnicas.

Procesos de larga duración (aparte del cron): `queue:work` (cola) y, si se activa el tiempo real, `app:chat-server`.

## 9. Monetización

- **Planes** (`plans` + `plan_features`): Free, Plus, PRO, Empresa, Business+ (precio a convenir). Cada beneficio es
  una *feature* tipada (`Config\Features`); `FeatureGateService` responde preguntas como `canCreateListing($userId)`,
  `canFeatureListing($userId)`, `maxImages($userId)` o `canRunCampaigns($userId)` y devuelve un `GateResult` con el motivo y el plan que lo
  desbloquea (para mostrar el mensaje correcto al usuario).
- **Créditos** (`credits` + `credit_transactions`): saldo por usuario con libro de movimientos; se compran en
  paquetes (`credit_packages`), se reciben mensualmente según plan y se canjean con códigos (`promo_codes`).
- **Visibilidad** (`PromotionService`): *Destacada*, *Promocionada* y *Patrocinada*, cada una con costo en créditos
  por día, editable en Admin → Configuración. Se aplica en `listings.{featured,promoted,sponsored}_until`.
- **Anuncios** (`AdService`): espacios publicitarios gestionados desde Admin, con conteo de impresiones y clics.
- **Pagos** (`PaymentService`): ver [`PAGOS.md`](PAGOS.md).
- **Renovación automática** (`SubscriptionBillingService`): cobra a una tarjeta guardada al vencer el período, con
  reintentos a los +3 y +7 días, sin cobros dobles (fila bloqueada + id único por intento + conciliación) y al precio
  pactado. Contrato por proveedor: `RecurringGatewayInterface`. Detalle en [`PAGOS.md`](PAGOS.md) §7.
- **Documentos tributarios** (`TaxDocumentService`): cada pago confirmado crea una boleta/factura pendiente; el equipo la
  emite en el SII y registra folio + PDF; los reembolsos anulan o generan nota de crédito. Ver [`FACTURACION.md`](FACTURACION.md).

## 10. Frontend

- **Tailwind v4** compilado desde `resources/css/app.css` a `public/assets/css/app.css` (`npm run build:css`). Los
  tokens de color (`brand`, `surface`, `line`, `muted`…) se definen una vez y cambian con el tema.
- **Tema claro/oscuro/sistema**: clase `dark` en `<html>`, decidida antes de pintar (sin parpadeo) y guardada en
  `localStorage`. El logo usa dos `<img>` (claro/oscuro) alternados con `dark:` (`component('logo')`).
- **Alpine.js** para interacciones locales (`x-data`); la CSP incluye `'unsafe-eval'` solo por Alpine.
- **JavaScript propio** mínimo en `public/assets/js` (`app.js`: CSRF para `fetch`, formateo de RUT y dinero,
  favoritos; `wizard.js`: subida y orden de imágenes; `chat.js`: chat con WebSocket y respaldo por *polling*;
  `ai.js`: asistente con IA).
- **Mapas**: Leaflet autoalojado; las teselas se piden a OpenStreetMap por defecto o al proveedor que se configure con
  `platform.mapTileUrl` (única llamada a terceros del front; ver `OPERACION.md` §9). Solo se pinta el punto aproximado.
- **Sin CDN**: Alpine, Font Awesome, Leaflet e Inter (fuente) se copian desde `node_modules` con `npm run vendor`.
- **Accesibilidad / responsive**: diseño *mobile-first*; foco visible, etiquetas en formularios, `aria-*` en
  componentes interactivos.

### Chat en tiempo real

```
 mensaje (web/API) ─▶ `messages` ─▶ MessageFeed (lee por id, ventana de repaso) ─▶ ChatHub ─▶ WebSocketServer ─▶ navegador
                                                                      (quién está conectado)   (RFC 6455, sockets)   │
 navegador ◀── GET /api/chat/{id}/mensajes?after=… (el contenido va por HTTP, con la sesión y las autorizaciones) ◀────┘
```

Tres capas independientes: `Libraries/WebSocket` (protocolo y servidor; no conoce el negocio), `Libraries/Realtime`
(`SocketToken`, `ChatHub`, `MessageFeed`) y el comando `app:chat-server` que las une. El socket solo avisa
`{"t":"msg","c":…,"id":…}`; si no está disponible el chat sigue por consultas periódicas. Guía de despliegue y
seguridad: [`INTEGRACIONES.md`](INTEGRACIONES.md) §1.

## 11. Marca

`scripts/make-brand-assets.php` genera, a partir de `resources/brand/logo-original.webp`, el isotipo y el logotipo
completo en PNG para fondo claro y oscuro (`public/assets/img/brand/`), el `favicon.ico`, íconos (`apple-touch-icon`, 192 px) e imagen
Open Graph. Se ejecuta a mano cuando cambia el logo.

## 12. Puntos de extensión (resumen)

| Quiero… | Implemento / modifico |
|---|---|
| Un proveedor de pago nuevo | `PaymentGatewayInterface` (+ `BrowserReturnInterface`, `RecurringGatewayInterface`) + `GatewayFactory` (ver `PAGOS.md` §5; ya existen Webpay, Flow y Mercado Pago) |
| Otro motor de búsqueda | `SearchEngineInterface` + `SearchEngineFactory` (ya existen `database` y `meilisearch`) |
| Otro proveedor de IA | `Ai/AiProviderInterface` + servicio `aiProvider` (hoy: Anthropic) |
| Otro antivirus | `Antivirus/MalwareScannerInterface` + servicio `malwareScanner` (hoy: ClamAV) |
| Un evento de webhook nuevo | Entrada en `WebhookService::EVENTS` y `service('webhooks')->dispatch($userId, 'evento', $datos)` donde ocurre |
| Un endpoint de la API | Ruta en el grupo `api/v1` + controlador que extienda `Api\V1\ApiController` (la autenticación, el ámbito y el límite los pone el filtro `apiauth`) |
| Otro proveedor de moderación de imágenes | `ImageModerationInterface` + `moderation.imageProviders` |
| SMS real | `SmsGatewayInterface` y registrar en el servicio `sms` |
| Otro proveedor OAuth | `SocialProviderInterface` + `Config\OAuth` + ruta en el patrón `auth/(google\|facebook\|…)` |
| Un tipo de publicación nuevo | Caso en `ListingType`, atributos en `AttributeSchema`, paso del asistente y vista de detalle |
| Un beneficio de plan nuevo | Entrada en `Config\Features::$definitions` + consulta en `FeatureGateService` (los valores por plan se editan en Admin) |
| Una tarea periódica | Método en `Commands\Maintenance` |
| Un permiso nuevo | `Config\Roles::$permissions` + `grants()` y `php spark db:seed RolePermissionSeeder` |

## 13. Pruebas

`tests/unit` cubre servicios y librerías (RUT, autenticación, privacidad, permisos, ciclo de vida de publicaciones,
cotizaciones/operaciones/reseñas, monetización y renovación automática, moderación, catálogo y propiedades, búsqueda,
login social, 2FA, API y webhooks, IA, antivirus, proveedores externos, WebSocket y tiempo real) y
`tests/feature` cubre HTTP real: CSRF, cabeceras, control de acceso por ruta, robots y sitemaps. Los tests corren
sobre `yobusco_test`, con transacción por caso y sin tocar la red ni las credenciales de `.env`.
