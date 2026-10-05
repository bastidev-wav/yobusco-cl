# Integraciones opcionales

Todo lo de esta guía es **opcional y se activa solo con configuración** (`.env` o el panel de administración): sin
credenciales, cada pieza queda apagada y el sitio funciona igual con las alternativas incluidas. Ninguna credencial va
en el código; los secretos viven en `.env` (nunca en el repositorio).

| Integración | Para qué | Se activa con | Si falla |
|---|---|---|---|
| [Chat en tiempo real](#1-chat-en-tiempo-real-websocket) | Mensajes al instante | `platform.chatWsUrl` + `app:chat-server` | El chat sigue por consultas cada 4 s |
| [Meilisearch](#2-buscador-externo-meilisearch) | Búsqueda rápida con tolerancia a errores | `platform.searchEngine = meilisearch` | Usa la búsqueda en base de datos |
| [Antivirus ClamAV](#3-antivirus-para-adjuntos-clamav) | Analizar archivos subidos | `platform.antivirusDriver = clamav` | Rechaza la subida (fail-closed) |
| [Moderación de imágenes](#4-moderación-de-imágenes-rekognition-y-vision) | Detectar contenido inapropiado | `moderation.imageProviders` | Queda a revisión manual |
| [Asistente con IA](#5-asistente-con-ia-anthropic) | Mejorar textos y redactar cotizaciones | `ai.apiKey` | Los botones no se muestran |
| [API y webhooks](API.md) | Integrar sistemas del cliente | Plan con `api_access` | — |
| [Verificación en dos pasos](#6-verificación-en-dos-pasos-2fa) | Proteger al personal del panel | Ajuste en Admin | — |
| [Renovación automática](PAGOS.md#7-renovación-automática-de-planes) | Cobrar planes solos | Pasarela con cobro recurrente | Se avisa y se reintenta |

> **Qué está probado y qué no.** Cada pieza tiene pruebas automáticas con el servicio externo **simulado** (se
> verifica el protocolo, las firmas, los errores y los reintentos). Lo único que no se puede comprobar sin una cuenta
> real es la conversación con el proveedor mismo. Antes de abrir al público, haz la **prueba de humo** de cada
> integración que actives (cada sección la indica).

---

## 1. Chat en tiempo real (WebSocket)

### Cómo funciona

```
 navegador ──(1) GET /api/chat/token (con sesión)──▶ app web        pase firmado, 60 s, de un solo uso
 navegador ──(2) WebSocket + {"t":"auth","token"}──▶ app:chat-server
 mensaje nuevo en la BD ─▶ el servidor lo detecta (lee `messages`) ─▶ {"t":"msg","c":<conv>,"id":<msg>}
 navegador ──(3) GET /api/chat/{conv}/mensajes?after=…──▶ app web   el contenido va por HTTP, como siempre
```

- El socket **solo avisa** ("hay un mensaje nuevo"); el contenido se pide por HTTP, donde ya existen la sesión, la
  autorización y la presentación. Un error en el servidor de tiempo real no puede filtrar mensajes.
- El servidor detecta mensajes leyendo la tabla `messages` cada `platform.chatWsFeedMs` (400 ms), así que sirve para
  los que entran por la web, la API o cualquier proceso, y se pueden levantar varios servidores.
- Si el socket no está disponible (apagado, caído, bloqueado por un proxy), el chat **sigue funcionando por consultas
  periódicas** (`platform.chatPollSeconds`). Con el socket conectado, esa consulta baja a un respaldo de ~1 minuto.
- Con la pestaña oculta el aviso se guarda y el mensaje se marca como leído recién al volver (igual que antes).
- No hay dependencias nuevas: el servidor WebSocket es propio (`app/Libraries/WebSocket`), de un solo proceso con
  sockets no bloqueantes, cubierto con pruebas contra sockets reales.

### Activarlo

1. En `.env`:

   ```ini
   # URL pública que usa el navegador (wss:// en producción, detrás de Nginx)
   platform.chatWsUrl = 'wss://yobusco.cl/ws'
   # Dónde escucha el proceso (solo local si hay proxy delante)
   platform.chatWsListen = 'tcp://127.0.0.1:8091'
   # Orígenes permitidos (coma). Vacío = el de app.baseURL
   # platform.chatWsOrigins = 'https://yobusco.cl,https://www.yobusco.cl'
   # IP real del cliente cuando hay proxy (solo se confía si la conexión viene de 127.0.0.1)
   platform.chatWsProxyHeader = 'X-Real-IP'
   ```

   En desarrollo: `platform.chatWsUrl = 'ws://localhost:8091/ws'`. La política CSP (`connect-src`) se ajusta sola con
   ese origen.

2. Deja corriendo el servidor (systemd) — `/etc/systemd/system/yobusco-chat.service`:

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

3. Nginx: pasa `/ws` al proceso (el resto del sitio no cambia):

   ```nginx
   location /ws {
       proxy_pass http://127.0.0.1:8091;
       proxy_http_version 1.1;
       proxy_set_header Upgrade $http_upgrade;
       proxy_set_header Connection "upgrade";
       proxy_set_header Host $host;
       proxy_set_header X-Real-IP $remote_addr;
       proxy_read_timeout 120s;      # el navegador manda un latido cada 25 s
   }
   ```

4. **Prueba de humo**: `curl http://127.0.0.1:8091/health` → `ok`. Abre una conversación en dos navegadores
   (usuarios distintos) y envía un mensaje: debe aparecer en el otro al instante. En la consola del navegador no
   debe haber errores de `WebSocket`/CSP. Detén el servicio: el chat debe seguir funcionando (más lento) y
   reconectarse solo al volver.

### Seguridad

- **Autenticación** por pase firmado (HMAC-SHA256, clave derivada de `encryption.key`), de **60 s y un solo uso**: la
  sesión nunca viaja por el socket y un pase visto en un registro ya no sirve.
- **Origen**: se rechazan los orígenes que no estén en la lista (evita que otro sitio abra el socket con la sesión de tu usuario).
- **Límites**: 5 s para completar el saludo y para autenticarse, 4 KB por mensaje, 40 tramas por 10 s por conexión,
  900 conexiones por proceso, 20 por IP, 5 por usuario (se cierra la más antigua), cola de salida acotada (un cliente
  lento se corta), cierre por inactividad a los 75 s.
- El socket no recibe ni envía el contenido de los mensajes: solo `{"t":"msg","c":…,"id":…}`.

### Capacidad y escala

Un proceso atiende hasta **~950 conexiones simultáneas en Linux** y **~240 en Windows** (límite de `stream_select()` en
PHP: pasado ese número se rechaza con 503 en vez de dejar conexiones colgadas). Medido en esta máquina (Windows, cliente
y servidor compartiendo el mismo proceso): 240 conexiones autenticadas en 2 s, aviso a las 240 en 9 ms y 16 MB de
memoria; la cola de conexiones pendientes es de 1.024 para soportar reconexiones masivas tras un reinicio. Para más
usuarios: levanta varios procesos en puertos distintos (`php spark app:chat-server --listen tcp://127.0.0.1:8092`)
y reparte con un `upstream` de Nginx usando `ip_hash`. Cada proceso lee la base por su cuenta y avisa solo a sus
conexiones. Si algún día necesitas decenas de miles de conexiones, el transporte se puede cambiar por Swoole o
Workerman sin tocar el resto (`ChatHub` y `MessageFeed` no dependen del transporte).

Monitoreo: el proceso registra cada 5 minutos conexiones, usuarios y memoria en `writable/logs`. Agrega al
monitoreo `GET /health` del puerto interno.

---

## 2. Buscador externo (Meilisearch)

Por defecto la búsqueda usa FULLTEXT de MySQL (suficiente hasta decenas de miles de publicaciones). Meilisearch
agrega tolerancia a errores de tipeo, mejor relevancia y rapidez con catálogos grandes.

1. Instala Meilisearch en tu servidor (no lo expongas a Internet: escucha solo en `127.0.0.1`) y define su clave maestra.
2. `.env`:

   ```ini
   platform.searchEngine = meilisearch
   platform.meilisearchUrl = 'http://127.0.0.1:7700'
   platform.meilisearchKey = '<clave con permisos sobre el índice>'
   platform.meilisearchIndex = 'yobusco_listings'
   ```

3. Carga el índice (aplica la configuración de atributos y reindexa todo lo publicado):

   ```bash
   php spark search:reindex
   ```

4. **Prueba de humo**: busca un término con un error de tipeo y verifica que encuentre. Apaga Meilisearch y busca de
   nuevo: debe responder igual (usa la base de datos y deja el aviso en el log).

Detalles útiles:

- Cada publicación publicada, editada o pausada actualiza el índice en el acto; las que vencen se quitan al correr
  `app:maintenance` (promociones vencidas también reordenan).
- Hay consultas que se resuelven siempre en la base de datos (orden por valoración, atributos dinámicos de categoría,
  listados que no son públicos) porque esos datos no viven en el índice.
- Para volver al motor anterior basta `platform.searchEngine = database` y `php spark search:reindex`.

---

## 3. Antivirus para adjuntos (ClamAV)

Todo archivo que se sube (fotos, documentos y adjuntos del chat y de las cotizaciones) se analiza con ClamAV
(demonio `clamd`, protocolo `INSTREAM`) **antes** de procesarlo o guardarlo. Las imágenes además se recodifican, lo que
elimina cualquier carga maliciosa embebida aunque el antivirus no la conozca.

1. Instala ClamAV y deja `clamd` corriendo (`apt install clamav-daemon`, y `freshclam` para las firmas).
2. `.env`:

   ```ini
   platform.antivirusDriver = clamav
   platform.antivirusHost = '127.0.0.1'
   platform.antivirusPort = 3310
   # O por socket Unix (tiene prioridad): platform.antivirusSocket = '/var/run/clamav/clamd.ctl'
   platform.antivirusTimeout = 15
   # false (recomendado) = si clamd no responde, se rechazan las subidas
   platform.antivirusFailOpen = false
   ```

3. **Prueba de humo**:

   ```bash
   php spark app:antivirus-check
   ```

   Analiza el archivo de prueba **EICAR** (inofensivo, estándar de la industria) y debe informar que fue detectado.

Notas: `clamd` rechaza streams grandes según su `StreamMaxLength` (alinéalo con el tamaño máximo de subida). Con
`failOpen = true` las subidas se aceptan si clamd cae, marcadas como «sin analizar» (úsalo solo si la disponibilidad
importa más que el riesgo).

---

## 4. Moderación de imágenes (Rekognition y Vision)

La moderación de imágenes corre en cadena de proveedores: `hash` (huellas bloqueadas) → `local` (heurísticas) →
externos. El resultado final es el **más severo** de todos los proveedores: uno externo puede sacar una imagen de
circulación o mandarla a revisión, pero nunca aprobar algo que otro rechazó.

```ini
# Orden de la cadena. Agrega el externo al final:
moderation.imageProviders = 'hash,local,rekognition'      # o google_vision, o ambos

# Google Cloud Vision (SafeSearch): clave de API restringida a la API de Vision
moderation.googleVisionApiKey = '<clave>'

# AWS Rekognition: usuario IAM con SOLO rekognition:DetectModerationLabels
moderation.awsAccessKeyId = '<id>'
moderation.awsSecretAccessKey = '<secreto>'
moderation.awsRegion = 'us-east-1'

# Qué imágenes pueden salir del servidor (por defecto, las públicas)
moderation.externalContexts = 'listing,avatar,logo,portfolio'
```

**Privacidad**: las imágenes del chat, de las cotizaciones y los documentos de verificación **nunca** se envían a un
proveedor externo (no agregues esos contextos). Menciónalo en la política de privacidad si activas un proveedor.

Si el proveedor no responde o devuelve un error, la imagen queda en **revisión manual** (nunca se aprueba por
omisión). **Prueba de humo**: sube una foto normal (debe aprobarse) y revisa en `writable/logs` que no haya errores
del proveedor; en Admin → Moderación aparecen las que quedaron a revisión.

---

## 5. Asistente con IA (Anthropic)

Beneficio de plan (`can_use_ai`): en el asistente de publicación, **Mejorar mi texto** sugiere título, descripción y
etiquetas, y en el formulario de cotización, **Redactar borrador** propone un texto. El usuario siempre revisa y
decide: nada se aplica solo.

```ini
ai.apiKey = 'sk-ant-…'
# ai.model = 'claude-haiku-4-5-20251001'     # opcional: rápido y económico por defecto
```

- Sin `ai.apiKey` los botones no se muestran.
- **Admin → Configuración → Asistente con IA**: interruptor general y **sugerencias diarias por usuario** (30 por
  defecto) para controlar el costo.
- Qué se envía al proveedor: solo el texto de esa pantalla (título, descripción, categoría) y, en cotizaciones, el
  texto de la solicitud. **Antes de salir se ocultan teléfonos, correos, RUT y enlaces**; no se envían direcciones
  privadas, coordenadas exactas ni mensajes del chat. El contenido de los textos **no se guarda**: la tabla `ai_usage`
  registra solo usuario, función, modelo y cantidad de tokens (para el control de costos).
- Lo que escribe el usuario viaja como datos (no como instrucciones): un aviso que diga «ignora lo anterior» no
  cambia el comportamiento del asistente.
- La respuesta se valida, se le quitan datos de contacto y pasa por la misma moderación de texto que cualquier aviso.
- **Prueba de humo**: con un usuario de plan PRO, abre un borrador y pulsa **Mejorar mi texto**.

---

## 6. Verificación en dos pasos (2FA)

Aplicaciones autenticadoras estándar (Google Authenticator, Authy, 1Password…): códigos TOTP de 6 dígitos (RFC 6238)
y 10 códigos de recuperación de un solo uso. Cualquier usuario puede activarla en **Cuenta → Seguridad**.

- **Personal del panel**: **Admin → Configuración → Seguridad → Exigir verificación en dos pasos** (activo por defecto
  en producción). Quien tenga acceso a Administración y no la haya configurado es llevado a configurarla antes de
  poder entrar al panel.
- Seguridad: el secreto se guarda cifrado; cada código se acepta una sola vez (no se puede reutilizar); los códigos de
  recuperación se guardan como huella; hay límite de intentos; desactivarla o regenerar los códigos pide la contraseña
  y un código vigente.
- **Si una persona pierde su dispositivo y sus códigos**: un administrador con permiso `roles.assign_admin` puede
  restablecerla desde la ficha del usuario (Admin → Usuarios), o quien tenga acceso al servidor:

  ```bash
  php spark app:reset-2fa persona@correo.cl
  ```

  La persona deberá configurarla de nuevo al iniciar sesión. Queda registrado en auditoría.

---

## 7. Variables de entorno (resumen)

| Variable | Valor por defecto | Descripción |
|---|---|---|
| `platform.chatWsUrl` | *(vacío = sin tiempo real)* | URL pública del WebSocket |
| `platform.chatWsListen` | `tcp://127.0.0.1:8091` | Dirección de escucha del proceso |
| `platform.chatWsOrigins` | *(app.baseURL)* | Orígenes permitidos |
| `platform.chatWsProxyHeader` | *(vacío)* | Cabecera con la IP real tras un proxy |
| `platform.chatWsMaxConnections` / `MaxPerIp` / `MaxPerUser` | 900 / 20 / 5 | Límites de conexiones |
| `platform.chatWsFeedMs` | 400 | Cada cuánto se buscan mensajes nuevos |
| `platform.searchEngine` | `database` | `database` o `meilisearch` |
| `platform.meilisearchUrl` / `Key` / `Index` / `Timeout` | `http://127.0.0.1:7700` / — / `yobusco_listings` / 5 | Meilisearch |
| `platform.antivirusDriver` | `none` | `none` o `clamav` |
| `platform.antivirusHost` / `Port` / `Socket` / `Timeout` / `FailOpen` | `127.0.0.1` / 3310 / — / 15 / false | ClamAV |
| `moderation.imageProviders` | `hash,local` | Cadena de proveedores de imágenes |
| `moderation.googleVisionApiKey` | — | Google Cloud Vision |
| `moderation.awsAccessKeyId` / `awsSecretAccessKey` / `awsRegion` | — / — / `us-east-1` | AWS Rekognition |
| `ai.apiKey` / `ai.model` | — / `claude-haiku-4-5-20251001` | Asistente con IA |
| `platform.apiRateLimitPerMinute` | 120 | Límite de la API por token |
