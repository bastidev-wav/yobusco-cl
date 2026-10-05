# Rendimiento, carga y accesibilidad

Medición hecha con **datos sintéticos de volumen realista** (150.000 publicaciones, 20.000 usuarios, 300.000 mensajes,
200.000 notificaciones…) en una base **separada** (`yobusco_perf`; la de desarrollo y la de pruebas no se tocan). Todo lo
necesario para repetirla está en `scripts/perf/`.

> **Cómo leer las cifras.** Se midieron en un PC con Windows, MariaDB de XAMPP y el servidor interno de PHP (un solo
> proceso, sin PHP-FPM). Los **números absolutos no son los de producción** (un servidor Linux con PHP-FPM, opcache y
> varios procesos rinde bastante más); lo que vale es la **comparación antes/después**, hecha en las mismas condiciones. La
> capacidad real de tu servidor solo se conoce con una prueba de carga en un entorno parecido (ver §5).

## 1. Resultados

Consultas SQL de la portada (base fría, sin caché):

| | Antes | Después |
|---|---|---|
| Tiempo total de SQL de la portada | **506 ms** (16 consultas) | **117 ms** (15 consultas) |
| Con la portada en caché | — | **0 consultas** |
| Destacados (`featured OR promoted OR sponsored`) | 128 ms, recorría ~100.000 filas y ordenaba | 21 ms, une 3 índices y revisa ~4.600 filas |
| Conteos de búsqueda/categoría (con filtro de tipo, categoría o comuna) | 70–175 ms, tabla completa | índice de cobertura; 4 conteos menos en la portada |

Latencia de una página, un cliente a la vez (mediana), con 150.000 publicaciones:

| Ruta | Al empezar | Ahora |
|---|---|---|
| Portada | ~1.000 ms | **72 ms** |
| `/productos` (categoría) | 350 ms | 130 ms |
| `/buscar?type=PRODUCT&page=2` | 730 ms | 162 ms |
| `/buscar?q=bicicleta` (texto) | 930 ms | 336 ms |
| `/propiedades?operacion=rent` | 230 ms | 77 ms |

La mediana general pasó de ~340 ms a **98 ms** (6 solicitudes/s con un único proceso). Lo que más pesa hoy es la
**búsqueda por texto** (FULLTEXT ordena por relevancia todas las coincidencias): ver §4.

Servidor de tiempo real (WebSocket): **240 conexiones autenticadas en 2 s, aviso a todas en 9 ms, 16 MB** (Windows;
en Linux el tope por proceso es ~950). Ver `docs/INTEGRACIONES.md` §1.

## 2. Qué se cambió y por qué

1. **Índices** (migración `2026-10-06-000015_AddPerformanceIndexes`, aditiva):
   - `promoted_until` y `sponsored_until`: permiten unir los tres índices de destacados (*index merge*).
   - `listings_visible_idx (status, deleted_at, expires_at, type, category_id, commune_id)`: de **cobertura**, cuenta las
     publicaciones visibles por tipo, categoría o comuna sin leer la tabla.
   El resto de las tablas ya tenía los índices adecuados (se revisaron mensajes, conversaciones, notificaciones, favoritos,
   pagos, suscripciones, analítica y auditoría con `scripts/perf/auth-queries.sql`: todas usan índice).
2. **Conteo liviano** (`DatabaseSearchEngine::total()`): el total de resultados se cuenta solo sobre `listings` (más las
   tablas que los filtros usan). Con los 10 `LEFT JOIN` de presentación (vendedor, perfil, categorías, tipo…) el
   optimizador no podía usar el índice de cobertura y recorría toda la tabla. Una prueba verifica, para 14 combinaciones de
   filtros, que cuenta **exactamente lo mismo** que la consulta completa.
3. **Sin conteo donde no hace falta**: los bloques de la portada (destacados, últimas, solicitudes, propiedades) solo
   muestran los primeros; `SearchCriteria::$withTotal = false` se salta el conteo.
4. **Cachés cortas** (se apagan poniendo `0`):

   | Ajuste (`Config\Platform`, `.env`: `platform.…`) | Por defecto | Qué guarda |
   |---|---|---|
   | `homeCacheSeconds` | 60 s | Lo que ve cualquier visitante en la portada (publicaciones, perfiles, planes). Favoritos, sesión y anuncios no se guardan |
   | `searchCountCacheSeconds` | 60 s | El **total** de una búsqueda: paginar y reordenar la misma búsqueda no vuelve a contar |

   Consecuencia a conocer: una publicación nueva puede tardar hasta 60 s en aparecer en la **portada** y en los
   **totales** (la lista de resultados de una búsqueda sí es inmediata). Con `redis` como `cache.handler` la caché se
   comparte entre servidores.

## 3. Cómo repetir la medición

```bash
# 1) Base de pruebas (nunca la de desarrollo ni producción)
mysql -e "CREATE DATABASE yobusco_perf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysqldump --no-data yobusco | mysql yobusco_perf
mysqldump --no-create-info yobusco regions communes roles permissions role_permissions categories subcategories plans plan_features credit_packages settings migrations | mysql yobusco_perf
mysql yobusco_perf < scripts/perf/generate-data.sql        # ~35 s: 150.000 publicaciones y volumen en el resto

# 2) Servidor de pruebas apuntando a esa base (no toca .env ni la caché de desarrollo)
PERF_DB=yobusco_perf PERF_ENV=production php -d opcache.enable_cli=1 -S 127.0.0.1:8092 -t public scripts/perf/router.php

# 3) Consultas más lentas: registro general de MariaDB + análisis con EXPLAIN
mysql -e "SET GLOBAL log_output='TABLE'; TRUNCATE mysql.general_log; SET GLOBAL general_log=1"
curl http://127.0.0.1:8092/ ; curl "http://127.0.0.1:8092/buscar?q=bicicleta"
mysql -e "SET GLOBAL general_log=0"
php scripts/perf/analyze-queries.php yobusco_perf 20       # ≥ 20 ms; marca ALL, tablas temporales y filesort

# 4) Carga HTTP: 10 clientes concurrentes durante 30 s
php scripts/perf/loadtest.php http://127.0.0.1:8092 10 30

# 5) Capacidad del servidor WebSocket
WS_CLIENTS=100,240 php vendor/bin/phpunit tests/perf/WebSocketCapacityTest.php
```

## 4. Cuándo pasar a Meilisearch (u otro buscador)

La búsqueda en base de datos (FULLTEXT) funciona bien hasta unas **decenas de miles de publicaciones**. Con 150.000, una
búsqueda por texto cuesta ~300–350 ms de base de datos por consulta, porque MySQL/MariaDB ordena por relevancia **todas**
las coincidencias. Señales para activarlo (`docs/INTEGRACIONES.md` §2): más de ~100.000 publicaciones visibles, p95 de
`/buscar?q=…` sobre 500 ms, o picos de tráfico de búsqueda. Con Meilisearch el costo deja de depender del volumen y la
base solo atiende lecturas por id.

Otras palancas, en orden de costo: más memoria para InnoDB (`innodb_buffer_pool_size` = 50–70 % de la RAM del servidor de
base de datos), `cache.handler = redis`, una réplica de lectura para las páginas públicas y un CDN delante de
`/assets` y de las imágenes (`/media/...` ya envía `Cache-Control`).

## 5. Pruebas de carga reales (antes de abrir al público)

`scripts/perf/loadtest.php` sirve para comparar versiones y detectar regresiones, **pero no mide capacidad si se usa con el
servidor interno de PHP** (atiende de a una solicitud). Para dimensionar el servidor:

1. Levanta un entorno de pruebas **igual al de producción** (PHP-FPM + opcache + `CI_ENVIRONMENT = production`, base con
   datos sintéticos como los de arriba).
2. Ejecuta una rampa con k6 (u otra herramienta). Ejemplo:

   ```js
   import http from 'k6/http'; import { sleep, check } from 'k6';
   export const options = { stages: [{ duration: '2m', target: 50 }, { duration: '5m', target: 50 }, { duration: '1m', target: 0 }],
                            thresholds: { http_req_duration: ['p(95)<800'], http_req_failed: ['rate<0.01'] } };
   const paths = ['/', '/buscar?q=bicicleta', '/productos', '/propiedades?operacion=rent', '/planes'];
   export default function () {
     const r = http.get(`${__ENV.BASE}${paths[Math.floor(Math.random() * paths.length)]}`);
     check(r, { 'status 200': (x) => x.status === 200 });
     sleep(1);
   }
   ```
3. Mira CPU y memoria de PHP-FPM y de la base de datos, y el *slow log* de MariaDB.
4. Ajusta `pm.max_children` (≈ memoria disponible ÷ ~60 MB por proceso) y repite.

Configuración recomendada de producción (además de `docs/OPERACION.md`):

```ini
; php.ini
opcache.enable = 1
opcache.validate_timestamps = 0
opcache.preload = /var/www/yobusco/preload.php   ; precarga las clases del framework
opcache.preload_user = www-data
realpath_cache_size = 4096K
```

```ini
; MariaDB
innodb_buffer_pool_size = <50–70 % de la RAM>
slow_query_log = 1
long_query_time = 0.5
```

## 6. Accesibilidad

Auditoría automática con **axe-core** (reglas WCAG 2.0/2.1 A y AA y buenas prácticas) sobre las pantallas públicas, de
cuenta y de administración, en claro y en oscuro, a escritorio y a 375 px. Encontró y se corrigió:

| Hallazgo | Corrección |
|---|---|
| Contraste insuficiente del verde de éxito (4,48:1; mínimo 4,5) | Verde más oscuro (`--success`) en modo claro |
| Barras de progreso sin nombre accesible | `aria-label` en las barras de uso del plan |
| Encabezados de tabla vacíos (columnas de acciones) | Texto solo para lectores de pantalla («Acciones») en 13 tablas |
| Saltos de nivel de encabezado (pie de página, estados vacíos, tarjetas de planes) | Pie y estados vacíos con `h2`; `h2` oculto «Planes disponibles» |
| Región con desplazamiento horizontal inalcanzable con teclado | `tabindex="0"`, `role="region"` y nombre en las 22 tablas con desplazamiento |
| Enlace «Ver sitio» solo con ícono en móvil (sin texto) | `aria-label` |
| Rol no permitido en los gráficos del panel | Se quitó `role="group"` de `<figure>` |
| Objetivos táctiles menores de 24 px (enlaces del pie, «Quitar tarjeta») | Más área de toque |
| Código QR del 2FA desbordaba su tarjeta | Se adapta al ancho |

Resultado: **0 violaciones** de axe en las pantallas revisadas. A 375 px no hay desplazamiento horizontal en ninguna
(incluido el panel de administración).

**Límites de esta auditoría** (qué NO se hizo): no se usó un lector de pantalla real (NVDA, VoiceOver, TalkBack), no se
probó con teclado de punta a punta en todos los flujos, no se corrió Lighthouse (necesita Chrome con perfil de
pruebas) y **no se probó en dispositivos físicos** (iPhone, Android): todo se verificó en el navegador integrado con
emulación de tamaño. Antes de abrir al público conviene una pasada en 2–3 teléfonos reales y con un lector de pantalla.

Para repetir axe: `npm install` (incluye `axe-core` como dependencia de desarrollo) y ejecuta `axe.run(document)` en la
consola del navegador sobre la página (con el contenido de `node_modules/axe-core/axe.min.js`).

> En desarrollo, la barra de depuración de CodeIgniter añade ~50.000 nodos al DOM (es solo de desarrollo y no existe en
> producción); quítala (`#debug-bar`) antes de medir con axe o Lighthouse.
