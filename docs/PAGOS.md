# Pagos en YoBusco.cl

YoBusco **no depende de un proveedor de pago único**. Todo lo que cobra (planes, paquetes de créditos) pasa por
`PaymentService`, que habla con una pasarela a través de `PaymentGatewayInterface`. Hoy hay una pasarela
**sandbox** para desarrollo y la estructura completa para enchufar Webpay Plus, Flow o Mercado Pago.

> **Estado honesto**: no hay ningún proveedor real conectado. En desarrollo se usa el sandbox interno (no cobra
> nada). En producción, mientras no se implemente y configure un adaptador real, los botones de compra se
> deshabilitan y se muestra un mensaje claro (`GatewayNotConfiguredException`). No hay cobros simulados que
> parezcan reales.

## 1. Piezas

| Pieza | Archivo | Responsabilidad |
|---|---|---|
| Contrato | `app/Services/Payments/PaymentGatewayInterface.php` | `name()`, `createCheckout()`, `parseNotification()`, `supportsRecurring()` |
| Contrato recurrente | `app/Services/Payments/RecurringGatewayInterface.php` | `chargeStoredMethod()`, `lookupCharge()`, `removeStoredMethod()` (renovación automática, §7) |
| Fábrica | `app/Services/Payments/GatewayFactory.php` | Elige el adaptador según `payments.driver`; el `mock` se rechaza en producción |
| Sandbox | `app/Services/Payments/MockPaymentGateway.php` + `Controllers/Payments.php` | Pantalla local para simular pago aprobado / rechazado (solo si `ENVIRONMENT !== production`) |
| Servicio | `app/Services/PaymentService.php` | Crea la transacción, liquida (`settle`), procesa webhooks, reembolsa |
| Config | `app/Config/Payments.php` + `.env` | Driver, secreto de webhook, credenciales por proveedor, IVA |
| Cobro recurrente | `app/Services/SubscriptionBillingService.php` · `PaymentMethodService.php` | Cobra renovaciones, reintenta rechazos y guarda el token del medio de pago (§7) |
| Tabla | `payments` | `transaction_id`, `user_id`, `purpose` (`subscription`/`credits`), `provider`, `provider_reference`, `amount`, `status`, `metadata`… |

**Nunca se guardan datos de tarjeta.** El usuario paga en el sitio del proveedor y YoBusco solo recibe el resultado.

## 2. Flujo de una compra

```
 Usuario ──► POST /planes/{plan}/suscribir  o  POST /cuenta/creditos/comprar/{paquete}
                │
                ▼
        PaymentService::start*()
          1. crea `payments` (status = pending, transaction_id = YB-AAMMDD-XXXXXXXXXX)
          2. gateway->createCheckout()  →  { redirect_url, provider_reference }
          3. redirige al usuario al proveedor (o al sandbox)
                │
   usuario paga │                            proveedor ──► POST /pagos/webhook/{proveedor}
                ▼                                              │ (firma/consulta validada en el adaptador)
   GET /pagos/retorno/{transaction_id}                         ▼
   (solo muestra el estado)                       PaymentService::handleNotification()
                                                               │
                                                               ▼
                                            PaymentService::settle()  ← ÚNICO lugar que acredita
                                              · bloqueo de fila (SELECT … FOR UPDATE)
                                              · idempotente: si ya está en estado final, no hace nada
                                              · si el monto notificado ≠ monto esperado → failed
                                              · paid → activa plan / acredita créditos, auditoría, notificación
```

Puntos importantes:

- **El retorno del navegador nunca acredita**; solo el webhook (o el sandbox en desarrollo) llama a `settle()`.
- `settle()` es **idempotente y atómico**: reenviar el mismo webhook diez veces acredita una sola vez.
- Una notificación solo puede liquidar transacciones **creadas con ese mismo proveedor**
  (`payments.provider` debe coincidir con el `{proveedor}` de la URL).
- El webhook queda **fuera de CSRF** (lo llama el proveedor, no un navegador) y se protege con la firma/consulta
  que valida cada adaptador. Cualquier error responde `400` sin revelar detalles.
- Reembolso (`PaymentService::refund`, desde Admin → Pagos): marca el pago `refunded`, descuenta créditos no usados
  y cancela la suscripción. **La devolución del dinero ocurre en el proveedor**; hay que ejecutarla allí.

## 3. Configuración (`.env`)

```ini
payments.driver        = mock          # mock | webpay | flow | mercadopago
payments.webhookSecret = <secreto largo y aleatorio>   # php -r "echo bin2hex(random_bytes(32));"

# Credenciales del proveedor elegido (solo en .env, nunca en el código ni en el repositorio)
# payments.webpayCommerceCode =
# payments.webpayApiKey       =
# payments.flowApiKey         =
# payments.flowSecretKey      =
# payments.mercadopagoAccessToken =
```

`Config\Payments::$providers` indica qué proveedores están implementados (`mock` = sí; el resto = pendiente).
Admin → Pagos muestra la pasarela activa y, si es la de prueba, una advertencia de que no cobra dinero real.

> Con `payments.webhookSecret` **vacío** el sandbox acepta notificaciones sin verificar firma (cómodo para
> desarrollar). Por eso el `mock` jamás se habilita en producción. Define el secreto si expones tu entorno de
> desarrollo fuera de tu máquina.

## 4. Probar en desarrollo (sandbox)

1. `payments.driver = mock` y `CI_ENVIRONMENT = development`.
2. Inicia sesión, elige un plan en `/planes` o un paquete en *Cuenta → Créditos*.
3. Te redirige a `/pagos/sandbox/{transaction_id}`: ahí eliges **Aprobar** o **Rechazar**.
4. El resultado pasa por el mismo `settle()` que usaría un proveedor real: se activa el plan o se acreditan los
   créditos, se registra el pago y se envía la notificación/correo de recibo.

Simular el webhook por consola (con `payments.webhookSecret` definido, el cuerpo se firma en `X-YB-Signature`):

```bash
export SECRET='tu-webhook-secret'
BODY='{"transaction_id":"YB-261004-XXXXXXXXXX","status":"paid","amount":4990}'
SIG=$(php -r 'echo hash_hmac("sha256", $argv[1], getenv("SECRET"));' "$BODY")   # SECRET = tu webhookSecret
curl -X POST http://localhost:8090/pagos/webhook/mock -H "Content-Type: application/json" -H "X-YB-Signature: $SIG" -d "$BODY"
```

> El firmado debe hacerse sobre el JSON **tal como lo reserializa el adaptador** (`JSON_UNESCAPED_UNICODE |
> JSON_UNESCAPED_SLASHES`); para el payload anterior coincide con el cuerpo enviado.

## 5. Integrar un proveedor real (paso a paso)

Ejemplo con **Webpay Plus (Transbank)**; Flow y Mercado Pago siguen el mismo patrón.

1. **Credenciales**: pide a Transbank el código de comercio y la API key (producción) o usa las de integración
   publicadas en su documentación para pruebas. Guárdalas en `.env` (`payments.webpayCommerceCode`,
   `payments.webpayApiKey`). Nunca las pongas en el código.

2. **Crea el adaptador** `app/Services/Payments/WebpayGateway.php`:

   ```php
   final class WebpayGateway implements PaymentGatewayInterface
   {
       public function __construct(private readonly Payments $config) {}

       public function name(): string { return 'webpay'; }

       public function createCheckout(Payment $payment, array $context): array
       {
           // POST a la API REST de Webpay Plus (transactions) con:
           //   buy_order  = $payment->transaction_id
           //   session_id = (string) $payment->user_id
           //   amount     = (int) $payment->amount
           //   return_url = $context['return_url']
           // Respuesta: token + url. Se redirige al usuario a "{url}?token_ws={token}".
           // Usa service('curlrequest') con timeout y verifica el HTTP status; ante error lanza excepción
           // (PaymentService la captura, marca la transacción como failed y muestra un mensaje genérico).
           return ['redirect_url' => $url . '?token_ws=' . $token, 'provider_reference' => $token];
       }

       public function parseNotification(array $payload, array $headers = []): array
       {
           // Webpay NO envía webhook firmado: al volver el usuario con token_ws se CONSULTA el estado
           // (PUT/GET transactions/{token}) y se normaliza. Nunca confíes en el parámetro de la URL:
           // confirma siempre contra la API con tus credenciales.
           // Devuelve: transaction_id (buy_order), status paid|failed|cancelled|pending,
           //           provider_reference (token), amount (monto confirmado por Transbank).
           // Si la consulta falla o no coincide: throw new InvalidNotificationException('…');
       }

       public function supportsRecurring(): bool { return false; }
   }
   ```

3. **Regístralo** en `GatewayFactory::make()`:

   ```php
   'webpay' => new WebpayGateway($config),   // reemplaza el throw de 'webpay'
   ```

   Y marca `implemented => true` en `Config\Payments::$providers['webpay']`.

4. **Retorno del navegador**: Webpay redirige al `return_url` con `token_ws`. Como ese retorno es una acción del
   navegador, haz que `Payments::back()` (o una ruta dedicada `GET /pagos/retorno/webpay`) llame a
   `PaymentService::handleNotification('webpay', ['token_ws' => …])` y luego muestre el resultado. La
   confirmación sigue pasando por `settle()` (idempotente), así que si además existe un webhook o el usuario
   recarga, no se acredita dos veces.

5. **Producción**: `payments.driver = webpay`. El sandbox queda deshabilitado automáticamente.

6. **Pruebas**: agrega un test que use `FakeHttpClient` (ver `tests/_support`) para simular las respuestas de la
   API de Transbank (aprobado, rechazado, monto distinto, token inválido) y verifique que `settle()` acredita solo
   en el caso correcto.

### Diferencias por proveedor

| Proveedor | Cómo llega el resultado | Qué validar en `parseNotification()` |
|---|---|---|
| **Webpay Plus** | El usuario vuelve con `token_ws`; se consulta la transacción | Confirmar contra la API; `response_code == 0` y `status == AUTHORIZED`; monto y `buy_order` |
| **Flow** | Webhook `POST urlConfirmation` con `token`; consultar `payment/getStatus` | Firma HMAC-SHA256 (`s`) de los parámetros con `flowSecretKey`; estado `2` = pagado; monto |
| **Mercado Pago** | Webhook (IPN) con `data.id`; consultar `/v1/payments/{id}` | Cabecera `x-signature` (HMAC con el secreto del webhook) y consulta del pago con el access token; `status == approved`; `external_reference` |

### Suscripciones recurrentes

La renovación automática ya está construida y es **independiente del proveedor**: lo único que debe aportar un
adaptador real es el contrato `RecurringGatewayInterface` (guardar una tarjeta y cobrarla después). Ver §7.
Mientras la pasarela activa no lo implemente, la casilla «Renovar automáticamente» no se muestra y la renovación
sigue siendo manual (el sistema avisa antes de vencer).

## 6. Seguridad y cumplimiento

- Cobra en **CLP enteros**; el monto lo define el servidor (nunca viene del navegador).
- IVA: los precios publicados incluyen IVA (`Config\Payments::$vatRate`). Cada pago confirmado crea un documento
  tributario pendiente (boleta o factura) que el equipo emite en el SII: ver [`FACTURACION.md`](FACTURACION.md). El
  recibo de pago de YoBusco **no** reemplaza ese documento. Un reembolso anula el documento pendiente o genera una
  nota de crédito.
- Todo movimiento queda en `audit_logs` (`payment_started`, `payment_paid`, `payment_failed`, `payment_refunded`).
- Conserva `payments.provider_reference` para conciliar con el panel del proveedor.
- Rota `payments.webhookSecret` y las credenciales si se filtran; cambiarlas no afecta pagos ya liquidados.

## 7. Renovación automática de planes

El cliente elige **«Renovar automáticamente»** al contratar (casilla desmarcada de antemano) o la activa después en
*Cuenta → Plan y suscripción*. La puede desactivar cuando quiera; el plan sigue hasta el fin del período pagado.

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
- Una **falla de comunicación** con el proveedor no cuenta como intento: se reintenta en una hora y no se alarma al
  cliente.
- Se cobra el **precio con el que el cliente se suscribió** (`price_at_signup`), aunque el plan suba de precio.
- Cancelar la renovación, quitar la tarjeta o un reembolso apagan el cobro automático.

### Garantías contra cobros dobles

- Cada intento tiene un id único `YBR-<suscripción>-<fecha de vencimiento>-<n.º>` y se prepara con la fila de la
  suscripción **bloqueada** (`FOR UPDATE`); un cobro «pendiente» vigente impide iniciar otro.
- Si el proceso se cae entre el cobro y el registro del resultado, el ciclo siguiente **concilia** consultando al
  proveedor (`lookupCharge`) en vez de volver a cobrar.
- `settle()` sigue siendo el único lugar que acredita y es idempotente; cada cobro exitoso genera su documento tributario
  como cualquier otro pago ([`FACTURACION.md`](FACTURACION.md)).

### Qué debe implementar un adaptador real

```php
interface RecurringGatewayInterface extends PaymentGatewayInterface
{
    // Cobra a un medio guardado. Un rechazo (sin fondos, vencida…) NO lanza excepción: devuelve status = failed.
    // Solo se lanza ante un fallo de comunicación o de configuración (se reintenta más tarde).
    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array;

    // Estado de un cobro ya enviado (para conciliar si el proceso se cayó).
    public function lookupCharge(string $transactionId): array;

    // Borra el medio en el proveedor cuando el cliente lo quita.
    public function removeStoredMethod(string $methodToken): void;
}
```

El guardado ocurre en `createCheckout()` cuando `$context['save_method']` es `true` (el cliente autoriza la tarjeta
una vez, en el sitio del proveedor) y el medio guardado vuelve en `parseNotification()` bajo la clave `method`:
`['token' => …, 'brand' => …, 'last4' => …, 'exp_month' => …, 'exp_year' => …]`. Y `supportsRecurring()` debe
devolver `true`.

| Proveedor | Guardar la tarjeta | Cobrar sin el cliente |
|---|---|---|
| **Webpay Plus Oneclick** | Inscripción (`start` / `finish`) → `tbk_user` | `authorize` con el `tbk_user` |
| **Flow** | Registro de cliente y tarjeta (`customer/register`) | `customer/charge` |
| **Mercado Pago** | Tarjeta guardada (`customers/cards`) | Pago con `card_id` (o *preapproval*) |

Pruebas: la pasarela de prueba ya implementa el contrato. En el sandbox, al contratar con renovación automática se
elige una **tarjeta de prueba** (la que aprueba o la que rechaza los cobros) para ejercitar los reintentos. Para un
adaptador real usa `FakeHttpClient` y cubre: cobro aprobado, rechazado, caída del proveedor y conciliación.

### Operación

- El cron de `app:maintenance` debe correr al menos cada hora (cada 10 minutos es lo recomendado).
- Alertas útiles: pagos `YBR-…` en `failed` creciendo, `pending` por más de 15 minutos, suscripciones `past_due`.
