<?php

function renderAdminView(string $path, array $variables): string
{
    extract($variables, EXTR_SKIP);
    ob_start();
    require $path;

    return (string) ob_get_clean();
}

// Arrange
$baseVariables = [
    'modules' => [
        'usuarios' => ['title' => 'Usuarios'],
        'roles_permisos' => ['title' => 'Roles y permisos'],
    ],
    'activeUserName' => 'admin',
    'activeRoleLabel' => 'Administrador',
    'authCsrfToken' => 'auth-csrf-token',
    'csrfToken' => 'form-csrf-token',
    'message' => null,
    'messageType' => 'success',
];
$roles = [
    ['id' => 1, 'codigo' => 'administrador', 'nombre' => 'Administrador'],
    ['id' => 2, 'codigo' => 'ventas', 'nombre' => 'Ventas'],
    ['id' => 3, 'codigo' => 'almacen', 'nombre' => 'Almacén'],
];
$rootUser = [
    'id' => 1,
    'nombre_usuario' => 'raiz',
    'nombre' => 'Administrador Raíz',
    'rol' => 'administrador',
    'activo' => 1,
    'es_administrador_raiz' => 1,
    'password_hash' => 'NO_RENDERIZAR_HASH',
];
// Act
$usersHtml = renderAdminView(
    __DIR__ . '/../../app/Views/users.php',
    $baseVariables + [
        'adminErrors' => [],
        'adminRoles' => $roles,
        'filteredUsers' => [$rootUser],
        'userSearch' => '',
        'userRoleFilter' => '',
        'userActiveFilter' => '',
        'selectedUser' => $rootUser,
        'canInsertUsers' => true,
        'canModifyUsers' => true,
    ]
);
$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
// Assert
$assert(
    str_contains($usersHtml, 'Administrador Raíz')
        && !str_contains($usersHtml, 'NO_RENDERIZAR_HASH'),
    'La lista debe identificar la cuenta raíz sin exponer hashes.'
);
$assert(
    !str_contains($usersHtml, 'value="cambiar_rol"')
        && !str_contains($usersHtml, 'value="desactivar_usuario"'),
    'La vista no debe ofrecer cambios de rol ni desactivación para el Administrador Raíz.'
);
$assert(
    !str_contains($usersHtml, 'value="cambiar_contrasena"')
        && !str_contains($usersHtml, 'name="contrasena_actual"'),
    'Un Administrador ordinario no debe recibir formularios para modificar credenciales raíz.'
);
$assert(
    str_contains($usersHtml, 'name="csrf_token"')
        && str_contains($usersHtml, 'Crear usuario')
        && str_contains($usersHtml, 'Buscar por usuario o nombre'),
    'La interfaz de usuarios debe ofrecer filtros, alta y protección CSRF.'
);
// Act
$confirmationScript = file_get_contents(__DIR__ . '/../../assets/js/app.js');
$usersViewSource = file_get_contents(__DIR__ . '/../../app/Views/users.php');

// Assert
$assert(
    str_contains($usersHtml, '<script src="assets/js/app.js" defer></script>')
        && is_string($confirmationScript)
        && str_contains($confirmationScript, 'form.dataset.confirmAction')
        && is_string($usersViewSource)
        && str_contains($usersViewSource, 'data-confirm-action='),
    'La vista de usuarios debe cargar el manejador de confirmaciones.'
);

// Arrange
$rootSelfVariables = $baseVariables + [
    'adminErrors' => [],
    'adminRoles' => $roles,
    'filteredUsers' => [$rootUser],
    'userSearch' => '',
    'userRoleFilter' => '',
    'userActiveFilter' => '',
    'selectedUser' => $rootUser,
    'canInsertUsers' => true,
    'canModifyUsers' => true,
];
$rootSelfVariables['currentUserId'] = 1;
$rootSelfVariables['actorIsRoot'] = true;

// Act
$rootSelfHtml = renderAdminView(
    __DIR__ . '/../../app/Views/users.php',
    $rootSelfVariables
);

// Assert
$assert(
    substr_count($rootSelfHtml, 'name="contrasena_actual"') === 2,
    'La cuenta raíz debe exigir reautenticación para sus cambios propios de perfil y contraseña.'
);

// Arrange
$permissionRows = [];
foreach ([
    ['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => true],
    ['codigo' => 'ubicaciones', 'nombre' => 'Ubicaciones', 'activo' => true],
] as $module) {
    foreach ([
        'consultar',
        'agregar',
        'modificar',
        'eliminar',
    ] as $action) {
        $permissionRows[] = [
            'modulo' => $module['codigo'],
            'modulo_nombre' => $module['nombre'],
            'modulo_activo' => $module['activo'],
            'accion' => $action,
            'heredado' => $module['codigo'] === 'productos' && $action === 'consultar',
            'excepcion' => $module['codigo'] === 'productos' && $action === 'consultar'
                ? 'denegar'
                : null,
            'efectivo' => false,
        ];
    }
}
$regularUser = [
    'id' => 2,
    'nombre_usuario' => 'ventas',
    'nombre' => 'Usuario de Ventas',
    'rol' => 'ventas',
    'activo' => 1,
    'es_administrador_raiz' => 0,
];
// Act
$permissionsHtml = renderAdminView(
    __DIR__ . '/../../app/Views/role_permissions.php',
    $baseVariables + [
        'permissionAdminErrors' => [],
        'rolePermissionMatrix' => [
            'roles' => $roles,
            'modulos' => [['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1]],
            'acciones' => ['consultar', 'agregar', 'modificar', 'eliminar'],
            'permisos' => ['ventas' => ['productos' => ['consultar' => true]]],
        ],
        'permissionUserSearch' => '',
        'filteredPermissionUsers' => [$regularUser],
        'selectedPermissionUser' => [
            'usuario' => $regularUser,
            'filas' => $permissionRows,
            'excepciones' => [['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'denegar']],
        ],
        'moduleOptions' => [
            ['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1],
        ],
        'canModifyPermissions' => true,
    ]
);
$permissionsViewSource = file_get_contents(__DIR__ . '/../../app/Views/role_permissions.php');

// Assert
$assert(
    str_contains($permissionsHtml, '<script src="assets/js/app.js" defer></script>')
        && is_string($permissionsViewSource)
        && str_contains($permissionsViewSource, 'data-confirm-action='),
    'La pantalla de roles y permisos debe cargar el manejador de confirmaciones.'
);
$assert(
    str_contains($permissionsHtml, 'Consultar')
        && str_contains($permissionsHtml, 'Agregar')
        && str_contains($permissionsHtml, 'Modificar')
        && str_contains($permissionsHtml, 'Eliminar')
        && substr_count($permissionsHtml, 'name="acciones[]"') === 4,
    'La matriz debe mostrar las cuatro acciones y casillas independientes.'
);
$assert(
    str_contains($permissionsHtml, 'name="csrf_token"')
        && str_contains($permissionsHtml, 'value="guardar_excepcion"')
        && str_contains($permissionsHtml, 'value="eliminar_excepcion"')
        && str_contains($permissionsHtml, 'restaura la herencia'),
    'La interfaz debe permitir gestionar excepciones con CSRF y explicar la herencia.'
);

// Act
$rootPermissionHtml = renderAdminView(
    __DIR__ . '/../../app/Views/role_permissions.php',
    $baseVariables + [
        'permissionAdminErrors' => [],
        'rolePermissionMatrix' => [
            'roles' => $roles,
            'modulos' => [],
            'acciones' => ['consultar', 'agregar', 'modificar', 'eliminar'],
            'permisos' => [],
        ],
        'permissionUserSearch' => '',
        'filteredPermissionUsers' => [$rootUser],
        'selectedPermissionUser' => [
            'usuario' => $rootUser,
            'filas' => [],
            'excepciones' => [],
        ],
        'moduleOptions' => [],
        'canModifyPermissions' => true,
    ]
);

// Assert
$assert(
    str_contains($rootPermissionHtml, 'acceso completo permanente')
        && !str_contains($rootPermissionHtml, 'value="guardar_excepcion"')
        && !str_contains($rootPermissionHtml, 'value="eliminar_excepcion"'),
    'La vista no debe permitir excepciones para el Administrador Raíz.'
);

echo "Vistas administrativas: {$assertions} comprobaciones OK." . PHP_EOL;
