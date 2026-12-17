<?php

use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Services\ModuleAccessService;
use App\Services\PermissionService;

require __DIR__ . '/../../app/Repositories/ModuleRepository.php';
require __DIR__ . '/../../app/Repositories/PermissionRepository.php';
require __DIR__ . '/../../app/Services/PermissionService.php';
require __DIR__ . '/../../app/Services/ModuleAccessService.php';

class ModuleAccessTestPermissionRepository extends PermissionRepository
{
    private array $contexts;

    public function __construct(array $contexts)
    {
        $this->contexts = $contexts;
    }

    public function findUserPermissionContext(int $userId): ?array
    {
        return $this->contexts[$userId] ?? null;
    }
}

class ModuleAccessTestModuleRepository extends ModuleRepository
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

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// Arrange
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
    'categorias',
    'marcas',
    'proveedores',
];
$modules = [];
foreach ($moduleCodes as $index => $code) {
    $modules[$code] = ['id' => $index + 1, 'codigo' => $code, 'activo' => 1];
}

$allGrants = [];
foreach ($moduleCodes as $module) {
    foreach (['consultar', 'agregar', 'modificar', 'eliminar'] as $action) {
        $allGrants[] = ['modulo' => $module, 'accion' => $action];
    }
}
$salesGrants = [];
foreach ([
    'productos' => ['consultar'],
    'clientes' => ['consultar', 'agregar'],
    'metodos_pago' => ['consultar', 'agregar'],
    'ventas' => ['consultar', 'agregar'],
    'historial_ventas' => ['consultar'],
    'precios' => ['consultar'],
    'historial_precios' => ['consultar'],
] as $module => $actions) {
    foreach ($actions as $action) {
        $salesGrants[] = ['modulo' => $module, 'accion' => $action];
    }
}
$warehouseGrants = [
    ['modulo' => 'productos', 'accion' => 'consultar'],
];
foreach (['consultar', 'agregar', 'modificar', 'eliminar'] as $action) {
    $warehouseGrants[] = ['modulo' => 'ubicaciones', 'accion' => $action];
}
$contexts = [
    1 => [
        'activo' => true,
        'es_administrador_raiz' => false,
        'permisos_rol' => $allGrants,
        'excepciones' => [],
    ],
    2 => [
        'activo' => true,
        'es_administrador_raiz' => false,
        'permisos_rol' => $salesGrants,
        'excepciones' => [],
    ],
    3 => [
        'activo' => true,
        'es_administrador_raiz' => false,
        'permisos_rol' => $warehouseGrants,
        'excepciones' => [],
    ],
    4 => [
        'activo' => true,
        'es_administrador_raiz' => true,
        'permisos_rol' => [],
        'excepciones' => [],
    ],
];
$permissionService = new PermissionService(
    new ModuleAccessTestPermissionRepository($contexts),
    new ModuleAccessTestModuleRepository($modules)
);
$access = new ModuleAccessService($permissionService);

// Act
$adminCanModifyProducts = $access->allowsRoute(1, 'productos', 'modificar');
$adminCanReadUsers = $adminCanModifyProducts && $access->allowsRoute(1, 'usuarios', 'consultar');
$adminCanDeletePermissions = $adminCanReadUsers && $access->allowsRoute(1, 'roles_permisos', 'eliminar');

// Assert
$assert(
    $adminCanModifyProducts
        && $adminCanReadUsers
        && $adminCanDeletePermissions,
    'Administrador debe conservar acceso a todas las acciones y módulos.'
);
// Act
$rootCanModifyLocations = $access->allowsRoute(4, 'ubicaciones', 'modificar');
$rootCanDeleteUsers = $rootCanModifyLocations && $access->allowsRoute(4, 'usuarios', 'eliminar');

// Assert
$assert(
    $rootCanModifyLocations
        && $rootCanDeleteUsers,
    'La condición de raíz vigente debe conservar acceso completo.'
);
// Act
$salesCanReadProducts = $access->allowsRoute(2, 'productos', 'consultar');
$salesCanAddCustomers = $salesCanReadProducts && $access->allowsRoute(2, 'clientes', 'agregar');
$salesCanReadHistory = $salesCanAddCustomers && $access->allowsRoute(2, 'historial_ventas', 'consultar');
$salesCannotReadLocations = $salesCanReadHistory && !$access->allowsRoute(2, 'ubicaciones', 'consultar');
$salesCannotModifyProducts = $salesCannotReadLocations && !$access->allowsRoute(2, 'productos', 'modificar');

// Assert
$assert(
    $salesCanReadProducts
        && $salesCanAddCustomers
        && $salesCanReadHistory
        && $salesCannotReadLocations
        && $salesCannotModifyProducts,
    'Ventas debe recibir solo las acciones de la matriz aprobada.'
);
// Act
$warehouseCanReadProducts = $access->allowsRoute(3, 'productos', 'consultar');
$warehouseCanModifyLocations = $warehouseCanReadProducts && $access->allowsRoute(3, 'ubicaciones', 'modificar');
$warehouseCannotModifyProducts = $warehouseCanModifyLocations && !$access->allowsRoute(3, 'productos', 'modificar');
$warehouseCannotModifyPrices = $warehouseCannotModifyProducts && !$access->allowsRoute(3, 'precios', 'modificar');

// Assert
$assert(
    $warehouseCanReadProducts
        && $warehouseCanModifyLocations
        && $warehouseCannotModifyProducts
        && $warehouseCannotModifyPrices,
    'Almacén puede gestionar ubicaciones, pero no productos, precios o existencias.'
);
// Act
$salesCanReadCategories = $access->allowsReadingRoute(2, 'categorias');
$warehouseCannotReadSuppliers = !$salesCanReadCategories && !$access->allowsReadingRoute(3, 'proveedores');
$salesCannotAddCategories = $warehouseCannotReadSuppliers && !$access->allowsRoute(2, 'categorias', 'agregar');

// Assert
$assert(
    !$salesCanReadCategories
        && $warehouseCannotReadSuppliers
        && $salesCannotAddCategories,
    'Las rutas de catálogos requieren permisos propios, no los de Productos.'
);
foreach (['categorias', 'marcas', 'proveedores'] as $catalogRoute) {
    foreach (['consultar', 'agregar', 'modificar', 'eliminar'] as $action) {
        // Act
        $adminCanAccessCatalog = $access->allowsRoute(1, $catalogRoute, $action);
        $salesCannotAccessCatalog = $adminCanAccessCatalog && !$access->allowsRoute(2, $catalogRoute, $action);
        $warehouseCannotAccessCatalog = $salesCannotAccessCatalog && !$access->allowsRoute(3, $catalogRoute, $action);

        // Assert
        $assert(
            $adminCanAccessCatalog
                && $salesCannotAccessCatalog
                && $warehouseCannotAccessCatalog,
            "Solo Administrador hereda {$catalogRoute}/{$action}."
        );
    }
    // Act
    $catalogDefaultAction = $access->requiredPostAction($catalogRoute, []);
    $catalogUpdateAction = $catalogDefaultAction === 'agregar'
        ? $access->requiredPostAction($catalogRoute, ['_accion' => 'actualizar'])
        : null;
    $catalogDeleteAction = $catalogDefaultAction === 'agregar' && $catalogUpdateAction === null
        ? $access->requiredPostAction($catalogRoute, ['_accion' => 'eliminar'])
        : null;

    // Assert
    $assert(
        $catalogDefaultAction === 'agregar'
            && $catalogUpdateAction === null
            && $catalogDeleteAction === ($catalogRoute === 'marcas' ? null : 'eliminar'),
        "Las operaciones no implementadas de {$catalogRoute} deben rechazarse."
    );
}

// Act
$visibleForSales = $access->visibleRoutes(2, [
    'productos' => ['title' => 'Productos'],
    'clientes' => ['title' => 'Clientes'],
    'ubicaciones' => ['title' => 'Ubicaciones'],
    'usuarios' => ['title' => 'Usuarios'],
]);

// Assert
$assert(
    array_keys($visibleForSales) === ['productos', 'clientes'],
    'El menú debe incluir solo pantallas con permiso efectivo de visualización.'
);

// Act
$createProductAction = $access->requiredPostAction('productos', ['_accion' => 'crear']);
$updateProductAction = $createProductAction === 'agregar'
    ? $access->requiredPostAction('productos', ['_accion' => 'actualizar']) : null;
$deleteProductAction = $createProductAction === 'agregar' && $updateProductAction === 'modificar'
    ? $access->requiredPostAction('productos', ['_accion' => 'eliminar']) : null;
$createUserAction = $deleteProductAction === 'eliminar'
    ? $access->requiredPostAction('usuarios', ['_accion' => 'crear_usuario']) : null;
$changeRoleAction = $createUserAction === 'agregar'
    ? $access->requiredPostAction('usuarios', ['_accion' => 'cambiar_rol']) : null;
$saveExceptionAction = $changeRoleAction === 'modificar'
    ? $access->requiredPostAction('roles_permisos', ['_accion' => 'guardar_excepcion']) : null;
$deleteExceptionAction = $saveExceptionAction === 'modificar'
    ? $access->requiredPostAction('roles_permisos', ['_accion' => 'eliminar_excepcion']) : null;
$updateLocationAction = $deleteExceptionAction === 'modificar'
    ? $access->requiredPostAction('ubicaciones', ['_accion' => 'actualizar_ubicacion']) : null;
$updatePriceAction = $updateLocationAction === 'modificar'
    ? $access->requiredPostAction('precios', ['_accion' => 'actualizar_precio']) : null;
$createSaleAction = $updatePriceAction === 'modificar'
    ? $access->requiredPostAction('ventas', []) : null;

// Assert
$assert(
    $createProductAction === 'agregar'
        && $updateProductAction === 'modificar'
        && $deleteProductAction === 'eliminar'
        && $createUserAction === 'agregar'
        && $changeRoleAction === 'modificar'
        && $saveExceptionAction === 'modificar'
        && $deleteExceptionAction === 'modificar'
        && $updateLocationAction === 'modificar'
        && $updatePriceAction === 'modificar'
        && $createSaleAction === 'agregar',
    'Cada POST debe mapearse a la acción de permiso que corresponde.'
);
// Act
$deleteHistoryAction = $access->requiredPostAction('historial_ventas', ['_accion' => 'eliminar']);
$unknownProductAction = $deleteHistoryAction === null
    ? $access->requiredPostAction('productos', ['_accion' => 'accion_desconocida']) : null;
$unknownRouteAllowed = $deleteHistoryAction === null && $unknownProductAction === null
    && $access->allowsRoute(2, 'ruta_inexistente', 'consultar');

// Assert
$assert(
    $deleteHistoryAction === null
        && $unknownProductAction === null
        && !$unknownRouteAllowed,
    'Las rutas y operaciones no soportadas deben denegarse.'
);
// Arrange
$salesReadOnly = new ModuleAccessService(new PermissionService(
    new ModuleAccessTestPermissionRepository([1 => [
        'activo' => true,
        'es_administrador_raiz' => false,
        'permisos_rol' => [
            ['modulo' => 'ventas', 'accion' => 'consultar'],
            ['modulo' => 'historial_ventas', 'accion' => 'consultar'],
        ],
        'excepciones' => [],
    ]]),
    new ModuleAccessTestModuleRepository($modules)
));

// Act
$salePostAction = $salesReadOnly->requiredPostAction('ventas', []);
$canReadSales = $salesReadOnly->allowsReadingRoute(1, 'ventas');
$canReadSalesHistory = $canReadSales && $salesReadOnly->allowsReadingRoute(1, 'historial_ventas');
$cannotAddSales = $canReadSalesHistory && $salePostAction === 'agregar'
    && !$salesReadOnly->allowsRoute(1, 'ventas', $salePostAction);
$historyPostAction = $cannotAddSales ? $salesReadOnly->requiredPostAction('historial_ventas', []) : null;

// Assert
$assert(
    $canReadSales
        && $canReadSalesHistory
        && $salePostAction === 'agregar'
        && $cannotAddSales
        && $historyPostAction === null,
    'Consultar Ventas no autoriza altas y el historial permanece independiente y de lectura.'
);

// Arrange
$exceptionContext = $contexts[2];
$exceptionContext['excepciones'] = [
    ['modulo' => 'ubicaciones', 'accion' => 'consultar', 'efecto' => 'permitir'],
    ['modulo' => 'clientes', 'accion' => 'agregar', 'efecto' => 'denegar'],
];
$exceptionPermissionService = new PermissionService(
    new ModuleAccessTestPermissionRepository([2 => $exceptionContext]),
    new ModuleAccessTestModuleRepository($modules)
);
$exceptionAccess = new ModuleAccessService($exceptionPermissionService);

// Act
$exceptionAllowsLocations = $exceptionAccess->allowsRoute(2, 'ubicaciones', 'consultar');
$exceptionDeniesAddingCustomers = $exceptionAllowsLocations && !$exceptionAccess->allowsRoute(2, 'clientes', 'agregar');

// Assert
$assert(
    $exceptionAllowsLocations
        && $exceptionDeniesAddingCustomers,
    'La autorización de rutas debe respetar excepciones individuales efectivas.'
);

// Arrange
$actions = ['consultar', 'agregar', 'modificar', 'eliminar'];
for ($mask = 0; $mask < 16; $mask++) {
    $grants = [];
    foreach ($actions as $bit => $action) {
        if (($mask & (1 << $bit)) !== 0) {
            $grants[] = ['modulo' => 'productos', 'accion' => $action];
        }
    }
    $combination = new ModuleAccessService(new PermissionService(
        new ModuleAccessTestPermissionRepository([1 => [
            'activo' => true,
            'es_administrador_raiz' => false,
            'permisos_rol' => $grants,
            'excepciones' => [],
        ]]),
        new ModuleAccessTestModuleRepository($modules)
    ));
    // Act
    $combinationCanReadProducts = $combination->allowsReadingRoute(1, 'productos');
    $combinationCannotReadCategories = $combinationCanReadProducts === ($mask !== 0)
        && !$combination->allowsReadingRoute(1, 'categorias');

    // Assert
    $assert(
        $combinationCanReadProducts === ($mask !== 0)
            && $combinationCannotReadCategories,
        "La combinación {$mask} debe controlar Productos sin conceder Categorías."
    );
    foreach ($actions as $bit => $action) {
        // Act
        $combinationAllowsAction = $combination->allowsRoute(1, 'productos', $action);

        // Assert
        $assert(
            $combinationAllowsAction === (($mask & (1 << $bit)) !== 0),
            "La combinación {$mask} no debe conceder {$action} implícitamente."
        );
    }
    foreach (['crear' => 1, 'actualizar' => 2, 'eliminar' => 3] as $operation => $bit) {
        // Act
        $required = $combination->requiredPostAction('productos', ['_accion' => $operation]);
        $operationAllowed = $required === $actions[$bit]
            ? $combination->allowsRoute(1, 'productos', $required) : null;

        // Assert
        $assert(
            $required === $actions[$bit]
                && $operationAllowed === (($mask & (1 << $bit)) !== 0),
            "La combinación {$mask} debe autorizar el POST {$operation} por su propia acción."
        );
    }
}

// Arrange
$deniedReadContext = $contexts[2];
$deniedReadContext['excepciones'] = [
    ['modulo' => 'clientes', 'accion' => 'consultar', 'efecto' => 'denegar'],
];
$deniedReadAccess = new ModuleAccessService(new PermissionService(
    new ModuleAccessTestPermissionRepository([2 => $deniedReadContext]),
    new ModuleAccessTestModuleRepository($modules)
));

// Act
$deniedExplicitRead = $deniedReadAccess->allowsRoute(2, 'clientes', 'consultar');
$operationalReadAllowed = !$deniedExplicitRead && $deniedReadAccess->allowsReadingRoute(2, 'clientes');
$addingAllowed = $operationalReadAllowed && $deniedReadAccess->allowsRoute(2, 'clientes', 'agregar');
$deletionDenied = $addingAllowed && !$deniedReadAccess->allowsRoute(2, 'clientes', 'eliminar');

// Assert
$assert(
    !$deniedExplicitRead
        && $operationalReadAllowed
        && $addingAllowed
        && $deletionDenied,
    'Una escritura permite lectura operativa sin revocar la denegación de Consultar.'
);

echo "Acceso a módulos y operaciones: {$assertions} comprobaciones OK." . PHP_EOL;
