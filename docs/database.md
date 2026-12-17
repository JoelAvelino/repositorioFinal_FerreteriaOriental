# Modelo de datos — Ferretería Oriental

## Estado
Base técnica implementada y validada en MariaDB de XAMPP. El esquema completo de referencia está en `database/schema.sql`; para bases existentes, los cambios de Sprint 2 se aplican mediante migraciones aditivas en `database/migrations/`, no mediante una reinicialización.

## Entidades contempladas
- `producto`: información del producto y sus referencias a categoría, marca y proveedor.
- `categoria`: id, nombre y descripción, según la historia HU03.
- `marca`: id, nombre y país de origen, según la historia HU04.
- `proveedor`: id, nombre, contacto, teléfono y correo, según la historia HU05.
- `cliente`: id, nombre, teléfono, correo, dirección y marcas de tiempo. El nombre es obligatorio; teléfono, correo y dirección son opcionales.
- `metodo_pago`: id, nombre, descripción y marcas de tiempo. El nombre es obligatorio y la descripción es opcional.
- `venta`: id, folio, cliente, método de pago, total y fecha de creación.
- `detalle_venta`: id, venta, producto, cantidad, precio unitario histórico y subtotal.

## Relaciones implementadas
- Una categoría puede clasificar varios productos.
- Una marca puede asociarse con varios productos.
- Un proveedor puede suministrar varios productos.
- Cada producto referencia una categoría, una marca y un proveedor.
- Cada venta referencia un cliente y un método de pago. Cada detalle referencia su venta y un producto.

## Estructura preparada de roles y permisos

La migración `database/migrations/20261214_create_roles_permissions.sql` prepara seis tablas aditivas: `rol`, `usuario`, `modulo`, `permiso_rol`, `excepcion_permiso_usuario` y `auditoria_seguridad`. Define únicamente los roles Administrador, Ventas y Almacén; cinco acciones por módulo; y excepciones individuales de permitir o denegar. La fila en `permiso_rol` representa una concesión. `visualizar` y `leer` son acciones distintas, y la matriz inicial concede ambas cuando se permite el acceso de lectura a una pantalla.

La identidad de Administrador Raíz se representa mediante `usuario.es_administrador_raiz`, no por el nombre del rol. El servicio de permisos prioriza la cuenta raíz activa, después la excepción individual y, finalmente, la concesión del rol. No se insertan usuarios ni contraseñas en la migración. El borrado físico de usuarios no está expuesto por los repositorios preparados; la administración posterior deberá desactivar cuentas.

Según el estado reportado para la base local `ferreteria_oriental`, la migración ya se aplicó manualmente y la autenticación individual, las rutas, las vistas, la administración de usuarios/permisos y la auditoría están integradas. Esto no confirma el estado de ninguna otra base: cada entorno debe verificarse y respaldarse de forma independiente antes de aplicar cambios. La migración no inserta usuarios; la primera cuenta Administrador Raíz se crea aparte mediante el bootstrap CLI. `UserAdministrationService` verifica el rol y estado actuales del actor en la base de datos. El cambio de estado y rol de cuentas raíz se serializa con un bloqueo `FOR UPDATE` del registro del rol Administrador y se comprueba la lista de raíces activas dentro de la misma transacción.

El bootstrap `bin/bootstrap_root_admin.php` solo funciona con SAPI `cli`. Solicita el nombre de usuario y dos entradas de contraseña ocultas; el nombre visible inicial se establece igual que el nombre de usuario. La contraseña requiere al menos 12 caracteres y no más de 72 bytes para evitar truncamiento con `PASSWORD_DEFAULT` en el PHP actual. Tras la autorización y aplicación manual de la migración, se ejecuta con `php bin/bootstrap_root_admin.php`; no debe exponerse mediante una ruta web.

Para que los cambios sensibles y su auditoría sean atómicos, el servicio y `AuditRepository` deben construirse con la misma instancia PDO. El bootstrap ya sigue esa regla. Los cambios de perfil, rol, contraseña y estado incrementan `usuario.version_sesion` para permitir invalidación de sesiones cuando se integre el login. No existe borrado físico de usuarios ni operación ordinaria para asignar o quitar `es_administrador_raiz`.

Las pruebas unitarias nuevas usan repositorios simulados y se ejecutan sin MariaDB mediante `php test/backend/test_unit_user_administration.php`. La prueba existente del servicio de permisos se ejecuta mediante `php test/backend/test_unit_permission_service.php`.

## Fase 2.5 — Preparación de la migración de roles y permisos

Esta subsección conserva el resultado histórico de la preparación previa a la aplicación local. La migración se reportó aplicada manualmente a `ferreteria_oriental` después de esa revisión; las instrucciones de prevalidación e importación siguientes solo aplican a otros entornos que aún no la tengan.

La revisión de `database/migrations/20261214_create_roles_permissions.sql` y las definiciones equivalentes de `database/schema.sql` fue estática. No se conectó a MariaDB ni se ejecutó SQL. Las seis tablas son InnoDB y están ordenadas para crear primero las entidades referenciadas: `rol`, `usuario`, `modulo`, `permiso_rol`, `excepcion_permiso_usuario` y `auditoria_seguridad`. Las claves foráneas, índices, claves únicas y restricciones coinciden con el modelo preparado. La consulta de semillas concede 50 permisos al Administrador, 17 a Ventas y 7 a Almacén: 74 en total. No se insertan usuarios.

La sintaxis y los tipos utilizados son compatibles, según inspección estática, con MariaDB 10.4.32: `CHECK`, `JSON_VALID`, `ENUM`, `TIMESTAMP ... ON UPDATE`, InnoDB y `SELECT ... FOR UPDATE`. Los nombres de tablas y restricciones de esta migración no coinciden con los observados en las otras migraciones del repositorio. La base local no se verificó en esta fase; el estado reportado previamente por phpMyAdmin debe confirmarse de nuevo antes de importar.

La migración es de una sola ejecución, no idempotente y contiene DDL con commits implícitos. Si falla después de crear objetos o insertar semillas, puede quedar parcialmente aplicada. No volver a importarla, no ejecutar `database/schema.sql` para reparar la base y no eliminar tablas. Detenerse, conservar el error y el respaldo, inspeccionar el estado con consultas `SELECT`/`SHOW` y solicitar una revisión antes de cualquier reparación.

### Prevalidación de solo lectura

En phpMyAdmin, seleccionar manualmente `ferreteria_oriental` y ejecutar el bloque activo de [preflight_roles_permissions.sql](../database/preflight_roles_permissions.sql). Confirma que `es_base_objetivo` sea `1`, que la versión sea MariaDB 10.4.32 y que estén presentes las tablas de negocio esperadas. La sección de nombres debe devolver cero filas para las seis tablas nuevas y para las restricciones listadas. Las consultas de datos al final del archivo están comentadas: ejecutar cada una por separado solo cuando la tabla correspondiente ya exista; no seleccionar columnas de contraseña o hashes.

Si la base, la versión, las tablas de negocio o los nombres de restricciones no coinciden con lo esperado, detenerse antes de la importación. No se ha comprobado en esta fase si la base local sigue sin tablas de autenticación.

### Respaldo completo en phpMyAdmin

1. Abrir la base `ferreteria_oriental` y confirmar el nombre antes de exportar.
2. Ir a **Exportar**, elegir el método **Personalizado**, formato **SQL** y seleccionar todas las tablas. Incluir estructura y datos; incluir triggers, rutinas o eventos si phpMyAdmin indica que existen.
3. Dejar desmarcada la opción que añade instrucciones `DROP TABLE`/`DROP VIEW` u otras instrucciones de borrado al archivo de respaldo. La migración no requiere eliminar objetos.
4. Generar y descargar el archivo. Verificar que la descarga finalizó, que el archivo no esté vacío y que el `.sql` o el archivo comprimido se pueda abrir y contenga el esquema y datos esperados. Conservar una copia fuera del directorio del proyecto.
5. No enviar el respaldo a terceros ni incluirlo en Git; contiene datos existentes.

### Importación manual y verificación

Al redactarse esta subsección, la importación aún no se había autorizado ni ejecutado. La base local se informó aplicada posteriormente; para cualquier otro entorno, solo continuar cuando exista autorización explícita, el respaldo esté comprobado y el preflight no muestre conflictos:

1. Volver a seleccionar `ferreteria_oriental` en phpMyAdmin y confirmar MariaDB 10.4.32.
2. En **Importar**, seleccionar únicamente `database/migrations/20261214_create_roles_permissions.sql` y ejecutar la importación una sola vez. No importar `database/schema.sql`, no ejecutar el inicializador y no repetir el envío ante una demora sin verificar primero el resultado.
3. Tras una importación completa, comprobar con consultas de lectura:

```sql
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'rol', 'usuario', 'modulo', 'permiso_rol',
      'excepcion_permiso_usuario', 'auditoria_seguridad'
  )
ORDER BY TABLE_NAME;

SELECT CONSTRAINT_TYPE, COUNT(*) AS `cantidad`
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'rol', 'usuario', 'modulo', 'permiso_rol',
      'excepcion_permiso_usuario', 'auditoria_seguridad'
  )
GROUP BY CONSTRAINT_TYPE
ORDER BY CONSTRAINT_TYPE;

SELECT `id`, `codigo`, `nombre` FROM `rol` ORDER BY `id`;
SELECT `id`, `codigo`, `nombre`, `activo` FROM `modulo` ORDER BY `id`;

SELECT r.`codigo` AS `rol`, COUNT(p.`id_rol`) AS `concesiones`
FROM `rol` AS r
LEFT JOIN `permiso_rol` AS p ON p.`id_rol` = r.`id`
GROUP BY r.`id`, r.`codigo`
ORDER BY r.`id`;

SELECT COUNT(*) AS `usuarios`,
       COALESCE(SUM(`es_administrador_raiz` = 1 AND `activo` = 1), 0) AS `raices_activas`
FROM `usuario`;
SELECT COUNT(*) AS `excepciones` FROM `excepcion_permiso_usuario`;
SELECT COUNT(*) AS `eventos_auditoria` FROM `auditoria_seguridad`;
```

Resultados esperados: seis tablas InnoDB; tres roles; diez módulos activos; 6 claves primarias, 3 restricciones únicas, 8 claves foráneas y 4 restricciones `CHECK`; 50 concesiones para `administrador`, 17 para `ventas`, 7 para `almacen` (74 total); cero usuarios, cero excepciones y cero eventos de auditoría. La migración no crea cuentas; el Administrador Raíz se crea después, de forma interactiva y exclusivamente mediante CLI.

Si phpMyAdmin informa un error, detenerse y guardar el mensaje. No volver a importar ni borrar tablas. Volver a ejecutar el preflight de solo lectura, usar `SHOW FULL TABLES` y `SHOW CREATE TABLE` únicamente para los objetos existentes, y comparar la estructura/semillas resultantes con la migración. No reparar ni continuar manualmente hasta tener un plan revisado y autorizado.

## Campos de producto definidos para la base técnica
- Identificador.
- Nombre y descripción.
- Precio de compra y precio de venta.
- Stock actual.
- Referencias a categoría, marca y proveedor.
- Fechas de creación y actualización.

## Integridad
- Claves primarias definidas con autoincremental.
- Claves foráneas en `producto` para `categoria`, `marca` y `proveedor`.
- Reglas de unicidad por nombre en categoría, marca y proveedor.
- Índices únicos por correo y teléfono en `cliente` (la regla aprobada considera duplicado cualquiera de esos contactos; el teléfono se almacena normalizado) y por nombre en `metodo_pago`.
- Índice único para el folio y para el par venta/producto. Las relaciones de venta y detalle usan `ON DELETE RESTRICT` para preservar historial.
- Cantidades e importes de venta positivos se validan en servidor y cuentan con restricciones en el esquema.
- Restricción de eliminación sobre entidades relacionadas para proteger integridad referencial.

## Nota
La base técnica se implementó con la estructura aprobada para Sprint 1 y se validó que existen las tres relaciones foráneas esperadas: producto -> categoria, producto -> marca y producto -> proveedor.

El módulo de registro de productos usa este esquema existente: valida que los identificadores de categoría, marca y proveedor existan antes de insertar, y deja las claves foráneas de MySQL como protección de integridad adicional. No se alteró la estructura de tablas.

Las migraciones `20261026_create_client_and_payment_method.sql` y `20261027_customer_contact_uniqueness.sql` agregan clientes y métodos de pago y aplican la regla de duplicidad confirmada. Se comprobó que la tabla de clientes estaba vacía antes de cambiar sus índices. Si se aplica la segunda migración a una base ya poblada, primero hay que comprobar correos y teléfonos duplicados; la migración no borra filas y falla si los índices únicos no pueden crearse.

La migración `20261028_create_sales_tables.sql` agrega ventas y detalle, con folio único, relaciones restrictivas y precio histórico. El folio se forma con `V-` seguido del identificador secuencial de venta rellenado a seis dígitos; un rollback puede dejar saltos en la secuencia. El precio unitario de cada detalle conserva el importe utilizado al registrar la venta.

HU10 reutiliza ese esquema sin cambios. El historial consulta `venta` con su cliente; el detalle se localiza por folio y relaciona `venta`, `cliente`, `metodo_pago`, `detalle_venta` y `producto`. `detalle_venta.precio_unitario` y `detalle_venta.subtotal` son la fuente histórica de importes; la consulta no escribe en ninguna tabla ni altera el stock.

La inspección local comunicada el 2026-12-14 reportó nueve tablas de negocio y 31 registros; no encontró tablas de autenticación ni las tablas de Mercado Pago `orden_mercado_pago`, `reserva_inventario` y `evento_mercado_pago`. El esquema de referencia sí incluye estas tres últimas tablas, por lo que no debe ejecutarse íntegramente sobre la base existente para aplicar roles y permisos. Los nombres, columnas, claves e índices activos de las tablas de negocio no se volvieron a consultar durante la preparación de esta migración.

El registro de venta y el descuento de inventario se ejecutan en una única transacción; la fila del producto se bloquea antes de comprobar existencias y el descuento incluye una condición adicional para impedir stock negativo. La consulta de historial y detalle de HU10 es independiente de ese flujo transaccional y solo lee datos.
