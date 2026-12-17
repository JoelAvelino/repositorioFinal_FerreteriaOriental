# Tareas técnicas — Sprint 1

## Estado real
Las funcionalidades de datos y las historias HU01–HU07 están implementadas y tienen evidencia de prueba automatizada o de integración HTTP/MySQL. No se ejecutó inicialización ni se borraron datos durante esta revisión. Los wireframes solicitados siguen pendientes.

| ID | Tarea | Historia relacionada | Estado |
|---|---|---|---|
| T01 | Confirmar stack, alcance y definición de terminado | Todas | Terminado |
| T02 | Diseñar modelo entidad-relación y acordar campos | HU03–HU06 y productos | Terminado |
| T03 | Diseñar wireframe del catálogo de productos en Figma | HU01 | Pendiente |
| T04 | Desarrollar consulta de productos con búsqueda y filtros | HU01 | Terminado |
| T05 | Construir pantalla del catálogo | HU01 | Terminado |
| T06 | Diseñar wireframe de edición de producto en Figma | HU02 | Pendiente |
| T07 | Desarrollar actualización de producto con validaciones | HU02 | Terminado |
| T08 | Construir formulario de edición | HU02 | Terminado |
| T09 | Diseñar wireframe de registro de categoría | HU03 | Pendiente |
| T10 | Crear tabla categoría (id, nombre, descripción) | HU03 | Terminado |
| T11 | Desarrollar registro y listado de categorías | HU03 | Terminado |
| T12 | Construir pantalla de categorías con validaciones | HU03 | Terminado |
| T13 | Diseñar wireframe de registro de marca | HU04 | Pendiente |
| T14 | Crear tabla marca (id, nombre, país de origen) | HU04 | Terminado |
| T15 | Desarrollar registro y listado de marcas | HU04 | Terminado |
| T16 | Construir pantalla de marcas | HU04 | Terminado |
| T17 | Diseñar wireframe de registro de proveedor | HU05 | Pendiente |
| T18 | Crear tabla proveedor (nombre, contacto, teléfono, correo) | HU05 | Terminado |
| T19 | Desarrollar registro y listado de proveedores | HU05 | Terminado |
| T20 | Construir pantalla de proveedores | HU05 | Terminado |
| T21 | Agregar id_marca e id_proveedor como llaves foráneas de producto | HU06 | Terminado |
| T22 | Desarrollar asociación de marca y proveedor con producto | HU06 | Terminado |
| T23 | Agregar listas desplegables de marca y proveedor al formulario de producto | HU06 | Terminado |
| T24 | Confirmar/crear historia para registrar productos si aún no existe | HU07 | Terminado |
| T25 | Integrar funcionalidades y ejecutar pruebas de aceptación | Todas las incluidas | Terminado |
| T26 | Desarrollar registro de productos con los campos documentados y sus validaciones | HU07 | Terminado |
| T27 | Rechazar precios negativos en productos, historial y ventas y protegerlos en MariaDB | Regla transversal | En revisión |

## Evidencia de avance y pruebas
### Actualización de validaciones de contacto (2026-10-27)
- Clientes: correo con formato válido y dominio exacto `@gmail.com`; teléfono de exactamente 10 dígitos ASCII. Se mantiene la opción de correo, teléfono o ambos, se rechazan contactos inválidos aunque el otro sea válido y permanecen las comprobaciones existentes de duplicidad para ambos datos.
- Proveedores: correo y teléfono obligatorios; se aplican las mismas reglas de formato. Los campos vacíos o con solo espacios se rechazan.
- Formularios: se añadieron restricciones complementarias y mensajes de formato; el servidor PHP mantiene la validación definitiva. No existen formularios de edición para Clientes o Proveedores.
- `php database/test_customer_validation.php`: 83 comprobaciones OK.
- `php database/test_customer_modules.php`: 15 comprobaciones OK, incluyendo persistencia y duplicados de Clientes.
- `php database/test_catalog_modules.php`: 49 comprobaciones OK, incluyendo registro, campos obligatorios y formatos de Proveedores.
- Regresión: `validate_db.php` confirmó las ocho tablas y siete claves foráneas; `test_payment_methods.php` (6), `test_sales.php` (24), `test_sales_history.php` (23) y `test_catalog_deletions.php` (8) finalizaron correctamente.
- PHP lint pasó en los cinco archivos PHP modificados y `node --check assets/js/app.js` no reportó errores. No se alteró el esquema ni se ejecutó inicialización o modificación de datos persistentes.
- Revisión previa: Clientes ya tenía validaciones de duplicidad por correo y teléfono. Proveedores tenía unicidad por nombre, pero no comprobaciones de duplicidad de correo/teléfono; no se añadió una nueva regla ni una restricción de base de datos en esta actualización.
- Ajuste del contador de teléfono: los formularios de Clientes y Proveedores limitan la entrada a 10 caracteres, muestran el contador sobre ese máximo y filtran caracteres que no sean dígitos al escribir o pegar. Se mantiene la validación PHP de exactamente 10 dígitos.

- HU03–HU05: registro y consulta de categorías, marcas y proveedores con validaciones y persistencia PDO implementados y probados.
- HU07: registro de producto implementado con categoría, marca y proveedor existentes; se conservan sus identificadores y el esquema MySQL permanece sin cambios.
- HU06: el formulario y el servidor validan las tres relaciones antes del guardado; las claves foráneas MySQL actúan como protección adicional.
- HU01: el catálogo presenta los campos acordados y las relaciones; la búsqueda opera por nombre/descripción y los filtros por categoría, marca y proveedor.
- HU02: se carga un producto existente, se validan y guardan sus campos y relaciones mediante PDO, y el catálogo refleja los cambios.
- PHP lint: sin errores en los archivos `.php`.
- `php database/test_catalog_modules.php`: 49 comprobaciones OK, incluyendo registro/consulta de categorías, marcas y proveedores, duplicados, búsqueda/filtros, carga y actualización de productos, validaciones y rechazo por FK; datos de prueba en transacción revertida.
- Prueba HTTP/MySQL de extremo a extremo: se registraron fixtures temporales, se creó un producto, se consultó con sus relaciones, se abrió con datos actuales, se actualizó y se encontró mediante búsqueda/filtros; se eliminaron las fixtures al finalizar.
- Prueba HTTP local: las páginas y los recursos CSS/JS respondieron correctamente.
- En la regresión al completar HU10 de Sprint 2, `test_catalog_modules.php` volvió a pasar con 49 comprobaciones y `validate_db.php` confirmó las ocho tablas y siete claves foráneas existentes; no se ejecutó la inicialización de la base ni se modificaron los estados de las tareas de Figma.
- Revisión final no destructiva: las cuatro rutas respondieron HTTP 200 sin warnings; el formulario cargó un producto real de MySQL; un POST inválido, un nombre duplicado y una FK inexistente mostraron errores sin cambiar el número de filas.
- Prueba de duplicados en navegador: los nombres existentes de categoría, marca y proveedor quedaron bloqueados por validación HTML/JavaScript con mensaje visible; en HTTP el POST duplicado también se rechazó sin modificar filas.
- Pruebas HTTP de lectura contra los datos existentes: el catálogo filtró el producto `Martillo` y mostró categoría `Herramientas`, marca `Truper` y proveedor `Truper Provedor`; el formulario de edición cargó los datos actuales del producto ID 21. No se envió una actualización al registro real para evitar alterar datos de usuario.
- No se ejecutó el flujo HTTP de alta válida en esta revisión final para no crear registros persistentes. La persistencia de altas y la actualización sí están cubiertas por la suite PDO con transacción revertida y por la prueba de extremo a extremo temporal registrada arriba.
- Consulta de solo lectura confirmó las tres claves foráneas exactas y cero productos huérfanos. No se ejecutó `database/init_db.php` ni se reinicializó la base de datos durante la revisión final.
- Validación visual: HTML rechazó campos obligatorios vacíos y aceptó nombre más relaciones seleccionadas en productos; JavaScript actualizó contadores y bloqueó nombres duplicados para categoría, marca y proveedor.
- `php database/validate_db.php`: la base de datos conserva las cuatro tablas y las tres claves foráneas verificadas.
- Las tareas T03, T06, T09, T13 y T17 (wireframes Figma) permanecen pendientes; no se bloquearon las vistas funcionales por ello.
- T27: la validación de servidor, las restricciones en el esquema de referencia y la migración para MariaDB 10.4.32 están implementadas. Se permite $0.00 en precios, historial y ventas. La migración aún debe aplicarse a las bases existentes tras revisar posibles datos negativos; el estado permanece En revisión hasta completar esa verificación de despliegue.
- Verificación de T27: `php database/test_catalog_modules.php` pasó con 52 comprobaciones; `php test/backend/test_unit_sales_service.php`, lint PHP, `node --check assets/js/sales.js` y `git diff --check` pasaron. MariaDB 10.4.32 confirmó con tablas temporales que los `CHECK` rechazan negativos y aceptan cero. Las pruebas persistentes de precio/venta no pueden completarse sobre el esquema desplegado: falta la migración y la revisión de solo lectura encontró un producto y un registro de historial con importes negativos. No se modificaron esos datos ni el esquema.
- 2026-12-03: prueba controlada de `20261202_prepare_mercado_pago_checkout.sql` en `ferreteria_oriental_mp_migration_test` (MariaDB 10.4.32). Se importó `database/schema.sql` del commit `a1b2e5842d4e671474e54a7550c8139e65386ff5`; las 9 tablas históricas no contenían columnas ni tablas de Mercado Pago. La migración terminó sin errores y dejó 12 tablas, 11 claves foráneas, 13 restricciones `CHECK` y el método `Mercado Pago` una sola vez. Las definiciones añadidas coinciden con `database/schema.sql`. La diferencia de ejecución es que las tablas nuevas usan `CREATE TABLE` en la migración y `CREATE TABLE IF NOT EXISTS` en el esquema de referencia; esto no cambia la estructura resultante, pero la migración no es repetible. No se conectó Checkout Pro ni se llamó a su API; tampoco se ejecutaron escrituras en `ferreteria_oriental` o `ferreteria_oriental_mp_test`. T27 permanece En revisión, pues la prueba fue solo temporal y no autoriza aplicación en las bases de datos del entorno.

## Secuencia técnica recomendada
1. Confirmar el stack y revisar el repositorio.
2. Acordar campos y modelo de datos.
3. Crear tablas y relaciones base.
4. Implementar registro/listado de categorías, marcas y proveedores.
5. Registrar productos y gestionar sus relaciones.
6. Consultar, filtrar y editar productos.
7. Integrar, probar y preparar la demostración.

La secuencia es orientativa: el equipo puede adaptarla a las dependencias y al alcance aprobado.

## Reglas para actualizar el estado
Usar únicamente estos estados: `Pendiente`, `En progreso`, `En revisión`, `Terminado` y `Bloqueado`. Cambiar el estado solo cuando refleje el avance real.

## Backend de usuarios y Administrador Raíz (2026-12-14)
- Estado: backend preparado para revisión; la migración `20261214_create_roles_permissions.sql` no se ha ejecutado y no se ha creado ninguna cuenta.
- Implementados servicio de administración, validación de datos, bloqueo transaccional del último Administrador Raíz, auditoría tipada y bootstrap interactivo CLI.
- El bootstrap exige una terminal CLI, oculta la contraseña, y la confirma antes de persistir solo su hash. La política actual exige al menos 12 caracteres y limita a 72 bytes por compatibilidad con el `PASSWORD_DEFAULT` de PHP 8.2.
- Pruebas unitarias sin conexión a MariaDB: `php test/backend/test_unit_user_administration.php` y `php test/backend/test_unit_permission_service.php`. La integración con el login, rutas y vistas queda pendiente de autorización.
- Fase 2.5: revisión estática de migración completada y consultas de prevalidación preparadas en `database/preflight_roles_permissions.sql`. No se conectó ni ejecutó SQL; confirmar el estado activo en phpMyAdmin y completar respaldo antes de solicitar autorización de importación.

## Condición para terminar una tarea
La implementación está integrada, cumple sus criterios de aceptación y las pruebas correspondientes se ejecutaron. Si las pruebas no se pudieron ejecutar, documentar el motivo; no marcar la tarea como terminada sin aclararlo.

## Estimaciones originales
El documento inicial señala: HU01 = 2 días, HU02 = 2 días, HU03 = 1 día, HU04 = 1 día, HU05 = 2 días y HU06 = 3 días. Total aritmético original: 11 días. HU07 fue aprobada después y no tiene estimación documentada. Confirmar con el equipo qué representan las estimaciones originales y si incluyen pruebas, integración y revisión.

## Protección de inventario y reservas iniciales (2026-12-04)
- Estado de esta etapa: En revisión.
- Ventas tradicionales validan y descuentan `stock - stock_reservado` dentro de la transacción; la interfaz muestra únicamente la cantidad disponible para vender.
- La edición de productos rechaza stock negativo y stock inferior a las reservas, con lectura bloqueada del producto.
- Las reservas nuevas registran `expira_at` usando la hora de MariaDB más 180 segundos. Los reintentos no extienden la expiración.
- El procesamiento por lotes identifica reservas vencidas, pero conserva las asociadas a órdenes pendientes o de resultado desconocido y las reporta para reconciliación. No se conectó un proceso de reconciliación con Mercado Pago.
- Pruebas: `test_unit_sales_service.php` y `test_unit_mercado_pago.php` pasaron; `test_integration_inventory_reservations.php` pasó con MariaDB 10.4.32 en la base aislada `ferreteria_oriental_mp_inventory_test_20261204`, incluida la concurrencia venta/venta y edición/reserva. Los fixtures de la prueba se limpiaron.
- `test_unit_catalog_service.php` conserva un fallo previo en la validación telefónica de clientes (+52); la prueba se detiene antes de los casos de inventario de catálogo.
- PHP lint y `git diff --check` pasaron. No se modificaron `config/database.php`, las migraciones ni bases protegidas; no se hicieron llamadas a Mercado Pago. Checkout Pro sigue sin conectarse al flujo de ventas.
- 2026-12-08: se confirmó en `ferreteria_oriental` que la carga de opciones de Ventas fallaba con `SQLSTATE[42S22]` por faltar `producto.stock_reservado`; `producto.stock` era `INT(11)` firmado. Con autorización explícita se agregó únicamente `stock_reservado INT UNSIGNED NOT NULL DEFAULT 0` después de `stock`. La cantidad de productos y la suma de `stock` permanecieron iguales (4 filas; suma 104). La consulta real de opciones devolvió 3 clientes, 2 métodos de pago y 4 productos con disponibilidad; la página de Ventas respondió HTTP 200. PHP lint y `test_unit_sales_service.php` pasaron. No se registró una venta de prueba ni se ejecutó una migración de Mercado Pago.
- 2026-12-08: revisión de `chk_producto_ubicacion_completa` en la base activa confirmó que exige estante no nulo al asignar pasillo, mientras el formulario de edición solo envía `pasillo`. El árbol de trabajo ya contiene el `CHECK` compatible en `database/schema.sql` y en la migración independiente `20261207_allow_product_aisle_without_shelf.sql`. Con autorización se reemplazó únicamente la restricción en `ferreteria_oriental`; el hash de `id`, `pasillo` y `estante` de las 4 filas no cambió. La consulta de los casos permitidos/rechazados y la carga HTTP del formulario de edición pasaron.
- 2026-12-08: se agregaron selectores de pasillo 1 a 10 y estante 1 a 15 al alta y edición de productos, persistencia de ambos campos y validación de rangos; Ubicaciones ya consultaba y mostraba los dos valores. La edición de productos existentes sin ubicación mantiene ambos campos vacíos. `database/test_catalog_modules.php` pasó con 81 comprobaciones y `database/test_locations.php` con 27; ambos usan transacciones revertidas. HTTP devolvió 200 para alta y edición, y PHP lint y `git diff --check` pasaron.
- Acceso de demostración por perfiles: Administrador puede abrir todos los módulos; Ventas solo Clientes, Métodos de pago y Ventas; Almacén solo Ubicaciones. La validación de contraseña se realiza en servidor, el ID de sesión se regenera al autenticar y las rutas no autorizadas responden 403. La navegación se filtra por perfil; el cierre de sesión valida CSRF, destruye la sesión y vuelve al formulario.
- Verificación HTTP local con sesiones independientes: los tres perfiles autenticaron correctamente y cambiaron el ID de sesión; contraseña incorrecta rechazada; navegación filtrada; intentos directos de Ventas a Categorías y de Almacén a Clientes respondieron 403; cierre de sesión de los tres perfiles volvió al formulario. Las páginas permitidas respondieron 200. No se crearon ni modificaron datos de negocio.
- PHP lint en los archivos PHP afectados y `git diff --check` pasaron. No se modificó `config/database.php`, la lógica de Ventas ni la base de datos.

## Integración de autenticación individual y permisos dinámicos
- Se reemplazó el selector de perfiles compartidos por autenticación de usuario individual con verificación de hash, sesión regenerada, CSRF, validación de usuario activo y versión vigente en cada petición.
- Las rutas y operaciones POST consultan los permisos efectivos del usuario; la navegación y los controles de las vistas se filtran según esos permisos. La lectura y la visualización se mantienen separadas.
- Se añadió la operación de actualización aislada de pasillo/estante para Ubicaciones, sin habilitar cambios de precio o existencias a Almacén. La lógica de Ventas no se modificó.
- Por decisión de alcance, no se muestran enlaces de Usuarios ni Roles y permisos hasta que existan pantallas funcionales.
- Se registran eventos de login, logout y denegación sin contraseñas, hashes, tokens CSRF ni identificadores de sesión.
- `php -l` pasó en los PHP nuevos y modificados. Pasaron `test_unit_authentication.php` (15), `test_unit_auth_audit.php` (4), `test_unit_module_access.php` (9), `test_unit_location_updates.php` (10), `test_unit_permission_views.php` (4), `test_unit_permission_service.php` (14), `test_unit_user_administration.php` (34) y `test_unit_sales_service.php`.
- `test_unit_catalog_service.php` continúa fallando en el caso previo de teléfono de cliente válido con prefijo `+52` (línea 157); no se cambió esa validación.
- Pruebas HTTP locales sin autenticación: login individual HTTP 200 y sin selector de rol; solicitudes directas a Ubicaciones y edición de Productos HTTP 401. `.env`, `database/init_db.php` y archivos internos probados responden HTTP 403 después de añadir la protección local en `.htaccess`; el sitio y assets mantienen HTTP 200.
- El primer chequeo HTTP local había detectado que `.env` era accesible (HTTP 200); se corrigió localmente y no se mostraron ni registraron sus valores. La regla `.htaccess` debe verificarse y desplegarse por separado con autorización; no se tocó el hosting.
- No se ejecutó SQL ni migración, ni se modificaron datos o tablas durante esta fase. Pendiente completar las pantallas administrativas en una fase posterior.

## Auditoría puntual de integración Fase 3.1 (2026-12-14)
- `test_unit_catalog_service.php` falla porque el caso espera normalizar `+52 (951) 123-4567` a `+529511234567`, pero la regla de clientes exige exactamente 10 dígitos ASCII sin prefijo ni separadores (`CatalogService.php`, validación de teléfono). El test fue introducido el 2026-11-19 y esa regla consta desde 2026-10-27; el test quedó obsoleto frente a la regla comercial. En la integración actual solo se añadieron opciones y actualización de ubicación a `CatalogService`; no se cambió la validación telefónica ni el archivo de prueba. No se alteró la regla comercial.
- PHP lint pasó en los 66 archivos PHP del repositorio. De las 10 suites `test/backend/test_unit_*.php`, nueve pasaron; la única falla fue el caso preexistente descrito arriba. `git diff --check` pasó.
- Revisión de seguridad: una sesión antigua basada solo en `role` se limpia y regenera; cada petición autenticada vuelve a validar usuario activo y versión vigente. Las rutas y POST verifican permisos efectivos en backend y CSRF; Almacén solo puede actualizar pasillo/estante mediante la ruta aislada, no precio ni existencias. `SalesService.php` y `SalesRepository.php` no tuvieron cambios y la prueba unitaria de ventas pasó.
- La consulta de autenticación usa el hash solo para `password_verify()` y devuelve ID/versión; la respuesta y los registros de autenticación no contienen contraseña, hash, token CSRF ni ID de sesión. El menú se construye a partir de los módulos funcionales y no ofrece Usuarios ni Roles y permisos.
- HTTP local: login 200 sin selector de rol; rutas sin autenticar 401; `.env`, `app/Database.php`, `database/init_db.php` y bootstrap 403. No se intentó iniciar sesión como `adminRaiz`: no se proporcionó contraseña y no se consultaron credenciales durante esta revisión. No se ejecutaron SQL ni escrituras.
- Se corrigieron en `README.md` descripciones que seguían indicando que el login y el enrutador no habían sido integrados. La protección `.htaccess` solo está verificada localmente y requiere validación/autorización antes de cualquier despliegue. La interfaz administrativa de usuarios y permisos sigue pendiente; la fase no queda completamente validada mientras permanezca la suite obsoleta fallida.

## Corrección de prueba telefónica obsoleta (2026-12-14)
- Se actualizó `test_unit_catalog_service.php` para aceptar como válido `9511234567` y rechazar prefijo `+52`, espacios, guiones, paréntesis y longitudes de 9 o 11 dígitos. No se modificó `CatalogService.php` ni la regla comercial.
- Las 10 suites unitarias backend pasaron; PHP lint pasó en 66 archivos y `git diff --check` pasó. La prueba no se conectó a la base de datos ni modificó datos.

## Interfaces administrativas de usuarios y permisos — Fase 4
- Se añadieron las pantallas de usuarios y roles/permisos, con búsqueda, filtros, consulta de matriz heredada/efectiva, asignación de los tres roles, cambios seguros de contraseña y gestión de excepciones individuales. Las acciones usan CSRF y mensajes de confirmación; la matriz global permanece de solo lectura.
- Las rutas administrativas y cada operación POST verifican autorización en backend. La protección de cuentas raíz se aplica en los servicios con estado vigente y las operaciones ordinarias no permiten cambiar su rol, desactivarlas ni administrar sus excepciones.
- Se ejecutaron las 12 suites `test_unit_*.php`; todas pasaron, incluidas las pruebas nuevas de servicios y vistas. `php -l` pasó en los 71 archivos PHP del repositorio y `git diff --check` pasó.
- No se ejecutaron pruebas autenticadas que escriban en la base local. Las pruebas de administración usan dobles/repositorios simulados; queda pendiente la validación funcional integrada en un entorno de prueba controlado antes de desplegar.
- No se ejecutó SQL ni migración, no se modificaron registros ni esquema y no se tocó el hosting. Las operaciones de ventas e inventario quedan fuera del cambio de interfaz administrativa.

## Optimización visual del módulo de Ubicaciones
- La pantalla aprovecha el ancho disponible y presenta filtros en una fila cuando cabe. El listado mantiene código, producto, categoría, ubicación y stock en una tabla compacta; en pantallas estrechas adapta cada fila a una tarjeta etiquetada y conserva la indicación «Sin ubicación».
- Los selectores de pasillo y estante y el botón para guardar se mantienen en una fila en resoluciones de escritorio, tableta y móvil. No se modificaron servicios, repositorios, SQL, validaciones, permisos, ventas ni existencias.
- Validación visual con datos ficticios a 1366, 1024, 768 y 375 px: sin desbordamiento horizontal; filtros en una fila hasta 768 px y apilados a 375 px. Pruebas unitarias de ubicación/permisos verifican filtros, actualización exclusiva de ubicación y denegación de cambios de precios/productos para Almacén.
- Pasaron las 13 suites `test_unit_*.php`, PHP lint en 72 archivos y `git diff --check`. La prueba visual usó un fixture temporal; no se conectó a MariaDB ni se modificaron datos.

## Auditoría final del Administrador Raíz
- Se cerró la posibilidad de que un Administrador ordinario cambie los datos de acceso o contraseña de la cuenta raíz. Los cambios propios de perfil o contraseña requieren verificar la contraseña actual; la cuenta raíz no puede ser administrada por otro usuario desde el servicio ni desde la vista.
- `UserAdministrationService` vuelve a comprobar usuario activo, rol, versión de sesión y permiso efectivo `usuarios` dentro de la transacción, después de bloquear el rol Administrador y el registro del actor. La conexión del servicio de permisos se valida contra la misma PDO para que esa comprobación vea el estado vigente y se serialice con la revocación de excepciones.
- Las protecciones existentes de rol, estado activo y marca raíz permanecen intactas; se prohíbe desactivar cualquier raíz, lo cual también protege al último raíz activo.
- Pasaron siete suites relacionadas: administración de usuarios/raíz (48), vistas administrativas (8), PermissionService (14), administración de permisos (18), auditoría de autenticación (4), autenticación (15) y acceso a módulos (9). PHP lint pasó en 9 archivos y `git diff --check` pasó.
- Validación con dobles de repositorio, sin conexión ni SQL a MariaDB; no se probó ni modificó la cuenta real. La concurrencia se cubre mediante el orden de bloqueos en el servicio y queda sin prueba concurrente integrada por la restricción de no ejecutar SQL.

## Integración local de cuatro permisos (2026-12-16)
- Estado: En progreso. El código existente usa Consultar, Agregar, Modificar y Eliminar; la matriz global permanece de solo consulta por decisión del usuario y las excepciones se administran individualmente.
- Pasaron ocho pruebas unitarias relacionadas con permisos, vistas, usuarios y autenticación (275 comprobaciones) y el análisis de sintaxis de seis archivos PHP relacionados.
- El login local respondió HTTP 200; dos solicitudes GET y dos POST sin autenticar respondieron HTTP 401.
- Pendiente verificar la conexión efectiva de Apache, el estado y respaldo recuperable de la base original y las pruebas autenticadas e integradas. El usuario informó que la migración se ensayó en la copia, pero esta revisión no verificó ese resultado ni ejecutó la migración.
- El usuario informó posteriormente que la base original en el puerto 3307 conserva ambos ENUM antiguos y no contiene los respaldos, informes ni procedimiento de la migración. No se verificaron esos resultados directamente; el respaldo actualizado y su restauración comprobada siguen pendientes.
- El respaldo de la base original está bloqueado: el usuario indicó que la cuenta disponible no puede generar un respaldo completo y que no dispone de otra base aislada para comprobar la restauración. El directorio propuesto para el respaldo aún no existe. No se migró la base original.
- Pasaron también las pruebas unitarias de actualización y vista de Ubicaciones (13 y 4 comprobaciones) y SalesService, y la validación de sintaxis de `assets/js/app.js` y `assets/js/sales.js`. Las pruebas con usuarios reales, persistencia y acceso autenticado siguen pendientes.
- El respaldo local exportado el 2026-12-16 contiene 15 tablas y 196 filas; sus nombres y conteos coinciden con los resultados de la base original comunicados por el usuario. La huella fue confirmada independientemente. No se ha comprobado su restauración ni la existencia de rutinas, eventos o triggers en la base original; seis tablas del archivo dependen del motor y juego de caracteres predeterminados al restaurar.

## Revisión local posterior a la migración de permisos
- Estado: En revisión. El usuario informó que migró la base original; una consulta de solo lectura confirmó los dos ENUM nuevos en `ferreteria_oriental`, puerto 3307.
- La matriz heredada coincide con la aprobada: 40 concesiones para Administrador, 10 para Ventas y 5 para Almacén. Se recuperaron seis excepciones y se verificaron 120 decisiones efectivas sin discrepancias; no se encontraron acciones ni efectos inválidos.
- Pasaron las 14 pruebas unitarias backend existentes. Una comprobación aislada adicional verificó 336 combinaciones de permisos y operaciones POST; la página de login respondió HTTP 200 y seis solicitudes anónimas a rutas y operaciones respondieron HTTP 401.
- No se modificaron datos ni se ejecutaron migraciones. Las pruebas autenticadas de extremo a extremo y la creación o modificación persistente de excepciones permanecen pendientes; no se ha verificado la recuperación del respaldo externo.
- En `ferreteria_oriental_ensayo` se probaron, mediante los servicios reales y una transacción revertida, crear, modificar y retirar excepciones sobre permisos heredados permitidos y denegados. Se comprobaron los permisos y la protección de Raíz, los seis eventos de auditoría transitorios y el retorno de las excepciones y la auditoría a su estado previo. La persistencia confirmada después de un commit y las pruebas HTTP autenticadas siguen pendientes.
- Pruebas HTTP autenticadas posteriores: Raíz accedió a las 13 rutas, vio las cuatro acciones y no recibió controles para modificar sus excepciones. Ventas y Almacén mostraron solo sus rutas efectivas: sus 26 GET y 20 POST de comprobación respondieron conforme a sus permisos; los POST permitidos se detuvieron con CSRF inválido, sin escribir datos comerciales. Las sesiones y denegaciones generaron sus eventos normales de auditoría.
- Las excepciones locales existentes conceden a la cuenta de Ventas las cuatro acciones en Productos y a la cuenta de Almacén Consultar y Modificar en ese módulo; no se alteraron. No existe una cuenta Administrador no Raíz activa en la base local, por lo que su prueba HTTP queda pendiente.
- Se corrigió la presentación de errores de operaciones de Productos y Ubicaciones sin formulario visible o sin identificador válido, y la selección del formulario tras un POST de modificación de Productos. Se verificaron HTTP con CSRF inválido y con identificador inválido; pasaron seis suites relacionadas y el análisis de sintaxis de los cinco PHP modificados. No se modificaron ventas, inventario ni credenciales.
- Revisión posterior de excepciones de Ventas en Productos: el respaldo anterior a la migración contiene únicamente una excepción `leer=permitir`; el informe de conversión no muestra escrituras anteriores. La auditoría registra que un Administrador Raíz creó las cuatro excepciones actuales `permitir` el 2026-12-16 a las 01:41:56. Agregar, Modificar y Eliminar exceden la matriz heredada aprobada para Ventas; queda pendiente confirmar su aprobación individual. No se modificaron.
- Regresión: pasaron las 14 suites unitarias PHP y las dos JavaScript; sin errores de sintaxis en 73 archivos PHP y cuatro JavaScript. Con Almacén autenticado, cinco páginas respondieron HTTP 200 sin errores PHP visibles ni errores de consola detectados al cargarlas; ambos recursos JavaScript respondieron HTTP 200. Las pruebas frontend existentes replican funciones y no sustituyen una prueba completa del código en navegador.
- Siguen pendientes la validación HTTP de un Administrador no Raíz, una prueba de persistencia de excepciones después de commit en un entorno aislado y la restauración comprobada del respaldo externo. No se ejecutó la prueba de integración de reservas ni operaciones comerciales para esta regresión.
- Por autorización del usuario, un Administrador Raíz retiró desde el servicio de administración las excepciones `permitir` de Agregar, Modificar y Eliminar de Ventas en Productos. Se verificaron los tres eventos de auditoría, la matriz global y las demás excepciones sin cambios. Consultar sigue permitido y las tres escrituras denegadas; se conserva la excepción individual `consultar=permitir` y el rol también concede Consultar. Pasaron las cuatro suites unitarias de permisos relacionadas.
- Diagnóstico del entorno de pruebas de Usuarios y Roles y Permisos: Composer 2.11.4, PHPUnit 11.5.58 y Vitest 5.1.2 responden; ambos corredores se ejecutaron sin descubrir suites compatibles. Pasaron cinco scripts PHP existentes (240 comprobaciones). Los scripts actuales no son clases PHPUnit ni pruebas Vitest; quedan pendientes la configuración de los corredores y un entorno DOM para probar el manejador JavaScript compartido. No se crearon pruebas ni se accedió a la base de datos.

### Pruebas unitarias de Usuarios y Roles y Permisos
- Se configuró PHPUnit y se añadieron pruebas nativas para administración de usuarios, evaluación y administración de permisos, acceso y vista administrativa. PHPUnit 11.5.58: 51 pruebas, 253 aserciones, sin fallos ni omisiones.
- Vitest 5.1.2 con jsdom: 11 pruebas aprobadas, sin fallos ni omisiones; ejercitan el manejador real de confirmación con formularios simulados.
- Los cinco scripts PHP anteriores se conservaron y ejecutaron por separado: 240 comprobaciones aprobadas. No se incluyen en el conteo de PHPUnit.
- Las suites nuevas usan dobles en memoria; no comprueban persistencia, atomicidad real ni HTTP autenticado. No se accedió a la base de datos real.
- Diseño, código, casos, pasos Arrange/Act/Assert y evidencia: [pruebas de Usuarios y Roles y Permisos](./pruebas-usuarios-permisos.md).

### Revisión de controles y eliminación de Productos
- Estado: En revisión. La pantalla administrativa local muestra que `pruebaVentas` tiene Consultar permitido y Agregar, Modificar y Eliminar denegados en Productos; no se modificaron permisos ni datos.
- El código local calcula los controles con permisos efectivos y el router comprueba la acción POST antes de llegar al servicio de eliminación. Quitar una excepción restaura la herencia; «Restaurar» una excepción es una operación de modificación de permisos, no una eliminación comercial.
- En la sesión existente de Administrador Raíz se verificó visualmente que Productos muestra alta, edición y eliminación. No se envió ninguna operación comercial.
- Pruebas aisladas: PHPUnit ejecutó 39 pruebas y 177 aserciones; incluyen ocho combinaciones de controles de Productos, denegación individual frente a permiso heredado y el mensaje de integridad simulado por clave foránea. Pasaron también los scripts de vistas (8 comprobaciones), acceso (139) y catálogo. No se conectaron a MariaDB.
- Pendiente reproducir la vista con la sesión real de `pruebaVentas` y comprobar HTTP con entorno aislado. Un POST denegado en la base real puede registrar auditoría, por lo que no se ejecutó bajo la restricción de no modificar la base. No se cambió código de producción sin reproducir el supuesto fallo.
- Posteriormente, una carga nueva con la sesión de `pruebaVentas` mostró los controles de escritura. La consulta de solo lectura al servicio real confirmó excepciones individuales `permitir` para Agregar, Modificar y Eliminar en Productos; la auditoría registra su creación a las 10:11:19 del 2026-12-16, después de la consulta administrativa inicial. La visibilidad observada coincide con esos permisos efectivos. No se crearon ni retiraron excepciones durante esta revisión. Falta aclarar ese cambio y repetir las pruebas HTTP en un entorno aislado, sin modificar la base real.

### Excepciones independientes para catálogos
- Estado: En revisión. Categorías, Marcas y Proveedores son rutas existentes que actualmente usan los permisos de Productos; no existen como registros independientes en `modulo`.
- El usuario autorizó preparar, sin ejecutar, una migración aditiva para tres módulos y cuatro concesiones por módulo al rol Administrador. Ventas y Almacén no reciben concesiones nuevas. El usuario decidió no crear operaciones comerciales inexistentes.
- Se preparó `database/migrations/20261216_modulos_catalogos_ensayo.sql` únicamente para revisión y posterior ensayo autorizado. No se ejecutó ni se verificó su funcionamiento en MariaDB. Requiere confirmar el destino aislado, respaldo y ausencia del procedimiento temporal antes de usarla; no usar `--force`.
- La separación de rutas, las listas de módulos, la auditoría, la interfaz y las pruebas siguen pendientes. Al separar permisos, Ventas y Almacén perderán el acceso indirecto previo a esas rutas salvo que se otorguen excepciones. No se modificó código de producción ni la base de datos.
- Regresión sin base de datos: PHPUnit filtrado para permisos/acceso pasó 50 pruebas con 235 aserciones; cinco scripts existentes de permisos, acceso, vistas y auditoría pasaron (195 comprobaciones).

### Integración local de permisos de catálogos
- Estado: En revisión. Se migró `ferreteria_oriental` en localhost, puerto 3307, mediante `20261216_modulos_catalogos_local.sql`: tres módulos y doce concesiones para Administrador. Ventas y Almacén no recibieron concesiones para ellos. Los permisos y excepciones anteriores, y los checksums de 15 tablas restantes, no cambiaron durante la migración.
- Antes se creó un respaldo local con `mysqldump` (19 tablas; 69.464 bytes; SHA256 `bb842bad32782639069725d88d096b06d77a47d2983f7349a7ed9837c15f4231`). Se compararon nombres y conteos de filas y se confirmó el final del archivo; su restauración no se probó.
- Las rutas de catálogos usan ahora permisos independientes; se ampliaron la administración y auditoría de permisos. Las acciones inexistentes continúan rechazadas: no se añadieron ediciones de catálogos ni eliminación de Marcas.
- Con la sesión local de Ventas, los formularios de alta y edición de Productos cargaron opciones de categorías, marcas y proveedores, aunque las rutas de esos catálogos no aparecieron en el menú. El selector de excepciones renderizado con la matriz real incluye los tres módulos; se usó un usuario ficticio en esa vista.
- Las solicitudes HTTP de prueba sin permiso devolvieron 403 para las escrituras implementadas y 400 para operaciones inexistentes; los identificadores y CSRF enviados fueron inválidos, sin operaciones comerciales. Las denegaciones pueden generar registros normales de auditoría.
- PHPUnit: 62 pruebas, 295 aserciones; Vitest: 11 pruebas aprobadas; los 14 scripts unitarios PHP existentes pasaron. Las pruebas de excepciones para distintos usuarios, efectos y restauración usan repositorios simulados, no persistencia real.
- Pendientes: probar persistencia y reversión de excepciones en una base aislada, verificar la restauración del respaldo y coordinar una migración específica antes de cualquier despliegue. No se modificaron ventas, inventario ni excepciones individuales existentes; no se accedió al hosting.

### Rediseño de la pantalla Permisos (2026-12-16)
- Estado: En revisión. La interfaz presenta selección de usuario, rol informativo, módulo activo y una tabla de cuatro acciones con permiso efectivo, herencia y excepción. El cambio de usuario recarga sus datos; el cambio de módulo actualiza las acciones sin recargar la página.
- Cada acción se guarda por separado como excepción explícita; Restaurar utiliza la operación existente para recuperar la herencia. No se modificaron servicios de autorización ni la matriz global. Raíz permanece protegido; las cuentas inactivas muestran sus permisos efectivos denegados.
- PHPUnit: 64 pruebas y 308 aserciones; Vitest: 17 pruebas. Pasaron también los 14 scripts unitarios PHP y los dos scripts frontend anteriores. PHP lint y `node --check` pasaron en los archivos afectados.
- Las pruebas de vista y comportamiento usan datos ficticios y repositorios simulados. No se hicieron escrituras, migraciones ni consultas de prueba en la base de datos, ni se accedió al hosting. Queda pendiente validar visualmente en navegador con sesiones autorizadas y probar guardado y restauración persistentes en una base aislada.

### Candidata de migración de catálogos para producción (2026-12-16)
- Estado: En revisión. Se preparó `database/migrations/20261216_modulos_catalogos_produccion.sql`; no se ejecutó en producción. Exige confirmar expresamente la base, cuatro acciones, tablas InnoDB, módulos anteriores y ausencia de colisiones, permisos huérfanos y triggers visibles en las tablas afectadas.
- En una instancia MariaDB 10.4.32 temporal, aislada y con datos ficticios, se probaron la creación de tres módulos y doce concesiones, la conservación de una concesión y excepción previas, el rechazo de una repetición, un destino no confirmado, una colisión, ENUM antiguos y permisos huérfanos. Una restricción simulada provocó un fallo parcial y comprobó el rollback de los módulos nuevos. La instancia temporal se eliminó después.
- Pendientes: identificar servidor y base de producción, comparar su estructura y privilegios efectivos, confirmar la visibilidad de triggers, respaldar y ensayar la restauración, y ensayar el archivo en una copia representativa. Un fallo puede dejar instalado el procedimiento auxiliar; no reintentar sin diagnosticarlo. La rama raíz reinicializada no tiene commits, por lo que no se pudo comparar su contenido con una versión desplegada.

### Integración del rediseño de Permisos (2026-12-16)
- Estado: En revisión. El controlador interpreta la casilla marcada como `permitir` y la desmarcada como `denegar`, conserva la compatibilidad con el formulario anterior y mantiene usuario y módulo tras guardar o restaurar. La selección también se recupera al consultar o ante un error.
- Las comprobaciones existentes de CSRF, permisos efectivos, auditoría y protección de Raíz permanecen en el router y los servicios. No se modificó la matriz global ni se ejecutó SQL o se accedió a la base remota.
- PHPUnit: 68 pruebas y 350 aserciones; Vitest: 17 pruebas; 14 scripts unitarios PHP y los dos scripts frontend anteriores aprobaron. Pasaron PHP lint, `node --check` y `git diff --check`.
- Las nuevas pruebas usan la vista renderizada y repositorios simulados; comprueban concesión, denegación, restauración, selección del módulo y rechazo de datos inválidos. Quedan pendientes las pruebas HTTP autenticadas y de persistencia en una base aislada, además de comparar las demás dependencias y el esquema del hosting antes de publicar.

### Ampliación de pruebas de Usuarios y Permisos
- Estado: pruebas unitarias adicionales verificadas; integración y pruebas funcionales siguen pendientes. Se añadieron 28 casos PHPUnit sobre límites de validación, autenticación e identidades inválidas y acciones malformadas, y dos casos Vitest sobre selección de módulo.
- PHPUnit completo: 96 pruebas y 390 aserciones; subconjunto nuevo: 28 pruebas y 40 aserciones. Vitest: 19 pruebas. Ningún fallo u omisión. Siete scripts PHP preexistentes relacionados: 398 comprobaciones aprobadas. Pasaron las comprobaciones de sintaxis de los archivos de pruebas modificados.
- Los casos nuevos, pasos Arrange/Act/Assert, código, comandos y límites están en [pruebas de Usuarios y Roles y Permisos](./pruebas-usuarios-permisos.md). No se cambió código funcional ni se accedió a la base de datos.

### Pruebas frontend de contacto
- Se añadieron nueve casos Vitest para la función real `validateContact` de `assets/js/app.js`, ejecutada mediante eventos sobre formularios ficticios en jsdom. Cubren contactos obligatorios de proveedores, contacto mínimo de clientes, formatos inválidos y corrección de un teléfono.
- `.\node_modules\.bin\vitest.cmd run --reporter=verbose`: 3 archivos y 28 pruebas aprobadas, incluidas las 9 nuevas.
- Los formularios son simulados y se despacha el evento `submit` directamente; no se verifican validación interactiva en un navegador real, solicitudes HTTP, validación del servidor ni persistencia. No se modificó código de la aplicación ni se accedió a la base de datos.

### Pruebas frontend de vista previa de ventas
- Se añadieron cuatro casos Vitest para la función real `update` de `assets/js/sales.js`, ejecutada sobre un formulario ficticio en jsdom: importes, duplicados y corrección, cantidades/precios inválidos y eliminación de líneas.
- `.\node_modules\.bin\vitest.cmd run test\frontend\ventas.test.js --reporter=verbose`: 1 archivo y 4 pruebas aprobadas. `.\node_modules\.bin\vitest.cmd run --reporter=verbose`: 4 archivos y 32 pruebas aprobadas, incluidas las 4 nuevas.
- Los scripts heredados `node test\frontend\test_unit_app.js` y `node test\frontend\test_unit_sales.js` también pasaron por separado; no forman parte del conteo de Vitest.
- Los casos usan HTML ficticio, incluido un precio inválido simulado, y no verifican navegador real, HTTP, cálculos finales del servidor, inventario ni persistencia. No se modificó código de producción ni se accedió a la base de datos.

### Pruebas frontend de permisos de solo lectura
- Se añadieron dos casos Vitest para `showModule` de `assets/js/permissions.js` con una tabla ficticia sin formularios de excepción: inicialización y cambio de módulo conservan las casillas deshabilitadas y muestran los valores efectivos.
- `.\node_modules\.bin\vitest.cmd run test\frontend\permisos-lectura.test.js --reporter=verbose`: 1 archivo y 2 pruebas aprobadas. `.\node_modules\.bin\vitest.cmd run test\frontend\permisos.test.js test\frontend\confirmaciones.test.js --reporter=verbose`: 2 archivos y 19 pruebas existentes aprobadas.
- Las pruebas usan jsdom y no verifican renderizado PHP real, autorización de servidor, protección efectiva de Raíz, solicitudes HTTP ni persistencia. No se modificó código de producción ni se accedió a la base de datos.

### Organización AAA de pruebas unitarias backend
- Estado: En revisión. La agrupación AAA en funciones por escenario se aplicó a las pruebas de auditoría de autenticación, servicio de permisos y vista de ubicaciones; quedan 11 scripts pendientes de esa reorganización. Se conserva la preparación compartida cuando los escenarios dependen del mismo estado.
- En la ejecución de referencia y tras estos cambios, los 14 scripts finalizaron con código 0; los 12 que muestran recuento conservaron sus cifras. Los scripts de catálogo y ventas no muestran un recuento de comprobaciones. Los 14 archivos superaron `php -l`.
- Los scripts de autenticación y limitación utilizan archivos temporales; el segundo crea procesos concurrentes. No se modificó código de producción. `git status` informó un error de formato del índice, por lo que no se pudo contrastar el estado completo del árbol mediante Git.
- Revisión posterior: se separaron las llamadas de servicio de las aserciones encadenadas conservando el cortocircuito y se distinguieron ejecución y verificación dentro de los ayudantes de excepciones. Los 14 scripts volvieron a pasar y `php -l` no reportó errores. Los casos que invocan esos ayudantes siguen agrupando Act y Assert en una sola llamada.
