<?php

use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Services\ModuleAccessService;
use App\Services\PermissionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogPermissionViewTest extends TestCase
{
    public static function combinations(): array
    {
        return array_map(static fn (int $mask): array => [$mask], range(0, 8 - 1));
    }

    #[DataProvider('combinations')]
    public function testProductControlsFollowIndependentEffectivePermissions(int $mask): void
    {
        $grants = [['modulo' => 'productos', 'accion' => 'consultar']];
        foreach (['agregar', 'modificar', 'eliminar'] as $bit => $action) {
            if ($mask & (1 << $bit)) {
                $grants[] = ['modulo' => 'productos', 'accion' => $action];
            }
        }
        $permissions = $this->createStub(PermissionRepository::class);
        $permissions->method('findUserPermissionContext')->willReturn([
            'activo' => true,
            'es_administrador_raiz' => false,
            'permisos_rol' => $grants,
            'excepciones' => [],
        ]);
        $modulesRepository = $this->createStub(ModuleRepository::class);
        $modulesRepository->method('findByCode')->willReturn(['codigo' => 'productos', 'activo' => 1]);
        $access = new ModuleAccessService(new PermissionService($permissions, $modulesRepository));

        $canRead = $access->allowsReadingRoute(1, 'productos');
        $canInsert = $access->allowsRoute(1, 'productos', 'agregar');
        $canModify = $access->allowsRoute(1, 'productos', 'modificar');
        $canDelete = $access->allowsRoute(1, 'productos', 'eliminar');
        $canShowForm = $canInsert;
        $activeUserName = 'Usuario ficticio';
        $activeRoleLabel = 'Ventas';
        $authCsrfToken = 'token-ficticio';
        $csrfToken = 'token-ficticio';
        $modules = ['productos' => ['title' => 'Productos']];
        $module = ['title' => 'Productos', 'fields' => []];
        $records = $values = $errors = $options = $filterErrors = [];
        $message = $messageType = $prerequisiteMessage = $productFormError = null;
        $showListing = false;
        $productAction = 'listar';
        $moduleKey = 'productos';
        $productFormTitle = 'Registrar producto';
        $editingProductId = null;
        $productFilters = ['busqueda' => '', 'id_categoria' => null, 'id_marca' => null, 'id_proveedor' => null];
        $productRecords = [[
            'id' => 1, 'nombre' => 'Producto ficticio', 'descripcion' => '',
            'precio_compra' => '1.00', 'precio_venta' => '2.00', 'stock' => 1,
            'pasillo' => null, 'categoria' => 'Ficticia', 'marca' => 'Ficticia', 'proveedor' => 'Ficticio',
        ]];
        $previousGet = $_GET;
        $_GET = [];
        ob_start();
        try {
            require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'catalog.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $_GET = $previousGet;
        }

        self::assertStringContainsString('Producto ficticio', $html);
        self::assertSame((bool) ($mask & 1), str_contains($html, 'name="_accion" value="crear"'));
        self::assertSame((bool) ($mask & 2), str_contains($html, '>Editar</a>'));
        self::assertSame((bool) ($mask & 4), str_contains($html, 'name="_accion" value="eliminar"'));
    }

    public function testExplicitDenyOverridesInheritedDeleteOnPost(): void
    {
        $permissions = $this->createStub(PermissionRepository::class);
        $permissions->method('findUserPermissionContext')->willReturn([
            'activo' => true, 'es_administrador_raiz' => false,
            'permisos_rol' => [['modulo' => 'productos', 'accion' => 'eliminar']],
            'excepciones' => [['modulo' => 'productos', 'accion' => 'eliminar', 'efecto' => 'denegar']],
        ]);
        $modules = $this->createStub(ModuleRepository::class);
        $modules->method('findByCode')->willReturn(['codigo' => 'productos', 'activo' => 1]);
        $access = new ModuleAccessService(new PermissionService($permissions, $modules));

        $required = $access->requiredPostAction('productos', ['_accion' => 'eliminar']);
        self::assertSame('eliminar', $required);
        self::assertFalse($access->allowsRoute(1, 'productos', $required));
    }
}
