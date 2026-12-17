# Preparación de Mercado Pago Checkout Pro

## Estado de esta fase

- Se eligió Checkout Pro mediante Orders API, con `POST /v1/orders`.
- La implementación permanece deshabilitada (`enabled` es `false`), no está registrada en `index.php` y no crea órdenes durante el funcionamiento normal.
- No se implementaron webhooks ni confirmación final del pago.
- La migración `database/migrations/20261202_prepare_mercado_pago_checkout.sql` está preparada, pero no se ejecutó.
- Las pruebas usan transporte HTTP simulado. No usan credenciales reales ni conectan con Mercado Pago o MySQL.

Referencias oficiales: [guía de creación de una order](https://www.mercadopago.com.mx/developers/es/docs/checkout-pro-orders/create-order?scope=prod) y [referencia `POST /v1/orders`](https://www.mercadopago.com.mx/developers/es/reference/online-payments/checkout-pro/create-order/post).

## Configuración local segura

`config/mercadopago.php` obtiene `MERCADOPAGO_ACCESS_TOKEN` con `getenv()`. El repositorio no incluye un cargador de `.env`; crear ese archivo no configura PHP y no se añadió una dependencia para leerlo.

En Windows/XAMPP, configura la variable de entorno de usuario fuera del directorio del proyecto y reinicia Apache para que el proceso PHP reciba el nuevo entorno. Si Apache corre como servicio, usa una configuración de entorno accesible a la cuenta del servicio. No escribas el valor en el código, `.htaccess`, JavaScript, HTML, logs, capturas ni archivos versionados. No incluyas el token en comandos que queden en historial de terminal.

No se proporciona ningún token en el proyecto. El checkout está deshabilitado incluso si existe una variable de entorno; habilitarlo requiere una fase posterior y aprobación explícita. cURL está disponible en el PHP CLI de XAMPP inspeccionado y no se agregó ninguna dependencia.

## Arquitectura preparada

- `MercadoPagoClient` envía JSON a `POST /v1/orders` con `Authorization: Bearer ...` y `X-Idempotency-Key`; el transporte cURL aplica timeout, verificación TLS y no sigue redirecciones. Los errores HTTP y JSON se convierten en excepciones sin incluir cuerpo, token o datos de solicitud en el mensaje.
- El contrato de creación requiere `type: "online"`, `processing_mode: "manual"` y `total_amount` como string; cada ítem incluye `title`, `quantity` y `unit_price`. Se envía `external_reference` y una clave idempotente estable. La respuesta se consume usando `id` y `checkout_url`.
- `CheckoutService` acepta identificadores/cantidades, no un total enviado por navegador. El repositorio obtiene precio y existencias de MySQL, calcula el total en centavos, rechaza total cero, conserva el snapshot de los artículos y solicita reservas.
- `CheckoutOrderRepository` registra una solicitud local idempotente, crea venta pendiente, reserva unidades sin modificar `producto.stock`, reutiliza la misma clave al reintentar la order y puede liberar reservas. El identificador de método de pago es el código estable `mercado_pago`, no el texto visible.
- `recordProviderEvent` permite registrar un ID de evento y un hash, pero no procesa notificaciones ni cambia el estado de pago.

La decisión local de moneda es MXN. La referencia de creación consultada no define un campo de moneda en el cuerpo de la order; la moneda depende del país/configuración de la cuenta del vendedor y aparece en la respuesta. Por ello, antes de habilitar el flujo hay que confirmar en la cuenta de prueba que la moneda resultante sea MXN. No se envía `currency_id` de la API de preferencias.

## Pendientes antes de activar pagos

1. Revisar la migración y aplicarla en una base de pruebas aparte; no usar `database/init_db.php` para actualizar una base existente.
2. Elegir y documentar el tiempo de expiración de una reserva. El esquema permite `expira_at` nulo y no incluye un proceso programado de limpieza.
3. Conectar un flujo web con protección CSRF y una clave de solicitud generada por servidor. La ruta no debe aceptar el total como dato confiable.
4. Hacer que las ventas tradicionales calculen disponibilidad como `stock - stock_reservado` y excluir las ventas pendientes de los listados de ventas completadas. El flujo tradicional actual no se ha cambiado en esta fase.
5. Implementar posteriormente notificaciones autenticadas, consulta de estado al proveedor, transiciones idempotentes, y una transacción de confirmación que descuente el stock una sola vez.
6. Confirmar en la cuenta de prueba que Orders API acepte la configuración de moneda MXN esperada. La referencia consultada especifica `X-Idempotency-Key` para crear la order (1–128 caracteres); la solicitud también conserva una clave local. La integración no se probó contra la API.

## Verificación

Prueba aislada, sin base de datos ni red externa:

```powershell
php test/backend/test_unit_mercado_pago.php
```

La suite no sustituye pruebas de integración de migración, inventario concurrente, notificaciones ni sandbox; estas quedan para fases posteriores.
