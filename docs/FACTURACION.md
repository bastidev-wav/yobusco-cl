# Facturación electrónica (SII) sin proveedor externo

YoBusco cobra planes y créditos, así que cada pago debe respaldarse con un documento tributario: **boleta
electrónica** para personas y **factura electrónica** para empresas. Este documento explica cómo se resuelve hoy
sin pagar un proveedor de facturación, qué hace el sistema y qué falta para automatizarlo del todo.

> **Importante**: esto es una guía técnica y operativa, no asesoría tributaria. Antes de emitir, confirma con tu
> contador el giro, el régimen tributario y qué documento corresponde en tu caso.

## 1. Qué hace el sistema hoy ("emisión asistida")

```
 Cliente paga ──► PaymentService::settle()  ──► TaxDocumentService::requestForPayment()
                                                  crea un documento PENDIENTE con todo calculado
                                                  (boleta, o factura si el cliente dejó sus datos)
                                                              │
   Equipo (Admin ► Documentos SII) ◄──────────────────────────┘
        1. abre el documento y copia los datos en el sistema gratuito del SII
        2. emite el documento en el SII, descarga el PDF y anota el folio
        3. registra folio + PDF en YoBusco ("Registrar y avisar")
                                                              │
   Cliente recibe correo + notificación y descarga su PDF ◄───┘   (Cuenta ► Facturación)

   Reembolso ──► documento pendiente: se ANULA  ·  documento emitido: se crea una NOTA DE CRÉDITO pendiente
```

Lo que **sí** está construido:

| Pieza | Dónde |
|---|---|
| Datos de facturación del cliente (boleta o factura; RUT cifrado) | Cuenta ► Facturación · `billing_profiles` |
| Documento pendiente por cada pago confirmado (idempotente) | `TaxDocumentService::requestForPayment()` · `tax_documents` |
| Cálculo de neto + IVA que cuadra con la regla de redondeo del SII | `TaxDocumentService::splitVat()` |
| Cola de emisión con datos listos para copiar, folio y PDF (y "actualizar con los datos actuales" si el cliente cambió algo antes de emitir) | Admin ► Documentos SII |
| Notas de crédito automáticas en reembolsos | `TaxDocumentService::onRefund()` |
| Aviso al cliente y descarga controlada del PDF (solo el cliente y el equipo de facturación) | `Media::show` + correo `tax_document` |
| Exportación CSV para el contador (compatible con Excel) | Admin ► Documentos SII ► Exportar |
| Auditoría (creación, emisión, anulación, vista del RUT, descargas, exportaciones) | `audit_logs` |
| Permiso propio `billing.manage` (ADMIN y SUPER_ADMIN; moderadores no) | `Config\Roles` |
| Datos del emisor configurables | Admin ► Configuración ► Facturación (SII) |
| Respaldo: crea los documentos que falten (por si algo falló) | `php spark app:maintenance --only billing` |

Lo que **no** está construido (a propósito, ver §5): la emisión automática directa contra el SII.

## 2. Qué dice el SII (resumen con fuentes)

- **Boleta electrónica**: el SII ofrece un sistema gratuito y, según su preguntas frecuentes, *no se necesita
  certificado digital* para usarlo ([SII: preguntas frecuentes](https://www.sii.cl/preguntas_frecuentes/bol_electr_vtas_serv/001_380_7800.htm)).
  Para quien no está inscrito como emisor electrónico, la boleta se anula emitiendo una **nota de crédito
  electrónica** desde el sitio del SII ([SII: ¿qué documento anula una boleta?](https://www.sii.cl/preguntas_frecuentes/bol_electr_vtas_serv/001_380_5352.htm)).
  La boleta no se puede "editar": se anula y se emite una nueva.
- **Factura electrónica** con software propio: exige postular como emisor, certificarse y obtener una resolución del
  SII, y contar con certificado digital del representante legal ([SII: postulación, certificación y autorización](https://www.sii.cl/factura_electronica/factura_mercado/proc_postulacion.htm)).
  El sistema gratuito del SII permite emitir sin software propio, documento por documento ([guía de emisores](https://etheris.cl/guias/como-ser-emisor-electronico-sii.html)).

Lo que esto significa para YoBusco: **mientras el volumen sea bajo, emitir a mano en el sistema gratuito del SII
es legal, no cuesta nada y no requiere certificación**. YoBusco se encarga de todo lo demás (datos, montos,
seguimiento, avisos, notas de crédito y reportes) para que cada emisión tome menos de un minuto.

## 3. Cómo se usa (paso a paso)

**Una sola vez**

1. Con tu contador, confirma que la empresa tiene inicio de actividades con un giro que cubra el servicio y la
   clave tributaria del representante para entrar al SII.
2. En **Admin ► Configuración ► Facturación (SII)** completa razón social, RUT, giro y dirección del emisor.
3. Revisa que **"Generar documentos tributarios por cada pago"** esté activado.

**Cada vez que haya documentos "Por emitir"** (el menú muestra el contador)

1. **Admin ► Documentos SII**: abre uno. Los pagos de la pasarela de prueba aparecen marcados; **anúlalos**, no se emiten.
2. En el sitio del SII abre el sistema gratuito de emisión (boleta, factura o nota de crédito, según el caso).
3. Copia los datos con los botones *Copiar* y emite el documento.
4. Descarga el PDF y anota el **folio**.
5. En YoBusco: folio + PDF ► **Registrar y avisar**. El cliente recibe un correo y lo descarga desde su cuenta.

**Reembolsos**: al reembolsar un pago (Admin ► Pagos) el sistema anula el documento si estaba pendiente, o crea una
**nota de crédito pendiente** si ya estaba emitido. Se emite igual que lo demás. Recuerda que el reembolso del
dinero se hace en la pasarela de pago.

**Fin de mes**: Admin ► Documentos SII ► *Exportar CSV* con el rango del mes y se lo envías al contador. Las
cifras del tablero ("Neto del mes", "IVA del mes") descuentan las notas de crédito.

## 4. Reglas de negocio que implementa

- **Precios con IVA incluido** (`Config\Payments::$vatRate`, 19 %). Para una **factura** se busca el neto que cumple
  `neto + round(neto × 19 %) = precio pagado`, de modo que el total del documento coincide con el cobro y el SII
  valida el IVA. Con los precios actuales (planes y paquetes de créditos) siempre existe ese neto exacto; si algún
  precio futuro no lo tuviera, el sistema usa el más cercano (diferencia máxima de $1). En una **boleta** el total es
  siempre lo pagado y el neto/IVA son referenciales.
- **Boleta por defecto.** Se emite factura solo si el cliente la eligió *antes* de pagar y completó RUT, razón
  social, giro, dirección y comuna. Los datos del receptor se **congelan al momento del pago**: si el cliente los
  cambia después, el documento ya creado no cambia (un documento emitido no se puede modificar: se anula con nota de
  crédito y se emite otro).
- **Un documento por pago** y una nota de crédito como máximo (índice único en base de datos).
- **Folios**: el SII los entrega; YoBusco solo valida que no se repita el folio dentro del mismo tipo de documento.
- **Pagos de prueba (sandbox)** también generan documentos en desarrollo, pero se marcan con "Pago de prueba" y
  conviene anularlos. En producción el `mock` no existe.

## 5. Automatizar la emisión con software propio (fase 2)

Cuando el volumen haga pesado emitir a mano (como referencia, a partir de varias decenas de documentos al mes),
se puede emitir directo desde YoBusco **sin pagar proveedor**. Esto requiere trámites que solo la empresa puede
hacer y desarrollo extra:

**Lo que debe hacer la empresa ante el SII**

1. Certificado digital (firma electrónica) del representante legal, de una entidad acreditada ante el SII.
2. Postular como emisor electrónico y aprobar el **set de pruebas** en el ambiente de certificación; el SII emite
   una resolución ([proceso del SII](https://www.sii.cl/factura_electronica/factura_mercado/proc_postulacion.htm)).
3. Solicitar folios (**CAF**, códigos de autorización de folios) por tipo de documento.

**Lo que habría que construir** (una guía técnica de terceros estima 4 a 10 semanas de desarrollo enfocado para la
integración directa: [Blackend](https://www.blackend.dev/blog/integracion-boleta-electronica-sii-guia-tecnica))

| Componente | Detalle |
|---|---|
| Generador de DTE | XML según los esquemas oficiales del SII, validado contra los XSD |
| Timbre electrónico (TED) | Firma RSA con la clave del CAF y código de barras PDF417 |
| Firma XML-DSig | Con el certificado del emisor (el SII exige SHA-1 y canonicalización C14N) |
| Autenticación | Semilla ► firma ► token (válido ~2 horas) |
| Envío y seguimiento | Subida del sobre (EnvioDTE / boleta), `track_id`, consulta de estado hasta aceptado/rechazado |
| Reportes | Reporte de consumo de folios (RCOF) de boletas y respaldo de los DTE (conservar 6 años) |
| PDF | Representación impresa con el timbre |

**Cómo encajaría** (sin tocar lo ya hecho): una interfaz `TaxDocumentIssuerInterface` con dos implementaciones, la
actual `ManualIssuer` y una nueva `SiiDirectIssuer`, ejecutada desde una cola (`EmitTaxDocumentJob`) como ya se hace
con correos e imágenes. Los estados pasarían a `pending ► sent ► accepted | rejected`, el certificado y su clave se
guardarían solo en `.env`/disco protegido, y los folios se tomarían del CAF en vez de digitarse. La pantalla del
administrador pasaría de "emitir" a "revisar rechazos".

**Por qué no usar LibreDTE**: es la librería libre más conocida, pero se licencia bajo **AGPL** y no tiene licencia
comercial; usarla obligaría a publicar el código fuente de todo YoBusco
([repositorio](https://github.com/LibreDTE/libredte-lib-core)). Por eso la fase 2 debe escribirse con código propio
(PHP con `openssl` y `DOMDocument` alcanza para firmar y canonicalizar).

> No es posible certificar contra el SII sin el certificado digital y los folios de la empresa, así que la fase 2
> se puede dejar **programada y probada con datos de prueba**, pero la aprobación final depende de esos trámites.

## 6. Privacidad y conservación

- El RUT del cliente se guarda **cifrado** (mismo mecanismo que el RUT de la cuenta). Solo el equipo con
  `billing.manage` lo ve, y cada vista de un documento queda en la auditoría.
- Los PDF son archivos **privados**: se sirven por `Media::show` solo al cliente dueño y al equipo de facturación
  (haber subido el archivo o poder moderar imágenes no basta). Cada descarga del equipo queda auditada.
- La **exportación de datos personales** del cliente incluye su perfil de facturación y sus documentos.
- Al **eliminar una cuenta** se borran sus datos de facturación, pero los documentos tributarios ya emitidos se
  conservan por obligación legal (sin el correo de contacto). Los documentos deben conservarse por varios años (se
  suele indicar 6): confirma el plazo con tu contador y respalda `writable/uploads` (ver `OPERACION.md`).
- En el CSV, los textos que empiezan con `=`, `+`, `-` o `@` se neutralizan para que Excel no los ejecute como fórmula.

## 7. Preguntas frecuentes

**¿Y si un cliente pide factura después de pagar?** Si la boleta **aún está pendiente**, el cliente guarda sus datos de
factura (Cuenta ► Facturación) y en Admin ► Documentos SII abres el documento y pulsas **Actualizar con los datos
actuales**: pasa a factura con el receptor correcto.
Si la boleta **ya fue emitida**, el SII exige anularla con una nota de crédito y emitir la factura; hoy ese caso se
hace directamente en el SII y **no tiene botón en YoBusco** (ver pendientes). Conviene pedirles a los clientes que
elijan factura *antes* de pagar; la pantalla de Facturación y la página de planes lo dejan claro.

**¿Se pueden exentar o separar ítems?** No: todo lo que vende YoBusco hoy es afecto a IVA.

**¿Qué pasa si falla la creación del documento?** El pago igual se acredita (el hook nunca bloquea el cobro) y
`php spark app:maintenance` crea los documentos que falten; está en el cron de `OPERACION.md`.

## 8. Pendientes conocidos

- Emisión automática ante el SII (fase 2, ver §5).
- Reembolsos parciales (el reembolso actual es siempre por el total, y la nota de crédito también).
- Corrección de documentos ya emitidos desde la interfaz (hoy: nota de crédito y documento nuevo en el SII, y se
  registran a mano).
- Libro de ventas / RCV: se genera en el propio SII a partir de lo emitido; el CSV de YoBusco es solo un apoyo para
  el contador.
