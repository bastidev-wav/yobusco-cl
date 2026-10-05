# Pagos en YoBusco.cl

Todo lo que cobra (planes, paquetes de créditos) pasa por `PaymentService`, que habla con una pasarela a través de
`PaymentGatewayInterface`. Están implementados **tres proveedores reales** (Webpay, Flow y Mercado Pago) más una
pasarela **sandbox** para desarrollo. **Los tres quedan habilitados, pero cada uno solo se ofrece al cliente si su
configuración está completa en `.env`**: si faltan las credenciales, su botón simplemente no aparece.

> **Qué está probado y qué no.** Cada adaptador se probó contra un proveedor **simulado** (qué pide, cómo firma, cómo
> interpreta aprobaciones, rechazos, tokens ajenos, montos distintos, caídas y repeticiones) y se contrastó con la
> documentación oficial de cada proveedor. Lo que solo se puede confirmar con credenciales reales (y por eso hay una
> *prueba de humo* por proveedor en §4) es la conversación con sus servidores. Haz esa prueba, con los entornos de
> prueba de cada uno, antes de abrir los pagos.

## 1. Cómo se decide qué botones aparecen

```
 payments.driver = webpay,flow,mercadopago     ← proveedores HABILITADOS (lista, en el orden en que se ofrecen)
        │
        ▼  se filtra por credenciales completas en .env
 disponibles = lo que ve el cliente
```

| Situación | Qué ve el cliente |
|---|---|
| Ningún proveedor con credenciales | Aviso «falta configurar un proveedor de pagos» y los botones de compra no funcionan |
| Un solo proveedor disponible | Va directo al pago, sin preguntar |
| Varios disponibles | Pantalla **«¿Cómo quieres pagar?»** con un botón por proveedor disponible |
| Pide renovación automática | Solo los proveedores que pueden guardar su tarjeta (§6) |

El panel **Admin → Pagos** muestra, por proveedor: si está visible para los clientes, el entorno (integración o
producción), si permite renovación automática y **qué variable de `.env` falta** (sin mostrar nunca las credenciales).

`payments.driver` también sirve para apagar un proveedor sin borrar sus credenciales (quítalo de la lista). Un
proveedor quitado de la lista deja de ofrecerse para compras nuevas, pero sus webhooks, retornos y cobros recurrentes
ya existentes siguen funcionando mientras conserve sus credenciales.

## 2. Piezas

| Pieza | Archivo | Responsabilidad |
|---|---|---|
| Contrato | `Services/Payments/PaymentGatewayInterface.php` | `name()`, `createCheckout()`, `parseNotification()` (webhook), `supportsRecurring()` |
| Retorno del navegador | `Services/Payments/BrowserReturnInterface.php` | `handleReturn()`: confirma o consulta al proveedor cuando el cliente vuelve |
| Cobro recurrente | `Services/Payments/RecurringGatewayInterface.php` | `chargeStoredMethod()`, `lookupCharge()`, `removeStoredMethod()` (§6) |
| Adaptadores | `WebpayGateway.php` · `FlowGateway.php` · `MercadoPagoGateway.php` · `MockPaymentGateway.php` | Uno por proveedor |
| Fábrica | `Services/Payments/GatewayFactory.php` | `enabled()` (lista), `available()` (con credenciales), `make()` |
| Servicio | `Services/PaymentService.php` | Crea la transacción, liquida (`settle`), procesa webhooks y retornos, reembolsa |
| Controlador | `Controllers/Payments.php` | Retorno, resultado, formulario de Webpay, webhook y sandbox |
| Selector | `Controllers/Concerns/ChoosesPaymentProvider.php` + `Views/payments/choose.php` | Pantalla «¿Cómo quieres pagar?» |
| Config | `Config/Payments.php` + `.env` | Lista de proveedores, credenciales, entornos, IVA, reintentos |
| Cobro recurrente | `SubscriptionBillingService.php` · `PaymentMethodService.php` | Cobra renovaciones, reintenta rechazos y guarda el token del medio de pago (§6) |
| Tabla | `payments` | `transaction_id`, `provider`, `provider_reference`, `amount`, `status`, `metadata`… |

**Nunca se guardan datos de tarjeta.** El cliente paga en el sitio del proveedor y YoBusco solo recibe el resultado.

## 3. Flujo de una compra

```
 Cliente ──► POST /planes/{plan}/suscribir  o  POST /cuenta/creditos/comprar/{paquete}
                │   (si hay varios proveedores: «¿Cómo quieres pagar?» → provider=…)
                ▼
        PaymentService::start*()
          1. crea `payments` (status = pending, transaction_id = YB-AAMMDD-XXXXXXXXXX, ≤ 26 caracteres)
          2. gateway->createCheckout()  →  { redirect_url, provider_reference }
          3. redirige al cliente al sitio del proveedor
                │
   el cliente   │
   paga allá    ├──► el proveedor avisa al servidor:  POST /pagos/webhook/{proveedor}     (Flow, Mercado Pago)
                │        └─ PaymentService::handleNotification()  → el adaptador CONSULTA al proveedor
                │
                └──► el navegador vuelve a:  GET|POST /pagos/retorno/{transaction_id}     (sin sesión ni CSRF)
                         └─ PaymentService::handleReturn() → el adaptador confirma/consulta al proveedor
                                       │
                                       ▼
                       PaymentService::settle()  ← ÚNICO lugar que acredita
                         · bloqueo de fila (SELECT … FOR UPDATE) e idempotente
                         · si el monto confirmado ≠ monto esperado → failed
                         · paid → activa plan / acredita créditos, auditoría, notificación, documento tributario
                                       │
                                       ▼
                       redirige a  GET /pagos/resultado/{transaction_id}  (página con sesión: solo el dueño)
```

Reglas que se cumplen en todos los proveedores:

- **Lo que trae el navegador nunca se cree.** Los parámetros de la URL de retorno (`status=approved`, `token_ws`,
  `payment_id`…) solo sirven como referencia: el adaptador **confirma o consulta al proveedor con las credenciales del
  comercio** y verifica que la operación sea la de ESTE pago (orden de compra o referencia externa) y su monto.
- Un token o identificador de **otra operación se ignora** (el pago sigue pendiente): nadie puede liquidar ni anular
  un pago ajeno pegando valores en la URL.
- `settle()` es **idempotente**: recargar la página de retorno, que lleguen el webhook y el retorno a la vez, o que el
  proveedor reintente, acredita una sola vez.
- El retorno **no usa la sesión ni CSRF** porque los proveedores vuelven a veces por POST desde otro sitio (donde la
  cookie de sesión no viaja). Por eso solo confirma con el proveedor y redirige a una página de resultado que sí exige sesión.
- Una **caída del proveedor al confirmar no da el pago por fallido**: queda pendiente y se puede volver a revisar.
- El webhook queda fuera de CSRF y solo acepta POST; cualquier error responde `400` sin revelar detalles, y un aviso
  legítimo que no requiere acción (p. ej. otro tipo de notificación de Mercado Pago) responde `200`.
- Reembolso (`PaymentService::refund`, desde Admin → Pagos): marca el pago `refunded`, descuenta créditos no usados y
  cancela la suscripción. **La devolución del dinero ocurre en el panel del proveedor**; hay que ejecutarla allí.

## 4. Configuración por proveedor

Las credenciales van **solo en `.env`**, nunca en el código ni en el repositorio.

```ini
payments.driver = webpay,flow,mercadopago      # habilitados, en este orden (agrega ,mock solo en desarrollo)
```

### Webpay Plus (Transbank)

```ini
payments.webpayCommerceCode = <código de comercio>
payments.webpayApiKey       = <clave secreta>
payments.webpayEnvironment  =                  # integration | production (vacío = production si CI_ENVIRONMENT=production)
```

- **Flujo**: crea la transacción (`POST /transactions`) y envía al cliente a `url?token_ws=<token>`. Al volver
  (`token_ws`) se **confirma una sola vez** (`PUT /transactions/{token}`) y se exige `response_code = 0` y
  `status = AUTHORIZED`, el `buy_order` de este pago y el monto confirmado. Webpay **no tiene webhook**.
- **Abandono**: si el cliente cancela o vence el tiempo, Webpay vuelve con `TBK_TOKEN`/`TBK_ORDEN_COMPRA`/
  `TBK_ID_SESION` (sin `token_ws`): el pago queda *cancelado* sin consultar nada.
- **Qué registrar en Transbank**: nada (la URL de retorno se envía en cada transacción: `…/pagos/retorno/{transacción}`).
- **Desarrollo**: usa las credenciales públicas de **integración** que publica Transbank en su documentación; con
  `CI_ENVIRONMENT = development` se usa solo el entorno de integración (`webpay3gint.transbank.cl`).
- **Producción**: Transbank entrega el código de comercio y la clave tras el proceso de validación; pon
  `payments.webpayEnvironment = production` (o `CI_ENVIRONMENT = production`).
- **Prueba de humo**: con credenciales de integración, compra un plan con la tarjeta de prueba de Transbank y verifica
  que el plan se activa, y que cancelar en el formulario deja el pago como *cancelado*.

### Flow

```ini
payments.flowApiKey      = <apiKey>
payments.flowSecretKey   = <secretKey>
payments.flowEnvironment =                      # sandbox | production (vacío = production si CI_ENVIRONMENT=production)
```

- **Flujo**: `POST payment/create` firmado (HMAC-SHA256 de los parámetros ordenados) → el cliente va a `url?token=<token>`.
  Flow avisa por POST a `urlConfirmation` (`/pagos/webhook/flow`) y el navegador vuelve por POST a
  `/pagos/retorno/{transacción}`; en ambos casos se **consulta** `payment/getStatus` y se exige que `commerceOrder` sea
  el de este pago. Estados de Flow: 1 pendiente · 2 pagada · 3 rechazada · 4 anulada.
- **Qué registrar en Flow**: nada (las URLs de confirmación y retorno se envían en cada pago). Si tu cuenta pide una
  IP autorizada, usa la del servidor.
- **Desarrollo**: cuenta de **sandbox** de Flow (`sandbox.flow.cl`). Para que Flow pueda avisar a tu máquina necesitas
  una URL pública (un túnel como ngrok); sin ella el retorno del navegador igual confirma el pago.
- **Prueba de humo**: pago de sandbox aprobado y rechazado, y que el aviso a `/pagos/webhook/flow` llega (se ve en el
  log y en `payments.status`).

### Mercado Pago

```ini
payments.mercadopagoAccessToken   = <access token de la aplicación>
payments.mercadopagoWebhookSecret =             # clave de los webhooks (recomendado)
```

- **Flujo**: `POST /checkout/preferences` con `external_reference` = nuestra transacción y la URL pública del webhook;
  el cliente va a `init_point`. Mercado Pago avisa a `/pagos/webhook/mercadopago` (`{type: payment, data: {id}}`);
  se valida la firma (`x-signature`) y se **consulta** `GET /v1/payments/{id}`. Al volver el cliente
  (`payment_id`, `status`, `external_reference`) también se consulta el pago: el parámetro `status` de la URL se ignora.
- **Qué registrar en Mercado Pago**: en *Tus integraciones → Webhooks*, la URL `https://TU-DOMINIO/pagos/webhook/mercadopago`
  con el evento **Pagos**, y copia la *clave secreta* a `payments.mercadopagoWebhookSecret`. Con la clave definida, un
  aviso sin firma válida se rechaza.
- **Importante**: Mercado Pago solo acepta direcciones **públicas con HTTPS** para volver solo y para avisar. En `http://localhost`
  el pago funciona, pero el cliente debe pulsar «volver al sitio» y no hay aviso por webhook.
- **Desarrollo**: credenciales de **prueba** (el token empieza con `TEST-`; se usa el enlace de sandbox) y usuarios de
  prueba de Mercado Pago.
- **Prueba de humo**: pago aprobado con una tarjeta de prueba, uno rechazado, y *Simular notificación* desde el panel de
  Mercado Pago hacia tu webhook para comprobar la firma.
- **Renovación automática**: **no soportada** (§6): este proveedor no ofrece «Renovar automáticamente».

### Pasarela de prueba (sandbox interno)

`payments.driver = mock` (o `webpay,flow,mercadopago,mock`) solo en desarrollo. No cobra nada: muestra una pantalla
local para simular aprobado o rechazado (y, con renovación automática, elegir una tarjeta de prueba que aprueba o que
rechaza los cobros). **En producción se rechaza siempre.** Admin → Pagos avisa si está activa.

Simular un webhook de la pasarela de prueba por consola (con `payments.webhookSecret` definido, el cuerpo se firma en
`X-YB-Signature`):

```bash
export SECRET='tu-webhook-secret'
BODY='{"transaction_id":"YB-261004-XXXXXXXXXX","status":"paid","amount":4990}'
SIG=$(php -r 'echo hash_hmac("sha256", $argv[1], getenv("SECRET"));' "$BODY")
curl -X POST http://localhost:8090/pagos/webhook/mock -H "Content-Type: application/json" -H "X-YB-Signature: $SIG" -d "$BODY"
```

## 5. Agregar un cuarto proveedor

1. `app/Services/Payments/MiGateway.php` implementando `PaymentGatewayInterface` (y `BrowserReturnInterface` si el cliente
   vuelve con algo que hay que confirmar, y `RecurringGatewayInterface` si guarda tarjetas). Usa el trait `ProviderHttp`
   (distingue «el proveedor rechazó» de «no se pudo contactar»).
2. Sumarlo a `Config\Payments::$providers` (etiqueta y texto de ayuda) y a `GatewayFactory::isConfigured()` / `build()`.
3. Variables de `.env` en `Config\Payments` y en `.env.example`; la fila en el panel sale sola de `providerStatus()`.
4. Pruebas con `FakeHttpClient` (`tests/unit/PaymentGatewaysTest.php` es el modelo): aprobado, rechazado, token o referencia
   de otra operación, monto distinto, repetición del retorno, caída del proveedor y respuestas mal formadas.

Reglas de oro: **nunca** acreditar según lo que dice el navegador; confirmar siempre con el proveedor; comparar el
identificador de la operación y el monto; devolver `pending` (no `failed`) si no se pudo confirmar por una caída.

## 6. Seguridad y cumplimiento

- Cobra en **CLP enteros**; el monto lo define el servidor (nunca viene del navegador).
- IVA: los precios publicados incluyen IVA (`Config\Payments::$vatRate`). Cada pago confirmado crea un documento
  tributario pendiente (boleta o factura) que el equipo emite en el SII: ver [`FACTURACION.md`](FACTURACION.md). El
  recibo de pago de YoBusco **no** reemplaza ese documento. Un reembolso anula el documento pendiente o genera una
  nota de crédito.
- Todo movimiento queda en `audit_logs` (`payment_started`, `payment_paid`, `payment_failed`, `payment_refunded`).
- Conserva `payments.provider_reference` para conciliar con el panel del proveedor.
- Rota las credenciales si se filtran; cambiarlas no afecta pagos ya liquidados.
- La política CSP permite enviar formularios a Transbank solo si Webpay Oneclick está configurado.

## 7. Renovación automática de planes

El cliente elige **«Renovar automáticamente»** al contratar (casilla desmarcada de antemano) o la activa después en
*Cuenta → Plan y suscripción*. La puede desactivar cuando quiera; el plan sigue hasta el fin del período pagado.

### Qué proveedores la permiten

| Proveedor | Estado | Cómo |
|---|---|---|
| **Flow** | Sí, sin configuración extra | El cliente registra su tarjeta en Flow (`customer/register`); el token guardado es el `customerId`; se cobra con `customer/charge`. Cada registro crea un cliente nuevo en Flow |
| **Webpay Oneclick** | Sí, **si lo contratas con Transbank** | Es un producto aparte, con su propio código de comercio, clave y tienda hija: `payments.webpayOneclickCommerceCode`, `payments.webpayOneclickApiKey`, `payments.webpayOneclickChildCode`. La inscripción (`inscriptions`) guarda `tbk_user` y se cobra con `authorize`. Sin esas tres variables, Webpay no ofrece renovación automática |
| **Mercado Pago** | **No** | Guardar una tarjeta exige tokenizarla en el navegador con su SDK (MercadoPago.js) y su modelo de suscripciones lo cobra el propio proveedor, no nosotros |

Con renovación automática el **primer período se cobra al inscribir la tarjeta**: si ese primer cobro falla, la tarjeta
se elimina del proveedor y no queda guardada.

### Qué se guarda (y qué no)

Solo el **token** que entrega el proveedor, **cifrado** (`encryption.key`), más la marca y los últimos 4 dígitos para
mostrarlos. **Nunca** el número de tarjeta, el CVV ni nada con lo que se pueda cobrar fuera de este comercio. El token
tampoco se copia a los metadatos del pago ni llega a las pantallas. Tabla: `payment_methods`.

### Ciclo de cobro

`app:maintenance` (tarea `renewals`, **antes** de la de suscripciones) cobra las suscripciones con
`auto_renew = 1` cuyo período venció:

```
 vence el período ─▶ intento 1 ──ok──▶ período siguiente (continúa donde terminó el anterior) + créditos del plan
                        │ rechazado
                        ▼
              +3 días: intento 2 ──ok──▶ ídem
                        │ rechazado
                        ▼
              +7 días: intento 3 ──ok──▶ ídem
                        │ rechazado
                        ▼
              se apaga la renovación automática y se avisa; el plan deja de estar vigente
```

- Los días de reintento son `Config\Payments::$renewalRetryDays` (`[3, 7]`).
- Mientras se reintenta, el cliente **conserva sus beneficios** (estado `past_due`; tope de seguridad de 10 días) y
  recibe un aviso en cada intento. Si registra una tarjeta nueva, los intentos se reinician y se cobra al tiro.
- Se cobra el **precio con el que el cliente se suscribió** (`price_at_signup`), aunque el plan suba de precio.
- Cancelar la renovación, quitar la tarjeta o un reembolso apagan el cobro automático.

### Garantías contra cobros dobles

- Cada intento tiene un id único `YBR-<suscripción>-<fecha de vencimiento>-<n.º>` (≤ 26 caracteres, el límite de
  Webpay) y se prepara con la fila de la suscripción **bloqueada** (`FOR UPDATE`); un cobro «pendiente» vigente impide
  iniciar otro.
- **Una falla de comunicación no se da por cobro fallido**, porque el banco pudo haber aprobado igual (tiempo agotado
  después de aprobar). El cobro queda *pendiente* y una hora después se **concilia** consultando al proveedor
  (`lookupCharge`): si cobró, se registra; si no, se reintenta. No gasta un intento ni alarma al cliente.
- Si el proveedor responde «pendiente de confirmar», tampoco se da por fallido: se espera y se concilia. Pasados dos
  días sin confirmación se da por no cobrado para no dejar la suscripción trabada.
- `settle()` sigue siendo el único lugar que acredita y es idempotente; cada cobro exitoso genera su documento
  tributario como cualquier otro pago ([`FACTURACION.md`](FACTURACION.md)).

### Contrato de un adaptador con cobro recurrente

```php
interface RecurringGatewayInterface extends PaymentGatewayInterface
{
    // Cobra a un medio guardado. Un rechazo NO lanza excepción (status = failed); «aún sin confirmar» es status = pending.
    // Se lanza ante una falla de comunicación (el cobro pudo haberse hecho: se concilia después).
    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array;

    // Estado de un cobro ya enviado (para conciliar).
    public function lookupCharge(string $transactionId): array;

    // Borra el medio en el proveedor cuando el cliente lo quita.
    public function removeStoredMethod(string $methodToken, int $userId): void;
}
```

El guardado ocurre en `createCheckout()` cuando `$context['save_method']` es `true`; el medio guardado vuelve en el
retorno del navegador o en la notificación bajo la clave `method`: `['token' => …, 'brand' => …, 'last4' => …]`.

### Operación

- El cron de `app:maintenance` debe correr al menos cada hora (cada 10 minutos es lo recomendado).
- Alertas útiles: pagos `YBR-…` en `failed` creciendo, `pending` por más de 1 hora, suscripciones `past_due`.
