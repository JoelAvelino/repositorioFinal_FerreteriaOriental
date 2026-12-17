<?php

use App\Repositories\AuditRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Controllers\PermissionExceptionController;
use App\Services\PermissionAdministrationService;
use App\Services\PermissionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PermissionAdministrationServiceTest extends TestCase
{
    private UserRepository&MockObject $users;
    private RoleRepository&MockObject $roles;
    private ModuleRepository&MockObject $modules;
    private PermissionRepository&MockObject $permissions;
    private PermissionService&MockObject $permissionService;
    private AuditRepository&MockObject $audit;
    private PermissionAdministrationService $service;
    private array $target = ['id' => 2, 'id_rol' => 2, 'es_administrador_raiz' => 0];
    private array $allowedActions = ['modificar'];
    private array $checkedActions = [];

    protected function setUp(): void
    {
        $this->users = $this->createMock(UserRepository::class);
        $this->roles = $this->createMock(RoleRepository::class);
        $this->modules = $this->createMock(ModuleRepository::class);
        $this->permissions = $this->createMock(PermissionRepository::class);
        $this->permissionService = $this->createMock(PermissionService::class);
        $this->audit = $this->createMock(AuditRepository::class);
        foreach ([$this->users, $this->roles, $this->modules, $this->permissions, $this->permissionService, $this->audit] as $dependency) {
            $dependency->method('connectionIdentity')->willReturn(1);
        }
        $this->users->method('transaction')->willReturnCallback(static fn (callable $fn) => $fn());
        $this->users->method('findByIdForUpdate')->willReturnCallback(fn (int $id) => match ($id) {
            1 => ['id' => 1, 'activo' => 1, 'version_sesion' => 2, 'es_administrador_raiz' => 0, 'rol' => 'administrador'],
            2 => $this->target,
            default => null,
        });
        $this->modules->method('findByCode')->willReturn(['id' => 4, 'codigo' => 'productos']);
        $this->permissionService->method('allowsReading')->willReturn(true);
        $this->permissionService->method('allows')->willReturnCallback(function (int $id, string $module, string $action): bool {
            $this->checkedActions[] = [$id, $module, $action];
            return in_array($action, $this->allowedActions, true);
        });
        $this->service = new PermissionAdministrationService(
            $this->users, $this->roles, $this->modules, $this->permissions, $this->permissionService, $this->audit
        );
    }

    public function testRoleMatrixReturnsFourActionsAndInheritedGrants(): void
    {
        $this->roles->method('listAll')->willReturn([['id' => 2, 'codigo' => 'ventas']]);
        $this->modules->method('listAll')->willReturn([['id' => 4, 'codigo' => 'productos']]);
        $this->permissions->method('listRoleGrants')->with(2)->willReturn([
            ['modulo' => 'productos', 'accion' => 'consultar'],
        ]);
        $matrix = $this->service->roleMatrix(1, 2);
        self::assertSame(['consultar', 'agregar', 'modificar', 'eliminar'], $matrix['acciones']);
        self::assertSame(
            ['consultar' => true, 'agregar' => false, 'modificar' => false, 'eliminar' => false],
            $matrix['permisos']['ventas']['productos']
        );
    }

    public function testCreatesExceptionAndAudits(): void
    {
        $this->permissions->expects(self::once())->method('createUserException')->with(2, 4, 'agregar', 'permitir', 1);
        $this->audit->expects(self::once())->method('recordPermissionExceptionChanged')
            ->with(1, 2, 'productos', 'agregar', 'creada', 'permitir');
        self::assertSame('creada', $this->service->setUserException(1, 2, 'productos', 'agregar', 'permitir', 2));
        self::assertSame([[1, 'roles_permisos', 'modificar']], $this->checkedActions);
    }

    public function testChangesExceptionAndAudits(): void
    {
        $this->permissions->method('findUserException')->willReturn(['efecto' => 'permitir']);
        $this->permissions->expects(self::once())->method('updateUserException')->with(2, 4, 'agregar', 'denegar', 1);
        $this->audit->expects(self::once())->method('recordPermissionExceptionChanged')
            ->with(1, 2, 'productos', 'agregar', 'modificada', 'denegar');
        self::assertSame('modificada', $this->service->setUserException(1, 2, 'productos', 'agregar', 'denegar', 2));
    }

    public function testUnchangedExceptionDoesNotWrite(): void
    {
        $this->permissions->method('findUserException')->willReturn(['efecto' => 'denegar']);
        $this->permissions->expects(self::never())->method('updateUserException');
        $this->audit->expects(self::never())->method('recordPermissionExceptionChanged');
        self::assertSame('sin_cambios', $this->service->setUserException(1, 2, 'productos', 'agregar', 'denegar', 2));
    }

    public function testRemovesExceptionAndAudits(): void
    {
        $this->permissions->method('findUserException')->willReturn(['efecto' => 'denegar']);
        $this->permissions->expects(self::once())->method('deleteUserException')->with(2, 4, 'consultar');
        $this->audit->expects(self::once())->method('recordPermissionExceptionChanged')
            ->with(1, 2, 'productos', 'consultar', 'eliminada', null);
        self::assertTrue($this->service->removeUserException(1, 2, 'productos', 'consultar', 2));
    }

    public function testRemovingMissingExceptionDoesNotWrite(): void
    {
        $this->permissions->expects(self::never())->method('deleteUserException');
        self::assertFalse($this->service->removeUserException(1, 2, 'productos', 'consultar', 2));
    }

    public function testRootExceptionsCannotBeChanged(): void
    {
        $this->target['es_administrador_raiz'] = 1;
        $this->permissions->expects(self::never())->method('createUserException');
        $this->expectException(RuntimeException::class);
        $this->service->setUserException(1, 2, 'productos', 'agregar', 'permitir', 2);
    }

    public function testRootExceptionsCannotBeRemoved(): void
    {
        $this->target['es_administrador_raiz'] = 1;
        $this->permissions->expects(self::never())->method('deleteUserException');
        $this->expectException(RuntimeException::class);
        $this->service->removeUserException(1, 2, 'productos', 'consultar', 2);
    }

    public function testExceptionRequiresModifyPermission(): void
    {
        $this->allowedActions = [];
        $this->permissions->expects(self::never())->method('createUserException');
        $this->expectException(RuntimeException::class);
        $this->service->setUserException(1, 2, 'productos', 'agregar', 'permitir', 2);
    }

    public function testRepeatedActionsAreRejected(): void
    {
        $this->permissions->expects(self::never())->method('createUserException');
        $this->expectException(InvalidArgumentException::class);
        $this->service->setUserExceptions(1, 2, 'productos', ['agregar', 'agregar'], 'permitir', 2);
    }

    public static function malformedActions(): array
    {
        return [
            'sin acciones' => [[]],
            'accion no textual' => [['consultar', 42]],
        ];
    }

    #[DataProvider('malformedActions')]
    public function testRejectsMalformedActionsBeforeAnyExceptionIsCreated(array $actions): void
    {
        $this->permissions->expects(self::never())->method('createUserException');
        $this->audit->expects(self::never())->method('recordPermissionExceptionChanged');
        $this->expectException(InvalidArgumentException::class);
        $this->service->setUserExceptions(1, 2, 'productos', $actions, 'permitir', 2);
    }

    public function testMultipleActionsAreIndependentlyCreated(): void
    {
        $this->permissions->expects(self::exactly(2))->method('createUserException');
        $this->audit->expects(self::exactly(2))->method('recordPermissionExceptionChanged');
        self::assertSame(
            ['agregar' => 'creada', 'eliminar' => 'creada'],
            $this->service->setUserExceptions(1, 2, 'productos', ['agregar', 'eliminar'], 'denegar', 2)
        );
    }

    public function testDetailsDistinguishInheritedExceptionAndEffectivePermission(): void
    {
        $this->modules->method('listAll')->willReturn([
            ['id' => 4, 'codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1],
        ]);
        $this->permissions->method('listRoleGrants')->willReturn([['modulo' => 'productos', 'accion' => 'consultar']]);
        $this->permissions->method('listUserExceptions')->willReturn([
            ['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'denegar'],
        ]);
        $this->permissionService->method('permissionMatrixForUser')->willReturn([
            'permisos' => ['productos' => ['consultar' => false]],
        ]);
        $details = $this->service->userPermissionDetails(1, 2, 2);
        self::assertTrue($details['filas'][0]['heredado']);
        self::assertSame('denegar', $details['filas'][0]['excepcion']);
        self::assertFalse($details['filas'][0]['efectivo']);
    }

    public function testRenderedFormsGrantDenyAndRestoreAnIndividualException(): void
    {
        $modules = ['roles_permisos' => ['title' => 'Permisos']];
        $activeUserName = 'Administrador ficticio';
        $activeRoleLabel = 'Administrador';
        $authCsrfToken = $csrfToken = 'token-ficticio';
        $message = null;
        $messageType = 'success';
        $permissionAdminErrors = [];
        $filteredPermissionUsers = [[
            'id' => 2, 'nombre_usuario' => 'ficticio', 'nombre' => 'Usuario ficticio',
            'rol' => 'ventas', 'activo' => 1, 'es_administrador_raiz' => 0,
        ]];
        $moduleOptions = [
            ['codigo' => 'clientes', 'nombre' => 'Clientes', 'activo' => 1],
            ['codigo' => 'productos', 'nombre' => 'Productos', 'activo' => 1],
        ];
        $selectedPermissionModule = 'productos';
        $selectedPermissionUser = [
            'usuario' => $filteredPermissionUsers[0],
            'filas' => [[
                'modulo' => 'productos', 'modulo_activo' => true, 'accion' => 'consultar',
                'heredado' => true, 'excepcion' => null, 'efectivo' => true,
            ]],
        ];
        $canModifyPermissions = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'role_permissions.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $document = new DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $xpath = new DOMXPath($document);
        $selected = $xpath->query('//select[@name="permiso_modulo"]/option[@selected]')->item(0);
        self::assertNotNull($selected);
        self::assertSame('productos', $selected->attributes->getNamedItem('value')->nodeValue);
        $checkbox = $xpath->query('//input[@form="permission-save-consultar"]')->item(0);
        self::assertNotNull($checkbox);
        self::assertSame('permiso_marcado', $checkbox->attributes->getNamedItem('name')->nodeValue);
        self::assertSame('permitir', $checkbox->attributes->getNamedItem('value')->nodeValue);

        $formValues = static function (DOMXPath $xpath, string $query): array {
            $values = [];
            foreach ($xpath->query($query . '//input[@name]') as $input) {
                $name = $input->getAttribute('name');
                $value = $input->getAttribute('value');
                if ($name === 'acciones[]') {
                    $values['acciones'][] = $value;
                } else {
                    $values[$name] = $value;
                }
            }

            return $values;
        };
        $save = $formValues($xpath, '//form[@id="permission-save-consultar"]');
        $restore = $formValues($xpath, '//tr[@data-permission-action="consultar"]//form[@data-permission-restore]');
        $effect = null;
        $events = [];
        $this->permissions->method('findUserException')->willReturnCallback(
            static function () use (&$effect): ?array {
                return $effect === null ? null : ['efecto' => $effect];
            }
        );
        $this->permissions->expects(self::once())->method('createUserException')
            ->with(2, 4, 'consultar', 'permitir', 1)
            ->willReturnCallback(static function () use (&$effect): void { $effect = 'permitir'; });
        $this->permissions->expects(self::once())->method('updateUserException')
            ->with(2, 4, 'consultar', 'denegar', 1)
            ->willReturnCallback(static function () use (&$effect): void { $effect = 'denegar'; });
        $this->permissions->expects(self::once())->method('deleteUserException')
            ->with(2, 4, 'consultar')
            ->willReturnCallback(static function () use (&$effect): void { $effect = null; });
        $this->audit->expects(self::exactly(3))->method('recordPermissionExceptionChanged')
            ->willReturnCallback(static function ($actor, $target, $module, $action, $operation, $newEffect) use (&$events): void {
                $events[] = [$actor, $target, $module, $action, $operation, $newEffect];
            });
        $controller = new PermissionExceptionController($this->service);
        $save['permiso_marcado'] = 'permitir';
        $grant = $controller->handle($save, 1, 2);
        self::assertSame('permitir', $effect);
        unset($save['permiso_marcado']);
        $deny = $controller->handle($save, 1, 2);
        self::assertSame('denegar', $effect);
        $removed = $controller->handle($restore, 1, 2);
        self::assertNull($effect);
        foreach ([$grant, $deny, $removed] as $result) {
            self::assertSame('?modulo=roles_permisos&usuario_id=2&permiso_modulo=productos', $result['redirect']);
            parse_str((string) parse_url($result['redirect'], PHP_URL_QUERY), $query);
            self::assertSame('productos', PermissionExceptionController::selectedModule($query, [], 'GET'));
        }
        self::assertSame('productos', PermissionExceptionController::selectedModule([], $save, 'POST'));
        self::assertSame('', PermissionExceptionController::selectedModule(['permiso_modulo' => ['productos']], [], 'GET'));
        self::assertSame([
            [1, 2, 'productos', 'consultar', 'creada', 'permitir'],
            [1, 2, 'productos', 'consultar', 'modificada', 'denegar'],
            [1, 2, 'productos', 'consultar', 'eliminada', null],
        ], $events);
    }

    public function testInvalidCheckboxStateIsRejectedWithoutWriting(): void
    {
        $this->permissions->expects(self::never())->method('createUserException');
        $controller = new PermissionExceptionController($this->service);
        $this->expectException(InvalidArgumentException::class);
        $controller->handle([
            '_accion' => 'guardar_excepcion', 'usuario_id' => '2', 'modulo' => 'productos',
            'acciones' => ['consultar'], 'estado_desde_casilla' => '1', 'permiso_marcado' => 'denegar',
        ], 1, 2);
    }

    public function testPreviousExplicitEffectFormRemainsCompatible(): void
    {
        $this->permissions->expects(self::once())->method('createUserException')
            ->with(2, 4, 'consultar', 'denegar', 1);
        $controller = new PermissionExceptionController($this->service);
        $controller->handle([
            '_accion' => 'guardar_excepcion', 'usuario_id' => '2', 'modulo' => 'productos',
            'acciones' => ['consultar'], 'efecto' => 'denegar',
        ], 1, 2);
    }
}
