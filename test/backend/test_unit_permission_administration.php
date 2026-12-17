<?php

use App\Repositories\AuditRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\PermissionAdministrationService;
use App\Services\PermissionService;

require __DIR__ . '/../../app/Repositories/AuditRepository.php';
require __DIR__ . '/../../app/Repositories/ModuleRepository.php';
require __DIR__ . '/../../app/Repositories/PermissionRepository.php';
require __DIR__ . '/../../app/Repositories/RoleRepository.php';
require __DIR__ . '/../../app/Repositories/UserRepository.php';
require __DIR__ . '/../../app/Services/PermissionService.php';
require __DIR__ . '/../../app/Services/PermissionAdministrationService.php';

class PermissionAdminTestUserRepository extends UserRepository
{
    public array $users;

    public function __construct(array $users)
    {
        $this->users = $users;
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function transaction(callable $operation): mixed
    {
        return $operation();
    }

    public function listAll(): array
    {
        return array_values($this->users);
    }

    public function findById(int $id): ?array
    {
        return $this->users[$id] ?? null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        return $this->findById($id);
    }
}

class PermissionAdminTestRoleRepository extends RoleRepository
{
    private array $roles = [
        ['id' => 1, 'codigo' => 'administrador', 'nombre' => 'Administrador'],
        ['id' => 2, 'codigo' => 'ventas', 'nombre' => 'Ventas'],
        ['id' => 3, 'codigo' => 'almacen', 'nombre' => 'Almacén'],
    ];

    public function __construct()
    {
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function listAll(): array
    {
        return $this->roles;
    }

    public function lockAdministratorRole(): array
    {
        return $this->roles[0];
    }
}

class PermissionAdminTestModuleRepository extends ModuleRepository
{
    public array $modules = [];

    public function __construct()
    {
        $codes = [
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
            'categorias',
            'marcas',
            'proveedores',
        ];
        foreach ($codes as $index => $code) {
            $this->modules[$code] = [
                'id' => $index + 1,
                'codigo' => $code,
                'nombre' => ucfirst(str_replace('_', ' ', $code)),
                'activo' => 1,
            ];
        }
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function listAll(): array
    {
        return array_values($this->modules);
    }

    public function findByCode(string $code): ?array
    {
        return $this->modules[$code] ?? null;
    }
}

class PermissionAdminTestPermissionRepository extends PermissionRepository
{
    private PermissionAdminTestModuleRepository $modules;
    private array $userContexts = [];
    public array $roleGrants = [];
    public array $exceptions = [];

    public function __construct(PermissionAdminTestModuleRepository $modules)
    {
        $this->modules = $modules;
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function setUserContexts(array $users): void
    {
        foreach ($users as $userId => $user) {
            $this->userContexts[$userId] = $user;
        }
    }

    public function listRoleGrants(int $roleId): array
    {
        return $this->roleGrants[$roleId] ?? [];
    }

    public function listUserExceptions(int $userId): array
    {
        $rows = [];
        foreach ($this->exceptions[$userId] ?? [] as $module => $actions) {
            foreach ($actions as $action => $effect) {
                $rows[] = ['modulo' => $module, 'accion' => $action, 'efecto' => $effect];
            }
        }

        return $rows;
    }

    public function findUserException(
        int $userId,
        int $moduleId,
        string $action,
        bool $lock = false
    ): ?array {
        $moduleCode = array_search($moduleId, array_column($this->modules->listAll(), 'id', 'codigo'), true);
        $effect = $this->exceptions[$userId][$moduleCode][$action] ?? null;

        return $effect === null ? null : ['efecto' => $effect];
    }

    public function createUserException(
        int $userId,
        int $moduleId,
        string $action,
        string $effect,
        int $actorId
    ): void {
        $moduleCode = $this->moduleCode($moduleId);
        $this->exceptions[$userId][$moduleCode][$action] = $effect;
    }

    public function updateUserException(
        int $userId,
        int $moduleId,
        string $action,
        string $effect,
        int $actorId
    ): void {
        $moduleCode = $this->moduleCode($moduleId);
        $this->exceptions[$userId][$moduleCode][$action] = $effect;
    }

    public function deleteUserException(int $userId, int $moduleId, string $action): void
    {
        $moduleCode = $this->moduleCode($moduleId);
        unset($this->exceptions[$userId][$moduleCode][$action]);
    }

    public function findUserPermissionContext(int $userId): ?array
    {
        $user = $this->userContexts[$userId] ?? null;
        if ($user === null) {
            return null;
        }

        return [
            'activo' => (int) $user['activo'] === 1,
            'es_administrador_raiz' => (int) $user['es_administrador_raiz'] === 1,
            'permisos_rol' => $this->listRoleGrants((int) $user['id_rol']),
            'excepciones' => $this->listUserExceptions($userId),
        ];
    }

    private function moduleCode(int $moduleId): string
    {
        foreach ($this->modules->listAll() as $module) {
            if ((int) $module['id'] === $moduleId) {
                return $module['codigo'];
            }
        }

        throw new RuntimeException('Módulo de prueba no encontrado.');
    }
}

class PermissionAdminTestAuditRepository extends AuditRepository
{
    public array $events = [];

    public function __construct()
    {
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function recordPermissionExceptionChanged(
        int $actorId,
        int $userId,
        string $moduleCode,
        string $action,
        string $operation,
        ?string $effect
    ): void {
        $this->events[] = compact(
            'actorId',
            'userId',
            'moduleCode',
            'action',
            'operation',
            'effect'
        );
    }
}

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$assertThrows = static function (string $exceptionClass, callable $operation, string $message) use ($assert): void {
    // Act
    $caught = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $caught = $exception;
    }

    // Assert
    if ($caught !== null) {
        $assert($caught instanceof $exceptionClass, $message . ': ' . $caught::class);
        return;
    }

    $assert(false, $message . ': no lanzó la excepción esperada.');
};

// Arrange
$users = new PermissionAdminTestUserRepository([
    1 => [
        'id' => 1,
        'nombre_usuario' => 'admin',
        'nombre' => 'Administradora',
        'id_rol' => 1,
        'rol' => 'administrador',
        'activo' => 1,
        'es_administrador_raiz' => 0,
        'version_sesion' => 1,
    ],
    2 => [
        'id' => 2,
        'nombre_usuario' => 'ventas',
        'nombre' => 'Ventas Uno',
        'id_rol' => 2,
        'rol' => 'ventas',
        'activo' => 1,
        'es_administrador_raiz' => 0,
        'version_sesion' => 1,
    ],
    3 => [
        'id' => 3,
        'nombre_usuario' => 'almacen',
        'nombre' => 'Almacén Uno',
        'id_rol' => 3,
        'rol' => 'almacen',
        'activo' => 1,
        'es_administrador_raiz' => 0,
        'version_sesion' => 1,
    ],
    4 => [
        'id' => 4,
        'nombre_usuario' => 'raiz',
        'nombre' => 'Administrador Raíz',
        'id_rol' => 1,
        'rol' => 'administrador',
        'activo' => 1,
        'es_administrador_raiz' => 1,
        'version_sesion' => 1,
    ],
]);
$roles = new PermissionAdminTestRoleRepository();
$modules = new PermissionAdminTestModuleRepository();
$permissions = new PermissionAdminTestPermissionRepository($modules);
$permissions->setUserContexts($users->users);
$audit = new PermissionAdminTestAuditRepository();

$permissions->roleGrants[1] = [
    ['modulo' => 'productos', 'accion' => 'consultar'],
    ['modulo' => 'roles_permisos', 'accion' => 'consultar'],
    ['modulo' => 'roles_permisos', 'accion' => 'modificar'],
];
$permissions->roleGrants[2] = [
    ['modulo' => 'productos', 'accion' => 'consultar'],
];
$permissions->roleGrants[3] = [
    ['modulo' => 'ubicaciones', 'accion' => 'consultar'],
    ['modulo' => 'ubicaciones', 'accion' => 'modificar'],
];
$permissions->exceptions[2] = [
    'productos' => ['consultar' => 'denegar'],
    'ubicaciones' => ['consultar' => 'permitir'],
];
$permissionService = new PermissionService($permissions, $modules);
$administration = new PermissionAdministrationService(
    $users,
    $roles,
    $modules,
    $permissions,
    $permissionService,
    $audit
);

// Act
$roleMatrix = $administration->roleMatrix(1, 1);

// Assert
$assert(
    count($roleMatrix['roles']) === 3
        && count($roleMatrix['modulos']) === 13
        && count($roleMatrix['acciones']) === 4,
    'La consulta de matriz debe limitarse a tres roles, trece módulos y cuatro acciones.'
);
$assert(
    $roleMatrix['permisos']['ventas']['productos']['consultar']
        && !$roleMatrix['permisos']['ventas']['productos']['modificar'],
    'La matriz consultada debe reflejar permisos heredados sin modificarlos.'
);
// Act
$actorCanReadUsers = $permissionService->allows(1, 'usuarios', 'consultar');
$listedUsers = !$actorCanReadUsers ? $administration->listUsers(1, 1) : [];

// Assert
$assert(
    !$actorCanReadUsers
        && count($listedUsers) === 4,
    'La selección de usuarios debe depender del permiso de roles, no del permiso de lectura de Usuarios.'
);
// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->listUsers(2, 1),
    'La selección de usuarios debe seguir exigiendo acceso de lectura a roles y permisos.'
);
// Arrange
$permissions->exceptions[2]['roles_permisos']['modificar'] = 'permitir';

// Act
$exceptionAllowsModification = $permissionService->allows(2, 'roles_permisos', 'modificar');

// Assert
$assert(
    $exceptionAllowsModification,
    'La excepción individual debe reflejarse en la matriz efectiva de permisos.'
);
// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->setUserException(2, 3, 'productos', 'consultar', 'permitir', 1),
    'Una excepción no debe omitir la restricción de rol para administrar permisos.'
);
unset($permissions->exceptions[2]['roles_permisos']);

// Act
$details = $administration->userPermissionDetails(1, 2, 1);

// Assert
$assert(
    $details['filas'][0]['heredado']
        && $details['filas'][0]['excepcion'] === 'denegar'
        && !$details['filas'][0]['efectivo'],
    'La excepción DENEGAR debe mostrarse y prevalecer sobre el permiso heredado.'
);
$assert(
    $details['filas'][4]['excepcion'] === 'permitir'
        && $details['filas'][4]['efectivo'],
    'La excepción PERMITIR debe conceder una acción no heredada.'
);

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->roleMatrix(1, 2),
    'La consulta de matriz debe rechazar una versión de sesión obsoleta.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->userPermissionDetails(1, 2, 2),
    'La consulta de permisos de usuario debe rechazar una versión de sesión obsoleta.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->setUserException(
        1,
        2,
        'productos',
        'consultar',
        'denegar',
        2
    ),
    'La mutación debe rechazar una versión de sesión obsoleta dentro de la transacción.'
);

// Act
$modifiedException = $administration->setUserException(1, 2, 'productos', 'consultar', 'permitir', 1);

// Assert
$assert(
    $modifiedException === 'modificada',
    'Debe poder cambiarse una excepción existente.'
);
// Act
$details = $administration->userPermissionDetails(1, 2, 1);

// Assert
$assert(
    $details['filas'][0]['efectivo'],
    'La matriz efectiva debe reflejar el cambio a PERMITIR.'
);
// Act
$removedException = $administration->removeUserException(1, 2, 'productos', 'consultar', 1);

// Assert
$assert(
    $removedException,
    'Debe poder eliminarse una excepción existente.'
);
// Act
$details = $administration->userPermissionDetails(1, 2, 1);

// Assert
$assert(
    $details['filas'][0]['excepcion'] === null && $details['filas'][0]['efectivo'],
    'Al eliminar la excepción debe restaurarse el permiso heredado.'
);
// Act
$createdException = $administration->setUserException(1, 2, 'productos', 'modificar', 'permitir', 1);
$createdExceptionRemoved = $createdException === 'creada'
    && $administration->removeUserException(1, 2, 'productos', 'modificar', 1);

// Assert
$assert(
    $createdException === 'creada'
        && $createdExceptionRemoved,
    'Deben crearse y eliminarse excepciones individuales no heredadas.'
);
// Act
$removedMissingException = $administration->removeUserException(1, 2, 'productos', 'modificar', 1);

// Assert
$assert(
    !$removedMissingException,
    'Eliminar una excepción inexistente debe ser una operación segura sin cambios.'
);
$assert(
    count($audit->events) === 4
        && $audit->events[0]['operation'] === 'modificada'
        && $audit->events[1]['operation'] === 'eliminada'
        && $audit->events[2]['operation'] === 'creada'
        && $audit->events[3]['operation'] === 'eliminada',
    'Cada cambio efectivo de excepción debe dejar registro de auditoría.'
);

// Act
$changes = $administration->setUserExceptions(
    1, 2, 'productos', ['agregar', 'eliminar'], 'permitir', 1
);
$selectedAddAllowed = $changes === ['agregar' => 'creada', 'eliminar' => 'creada']
    && $permissionService->allows(2, 'productos', 'agregar');
$selectedDeleteAllowed = $selectedAddAllowed && $permissionService->allows(2, 'productos', 'eliminar');
$unselectedModificationDenied = $selectedDeleteAllowed && !$permissionService->allows(2, 'productos', 'modificar');

// Assert
$assert(
    $changes === ['agregar' => 'creada', 'eliminar' => 'creada']
        && $selectedAddAllowed
        && $selectedDeleteAllowed
        && $unselectedModificationDenied,
    'Las casillas seleccionadas deben guardar solo las acciones elegidas.'
);
// Act y Assert
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $administration->setUserExceptions(
        1, 2, 'productos', ['modificar', 'accion_invalida'], 'permitir', 1
    ),
    'Una selección inválida debe rechazarse antes de guardar excepciones.'
);
// Act
$invalidSelectionAllowedModification = $permissionService->allows(2, 'productos', 'modificar');

// Assert
$assert(
    !$invalidSelectionAllowedModification,
    'La selección inválida no debe conceder la acción válida.'
);
// Arrange
$administration->setUserException(1, 2, 'productos', 'consultar', 'denegar', 1);
$users->users[2]['id_rol'] = 3;
$permissions->roleGrants[3][] = ['modulo' => 'productos', 'accion' => 'consultar'];
$permissions->setUserContexts($users->users);

// Act
$allowedAfterRoleChange = $permissionService->allows(2, 'productos', 'consultar');
$readingAllowedAfterRoleChange = !$allowedAfterRoleChange && $permissionService->allowsReading(2, 'productos');

// Assert
$assert(
    !$allowedAfterRoleChange
        && $readingAllowedAfterRoleChange,
    'Tras cambiar de rol se conserva la denegación y la escritura permite lectura operativa.'
);

// Act
$rootMatrix = $permissionService->permissionMatrixForUser(4);

// Assert
$assert(
    $rootMatrix['es_administrador_raiz']
        && $rootMatrix['permisos']['roles_permisos']['eliminar'],
    'El usuario raíz debe verse con acceso completo según el estado de base vigente.'
);
// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->setUserException(1, 4, 'productos', 'consultar', 'denegar', 1),
    'No se deben poder administrar excepciones de un Administrador Raíz.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->setUserException(2, 3, 'productos', 'consultar', 'permitir', 1),
    'Un usuario Ventas no debe administrar excepciones.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $administration->setUserException(3, 2, 'productos', 'consultar', 'permitir', 1),
    'Un usuario Almacén no debe administrar excepciones.'
);
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $administration->setUserException(1, 2, 'modulo_invalido', 'consultar', 'permitir', 1),
    'No deben aceptarse módulos personalizados.'
);
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $administration->setUserException(1, 2, 'productos', 'accion_invalida', 'permitir', 1),
    'No deben aceptarse acciones personalizadas.'
);
$assert(
    !str_contains(json_encode($audit->events, JSON_THROW_ON_ERROR), 'password'),
    'La auditoría de permisos no debe contener datos de autenticación.'
);

foreach (['categorias', 'marcas', 'proveedores'] as $catalogModule) {
    foreach (PermissionService::ACTIONS as $action) {
        // Arrange
        $permissions->roleGrants[1][] = ['modulo' => $catalogModule, 'accion' => $action];
        foreach ([2, 3] as $targetId) {
            // Act
            $defaultAllowed = $permissionService->allows($targetId, $catalogModule, $action);

            // Assert
            $assert(
                !$defaultAllowed,
                "La acción {$catalogModule}/{$action} debe denegarse por defecto."
            );
            // Act
            $administration->setUserException(4, $targetId, $catalogModule, $action, 'permitir', 1);
            $explicitlyAllowed = $permissionService->allows($targetId, $catalogModule, $action);
            $explicitlyAllowedReading = $explicitlyAllowed && $permissionService->allowsReading($targetId, $catalogModule);

            // Assert
            $assert(
                $explicitlyAllowed
                    && $explicitlyAllowedReading,
                "PERMITIR debe conceder {$catalogModule}/{$action} y lectura operativa."
            );
            // Act
            $administration->setUserException(4, $targetId, $catalogModule, $action, 'denegar', 1);
            $explicitlyDenied = $permissionService->allows($targetId, $catalogModule, $action);

            // Assert
            $assert(
                !$explicitlyDenied,
                "DENEGAR debe retirar {$catalogModule}/{$action}."
            );
            // Act
            $restoredException = $administration->removeUserException(4, $targetId, $catalogModule, $action, 1);
            $restoredAccessDenied = $restoredException && !$permissionService->allows($targetId, $catalogModule, $action);

            // Assert
            $assert(
                $restoredException
                    && $restoredAccessDenied,
                "Retirar la excepción debe restaurar la herencia denegada."
            );
        }
        // Act
        $adminAllowsCatalogAction = $permissionService->allows(1, $catalogModule, $action);

        // Assert
        $assert(
            $adminAllowsCatalogAction,
            "Administrador debe heredar {$catalogModule}/{$action}."
        );
    }
}
// Act
$catalogMatrix = $administration->roleMatrix(4, 1);
$catalogCodes = array_column($catalogMatrix['modulos'], 'codigo');
// Assert
$assert(
    count(array_intersect(['categorias', 'marcas', 'proveedores'], $catalogCodes)) === 3,
    'Los catálogos deben estar disponibles en la matriz que alimenta el selector.'
);
// Act
$administration->setUserException(4, 1, 'categorias', 'eliminar', 'denegar', 1);
$adminCanDeleteCategory = $permissionService->allows(1, 'categorias', 'eliminar');
$adminCanAddCategory = !$adminCanDeleteCategory && $permissionService->allows(1, 'categorias', 'agregar');

// Assert
$assert(
    !$adminCanDeleteCategory
        && $adminCanAddCategory,
    'La denegación individual debe prevalecer sobre la concesión del Administrador sin afectar otras acciones.'
);
// Act
$adminExceptionRemoved = $administration->removeUserException(4, 1, 'categorias', 'eliminar', 1);
$adminCanDeleteAfterRemoval = $adminExceptionRemoved && $permissionService->allows(1, 'categorias', 'eliminar');

// Assert
$assert(
    $adminExceptionRemoved
        && $adminCanDeleteAfterRemoval,
    'Retirar la excepción debe restaurar también una herencia permitida.'
);
// Act
$administration->setUserException(4, 2, 'marcas', 'agregar', 'permitir', 1);
$salesCanAddBrand = $permissionService->allows(2, 'marcas', 'agregar');
$warehouseCannotAddBrand = $salesCanAddBrand && !$permissionService->allows(3, 'marcas', 'agregar');
$salesCannotDeleteBrand = $warehouseCannotAddBrand && !$permissionService->allows(2, 'marcas', 'eliminar');

// Assert
$assert(
    $salesCanAddBrand
        && $warehouseCannotAddBrand
        && $salesCannotDeleteBrand,
    'La excepción debe afectar solo al usuario y la acción seleccionados.'
);
$administration->removeUserException(4, 2, 'marcas', 'agregar', 1);

echo "PermissionAdministrationService: {$assertions} comprobaciones OK." . PHP_EOL;
