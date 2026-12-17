<?php

use App\Repositories\AuditRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\PermissionService;
use App\Services\UserAdministrationService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class UserAdministrationServiceTest extends TestCase
{
    private UserRepository&MockObject $users;
    private RoleRepository&MockObject $roles;
    private AuditRepository&MockObject $audit;
    private PermissionService&MockObject $permissions;
    private UserAdministrationService $service;
    private array $allowedActions = ['agregar', 'modificar', 'eliminar'];
    private array $checkedActions = [];
    private array $actor = [
        'id' => 1, 'activo' => 1, 'version_sesion' => 2,
        'es_administrador_raiz' => 0, 'rol' => 'administrador',
        'nombre_usuario' => 'admin', 'nombre' => 'Admin',
    ];
    private array $target = [
        'id' => 2, 'activo' => 1, 'version_sesion' => 1,
        'es_administrador_raiz' => 0, 'rol' => 'ventas',
        'nombre_usuario' => 'vendedor', 'nombre' => 'Vendedor',
    ];

    protected function setUp(): void
    {
        $this->users = $this->createMock(UserRepository::class);
        $this->roles = $this->createMock(RoleRepository::class);
        $this->audit = $this->createMock(AuditRepository::class);
        $this->permissions = $this->createMock(PermissionService::class);
        foreach ([$this->users, $this->roles, $this->audit, $this->permissions] as $dependency) {
            $dependency->method('connectionIdentity')->willReturn(1);
        }
        $this->users->method('transaction')->willReturnCallback(static fn (callable $fn) => $fn());
        $this->users->method('findByIdForUpdate')->willReturnCallback(
            fn (int $id) => $id === 1 ? $this->actor : ($id === 2 ? $this->target : null)
        );
        $this->permissions->method('allowsReading')->willReturn(true);
        $this->permissions->method('allows')->willReturnCallback(function (int $id, string $module, string $action): bool {
            $this->checkedActions[] = [$id, $module, $action];
            return in_array($action, $this->allowedActions, true);
        });
        $this->service = new UserAdministrationService($this->users, $this->roles, $this->audit, $this->permissions);
    }

    public function testCreateUserRequiresAddAndAudits(): void
    {
        $this->roles->method('findByCode')->with('ventas')->willReturn(['id' => 2]);
        $this->users->expects(self::once())->method('createUser')
            ->with('nuevo', 'Usuario', self::callback(static fn ($hash) => password_verify('prueba-segura-123', $hash)), 2)
            ->willReturn(3);
        $this->audit->expects(self::once())->method('recordUserCreated')->with(1, 3, 'nuevo', 'Usuario', 'ventas');
        self::assertSame(3, $this->service->createUser(1, ' nuevo ', ' Usuario ', 'prueba-segura-123', 'ventas', 2));
        self::assertSame([[1, 'usuarios', 'agregar']], $this->checkedActions);
    }

    public function testChangeRoleUpdatesAndAudits(): void
    {
        $this->roles->method('findByCode')->with('almacen')->willReturn(['id' => 3]);
        $this->users->expects(self::once())->method('updateRole')->with(2, 3);
        $this->audit->expects(self::once())->method('recordUserRoleChanged')->with(1, 2, 'ventas', 'almacen');
        $this->service->changeRole(1, 2, 'almacen', 2);
        self::assertSame([[1, 'usuarios', 'modificar']], $this->checkedActions);
    }

    public function testRootRoleCannotBeChanged(): void
    {
        $this->target['es_administrador_raiz'] = 1;
        $this->target['rol'] = 'administrador';
        $this->users->expects(self::never())->method('updateRole');
        $this->expectException(RuntimeException::class);
        $this->service->changeRole(1, 2, 'ventas', 2);
    }

    public function testSetActiveUpdatesAndAudits(): void
    {
        $this->users->expects(self::once())->method('setActive')->with(2, false);
        $this->audit->expects(self::once())->method('recordUserActivationChanged')->with(1, 2, false);
        $this->service->setActive(1, 2, false, 2);
    }

    public function testRootCannotBeDeactivated(): void
    {
        $this->target['es_administrador_raiz'] = 1;
        $this->users->expects(self::never())->method('setActive');
        $this->expectException(RuntimeException::class);
        $this->service->setActive(1, 2, false, 2);
    }

    public function testInactiveActorIsRejected(): void
    {
        $this->actor['activo'] = 0;
        $this->users->expects(self::never())->method('listAll');
        $this->expectException(RuntimeException::class);
        $this->service->listUsers(1, 2);
    }

    public function testStaleSessionIsRejected(): void
    {
        $this->users->expects(self::never())->method('setActive');
        $this->expectException(RuntimeException::class);
        $this->service->setActive(1, 2, false, 1);
    }

    public function testModifyOwnProfileRequiresCurrentPassword(): void
    {
        $this->users->expects(self::never())->method('updateProfile');
        $this->expectException(RuntimeException::class);
        $this->service->modifyUser(1, 1, 'admin', 'Otro nombre', 2);
    }

    public function testModifyWithoutPermissionDoesNotWrite(): void
    {
        $this->allowedActions = ['agregar'];
        $this->users->expects(self::never())->method('updateRole');
        $this->expectException(RuntimeException::class);
        $this->service->changeRole(1, 2, 'almacen', 2);
    }

    public function testChangePasswordWritesHashAndAudits(): void
    {
        $this->users->expects(self::once())->method('updatePasswordHash')
            ->with(2, self::callback(static fn ($hash) => password_verify('otra-clave-prueba-123', $hash)));
        $this->audit->expects(self::once())->method('recordUserPasswordChanged')->with(1, 2);
        $this->service->changePassword(1, 2, 'otra-clave-prueba-123', 'otra-clave-prueba-123', 2);
    }
}
