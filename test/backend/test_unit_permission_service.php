<?php

use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Services\PermissionService;

require __DIR__ . '/../../app/Repositories/ModuleRepository.php';
require __DIR__ . '/../../app/Repositories/PermissionRepository.php';
require __DIR__ . '/../../app/Services/PermissionService.php';

class FakePermissionRepository extends PermissionRepository
{
    private array $contexts;
    public int $contextLookups = 0;

    public function __construct(array $contexts)
    {
        $this->contexts = $contexts;
    }

    public function findUserPermissionContext(int $userId): ?array
    {
        $this->contextLookups++;

        return $this->contexts[$userId] ?? null;
    }
}

class FakeModuleRepository extends ModuleRepository
{
    private array $modules;

    public function __construct(array $modules)
    {
        $this->modules = $modules;
    }

    public function findByCode(string $code): ?array
    {
        return $this->modules[$code] ?? null;
    }
}

$tests = 0;
$assert = static function (bool $condition, string $message) use (&$tests): void {
    $tests++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$moduleCodes = [
    'productos',
    'ubicaciones',
    'clientes',
    'metodos_pago',
    'ventas',
    'historial_ventas',
    'precios',
    'historial_precios',
    'usuarios',
    'roles_permisos',
];
$activeModules = [];
foreach ($moduleCodes as $index => $code) {
    $activeModules[$code] = [
        'id' => $index + 1,
        'codigo' => $code,
        'activo' => 1,
    ];
}

$buildService = static function (array $context, array $modules = []) use ($activeModules): array {
    $permissionRepository = new FakePermissionRepository([1 => $context]);
    $moduleRepository = new FakeModuleRepository($modules ?: $activeModules);

    return [
        new PermissionService($permissionRepository, $moduleRepository),
        $permissionRepository,
    ];
};

// Arrange
$externalRootContext = [
    'activo' => true,
    'es_administrador_raiz' => true,
    'permisos_rol' => [],
    'excepciones' => [],
];
$normalUser = [
    'activo' => true,
    'es_administrador_raiz' => false,
    'permisos_rol' => [],
    'excepciones' => [],
];
[$normalService] = $buildService($normalUser);

function testEvaluadorInternoNoEsPublico(callable $assert): void
{
    // Arrange
    $method = new ReflectionMethod(PermissionService::class, 'resolveRoleAndException');

    // Act
    $resolverIsPublic = $method->isPublic();

    // Assert
    $assert(
        !$resolverIsPublic,
        'El evaluador interno no debe ser público.'
    );
}

function testInterfazNoAceptaContextoExterno(callable $assert): void
{
    // Arrange
    $method = new ReflectionMethod(PermissionService::class, 'allows');

    // Act
    $allowsParameterCount = $method->getNumberOfParameters();

    // Assert
    $assert(
        $allowsParameterCount === 3,
        'La interfaz pública no debe aceptar un contexto de permisos del llamador.'
    );
}

function testUsuarioNormalNoRecibePrivilegiosExternos(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $normalUserCanRead = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        !$normalUserCanRead,
        'Un contexto externo con marca raíz no debe conceder permisos al usuario almacenado como no raíz.'
    );
}

testEvaluadorInternoNoEsPublico($assert);
testInterfazNoAceptaContextoExterno($assert);
testUsuarioNormalNoRecibePrivilegiosExternos($normalService, $assert);

// Arrange
$activeRootContext = $externalRootContext;
$activeRootContext['excepciones'] = [
    ['modulo' => 'roles_permisos', 'accion' => 'eliminar', 'efecto' => 'denegar'],
];
[$activeRootService, $activeRootRepository] = $buildService($activeRootContext);

function testRaizActivoPrevaleceSobreExcepcion(
    PermissionService $service,
    FakePermissionRepository $repository,
    callable $assert
): void {
    // Arrange
    $userId = 1;

    // Act
    $activeRootCanDelete = $service->allows($userId, 'roles_permisos', 'eliminar');

    // Assert
    $assert(
        $activeRootCanDelete,
        'Un Administrador Raíz activo debe prevalecer sobre excepciones DENEGAR a través de la interfaz segura.'
    );
    $assert(
        $repository->contextLookups === 1,
        'El estado raíz debe obtenerse desde el repositorio para cada comprobación.'
    );
}

testRaizActivoPrevaleceSobreExcepcion($activeRootService, $activeRootRepository, $assert);

// Arrange
$inactiveRootContext = $externalRootContext;
$inactiveRootContext['activo'] = false;
[$inactiveRootService] = $buildService($inactiveRootContext);

function testRaizInactivoNoObtieneAcceso(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $inactiveRootCanRead = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        !$inactiveRootCanRead,
        'Un Administrador Raíz inactivo no debe obtener acceso.'
    );
}

testRaizInactivoNoObtieneAcceso($inactiveRootService, $assert);

// Arrange
$deniedExceptionContext = [
    'activo' => true,
    'es_administrador_raiz' => false,
    'permisos_rol' => [
        ['modulo' => 'productos', 'accion' => 'consultar'],
    ],
    'excepciones' => [
        ['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'denegar'],
    ],
];
[$deniedExceptionService] = $buildService($deniedExceptionContext);

function testExcepcionDenegadaPrevalece(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $deniedExceptionCanRead = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        !$deniedExceptionCanRead,
        'La excepción DENEGAR debe prevalecer sobre el permiso heredado.'
    );
}

testExcepcionDenegadaPrevalece($deniedExceptionService, $assert);

// Arrange
$allowedExceptionContext = [
    'activo' => true,
    'es_administrador_raiz' => false,
    'permisos_rol' => [],
    'excepciones' => [
        ['modulo' => 'ventas', 'accion' => 'agregar', 'efecto' => 'permitir'],
    ],
];
[$allowedExceptionService] = $buildService($allowedExceptionContext);

function testExcepcionPermitidaConcedeAccion(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $allowedExceptionCanAdd = $service->allows($userId, 'ventas', 'agregar');

    // Assert
    $assert(
        $allowedExceptionCanAdd,
        'La excepción PERMITIR debe conceder una acción no heredada.'
    );
}

testExcepcionPermitidaConcedeAccion($allowedExceptionService, $assert);

// Arrange
$readOnlyContext = [
    'activo' => true,
    'es_administrador_raiz' => false,
    'permisos_rol' => [
        ['modulo' => 'productos', 'accion' => 'consultar'],
    ],
    'excepciones' => [],
];
[$readOnlyService] = $buildService($readOnlyContext);

function testPermisoConsultarIndependiente(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $readOnlyCanRead = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        $readOnlyCanRead,
        'El permiso Consultar debe concederse de forma independiente.'
    );
}

function testConsultarNoConcedeAgregar(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $readOnlyCanAdd = $service->allows($userId, 'productos', 'agregar');

    // Assert
    $assert(
        !$readOnlyCanAdd,
        'Consultar no debe conceder permiso Agregar.'
    );
}

testPermisoConsultarIndependiente($readOnlyService, $assert);
testConsultarNoConcedeAgregar($readOnlyService, $assert);

// Arrange
$inactiveUserContext = $allowedExceptionContext;
$inactiveUserContext['activo'] = false;
[$inactiveUserService] = $buildService($inactiveUserContext);

function testUsuarioInactivoNoObtienePermisos(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $inactiveUserCanAdd = $service->allows($userId, 'ventas', 'agregar');

    // Assert
    $assert(
        !$inactiveUserCanAdd,
        'Un usuario inactivo no debe obtener permisos por rol ni por excepción.'
    );
}

testUsuarioInactivoNoObtienePermisos($inactiveUserService, $assert);

// Arrange
$inactiveModule = $activeModules;
$inactiveModule['productos']['activo'] = 0;
[$inactiveModuleService] = $buildService($readOnlyContext, $inactiveModule);

function testUsuarioNormalNoAccedeAModuloInactivo(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $normalUserCanReadInactiveModule = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        !$normalUserCanReadInactiveModule,
        'Un usuario normal no debe acceder a un módulo inactivo.'
    );
}

testUsuarioNormalNoAccedeAModuloInactivo($inactiveModuleService, $assert);
// Arrange
[$inactiveModuleRootService] = $buildService($activeRootContext, $inactiveModule);

function testRaizNoAccedeAModuloInactivo(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $rootCanReadInactiveModule = $service->allows($userId, 'productos', 'consultar');

    // Assert
    $assert(
        !$rootCanReadInactiveModule,
        'El estado inactivo del módulo debe denegar el acceso incluso al Administrador Raíz.'
    );
}

function testSinPermisosSeDeniegaAcceso(PermissionService $service, callable $assert): void
{
    // Arrange
    $userId = 1;

    // Act
    $normalUserCanDelete = $service->allows($userId, 'productos', 'eliminar');

    // Assert
    $assert(
        !$normalUserCanDelete,
        'La ausencia de permiso heredado o excepción debe denegar el acceso.'
    );
}

testRaizNoAccedeAModuloInactivo($inactiveModuleRootService, $assert);
testSinPermisosSeDeniegaAcceso($normalService, $assert);

echo "PermissionService: {$tests} comprobaciones OK." . PHP_EOL;
