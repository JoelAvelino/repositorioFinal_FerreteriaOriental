# FerreteriaOriental

Sistema de información para apoyar el control de inventario y las ventas de una ferretería. El desarrollo se organiza mediante Scrum.

## Estado actual
- Stack confirmado: PHP 8.x + MySQL + XAMPP.
- Módulos HU03, HU04 y HU05 implementados: registro y listado de categorías, marcas y proveedores.
- HU07 de Sprint 1 aprobada e implementada: registro de productos relacionado con categoría, marca y proveedor.
- HU01 y HU02 implementadas: catálogo con búsqueda/filtros y edición de los campos documentados.
- HU06–HU09 de Sprint 2 implementadas: eliminaciones seguras, clientes, métodos de pago y ventas con descuento transaccional de existencias.
- HU10 implementada: historial de ventas y consulta de detalle por folio con precios históricos y operaciones de solo lectura.
- HU11 de Sprint 3 implementada: actualización de precios con auditoría transaccional desde el módulo Precios y el catálogo.
- HU12 de Sprint 3 implementada: consulta de historial de precios por producto y rango de fechas.
- HU13 de Sprint 3 implementada: consulta de productos por código/nombre y filtro de pasillo, sin operaciones de escritura.
- Precios no negativos: productos, historial y ventas rechazan importes negativos en servidor y el esquema/MariaDB los protege; se permite $0.00.
- Formularios con validación en cliente y servidor, persistencia PDO, protección CSRF y rechazo de duplicados.
- Acceso mediante cuentas individuales; las rutas y operaciones se autorizan en el servidor usando los permisos dinámicos de Administrador, Ventas y Almacén.
- Categorías, Marcas y Proveedores usan permisos independientes de Productos. Sus valores siguen disponibles como opciones auxiliares en los formularios y filtros de Productos sin conceder acceso a los módulos de catálogo. Los permisos no habilitan operaciones que aún no existen.
- La migración `database/migrations/20261214_create_roles_permissions.sql` se aplicó manualmente en la base local. El login individual, la autorización dinámica y las pantallas de administración de usuarios y excepciones están integrados; la pantalla Permisos muestra la herencia y las excepciones sin modificar la matriz global. El Administrador Raíz se crea de forma interactiva y exclusivamente por CLI.
- Interfaces HTML con estilos en CSS y mejoras de interacción en JavaScript.

## Estructura del proyecto
- `app/Database.php`: encapsula la conexión a MySQL y la validación del esquema.
- `app/Repositories/CatalogRepository.php`: consultas parametrizadas para listar y guardar registros.
- `app/Repositories/PriceHistoryRepository.php`: consulta parametrizada del historial de precios.
- `app/Repositories/RoleRepository.php`, `UserRepository.php`, `ModuleRepository.php`, `PermissionRepository.php` y `AuditRepository.php`: consultas de la estructura de roles y permisos preparada.
- `app/Services/CatalogService.php`, `PriceService.php` y `PriceHistoryService.php`: módulos y validaciones de negocio.
- `app/Services/PermissionService.php`: resolución de permisos heredados, excepciones individuales y acceso raíz; conectado a la autorización de rutas.
- `app/Services/UserAdministrationService.php`, `PermissionAdministrationService.php` y `RootAdministratorBootstrapService.php`: administración backend de usuarios/excepciones y creación inicial segura del Administrador Raíz.
- `app/Controllers/PermissionExceptionController.php`: interpreta las solicitudes de excepciones individuales y conserva el módulo seleccionado; el servicio mantiene la autorización y la auditoría.
- `bin/bootstrap_root_admin.php`: bootstrap interactivo CLI; solicita contraseña sin mostrarla y no recibe secretos como argumentos.
- `app/Repositories/CatalogRepository.php` y `app/Services/CatalogService.php` incluyen la consulta de ubicaciones y validación de filtros.
- `app/Views/catalog.php`: formularios, mensajes y listados compartidos.
- `app/Views/prices.php`: búsqueda y actualización de precios.
- `app/Views/price_history.php`: consulta filtrable del historial de precios.
- `app/Views/locations.php`: consulta de pasillo, estante y existencias.
- `app/Views/users.php` y `app/Views/role_permissions.php`: administración de cuentas y gestión de excepciones individuales con consulta de permisos heredados y efectivos.
- `app/Views/login.php` y `app/Views/session_controls.php`: inicio de sesión por cuenta individual y controles de sesión.
- `app/Repositories/SalesRepository.php` y `app/Services/SalesService.php`: persistencia transaccional de ventas e inventario.
- `app/Payments/MercadoPago/`: cliente HTTP server-side para Checkout Pro; en esta fase permanece sin rutas activas.
- `app/Repositories/CheckoutOrderRepository.php` y `app/Services/CheckoutService.php`: preparación aislada de órdenes de pago, reservas e idempotencia.
- `app/Views/sales.php`: formulario de ventas con selección de cliente, método y productos.
- `assets/css/styles.css`: estilos responsivos de los módulos.
- `assets/js/app.js`: contadores de caracteres y prevención de envíos duplicados.
- `assets/js/permissions.js`: selección dinámica del módulo y presentación de permisos y excepciones.
- `assets/js/sales.js`: líneas dinámicas y vista previa de importes recalculados en el servidor.
- `config/database.php`: configuración de conexión para XAMPP.
- `config/mercadopago.php`: configuración server-side; Checkout Pro permanece deshabilitado y el token se obtiene del entorno.
- `database/schema.sql`: esquema de referencia para catálogos, historial de precios, ubicaciones, ventas y detalle.
- `database/migrations/`: migraciones aditivas para actualizar bases existentes sin reinicializarlas.
- `database/migrations/20261214_create_roles_permissions.sql`: migración aditiva aplicada manualmente en la base local; cualquier otro entorno requiere su propia revisión y autorización.
- `database/preflight_roles_permissions.sql`: consultas `SELECT`/`SHOW` para comprobar manualmente una base antes de aplicar la migración. El procedimiento de respaldo, importación única y recuperación ante un fallo está en `docs/database.md`.
- `database/migrations/20261202_prepare_mercado_pago_checkout.sql`: migración preparada para Checkout Pro; no se ejecuta automáticamente.
- `database/init_db.php`: crea la base de datos y ejecuta el esquema.
- `database/validate_db.php`: verifica tablas y relaciones foráneas.
- `database/test_catalog_modules.php`: comprobaciones de persistencia y validaciones.
- `database/test_price_updates.php`: comprobaciones transaccionales de HU11 y su integración con el catálogo.
- `database/test_price_history.php`: pruebas de consulta, filtros, orden, snapshots y valores nulos de HU12.
- `database/test_locations.php`: pruebas de búsqueda, filtro por pasillo, productos sin ubicación y conservación de datos.
- `index.php`: punto de entrada web, autenticación individual y autorización de módulos.

## Documentación
- `AGENTS.md`: reglas generales para el agente.
- `docs/sprint1/requirements.md`: historias de usuario y criterios de aceptación propuestos.
- `docs/sprint1/design.md`: guía de diseño y arquitectura confirmada para la base técnica.
- `docs/sprint1/task.md`: tareas técnicas y el estado real del trabajo.
- `docs/database.md`: modelo de datos aprobado para la base técnica del proyecto.

## Inicialización del entorno
1. Inicia MySQL desde XAMPP.
2. Inicia Apache desde XAMPP.
3. Si aún no existe el esquema, ejecuta:
   `php database/init_db.php`
   Para una base existente de Sprint 1, aplica en orden las migraciones necesarias de `database/migrations/`; no uses el inicializador para actualizarla. Antes de aplicar `20261027_customer_contact_uniqueness.sql` a una base con clientes, revisa posibles correos o teléfonos duplicados; la migración no borra filas.
   Para una base existente, antes de aplicar `20261130_enforce_non_negative_prices.sql`, revisa los importes negativos existentes en `producto` y `historial_precio`; corrígelos solo con autorización y conforme a la política de datos. No ejecutes la migración hasta que no haya negativos.
   La migración de roles y permisos `20261214_create_roles_permissions.sql` es aditiva y no se ejecuta automáticamente. Una vez aprobada y aplicada manualmente, el primer Administrador Raíz se inicializa ejecutando `php bin/bootstrap_root_admin.php` desde una terminal interactiva. El bootstrap requiere contraseña de al menos 12 caracteres y hasta 72 bytes, no la imprime ni acepta por argumento. No lo ejecutes antes de aplicar la migración.
4. Verifica el esquema:
   `php database/validate_db.php`
5. Ejecuta las comprobaciones funcionales:
   `php database/test_catalog_modules.php`
6. Ejecuta las pruebas de Sprint 2:
   `php database/test_customer_validation.php`
   `php database/test_customer_modules.php`
   `php database/test_payment_methods.php`
   `php database/test_sales.php`
   `php database/test_sales_history.php`
   `php database/test_catalog_deletions.php`
   `php database/test_price_updates.php`
   `php database/test_price_history.php`
   `php database/test_locations.php`

Abre `http://localhost/FerreteriaOriental/` y selecciona Categorías, Marcas, Proveedores, Productos, Clientes, Métodos de pago, Ventas, Historial de ventas, Precios, Historial de precios o Ubicaciones. El módulo Productos permite registrar, consultar, filtrar, editar y eliminar productos; los cambios efectivos de precio también quedan auditados. El alta y la edición permiten seleccionar pasillo (1 a 10) y estante (1 a 15); para productos nuevos el pasillo es obligatorio y el estante puede quedar sin asignar. Al editar, dejar ambos selectores sin asignar conserva una ubicación vacía existente; los valores históricos se conservan hasta que se elija explícitamente una nueva ubicación. Ubicaciones es de solo lectura; muestra «Sin ubicación» cuando ambos campos están vacíos y «Estante sin asignar» cuando hay pasillo, pero no estante. Para registrar productos, primero debe existir al menos una categoría, marca y proveedor. La configuración usa `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME` y `DB_PASSWORD` si están definidas; el puerto local predeterminado de este proyecto es 3307.

Si HTTPS termina en un proxy inverso y PHP no recibe `$_SERVER['HTTPS']`, configura `APP_FORCE_SECURE_SESSION_COOKIE=true` en el entorno del servidor. La aplicación no confía directamente en `X-Forwarded-Proto`; el proxy debe terminar TLS y el secreto de entorno debe configurarse fuera del repositorio.

## Documentación del Sprint 2

Los requerimientos, el diseño técnico y las tareas del segundo sprint se documentan en `docs/sprint2/`.

- `docs/sprint2/requirements.md`: historias de usuario, prioridades y criterios de aceptación del Sprint 2.
- `docs/sprint2/design.md`: consideraciones técnicas para las nuevas funcionalidades y sus dependencias.
- `docs/sprint2/task.md`: desglose de tareas técnicas y seguimiento de su estado.
- `docs/sprint2/demo.md`: guía paso a paso para demostrar y limpiar manualmente datos ficticios del Sprint 2.

### Estado de funcionalidades

- **HU06:** eliminación de productos, proveedores y categorías.
- **HU07:** registro de clientes.
- **HU08:** registro de ventas, incluyendo cliente, método de pago y productos vendidos.
- **HU09:** registro de métodos de pago.
- **HU10:** historial y consulta de detalle de ventas por folio, en modo de solo lectura.

Las funcionalidades reutilizan la arquitectura y las relaciones existentes; las pruebas y el estado del Sprint 2 se documentan en `docs/sprint2/task.md`.

La HU10 reutiliza el esquema de ventas existente; no requiere inicializar la base ni aplicar migraciones.

## Preparación de Mercado Pago Checkout Pro

La integración preparada usa Checkout Pro Orders API (`POST /v1/orders`), pero permanece deshabilitada y no está conectada al router. No se crea ninguna orden durante la carga de páginas ni en las pruebas unitarias. La respuesta se consume mediante `id` y `checkout_url`.

El token se lee exclusivamente en PHP mediante `MERCADOPAGO_ACCESS_TOKEN`. El proyecto no carga archivos `.env`; para desarrollo local, configura esa variable en el entorno de usuario de Windows fuera del repositorio y reinicia Apache/XAMPP. No la guardes en código, HTML, JavaScript, logs ni archivos versionados. Consulta [docs/mercado-pago-checkout.md](docs/mercado-pago-checkout.md) antes de habilitar el flujo.

La migración `20261202_prepare_mercado_pago_checkout.sql` solo está preparada; no la ejecutes hasta revisar y aprobar su diff y un plan de respaldo/aplicación.

La prueba unitaria aislada del cliente y servicio se ejecuta con `php test/backend/test_unit_mercado_pago.php`; usa respuestas HTTP simuladas y no requiere base de datos ni acceso de red. La moneda de Orders depende de la cuenta del vendedor; antes de habilitar, confirma que la cuenta de prueba opere en MXN, ya que el cuerpo de creación documentado no incluye un campo para fijar moneda.