# Pruebas unitarias de Usuarios y Roles y Permisos

## Alcance y ejecución

Las suites nuevas ejercitan servicios reales con repositorios simulados, sin PDO ni acceso a datos reales. Las transacciones simuladas ejecutan la operación pero no verifican aislamiento, bloqueo o reversión de una base de datos. La prueba de interfaz PHP renderiza la vista con datos ficticios. Vitest ejecuta el JavaScript real en jsdom con formularios simulados: no prueba HTTP, sesiones ni persistencia.

Comandos desde la raíz del proyecto:

```powershell
& C:\xampp\php\php.exe vendor\phpunit\phpunit\phpunit --configuration phpunit.xml
npx.cmd vitest run
```

Resultado histórico de la primera ejecución documentada: PHPUnit 11.5.58 y PHP 8.2.12, **51 pruebas y 253 aserciones aprobadas**, ninguna fallida u omitida. Vitest 5.1.2: **11 pruebas aprobadas**, ninguna fallida u omitida. Para la ejecución más reciente y sus casos adicionales, véase la sección final.

Los cinco scripts anteriores siguen intactos y se ejecutaron por separado, no se contabilizan como pruebas PHPUnit:

| Script | Resultado |
|---|---:|
| [Administración de usuarios](../../test/backend/test_unit_user_administration.php) | 48 comprobaciones aprobadas |
| [Administración de permisos](../../test/backend/test_unit_permission_administration.php) | 29 comprobaciones aprobadas |
| [Servicio de permisos](../../test/backend/test_unit_permission_service.php) | 14 comprobaciones aprobadas |
| [Acceso a módulos](../../test/backend/test_unit_module_access.php) | 139 comprobaciones aprobadas |
| [Vistas administrativas](../../test/backend/test_unit_admin_views.php) | 10 comprobaciones aprobadas |

Total independiente: 240 comprobaciones aprobadas. Por ejemplo, cada script se ejecuta mediante `& C:\xampp\php\php.exe test\backend\test_unit_permission_service.php`.

## Código y diseño de cada prueba nueva

Los enlaces **Código** apuntan al código de producción completo; **Prueba** apunta al código ejecutado, incluidos dobles y aserciones en el mismo archivo. No se modificó el código de producción. En cada fila: A = Arrange (preparación), B = Act (ejecución), C = Assert (comprobación).

### Evaluación de permisos y acceso

| Función y código desarrollado | Explicación y casos | Código de pruebas y AAA |
|---|---|---|
| [`PermissionService::allows`](../../app/Services/PermissionService.php#L54) | Valida entradas y decide según usuario y módulo activos, raíz, excepción, rol y denegación. Casos: usuario inexistente, sin permiso, rol, permitir, denegar, raíz, raíz inactivo, módulo inactivo y acción antigua inválida. | [Pruebas](../../test/phpunit/PermissionServiceTest.php#L23): A configura contexto y módulo; B invoca `allows`; C compara la decisión o excepción. |
| [`PermissionService::allowsReading`](../../app/Services/PermissionService.php#L88) | Cualquier acción concedida permite lectura operativa, sin conceder otras escrituras. Se comprueba cada escritura. | [Prueba](../../test/phpunit/PermissionServiceTest.php#L48): A concede una acción; B consulta lectura y cada acción; C verifica lectura y exclusividad. |
| [`PermissionService::permissionMatrixForUser`](../../app/Services/PermissionService.php#L99) | Construye la matriz efectiva de cuatro acciones. Caso: consultar heredado y denegado individualmente. | [Prueba](../../test/phpunit/PermissionServiceTest.php#L66): A prepara herencia y denegación; B obtiene matriz; C comprueba acciones y celdas efectivas. |
| [`ModuleAccessService::allowsRoute`](../../app/Services/ModuleAccessService.php#L37), [`allowsReadingRoute`](../../app/Services/ModuleAccessService.php#L47) y [`requiredPostAction`](../../app/Services/ModuleAccessService.php#L80) | Resuelven la autorización de ruta, lectura operativa y acción requerida para POST. Casos: las 16 combinaciones de permisos de Productos y sus operaciones crear, actualizar y eliminar. | [Prueba](../../test/phpunit/ModuleAccessServiceTest.php#L18): A genera permisos por máscara; B consulta acceso y acción POST; C compara lectura y cada escritura con su bit correspondiente. No se envían solicitudes HTTP. |

### Administración de usuarios

| Función y código desarrollado | Explicación y casos | Código de pruebas y AAA |
|---|---|---|
| [`createUser`](../../app/Services/UserAdministrationService.php#L69) | Valida datos, requiere Agregar, crea con hash y audita. Caso: alta válida con datos ficticios. | [Prueba](../../test/phpunit/UserAdministrationServiceTest.php#L52): A prepara rol y expectativas; B crea; C verifica ID, acción requerida, hash y auditoría simulados. |
| [`changeRole`](../../app/Services/UserAdministrationService.php#L167) | Cambia y audita el rol, protege a Raíz y exige Modificar. Casos: cambio válido, cuenta raíz y falta de permiso. | [Cambio válido](../../test/phpunit/UserAdministrationServiceTest.php#L63), [protección](../../test/phpunit/UserAdministrationServiceTest.php#L72), [denegación](../../test/phpunit/UserAdministrationServiceTest.php#L118): A prepara usuario y autorización; B cambia rol; C comprueba acción requerida, escritura y auditoría o excepción sin escritura. |
| [`setActive`](../../app/Services/UserAdministrationService.php#L243) | Cambia y audita la activación; protege Raíz y valida sesión. Casos: desactivar usuario normal, objetivo raíz y sesión vencida. | [Pruebas](../../test/phpunit/UserAdministrationServiceTest.php#L81): A configura actor y objetivo; B solicita desactivación; C comprueba escritura/auditoría o rechazo sin escritura. |
| [`listUsers`](../../app/Services/UserAdministrationService.php#L43) | Exige actor activo y lectura. Caso probado: actor inactivo. | [Prueba](../../test/phpunit/UserAdministrationServiceTest.php#L96): A desactiva al actor ficticio; B solicita lista; C espera excepción y ninguna consulta a `listAll`. |
| [`modifyUser`](../../app/Services/UserAdministrationService.php#L116) | Solicita contraseña actual al modificar el propio perfil. Caso: cambio propio sin contraseña. | [Prueba](../../test/phpunit/UserAdministrationServiceTest.php#L111): A prepara actor; B cambia su nombre; C espera excepción y ninguna actualización. |
| [`changePassword`](../../app/Services/UserAdministrationService.php#L208) | Valida y almacena hash, y audita. Caso: cambio de contraseña de otra cuenta ficticia. | [Prueba](../../test/phpunit/UserAdministrationServiceTest.php#L126): A prepara expectativas; B cambia contraseña; C verifica hash y auditoría simulados. |

### Administración de roles y excepciones

| Función y código desarrollado | Explicación y casos | Código de pruebas y AAA |
|---|---|---|
| [`roleMatrix`](../../app/Services/PermissionAdministrationService.php#L71) | Presenta herencia por rol y las cuatro acciones. Caso: Ventas consulta Productos en un repositorio simulado. | [Prueba](../../test/phpunit/PermissionAdministrationServiceTest.php#L54): A define concesiones ficticias; B solicita matriz; C verifica columnas y valores. No verifica la matriz almacenada en MariaDB. |
| [`userPermissionDetails`](../../app/Services/PermissionAdministrationService.php#L130) | Distingue herencia, excepción y permiso efectivo. Caso: Consultar heredado pero denegado. | [Prueba](../../test/phpunit/PermissionAdministrationServiceTest.php#L143): A configura las tres fuentes; B obtiene detalle; C verifica sus valores separados. |
| [`setUserException`](../../app/Services/PermissionAdministrationService.php#L231) | Crea, modifica o conserva excepción; registra cambios y protege Raíz. Casos: crear, cambiar efecto, efecto idéntico, objetivo raíz y falta de Modificar. | [Pruebas](../../test/phpunit/PermissionAdministrationServiceTest.php#L69): A configura excepción y objetivo; B solicita cambio; C verifica acción requerida, resultado, escritura/auditoría o rechazo. |
| [`removeUserException`](../../app/Services/PermissionAdministrationService.php#L301) | Elimina una excepción existente para recuperar la herencia; no escribe si no existe. | [Pruebas](../../test/phpunit/PermissionAdministrationServiceTest.php#L95): A prepara presencia o ausencia; B elimina; C verifica resultado, escritura y auditoría o ausencia de escritura. |
| [`setUserExceptions`](../../app/Services/PermissionAdministrationService.php#L196) | Valida varias acciones y aplica cada una. Casos: duplicados rechazados y dos acciones distintas. | [Pruebas](../../test/phpunit/PermissionAdministrationServiceTest.php#L126): A prepara acciones; B solicita cambios; C comprueba rechazo o dos resultados y llamadas de auditoría. La atomicidad real requiere prueba de integración. |

### Vista y confirmaciones

| Código desarrollado | Explicación y casos | Código de pruebas y AAA |
|---|---|---|
| [Vista de Usuarios](../../app/Views/users.php) | No es una función pública: se renderiza con un objetivo Raíz. Comprueba que no se exponga el hash ni se ofrezcan cambio de rol o desactivación, y que exista CSRF. | [Prueba](../../test/phpunit/AdminViewsTest.php#L7): A prepara variables ficticias; B incluye la vista en un búfer; C inspecciona el HTML. |
| [Manejador real de `submit`](../../assets/js/app.js#L157) | Confirma cambios de rol, activación/desactivación y guardar/retirar excepciones. Cada uno se prueba aceptando y cancelando; también se prueba una cancelación previa. | [Pruebas Vitest](../../test/frontend/confirmaciones.test.js#L12): A crea formulario jsdom y simula `confirm`; B ejecuta `app.js` y despacha `submit`; C comprueba mensaje, cancelación y estado del botón. Los formularios son simulados; sus mensajes y atributos corresponden a las vistas. |

Ejemplo de código de producción para lectura operativa:

```php
foreach (self::ACTIONS as $action) {
    if ($this->allows($userId, $moduleCode, $action)) {
        return true;
    }
}
```

Fragmento de la prueba correspondiente:

```php
self::assertTrue($service->allowsReading(1, 'productos'));
foreach (PermissionService::ACTIONS as $candidate) {
    self::assertSame($candidate === $action, $service->allows(1, 'productos', $candidate));
}
```

Las referencias de cada fila incluyen el código completo y actualizado, evitando copiar implementaciones que podrían quedar desfasadas.

## Pendientes y límites

- Los scripts antiguos cubren casos adicionales a los portados como pruebas PHPUnit individuales; no se presenta su ejecución agregada como una prueba unitaria por caso.
- Persistencia, reversión transaccional, matriz real y solicitudes autenticadas requieren pruebas de integración aisladas y no se verificaron en esta ejecución.
- Las suites se limitan a los módulos solicitados y sus componentes de acceso y vista; no representan una regresión completa del sistema comercial.

## Ampliación: límites de Usuarios y selección de Permisos

### Ejecución y evidencia

En esta ampliación se añadieron 28 casos PHPUnit, contando individualmente los datos de cada proveedor, y dos casos Vitest. Las 68 pruebas PHPUnit y 17 pruebas Vitest restantes ya existían.

```powershell
& C:\xampp\php\php.exe vendor\phpunit\phpunit\phpunit --configuration phpunit.xml --do-not-cache-result
& C:\xampp\php\php.exe vendor\phpunit\phpunit\phpunit --configuration phpunit.xml --do-not-cache-result --testdox --filter 'UserInputValidatorTest|AuthenticationServiceTest|testRejectsMalformedActionsBeforeAnyExceptionIsCreated'
& .\node_modules\.bin\vitest.cmd run --reporter=verbose
```

Resultados reales de esta ejecución:

| Ejecución | Aprobadas | Fallidas | Omitidas | Evidencia |
|---|---:|---:|---:|---|
| PHPUnit completo | 96 | 0 | 0 | `OK (96 tests, 390 assertions)` |
| PHPUnit, casos nuevos | 28 | 0 | 0 | `OK (28 tests, 40 assertions)`; `--testdox` identifica cada conjunto de datos |
| Vitest completo | 19 | 0 | 0 | `Test Files  2 passed (2)` y `Tests  19 passed (19)`; el reporte verbose identifica cada caso |

El subconjunto PHPUnit está incluido en el total y no debe sumarse otra vez. Las contraseñas válidas prueban que la función termina sin lanzar una excepción; por ello usan `expectNotToPerformAssertions()` y no añaden aserciones artificiales. También pasaron `php -l` en los tres archivos PHP de pruebas nuevos o modificados y `node --check` en el archivo Vitest.

Extractos de salida observada, útiles para el informe; los comandos anteriores permiten reproducir el detalle:

```text
✔ Rejects malformed actions before any exception is created with data set "sin acciones"
✔ Rejects malformed actions before any exception is created with data set "accion no textual"
OK (28 tests, 40 assertions)
OK (96 tests, 390 assertions)
✓ test/frontend/permisos.test.js > administración visual de permisos > mantiene el módulo y los cambios si se cancela el descarte
✓ test/frontend/permisos.test.js > administración visual de permisos > deshabilita una acción sin datos y la recupera al volver a un módulo válido
Tests  19 passed (19)
```

Se ejecutaron por separado siete scripts preexistentes con `& C:\xampp\php\php.exe test\backend\<nombre>.php`: `test_unit_authentication.php` (23 comprobaciones), `test_unit_user_administration.php` (48), `test_unit_permission_service.php` (14), `test_unit_permission_administration.php` (141), `test_unit_module_access.php` (154), `test_unit_admin_views.php` (10) y `test_unit_permission_views.php` (8). Resultado: **398 comprobaciones aprobadas**, fuera de los conteos de PHPUnit y Vitest. Autenticación utiliza un archivo temporal propio para el limitador y lo elimina al terminar; no utiliza la base de datos.

Las siguientes tablas documentan **cada ejecución nueva**. En cada grupo, el código de prueba enlazado incluye el código completo ejecutable, proveedores, preparación y aserciones; los fragmentos de producción reproducen el código real pertinente. A = preparación, B = ejecución y C = verificación. Todos los resultados de las filas fueron **aprobados** en los comandos anteriores.

### Usuarios: validación de entradas

Código evaluado: [`UserInputValidator`](../../app/Services/UserInputValidator.php). Las longitudes de nombres se cuentan por caracteres Unicode; la contraseña tiene mínimo de caracteres y máximo de bytes. `characterLength` rechaza UTF-8 inválido.

```php
$username = trim($username);
$length = self::characterLength($username);
if ($length < 1 || $length > 80 || self::containsAsciiControl($username)) {
    throw new InvalidArgumentException('El nombre de usuario debe tener entre 1 y 80 caracteres válidos.');
}
```

La función `name` aplica la misma lógica con máximo 150. Para contraseñas:

```php
$length = self::characterLength($password);
if ($length < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    throw new InvalidArgumentException(
        'La contraseña debe tener al menos 12 caracteres, no exceder 72 bytes y no incluir bytes nulos.'
    );
}
if (!hash_equals($password, $confirmation)) {
    throw new InvalidArgumentException('La confirmación de contraseña no coincide.');
}
```

Código completo de los casos y datos: [`UserInputValidatorTest.php`](../../test/phpunit/UserInputValidatorTest.php). Por ejemplo, el cuerpo de los casos de contraseñas inválidas ejecuta la función real y espera la excepción:

```php
$this->expectException(InvalidArgumentException::class);
UserInputValidator::password($password, $confirmation);
```

| Nombre y objetivo | A: preparación | B: ejecución | C: resultado esperado y observado |
|---|---|---|---|
| `testAcceptsAndNormalizesUsernames`, espacios exteriores: normalizar | ` usuario ` | `username` | Devuelve `usuario`. |
| El mismo, 80 caracteres Unicode: aceptar máximo | 80 letras `ñ` | `username` | Devuelve las 80 letras intactas. |
| `testRejectsInvalidUsernames`, vacío: evitar usuario vacío | Solo espacios | `username` | Lanza `InvalidArgumentException`. |
| El mismo, 81 caracteres: exceder máximo | 81 letras `u` | `username` | Lanza `InvalidArgumentException`. |
| El mismo, control interior: rechazar control | Usuario con tabulador interior | `username` | Lanza `InvalidArgumentException`. |
| El mismo, UTF-8 inválido: rechazar entrada malformada | Usuario con byte `FF` | `username` | Lanza `InvalidArgumentException`. |
| `testAcceptsAndNormalizesNameAtMaximumLength`: aceptar máximo y recortar | 150 letras `ñ` rodeadas de espacios | `name` | Devuelve las 150 letras sin espacios. |
| `testRejectsInvalidNames`, vacío: evitar nombre vacío | Solo espacios | `name` | Lanza `InvalidArgumentException`. |
| El mismo, 151 caracteres: exceder máximo | 151 letras `n` | `name` | Lanza `InvalidArgumentException`. |
| El mismo, control interior: rechazar control | Nombre con salto de línea interior | `name` | Lanza `InvalidArgumentException`. |
| `testAcceptsPasswordsAtBoundaries`, mínimo: aceptar límite inferior | 12 letras ASCII y confirmación idéntica | `password` | Termina sin excepción. |
| El mismo, máximo ASCII: aceptar 72 bytes | 72 letras ASCII y confirmación idéntica | `password` | Termina sin excepción. |
| El mismo, máximo Unicode: distinguir caracteres y bytes | 36 letras `ñ`, 72 bytes, y confirmación idéntica | `password` | Termina sin excepción. |
| `testRejectsInvalidPasswords`, 11 caracteres: rechazar longitud insuficiente | 11 letras ASCII y confirmación idéntica | `password` | Lanza `InvalidArgumentException`. |
| El mismo, 73 bytes ASCII: exceder máximo | 73 letras ASCII y confirmación idéntica | `password` | Lanza `InvalidArgumentException`. |
| El mismo, 74 bytes Unicode: exceder máximo por bytes | 37 letras `ñ` y confirmación idéntica | `password` | Lanza `InvalidArgumentException`. |
| El mismo, byte nulo: rechazar byte prohibido | 12 letras seguidas de byte nulo y confirmación idéntica | `password` | Lanza `InvalidArgumentException`. |
| El mismo, confirmación distinta: impedir error de confirmación | 12 letras `a` y 12 letras `b` | `password` | Lanza `InvalidArgumentException`. |
| El mismo, UTF-8 inválido: rechazar entrada malformada | 12 letras seguidas del byte `FF` y confirmación idéntica | `password` | Lanza `InvalidArgumentException`. |

### Usuarios: autenticación

Código evaluado: [`AuthenticationService::authenticate`](../../app/Services/AuthenticationService.php). Antes de consultar al repositorio comprueba el nombre; después de validar la contraseña exige identificador y versión de sesión válidos.

```php
$user = $validUsername
    ? $this->users->findForAuthenticationByUsername($username)
    : null;
```

```php
$sessionVersion = filter_var($user['version_sesion'] ?? null, FILTER_VALIDATE_INT);
if ($accountId === null || $sessionVersion === false || $sessionVersion < 1) {
    return null;
}
```

Código completo de pruebas y datos: [`AuthenticationServiceTest.php`](../../test/phpunit/AuthenticationServiceTest.php). Por ejemplo:

```php
$users = $this->createMock(UserRepository::class);
$users->expects(self::never())->method('findForAuthenticationByUsername');
self::assertNull((new AuthenticationService($users))->authenticate($username, 'clave-ficticia'));
```

| Nombre y objetivo | A: preparación | B: ejecución | C: resultado esperado y observado |
|---|---|---|---|
| `testAuthenticatesAtUsernameAndPasswordLimits`: aceptar límites y recortar | Repositorio simulado con ID 7, versión 4 y hash de contraseña de 72 bytes; usuario de 80 caracteres con espacios exteriores | `authenticate` con esos datos | Consulta una vez con el nombre recortado y devuelve ID 7 y versión 4. |
| `testRejectsMalformedUsernameWithoutLookup`, 81 caracteres: rechazar exceso | Nombre de 81 letras y repositorio simulado | `authenticate` | Devuelve `null` y no consulta. |
| El mismo, control interior: rechazar control | Usuario con tabulador interior y repositorio simulado | `authenticate` | Devuelve `null` y no consulta. |
| El mismo, UTF-8 inválido: rechazar texto malformado | Usuario con byte `FF` y repositorio simulado | `authenticate` | Devuelve `null` y no consulta. |
| `testRejectsInvalidIdentityEvenWithCorrectPassword`, ID cero: rechazar identidad inválida | Repositorio simulado con contraseña correcta, ID 0 y versión 4 | `authenticate` | Consulta una vez y devuelve `null`. |
| El mismo, versión cero: rechazar sesión inválida | Contraseña correcta, ID 7 y versión 0 | `authenticate` | Consulta una vez y devuelve `null`. |
| El mismo, versión no numérica: rechazar sesión malformada | Contraseña correcta, ID 7 y versión `invalida` | `authenticate` | Consulta una vez y devuelve `null`. |

### Permisos: validación de acciones

Código evaluado: [`PermissionAdministrationService::setUserExceptions`](../../app/Services/PermissionAdministrationService.php). Valida toda la lista antes de intentar guardar; este grupo no modifica la matriz de roles.

```php
if ($actions === []) {
    throw new InvalidArgumentException('Selecciona al menos una acción.');
}
foreach ($actions as $action) {
    if (!is_string($action)) {
        throw new InvalidArgumentException('La acción de permiso no es válida.');
    }
    $this->assertAction($action);
}
```

Código completo con `setUp` y proveedores: [`PermissionAdministrationServiceTest.php`](../../test/phpunit/PermissionAdministrationServiceTest.php). El caso ejecutado es:

```php
$this->permissions->expects(self::never())->method('createUserException');
$this->audit->expects(self::never())->method('recordPermissionExceptionChanged');
$this->expectException(InvalidArgumentException::class);
$this->service->setUserExceptions(1, 2, 'productos', $actions, 'permitir', 2);
```

| Nombre y objetivo | A: preparación | B: ejecución | C: resultado esperado y observado |
|---|---|---|---|
| `testRejectsMalformedActionsBeforeAnyExceptionIsCreated`, sin acciones: impedir solicitud vacía | Servicio real con dobles y lista vacía | `setUserExceptions` | Lanza `InvalidArgumentException`; no llama a crear excepción ni a auditar. |
| El mismo, acción no textual: impedir lote parcialmente inválido | Mismos dobles y lista `['consultar', 42]` | `setUserExceptions` | Lanza `InvalidArgumentException`; no llama a crear excepción ni a auditar. |

### Permisos: comportamiento del selector

Código evaluado: [`permissions.js`](../../assets/js/permissions.js). El cambio de módulo pregunta si hay cambios pendientes; `showModule` deshabilita acciones sin datos y actualiza campos y controles al volver a un módulo disponible.

```js
if (!confirmDiscard()) {
    moduleSelect.value = currentModule;
    return;
}
currentModule = moduleSelect.value;
showModule(currentModule);
```

```js
checkbox.disabled = !save || !data;
origin.textContent = data
    ? `Heredado: ${data.heredado ? 'permitir' : 'denegar'}; excepción: ${data.excepcion || 'ninguna'}`
    : 'Sin información disponible';
```

Código completo de preparación de jsdom y ambas pruebas: [`permisos.test.js`](../../test/frontend/permisos.test.js). Por ejemplo, la acción y las comprobaciones principales del descarte son:

```js
selector.value = 'clientes';
selector.dispatchEvent(new dom.window.Event('change'));
expect(selector.value).toBe('productos');
expect(checkbox.checked).toBe(true);
expect(document.querySelector('[data-selected-module]').value).toBe('productos');
expect(document.querySelector('[data-permission-action="consultar"] [data-permission-module-value]').value).toBe('productos');
```

| Nombre y objetivo | A: preparación | B: ejecución | C: resultado esperado y observado |
|---|---|---|---|
| `mantiene el módulo y los cambios si se cancela el descarte`: preservar edición | DOM ficticio en Productos, casilla Consultar cambiada y confirmación que devuelve `false` | Cambiar selector a Clientes | Quedan Productos, casilla marcada y campos de módulo consultados con valor Productos. |
| `deshabilita una acción sin datos y la recupera al volver a un módulo válido`: evitar operar con datos ausentes | DOM ficticio sin datos de Consultar en Clientes | Seleccionar Clientes y luego Productos | En Clientes se deshabilitan casilla y botón, se oculta Restaurar y se muestra el mensaje de ausencia; al regresar se habilitan y se muestra Restaurar. |

### Limitaciones de esta ampliación

Las pruebas usan mocks y jsdom. No prueban la persistencia ni el rollback real en MySQL, las sesiones completas, solicitudes HTTP, el navegador real o el hosting. Las comprobaciones de excepciones, herencia, autorización y protección de Raíz ya estaban cubiertas por las suites preexistentes con dobles; las pruebas nuevas no sustituyen esas verificaciones ni prueban despliegue. No se modificó lógica funcional ni se accedió a una base de datos.
