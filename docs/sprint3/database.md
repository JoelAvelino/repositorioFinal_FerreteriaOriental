# Sprint 3 – Esquema de base de datos

## 1. Alcance y estado de verificación
Este documento describe el esquema de referencia actualizado para HU11, HU12 y HU13. La migración de MariaDB 10.4.32 se ejecutó y verificó antes del desarrollo de HU11; durante la implementación no se volvieron a ejecutar migraciones ni DDL.

El esquema de referencia vive en `database/schema.sql` y se conserva la migración en `database/migrations/20261113_create_price_history_and_product_locations.sql`. `producto.id` es `INT UNSIGNED`, `producto.precio_venta` es `DECIMAL(10,2) NULL`, y `detalle_venta.precio_unitario` conserva el precio histórico de cada venta.

Decisiones confirmadas:
- El ID de producto existente es el código que se muestra y se usa en búsquedas.
- El área responsable de un cambio HU11 es `Administrador`.
- Un producto tiene como máximo una ubicación, formada por pasillo y estante.
- `pasillo` y `estante` son `VARCHAR(50)` y pueden quedar ambos nulos; el pasillo puede existir sin estante; un estante informado requiere pasillo.
- El nombre guardado en el historial es el snapshot posterior a cualquier edición que acompañe el cambio de precio.
- `precio_anterior` y `precio_nuevo` admiten `NULL`; los importes no nulos deben ser no negativos y $0.00 es válido.
- El precio de compra, el precio de venta y los importes de venta/historial no pueden ser negativos.

## 2. Modelo de datos

Tablas existentes según `database/schema.sql`:
- Catálogos: `categoria`, `marca`, `proveedor`.
- Inventario y auditoría: `producto`, `historial_precio`.
- Operación comercial: `cliente`, `metodo_pago`, `venta`, `detalle_venta`.

Relaciones:
- `producto.id_categoria` → `categoria.id`.
- `producto.id_marca` → `marca.id`.
- `producto.id_proveedor` → `proveedor.id`.
- `venta.id_cliente` → `cliente.id`.
- `venta.id_metodo_pago` → `metodo_pago.id`.
- `detalle_venta.id_venta` → `venta.id`.
- `detalle_venta.id_producto` → `producto.id`.
- `historial_precio.id_producto` → `producto.id` con `ON DELETE SET NULL`; el historial conserva sus snapshots aunque se elimine el producto.

`historial_precio.codigo_producto` y `nombre_producto` son snapshots independientes del producto actual. HU13 es solo de consulta; no se agrega asignación de ubicaciones. `detalle_venta.precio_unitario` y `detalle_venta.subtotal` no se modifican para implementar HU11/HU12.

## 3. Historial de cambios de precio

| Campo | Tipo | Nulabilidad | Propósito |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` autoincremental | No | Identificador del evento. |
| `id_producto` | `INT UNSIGNED` | Sí | FK al producto mientras exista; se hace `NULL` al eliminar el producto. |
| `codigo_producto` | `INT UNSIGNED` | No | Snapshot del ID/código visible cuando ocurrió el cambio. Sin FK para conservar el dato histórico. |
| `nombre_producto` | `VARCHAR(150)` | No | Snapshot del nombre del producto en el momento del cambio. |
| `precio_anterior` | `DECIMAL(10,2)` | Sí | Precio anterior. `NULL` representa que el producto no tenía precio asignado. |
| `precio_nuevo` | `DECIMAL(10,2)` | Sí | Precio nuevo. Nullable para auditar el vaciado del precio desde la edición general; si tiene valor, debe ser mayor o igual a cero. |
| `area_responsable` | `VARCHAR(50)` | No | Área que realizó el cambio; el servidor escribe `Administrador` para HU11. |
| `created_at` | `TIMESTAMP` | No | Fecha y hora del evento, con valor predeterminado del servidor de base de datos. |

### Claves, restricciones e índices aplicados
- PK en `id`.
- FK `id_producto` → `producto.id`, con `ON DELETE SET NULL` y `ON UPDATE CASCADE`. El historial no se elimina al borrar el producto.
- `idx_historial_precio_producto` en `id_producto`.
- `idx_historial_precio_codigo_fecha` en `(codigo_producto, created_at, id)`.
- `idx_historial_precio_fecha_id` en `(created_at, id)`.
- No se recomienda una FK desde `codigo_producto`: ese snapshot debe sobrevivir a la eliminación del producto.
- `chk_producto_precios_no_negativos` protege `precio_compra` y `precio_venta`, permitiendo `NULL` y cero.
- `chk_historial_precio_no_negativo` protege `precio_anterior` y `precio_nuevo`, permitiendo `NULL` y cero.
- El servidor y la base de datos rechazan cualquier precio negativo en el alta/edición general y en HU11. Los precios de venta y los importes de detalle/total admiten cero.
- No existe unicidad sobre eventos de historial: un producto puede cambiar varias veces y más de un evento puede ocurrir en la misma marca temporal.

El snapshot `codigo_producto` y `nombre_producto` permite que HU12 siga mostrando el producto y código del evento aunque cambie el nombre o se elimine el producto. `id_producto` sirve para relacionar el registro con el producto todavía existente.

### Política para precio actual `NULL`
- HU11 mostrará «Sin precio asignado» como precio vigente.
- Se permitirá establecer un nuevo precio válido mayor o igual que cero.
- `precio_anterior` queda `NULL`; el cambio se considera distinto y se registra en la misma transacción que la actualización.
- En HU12, un importe histórico `NULL` se presenta como «Sin precio asignado», no como cero.
- La edición general de catálogo permite vaciar `precio_venta`; su evento guarda `precio_nuevo = NULL`. Un valor asignado de cero también se audita. La inserción de auditoría ocurre dentro de la transacción que actualiza el producto.

## 4. Ubicación única del producto

La tabla `producto` incluye:

| Campo | Tipo | Nulabilidad | Propósito |
|---|---|---|---|
| `pasillo` | `VARCHAR(50)` | Sí | Pasillo asignado. |
| `estante` | `VARCHAR(50)` | Sí | Estante dentro del pasillo. |

La longitud de 50 caracteres fue confirmada antes de migrar. Existe un índice en `pasillo` para las consultas de HU13.

La restricción `CHECK chk_producto_ubicacion_completa` admite ambos campos nulos, pasillo con estante nulo, o ambos campos con contenido no vacío. Rechaza un estante informado si no hay pasillo.

No se necesita tabla separada ni FK: se reutilizan los campos existentes de `producto`. El formulario de productos asigna un pasillo nuevo del 1 al 10; el estante sigue siendo opcional. Los productos históricos no se modifican por la migración y conservan sus formatos de pasillo existentes.

La migración aditiva `20261207_allow_product_aisle_without_shelf.sql` reemplaza la restricción anterior sin alterar filas ni nulabilidad de columnas. Usa `ALTER TABLE ... DROP CONSTRAINT` y `ADD CONSTRAINT ... CHECK`, compatibles con MariaDB 10.4.32. Es de una sola ejecución para bases que ya tengan ambos campos y la restricción `chk_producto_ubicacion_completa`; no debe ejecutarse sobre una instalación que aún no tenga esas columnas ni repetirse después de aplicada.

## 5. Comportamiento de borrado y preservación

- `historial_precio.id_producto` nullable con `ON DELETE SET NULL` permite conservar filas de auditoría y sus snapshots sin bloquear la eliminación de un producto que actualmente no tenga ventas.
- No usar `ON DELETE CASCADE` desde producto al historial: eliminaría evidencia requerida por HU12.
- No cambiar las FK existentes de `detalle_venta` ni las reglas de eliminación de Sprint 2.
- Si se requiere navegar desde el historial al producto actual, hacerlo solo cuando `id_producto` no sea `NULL`; la presentación histórica seguirá usando los snapshots.

## 6. Migración y despliegue

La migración aditiva `20261130_enforce_non_negative_prices.sql` incorpora las restricciones de precios a bases existentes y relaja las restricciones de ventas para permitir importes cero. Antes de aplicarla, consulta `producto.precio_compra`, `producto.precio_venta`, `historial_precio.precio_anterior` y `historial_precio.precio_nuevo` y resuelve cualquier valor negativo con autorización; la migración no modifica ni elimina filas y fallará si encuentra valores que infringen las restricciones. No la ejecutes más de una vez ni utilices `database/init_db.php` para actualizar una base existente. En instalaciones nuevas, `database/schema.sql` contiene las restricciones actuales. Esta migración no se aplicó durante esta tarea.

La migración no cambia productos, ventas ni detalles existentes y no asigna ubicaciones.

## 7. Verificación
- HU11 registra precio anterior/nuevo, código/nombre snapshot y área; las 40 comprobaciones de `database/test_price_updates.php` pasan.
- Se verificaron cambios desde HU11 y desde catálogo, ambos sentidos de transición `NULL`, rollback al fallar la auditoría y conservación del precio histórico de venta.
- Las suites de regresión de Sprints 1 y 2 y el validador del esquema pasan.
- HU12 consulta por snapshot, ordena por fecha e ID descendentes, valida filtros de producto y fechas; sus 21 comprobaciones pasan, incluida la conservación del historial tras eliminar un fixture de producto.
- HU13 consulta productos con categoría, ubicación y stock; sus 24 comprobaciones pasan, incluidas búsquedas, filtros combinados, ausencia de ubicación y preservación de datos.
- Los fixtures son ficticios y se revierten en transacciones. MariaDB puede avanzar contadores `AUTO_INCREMENT` aunque la transacción se revierta; no quedan filas de prueba confirmadas.
