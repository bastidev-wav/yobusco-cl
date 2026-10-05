# API pública y webhooks

La API REST (`/api/v1`) permite que un sistema propio (CRM, ERP, inmobiliaria, integrador) administre las
publicaciones de una cuenta y consulte el catálogo. Los **webhooks** avisan a ese sistema cuando algo pasa en la
cuenta, sin tener que preguntar cada minuto.

Es un beneficio de plan (`api_access`): se ofrece en los planes que lo incluyan (se edita en **Admin → Planes**).
Todo lo que hace la API pasa por los mismos servicios que el sitio web, así que **respeta los mismos límites del plan,
la moderación, el antifraude y los permisos**: no es una puerta lateral.

## 1. Empezar

1. Entra a **Cuenta → API e integraciones** (`/cuenta/api`).
2. Crea un token: ponle un nombre, elige el ámbito y, si quieres, un vencimiento.
   - **Solo lectura** (`read`): `GET`.
   - **Lectura y escritura** (`write`): además crea, edita, publica, pausa, cierra y elimina.
3. Copia el token (`ybk_` + 48 caracteres). **Se muestra una sola vez**: en la base de datos solo queda su huella
   SHA-256, así que si lo pierdes hay que crear otro.

Cada cuenta puede tener hasta 10 tokens vigentes. Un token se revoca desde la misma pantalla y deja de funcionar al
instante; si la cuenta baja a un plan sin API, los tokens dejan de responder.

> Trata el token como una contraseña: no lo pongas en el código fuente, en el navegador ni en repositorios. Va en
> variables de entorno o en el gestor de secretos del sistema que lo usa.

## 2. Convenciones

| | |
|---|---|
| Base | `https://yobusco.cl/api/v1` |
| Autenticación | `Authorization: Bearer ybk_…` en cada solicitud (sin cookies ni sesión) |
| Formato | JSON UTF-8. En `POST`/`PATCH` envía `Content-Type: application/json` (excepto fotos: `multipart/form-data`) |
| Éxito | `{"data": …}` · listas: `{"data": [...], "meta": {"page":1,"per_page":20,"total":57,"pages":3}}` |
| Error | `{"error": {"code": "…", "message": "…", "fields": {"campo": "…"}}}` |
| Paginación | `?page=1&per_page=20` (máximo 50 por página) |
| Caché | Las respuestas llevan `Cache-Control: no-store` |

### Límite de solicitudes

120 por minuto **por token** (configurable: `platform.apiRateLimitPerMinute`). Cada respuesta trae
`X-RateLimit-Limit`; al superarlo recibes `429` con `Retry-After` (segundos). Reintenta con espera creciente.

### Códigos de error

| HTTP | `code` | Significado |
|---|---|---|
| 400 | `invalid_body` | Falta el cuerpo o no es un objeto JSON |
| 400 | `invalid_encoding` | La URL, el cuerpo o los campos no están codificados en UTF-8 |
| 401 | `missing_token` | Falta la cabecera `Authorization: Bearer …` |
| 401 | `invalid_token` | Token mal formado, desconocido, revocado o vencido |
| 403 | `account_inactive` | La cuenta dueña del token no está activa |
| 403 | `insufficient_scope` | Token de solo lectura intentando modificar |
| 403 | `plan_required` | La función no está en el plan de la cuenta (también si la cuenta bajó a un plan sin API) |
| 404 | `not_found` | No existe **o no te pertenece** (no se distingue a propósito) |
| 409 | `invalid_state` / `image_limit` | La acción no aplica al estado actual / se alcanzó el máximo de fotos |
| 422 | `validation_error` | Datos inválidos; `fields` dice cuáles |
| 422 | `cannot_publish` | La publicación aún no cumple lo necesario para publicarse (`details` lo explica) |
| 429 | `rate_limited` | Superaste el límite por minuto |

## 3. Endpoints

### Cuenta

`GET /me` — dueño del token, plan y cupos.

```bash
curl -s https://yobusco.cl/api/v1/me -H "Authorization: Bearer $YB_TOKEN"
```

```json
{"data": {"id": 42, "name": "Ana Soto", "plan": {"code": "pro", "name": "PRO"},
  "limits": {"active_listings": {"used": 3, "limit": null}, "images_per_listing": 30, "featured_listings": 5},
  "token": {"name": "CRM", "scope": "write", "rate_limit_per_minute": 120}}}
```

(`limit: null` = ilimitado.)

### Publicaciones propias

| Método y ruta | Qué hace |
|---|---|
| `GET /listings?status=published,paused` | Lista tus publicaciones (filtro de estado opcional) |
| `POST /listings` | Crea un borrador (con los datos que envíes) |
| `GET /listings/{id}` | Detalle completo |
| `PATCH /listings/{id}` | Edita campos (solo envía los que cambian) |
| `DELETE /listings/{id}` | Elimina |
| `POST /listings/{id}/publish` | Envía a publicación. **Exige** `{"accept_policies": true}` |
| `POST /listings/{id}/pause` · `resume` · `close` · `renew` | Cambios de estado |
| `POST /listings/{id}/images` | Sube una foto (`multipart/form-data`, campo `file`) |
| `DELETE /listings/{id}/images/{mediaId}` | Quita una foto |

Estados: `draft`, `pending`, `published`, `paused`, `sold`, `rented`, `expired`, `rejected`.

**Crear** — `type` es obligatorio: `PRODUCT`, `SERVICE`, `JOB`, `BUSINESS`, `OTHER`, `PROPERTY_SALE`,
`PROPERTY_RENT` o `REQUEST`. Los campos son los mismos del asistente web:

- Comunes: `title`, `description`, `category_id`, `subcategory_id`, `price`, `currency` (`CLP`, `UF`, `USD`),
  `price_mode` (`fixed`, `from`, `negotiable`, `on_request`, `free`), `commune_id`, `tags` (lista o texto con comas),
  `location_precision`, `address_private`, `exact_lat`, `exact_lng`, `show_phone`.
- Productos: `item_condition` (`new`, `like_new`, `used`, `refurbished`, `for_parts`; por defecto `used`), `brand`, `model`, `quantity`, `shipping`.
- Servicios: `modality`, `price_unit`, `includes`, `experience_years`, cobertura y disponibilidad.
- Propiedades: `operation`, `bedrooms`, `bathrooms`, `built_area`, `land_area`, `parking_spots`, `common_expenses`, `features`.
- Solicitudes: `budget_min`, `budget_max`, `urgency`, `requirements`.
- `attr`: objeto con los atributos propios de la categoría.

Los ids de categorías y comunas salen de `GET /categories` y `GET /communes` (los de los ejemplos son solo ilustrativos).

```bash
# 1) Crear el borrador
curl -s -X POST https://yobusco.cl/api/v1/listings \
  -H "Authorization: Bearer $YB_TOKEN" -H "Content-Type: application/json" \
  -d '{"type":"PRODUCT","title":"Bicicleta de montaña aro 29","description":"Poco uso, frenos de disco hidráulicos, siempre guardada bajo techo.",
       "category_id":1,"subcategory_id":9,"price":180000,"currency":"CLP","price_mode":"fixed","commune_id":12,"item_condition":"used"}'

# 2) Subir una foto
curl -s -X POST https://yobusco.cl/api/v1/listings/123/images \
  -H "Authorization: Bearer $YB_TOKEN" -F "file=@bici.jpg"

# 3) Publicar (acepta las políticas de publicación)
curl -s -X POST https://yobusco.cl/api/v1/listings/123/publish \
  -H "Authorization: Bearer $YB_TOKEN" -H "Content-Type: application/json" -d '{"accept_policies": true}'
```

Notas importantes:

- Si algunos datos no pasan la validación, la creación responde `422` pero **el borrador queda creado** con lo que sí
  era válido (viene en `data`); corrige con `PATCH`.
- Publicar no garantiza que quede visible: pasa por **moderación y antifraude** igual que en la web. Si queda en
  revisión, el estado es `pending` y recibirás el webhook `listing.published` o `listing.rejected` cuando se decida.
- Las fotos se revisan con la misma moderación (y antivirus si está activo) que en la web, y respetan el máximo de
  fotos del plan.
- Se permiten hasta 20 borradores a la vez.

### Búsqueda y catálogo

| Ruta | Qué devuelve |
|---|---|
| `GET /search` | Búsqueda pública con los mismos filtros del sitio: `q`, `type`, `categoria`, `comuna`, `precio_min`, `precio_max`, `operacion`, `dormitorios`, `orden`, `page`, `per_page`. Solo publicaciones visibles y datos públicos |
| `GET /categories` | Categorías con sus subcategorías |
| `GET /communes?region_id=8` | Comunas de Chile |
| `GET /leads` | Solicitudes abiertas que coinciden con tus ofertas, con puntaje (requiere plan con avisos de coincidencias) |

## 4. Webhooks

Un webhook es una URL tuya a la que YoBusco envía un `POST` JSON cuando ocurre un evento. Se administran en
**Cuenta → API e integraciones** (hasta 5 destinos por cuenta).

### Eventos

| Evento | Cuándo |
|---|---|
| `listing.published` | Una de tus publicaciones se publicó |
| `listing.rejected` | Una de tus publicaciones fue rechazada |
| `quote.received` | Recibiste una cotización |
| `message.received` | Recibiste un mensaje (incluye los primeros 500 caracteres si es texto) |
| `lead.matched` | Una solicitud coincide con tus ofertas |

Al crear el destino puedes enviar un evento `ping` de prueba.

### Cómo llega

```http
POST /tu/endpoint HTTP/1.1
Content-Type: application/json
User-Agent: YoBusco-Webhooks/1.0
X-YoBusco-Event: listing.published
X-YoBusco-Delivery: 7d5b0f9e-2f0c-4c43-9a3a-1d4a9f3c2a10
X-YoBusco-Signature: t=1791170058,v1=5c1f…e0a9

{"id":"7d5b0f9e-2f0c-4c43-9a3a-1d4a9f3c2a10","type":"listing.published","created_at":"2026-10-05T14:03:10+00:00","data":{…}}
```

`X-YoBusco-Delivery` (igual al `id` del cuerpo) identifica el evento y **es el mismo en los reintentos**: úsalo para no procesar dos veces.

### Verificar la firma (obligatorio)

Al crear el destino se muestra un secreto `whsec_…` **una sola vez** (se guarda cifrado). La firma es
`HMAC-SHA256(secreto, "<t>.<cuerpo exacto>")` en hexadecimal. Verifica:

1. que `t` no tenga más de 5 minutos (evita repeticiones de un mensaje capturado);
2. que la firma coincida, comparando en tiempo constante;
3. responde `2xx` rápido (procesa en segundo plano).

**PHP**

```php
$header = $_SERVER['HTTP_X_YOBUSCO_SIGNATURE'] ?? '';
$body   = file_get_contents('php://input');                  // el cuerpo CRUDO, sin decodificar
parse_str(str_replace(',', '&', $header), $p);              // t=…&v1=…
$ok = isset($p['t'], $p['v1'])
    && abs(time() - (int) $p['t']) <= 300
    && hash_equals(hash_hmac('sha256', $p['t'] . '.' . $body, $secreto), $p['v1']);
http_response_code($ok ? 204 : 401);
```

**Node.js**

```js
const crypto = require('crypto');
function verify(rawBody, header, secret) {
  const p = Object.fromEntries(header.split(',').map((x) => x.split('=')));
  if (Math.abs(Date.now() / 1000 - Number(p.t)) > 300) return false;
  const expected = crypto.createHmac('sha256', secret).update(`${p.t}.${rawBody}`).digest('hex');
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(p.v1));
}
```

### Reintentos y desactivación

- Un envío cuenta como exitoso con cualquier `2xx`. Si no, la cola (`webhooks`) lo reintenta: hasta
  `platform.queueMaxAttempts` intentos (3 por defecto) espaciados `platform.queueRetryDelaySec` (60 s). **Requiere el
  worker** (`php spark queue:work`); con `platform.queueDriver = sync` (solo desarrollo) no hay reintentos.
- Tras **15 fallos seguidos** el destino se desactiva solo y se avisa por notificación; puedes reactivarlo desde la
  misma pantalla.
- No se siguen redirecciones (`3xx` cuenta como fallo): registra la URL final.
- Tiempo máximo: 10 s por envío (5 s para conectar). Responde primero y trabaja después.

### Seguridad del lado de YoBusco (SSRF)

Las URL deben usar `https://` (`http://` solo se acepta fuera de producción) y apuntar a una dirección **IPv4 pública**:
se rechazan `localhost`, redes privadas, enlace local, CGNAT y metadatos de nube, y no se admiten usuario/contraseña en la URL. El nombre se resuelve de nuevo en **cada envío** y la conexión se fija a la IP validada (evita
*DNS rebinding*). Si necesitas recibir en una red interna, publica un receptor intermedio.

## 5. Buenas prácticas

- Un token por sistema y con el ámbito mínimo (solo lectura si solo consulta).
- Rótalos: crea el nuevo, despliega, revoca el viejo.
- Guarda `X-YoBusco-Delivery` y haz el procesamiento idempotente.
- No hagas *polling* agresivo: para enterarte de cambios usa webhooks.
- Maneja `429` y `5xx` con reintentos y espera creciente.
