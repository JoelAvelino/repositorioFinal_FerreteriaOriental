<?php

use PHPUnit\Framework\TestCase;

final class AdminViewsTest extends TestCase
{
    public function testRootUserViewDoesNotExposeHashOrRoleChange(): void
    {
        $root = [
            'id' => 1, 'nombre_usuario' => 'raiz', 'nombre' => 'Administrador Raíz',
            'rol' => 'administrador', 'activo' => 1, 'es_administrador_raiz' => 1,
            'password_hash' => 'NO_RENDERIZAR_HASH',
        ];
        $variables = [
            'modules' => ['usuarios' => ['title' => 'Usuarios'], 'roles_permisos' => ['title' => 'Roles y permisos']],
            'activeUserName' => 'admin', 'activeRoleLabel' => 'Administrador',
            'authCsrfToken' => 'auth-csrf-token', 'csrfToken' => 'form-csrf-token',
            'message' => null, 'messageType' => 'success', 'adminErrors' => [],
            'adminRoles' => [['id' => 1, 'codigo' => 'administrador', 'nombre' => 'Administrador']],
            'filteredUsers' => [$root], 'userSearch' => '', 'userRoleFilter' => '',
            'userActiveFilter' => '', 'selectedUser' => $root, 'canInsertUsers' => true, 'canModifyUsers' => true,
        ];
        extract($variables, EXTR_SKIP);
        ob_start();
        require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'users.php';
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Administrador Raíz', $html);
        self::assertStringNotContainsString('NO_RENDERIZAR_HASH', $html);
        self::assertStringNotContainsString('value="cambiar_rol"', $html);
        self::assertStringNotContainsString('value="desactivar_usuario"', $html);
        self::assertStringContainsString('name="csrf_token"', $html);
    }

    public function testCatalogModulesAppearInExceptionSelector(): void
    {
        $modules = ['roles_permisos' => ['title' => 'Roles y permisos']];
        $activeUserName = 'Administrador ficticio';
        $activeRoleLabel = 'Administrador';
        $authCsrfToken = $csrfToken = 'token-ficticio';
        $message = null;
        $messageType = 'success';
        $permissionAdminErrors = [];
        $rolePermissionMatrix = [
            'roles' => [], 'modulos' => [], 'acciones' => ['consultar', 'agregar', 'modificar', 'eliminar'], 'permisos' => [],
        ];
        $permissionUserSearch = '';
        $filteredPermissionUsers = [];
        $selectedPermissionUser = [
            'usuario' => ['id' => 2, 'nombre_usuario' => 'usuario_ficticio', 'rol' => 'ventas', 'activo' => 1, 'es_administrador_raiz' => 0],
            'filas' => [], 'excepciones' => [],
        ];
        $moduleOptions = [
            ['codigo' => 'categorias', 'nombre' => 'Categorías', 'activo' => 1],
            ['codigo' => 'marcas', 'nombre' => 'Marcas', 'activo' => 1],
            ['codigo' => 'proveedores', 'nombre' => 'Proveedores', 'activo' => 1],
        ];
        $canModifyPermissions = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'role_permissions.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        foreach (['categorias', 'marcas', 'proveedores'] as $code) {
            self::assertStringContainsString('<option value="' . $code . '"', $html);
        }
    }

    public function testPermissionViewShowsEffectiveStateAndExceptionWithoutExposingRootControls(): void
    {
        $modules = ['roles_permisos' => ['title' => 'Permisos']];
        $activeUserName = 'Administrador ficticio';
        $activeRoleLabel = 'Administrador';
        $authCsrfToken = $csrfToken = 'token-ficticio';
        $message = null;
        $messageType = 'success';
        $permissionAdminErrors = [];
        $filteredPermissionUsers = [
            ['id' => 2, 'nombre_usuario' => 'ventas', 'nombre' => 'Usuario ficticio', 'rol' => 'ventas', 'activo' => 1, 'es_administrador_raiz' => 0],
        ];
        $selectedPermissionUser = [
            'usuario' => $filteredPermissionUsers[0],
            'filas' => [
                ['modulo' => 'productos', 'modulo_activo' => true, 'accion' => 'consultar', 'heredado' => true, 'excepcion' => 'denegar', 'efectivo' => false],
                ['modulo' => 'productos', 'modulo_activo' => true, 'accion' => 'agregar', 'heredado' => false, 'excepcion' => 'permitir', 'efectivo' => true],
            ],
        ];
        $moduleOptions = [
            ['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1],
            ['codigo' => 'marcas', 'nombre' => 'Marcas', 'activo' => 0],
        ];
        $selectedPermissionModule = 'productos';
        $canModifyPermissions = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'role_permissions.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringContainsString('Heredado: permitir; excepción: denegar', $html);
        self::assertStringContainsString('Heredado: denegar; excepción: permitir', $html);
        self::assertMatchesRegularExpression('/aria-label="Consultar"[^>]*data-permission-checkbox(?! checked)/', $html);
        self::assertMatchesRegularExpression('/aria-label="Agregar"[^>]*data-permission-checkbox checked/', $html);
        self::assertStringNotContainsString('<option value="marcas"', $html);
        self::assertStringNotContainsString('Matriz heredada por rol', $html);
        self::assertSame(1, substr_count($html, '<table>'));
        self::assertStringContainsString('<p>Ventas</p>', $html);
        self::assertStringContainsString('value="2" selected', $html);
    }

    public function testRootPermissionViewHasNoExceptionForms(): void
    {
        $modules = ['roles_permisos' => ['title' => 'Permisos']];
        $activeUserName = 'Administrador ficticio';
        $activeRoleLabel = 'Administrador';
        $authCsrfToken = $csrfToken = 'token-ficticio';
        $message = null;
        $messageType = 'success';
        $permissionAdminErrors = [];
        $root = ['id' => 1, 'nombre_usuario' => 'raiz', 'nombre' => 'Raíz ficticia', 'rol' => 'administrador', 'activo' => 1, 'es_administrador_raiz' => 1];
        $filteredPermissionUsers = [$root];
        $moduleOptions = [['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1]];
        $selectedPermissionUser = ['usuario' => $root, 'filas' => [
            ['modulo' => 'productos', 'modulo_activo' => true, 'accion' => 'consultar', 'heredado' => false, 'excepcion' => null, 'efectivo' => true],
        ]];
        $canModifyPermissions = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'role_permissions.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringContainsString('<p>Administrador</p>', $html);
        self::assertStringContainsString('acceso completo permanente', $html);
        self::assertStringNotContainsString('value="guardar_excepcion"', $html);
        self::assertStringNotContainsString('value="eliminar_excepcion"', $html);
    }
}
