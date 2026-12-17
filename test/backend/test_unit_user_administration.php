<?php

use App\Repositories\AuditRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\RootAdministratorBootstrapService;
use App\Services\UserAdministrationService;
use App\Services\PermissionService;
use App\Support\CliGuard;

require __DIR__ . '/../../app/Repositories/UserRepository.php';
require __DIR__ . '/../../app/Repositories/RoleRepository.php';
require __DIR__ . '/../../app/Repositories/AuditRepository.php';
require __DIR__ . '/../../app/Services/UserInputValidator.php';
require __DIR__ . '/../../app/Services/PermissionService.php';
require __DIR__ . '/../../app/Support/CliGuard.php';
require __DIR__ . '/../../app/Services/UserAdministrationService.php';
require __DIR__ . '/../../app/Services/RootAdministratorBootstrapService.php';

class InMemoryUserRepository extends UserRepository
{
    public array $users = [];
    public bool $inTransaction = false;
    public array $lockedUserIds = [];
    private int $nextId = 1;

    public function __construct(array $users = [])
    {
        foreach ($users as $user) {
            $this->users[$user['id']] = $user;
            $this->nextId = max($this->nextId, $user['id'] + 1);
        }
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function transaction(callable $operation): mixed
    {
        $users = $this->users;
        $nextId = $this->nextId;
        $wasInTransaction = $this->inTransaction;
        $previousLockedUserIds = $this->lockedUserIds;
        $this->inTransaction = true;
        $this->lockedUserIds = [];
        try {
            return $operation();
        } catch (Throwable $exception) {
            $this->users = $users;
            $this->nextId = $nextId;
            throw $exception;
        } finally {
            $this->inTransaction = $wasInTransaction;
            $this->lockedUserIds = $previousLockedUserIds;
        }
    }

    public function listAll(): array
    {
        return array_map(fn (array $user): array => $this->publicUser($user), array_values($this->users));
    }

    public function findById(int $id): ?array
    {
        return isset($this->users[$id]) ? $this->publicUser($this->users[$id]) : null;
    }

    public function findAuthorizationIdentity(int $id): ?array
    {
        return $this->findById($id);
    }

    public function usernameExists(string $username, ?int $exceptUserId = null): bool
    {
        foreach ($this->users as $id => $user) {
            if ($exceptUserId === $id) {
                continue;
            }
            if (strtolower($user['nombre_usuario']) === strtolower($username)) {
                return true;
            }
        }

        return false;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $this->lockedUserIds[] = $id;

        return $this->findById($id);
    }

    public function lockActiveRootUsers(): array
    {
        $roots = [];
        foreach ($this->users as $user) {
            if ((int) $user['es_administrador_raiz'] === 1 && (int) $user['activo'] === 1) {
                $roots[] = ['id' => $user['id'], 'id_rol' => $user['id_rol'], 'rol' => $user['rol']];
            }
        }

        return $roots;
    }

    public function createUser(
        string $username,
        string $name,
        string $passwordHash,
        int $roleId
    ): int {
        return $this->insert($username, $name, $passwordHash, $roleId, false);
    }

    public function createRootUser(
        string $username,
        string $name,
        string $passwordHash,
        int $roleId
    ): int {
        return $this->insert($username, $name, $passwordHash, $roleId, true);
    }

    public function updateProfile(int $id, string $username, string $name): void
    {
        $this->users[$id]['nombre_usuario'] = $username;
        $this->users[$id]['nombre'] = $name;
        $this->users[$id]['version_sesion']++;
    }

    public function updateRole(int $id, int $roleId): void
    {
        $this->users[$id]['id_rol'] = $roleId;
        $this->users[$id]['rol'] = $this->roleCode($roleId);
        $this->users[$id]['version_sesion']++;
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->users[$id]['password_hash'] = $passwordHash;
        $this->users[$id]['version_sesion']++;
    }

    public function findPasswordHashForUpdate(int $id): ?string
    {
        return $this->users[$id]['password_hash'] ?? null;
    }

    public function setActive(int $id, bool $active): void
    {
        $this->users[$id]['activo'] = $active ? 1 : 0;
        $this->users[$id]['version_sesion']++;
    }

    private function insert(
        string $username,
        string $name,
        string $passwordHash,
        int $roleId,
        bool $isRoot
    ): int {
        $id = $this->nextId++;
        $this->users[$id] = [
            'id' => $id,
            'nombre_usuario' => $username,
            'nombre' => $name,
            'password_hash' => $passwordHash,
            'id_rol' => $roleId,
            'rol' => $this->roleCode($roleId),
            'activo' => 1,
            'es_administrador_raiz' => $isRoot ? 1 : 0,
            'version_sesion' => 1,
        ];

        return $id;
    }

    private function roleCode(int $roleId): string
    {
        return [1 => 'administrador', 2 => 'ventas', 3 => 'almacen'][$roleId];
    }

    private function publicUser(array $user): array
    {
        unset($user['password_hash']);

        return $user;
    }
}

class InMemoryRoleRepository extends RoleRepository
{
    public int $lockCount = 0;

    private array $roles = [
        'administrador' => ['id' => 1, 'codigo' => 'administrador', 'nombre' => 'Administrador'],
        'ventas' => ['id' => 2, 'codigo' => 'ventas', 'nombre' => 'Ventas'],
        'almacen' => ['id' => 3, 'codigo' => 'almacen', 'nombre' => 'Almacén'],
    ];

    public function __construct()
    {
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function findByCode(string $code): ?array
    {
        return $this->roles[trim($code)] ?? null;
    }

    public function lockAdministratorRole(): array
    {
        $this->lockCount++;

        return $this->roles['administrador'];
    }
}

class InMemoryPermissionService extends PermissionService
{
    public bool $allowed = true;
    public array $checks = [];
    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private int $connectionId;

    public function __construct(
        InMemoryUserRepository $users,
        InMemoryRoleRepository $roles,
        int $connectionId = 1
    ) {
        $this->users = $users;
        $this->roles = $roles;
        $this->connectionId = $connectionId;
    }

    public function connectionIdentity(): int
    {
        return $this->connectionId;
    }

    public function allows(int $userId, string $moduleCode, string $action): bool
    {
        $checkedUnderLocks = $this->users->inTransaction
            && $this->roles->lockCount > 0
            && in_array($userId, $this->users->lockedUserIds, true);
        $this->checks[] = [
            'user_id' => $userId,
            'module' => $moduleCode,
            'action' => $action,
            'checked_under_locks' => $checkedUnderLocks,
        ];
        if (!$checkedUnderLocks) {
            throw new RuntimeException('El permiso debe comprobarse dentro de la transacción y con bloqueos.');
        }

        return $this->allowed;
    }
}

class InMemoryAuditRepository extends AuditRepository
{
    public array $events = [];
    public bool $failNextEvent = false;

    public function __construct()
    {
    }

    public function connectionIdentity(): int
    {
        return 1;
    }

    public function recordUserCreated(
        int $actorId,
        int $userId,
        string $username,
        string $name,
        string $roleCode
    ): void {
        $this->add('usuario.creado', $actorId, $userId, [
            'nombre_usuario' => $username,
            'nombre' => $name,
            'rol' => $roleCode,
        ]);
    }

    public function recordUserModified(int $actorId, int $userId, array $changedFields): void
    {
        $this->add('usuario.modificado', $actorId, $userId, ['campos' => $changedFields]);
    }

    public function recordUserRoleChanged(
        int $actorId,
        int $userId,
        string $oldRole,
        string $newRole
    ): void {
        $this->add('usuario.rol_cambiado', $actorId, $userId, [
            'rol_anterior' => $oldRole,
            'rol_nuevo' => $newRole,
        ]);
    }

    public function recordUserActivationChanged(int $actorId, int $userId, bool $active): void
    {
        $this->add($active ? 'usuario.activado' : 'usuario.desactivado', $actorId, $userId, [
            'activo' => $active,
        ]);
    }

    public function recordUserPasswordChanged(int $actorId, int $userId): void
    {
        $this->add('usuario.contrasena_cambiada', $actorId, $userId, []);
    }

    public function recordRootCreated(int $userId, string $username, string $name): void
    {
        $this->add('usuario.raiz_creado', null, $userId, [
            'nombre_usuario' => $username,
            'nombre' => $name,
            'rol' => 'administrador',
        ]);
    }

    public function recordPermissionExceptionChanged(
        int $actorId,
        int $userId,
        string $moduleCode,
        string $action,
        string $operation,
        ?string $effect
    ): void {
        $this->add('permiso_usuario.excepcion_cambiada', $actorId, $userId, [
            'modulo' => $moduleCode,
            'accion' => $action,
            'operacion' => $operation,
            'efecto' => $effect,
        ]);
    }

    private function add(string $event, ?int $actorId, int $userId, array $details): void
    {
        if ($this->failNextEvent) {
            $this->failNextEvent = false;
            throw new RuntimeException('Fallo simulado de auditoría.');
        }

        $this->events[] = [
            'event' => $event,
            'actor_id' => $actorId,
            'user_id' => $userId,
            'details' => $details,
        ];
    }
}

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$assertThrows = static function (
    string $exceptionClass,
    callable $operation,
    string $message
) use ($assert): void {
    // Act
    $caught = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $caught = $exception;
    }

    // Assert
    if ($caught !== null) {
        $assert(
            $caught instanceof $exceptionClass,
            $message . ': se recibió ' . $caught::class
        );
        return;
    }

    $assert(false, $message . ': no se lanzó la excepción esperada.');
};

// Arrange
$root = [
    'id' => 1,
    'nombre_usuario' => 'raiz',
    'nombre' => 'Administrador Raíz',
    'password_hash' => password_hash('ClaveRaizSegura123', PASSWORD_DEFAULT),
    'id_rol' => 1,
    'rol' => 'administrador',
    'activo' => 1,
    'es_administrador_raiz' => 1,
    'version_sesion' => 1,
];
$regularAdmin = [
    'id' => 2,
    'nombre_usuario' => 'admin2',
    'nombre' => 'Administradora Dos',
    'password_hash' => password_hash('ClaveAdminSegura123', PASSWORD_DEFAULT),
    'id_rol' => 1,
    'rol' => 'administrador',
    'activo' => 1,
    'es_administrador_raiz' => 0,
    'version_sesion' => 1,
];
$mismatchedAudit = new class extends InMemoryAuditRepository {
    public function connectionIdentity(): int
    {
        return 2;
    }
};
$mismatchUsers = new InMemoryUserRepository([$root]);
$mismatchRoles = new InMemoryRoleRepository();
$mismatchPermissions = new InMemoryPermissionService($mismatchUsers, $mismatchRoles, 2);
// Act y Assert
$assertThrows(
    InvalidArgumentException::class,
    static fn () => new UserAdministrationService(
        $mismatchUsers,
        $mismatchRoles,
        new InMemoryAuditRepository(),
        $mismatchPermissions
    ),
    'Los repositorios con conexiones diferentes deben rechazarse para preservar atomicidad.'
);
$assertThrows(
    InvalidArgumentException::class,
    static fn () => new UserAdministrationService(
        $mismatchUsers,
        $mismatchRoles,
        $mismatchedAudit,
        new InMemoryPermissionService($mismatchUsers, $mismatchRoles)
    ),
    'La auditoría y permisos deben compartir la conexión de administración.'
);

// Arrange
$users = new InMemoryUserRepository([$root, $regularAdmin]);
$roles = new InMemoryRoleRepository();
$audit = new InMemoryAuditRepository();
$permissions = new InMemoryPermissionService($users, $roles);
$service = new UserAdministrationService($users, $roles, $audit, $permissions);
$actorVersion = static fn (int $id): int => (int) $users->users[$id]['version_sesion'];
$password = 'ClaveNuevaSegura123';

// Act
$createdId = $service->createUser(1, 'ventas.uno', 'Vendedora Uno', $password, 'ventas', $actorVersion(1));
$storedHash = $users->users[$createdId]['password_hash'];

// Assert
$assert(
    $storedHash !== $password && password_verify($password, $storedHash),
    'La contraseña del usuario debe guardarse únicamente como hash verificable.'
);
$assert(
    $users->users[$createdId]['es_administrador_raiz'] === 0,
    'La creación ordinaria nunca debe asignar privilegios de Administrador Raíz.'
);
// Act
$foundUser = $service->findUser(1, $createdId, $actorVersion(1));

// Assert
$assert(
    !array_key_exists('password_hash', $foundUser),
    'La consulta de usuario no debe devolver el hash.'
);
// Act
$listedUsers = $service->listUsers(1, $actorVersion(1));

// Assert
$assert(
    !array_key_exists('password_hash', $listedUsers[2]),
    'El listado general no debe devolver hashes.'
);
// Act
$createUserParameters = array_map(
    static fn (ReflectionParameter $parameter): string => $parameter->getName(),
    (new ReflectionMethod(UserAdministrationService::class, 'createUser'))->getParameters()
);

// Assert
$assert(
    $createUserParameters === ['actorId', 'username', 'name', 'password', 'roleCode', 'actorSessionVersion'],
    'La creación ordinaria no debe aceptar una marca de Administrador Raíz.'
);
// Act
$modifyUserParameters = array_map(
    static fn (ReflectionParameter $parameter): string => $parameter->getName(),
    (new ReflectionMethod(UserAdministrationService::class, 'modifyUser'))->getParameters()
);

// Assert
$assert(
    $modifyUserParameters === [
        'actorId',
        'userId',
        'username',
        'name',
        'actorSessionVersion',
        'currentPassword',
    ],
    'La modificación ordinaria no debe aceptar una marca de Administrador Raíz.'
);

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->createUser(1, 'VENTAS.UNO', 'Duplicada', $password, 'ventas', $actorVersion(1)),
    'Debe rechazarse un nombre de usuario duplicado sin distinguir mayúsculas'
);
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $service->createUser(1, 'custom', 'Rol inválido', $password, 'superadmin', $actorVersion(1)),
    'Solo deben aceptarse los tres roles predeterminados'
);
// Arrange
$userCountBeforeAuditFailure = count($users->users);
$audit->failNextEvent = true;

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->createUser(
        1,
        'sin.auditoria',
        'No persistir',
        $password,
        'ventas',
        $actorVersion(1)
    ),
    'Un fallo de auditoría debe abortar la operación de creación'
);
$assert(
    count($users->users) === $userCountBeforeAuditFailure,
    'Un usuario no debe persistir si falla el registro de auditoría en la transacción.'
);

// Act
$service->modifyUser(1, $createdId, 'ventas.uno', 'Vendedora Actualizada', $actorVersion(1));

// Assert
$assert(
    $users->users[$createdId]['nombre'] === 'Vendedora Actualizada'
        && (int) $users->users[$createdId]['es_administrador_raiz'] === 0,
    'La modificación de datos permitidos no debe alterar la marca raíz.'
);
// Act
$service->changePassword(
    1,
    $createdId,
    'ClaveModificadaSegura456',
    'ClaveModificadaSegura456',
    $actorVersion(1)
);

// Assert
$assert(
    password_verify('ClaveModificadaSegura456', $users->users[$createdId]['password_hash']),
    'El cambio de contraseña debe reemplazarla por un hash.'
);
$auditJson = json_encode($audit->events, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$assert(
    !str_contains($auditJson, 'ClaveNuevaSegura123')
        && !str_contains($auditJson, 'ClaveModificadaSegura456')
        && !str_contains($auditJson, $storedHash),
    'La auditoría no debe contener contraseñas ni hashes.'
);

// Act
$service->setActive(1, $createdId, false, $actorVersion(1));

// Assert
$assert(
    (int) $users->users[$createdId]['activo'] === 0,
    'Debe ser posible desactivar un usuario.'
);
// Arrange
$users->users[2]['activo'] = 0;

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->listUsers(2, $actorVersion(2)),
    'Una cuenta Administrador inactiva no debe poder administrar usuarios.'
);
// Arrange
$salesUserId = $service->createUser(
    1,
    'ventas.dos',
    'Ventas Dos',
    'ClaveVentasNueva456',
    'ventas',
    $actorVersion(1)
);

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->listUsers($salesUserId, $actorVersion($salesUserId)),
    'Una cuenta Ventas no debe poder administrar usuarios.'
);
// Act
$service->setActive(1, $createdId, true, $actorVersion(1));

// Assert
$assert(
    (int) $users->users[$createdId]['activo'] === 1,
    'Debe ser posible reactivar un usuario.'
);
// Arrange
$service->setActive(1, 2, true, $actorVersion(1));

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->setActive(2, 1, false, $actorVersion(2)),
    'No debe permitirse desactivar al último Administrador Raíz activo.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->setActive(1, 1, false, $actorVersion(1)),
    'El Administrador Raíz no debe poder desactivarse a sí mismo.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changeRole(1, 1, 'ventas', $actorVersion(1)),
    'El Administrador Raíz no debe poder cambiar su propio rol.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changeRole(2, 1, 'ventas', $actorVersion(2)),
    'No debe permitirse degradar al último Administrador Raíz activo.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->modifyUser(2, 1, 'raiz.cambiado', 'Cuenta comprometida', $actorVersion(2)),
    'Un Administrador ordinario no debe cambiar los datos de acceso del Administrador Raíz.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changePassword(
        2,
        1,
        'ContraseñaTomadaSegura123',
        'ContraseñaTomadaSegura123',
        $actorVersion(2)
    ),
    'Un Administrador ordinario no debe poder restablecer la contraseña raíz.'
);
$assert(
    $users->users[1]['nombre_usuario'] === 'raiz'
        && password_verify('ClaveRaizSegura123', $users->users[1]['password_hash']),
    'Los intentos de modificar credenciales raíz deben dejar la cuenta intacta.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->modifyUser(1, 1, 'raiz.cambiado', 'Administrador Raíz', $actorVersion(1)),
    'Los cambios propios de perfil deben requerir reautenticación.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changePassword(
        1,
        1,
        'ClaveRaizNuevaSegura123',
        'ClaveRaizNuevaSegura123',
        $actorVersion(1),
        'ContraseñaIncorrecta123'
    ),
    'El Administrador Raíz debe probar su contraseña actual antes del cambio propio.'
);
// Arrange
$rootVersionBeforeProfileChange = $actorVersion(1);

// Act
$service->modifyUser(
    1,
    1,
    'raiz.cambiado',
    'Administrador Raíz',
    $rootVersionBeforeProfileChange,
    'ClaveRaizSegura123'
);

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changePassword(
        1,
        1,
        'ClaveRaizNuevaSegura123',
        'ClaveRaizNuevaSegura123',
        $rootVersionBeforeProfileChange,
        'ClaveRaizSegura123'
    ),
    'Una sesión invalidada por el cambio de perfil no debe poder continuar.'
);
// Act
$service->changePassword(
    1,
    1,
    'ClaveRaizNuevaSegura123',
    'ClaveRaizNuevaSegura123',
    $actorVersion(1),
    'ClaveRaizSegura123'
);

// Assert
$assert(
    $users->users[1]['nombre_usuario'] === 'raiz.cambiado'
        && password_verify('ClaveRaizNuevaSegura123', $users->users[1]['password_hash']),
    'La raíz puede modificar sus credenciales tras reautenticarse.'
);
// Arrange
$permissions->allowed = false;

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changeRole(2, $createdId, 'almacen', $actorVersion(2)),
    'El servicio debe denegar una operación cuando el permiso vigente fue revocado.'
);
$lastPermissionCheck = end($permissions->checks);
$assert(
    $lastPermissionCheck['module'] === 'usuarios'
        && $lastPermissionCheck['action'] === 'modificar'
        && $lastPermissionCheck['checked_under_locks'],
    'El permiso de modificación debe consultarse dentro de la transacción y tras adquirir los bloqueos.'
);
$permissions->allowed = true;

// Arrange
$secondRoot = $root;
$secondRoot['id'] = 99;
$secondRoot['nombre_usuario'] = 'raiz2';
$users->users[99] = $secondRoot;

// Act y Assert
$assertThrows(
    RuntimeException::class,
    static fn () => $service->changeRole(2, 99, 'ventas', $actorVersion(2)),
    'No debe permitirse cambiar el rol de ningún Administrador Raíz, aunque haya otro activo.'
);
$assert(
    $users->users[99]['rol'] === 'administrador'
        && (int) $users->users[99]['es_administrador_raiz'] === 1,
    'La marca y el rol raíz deben mantenerse protegidos.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->setActive(2, 1, false, $actorVersion(2)),
    'No debe permitirse desactivar un Administrador Raíz mientras exista otro activo.'
);
$assert(
    (int) $users->users[1]['activo'] === 1 && (int) $users->users[99]['activo'] === 1,
    'Todos los Administradores Raíz deben permanecer activos.'
);

// Act
$ordinaryAdminId = $service->createUser(
    2,
    'admin.normal',
    'Administrador Normal',
    'ClaveAdminNueva123',
    'administrador',
    $actorVersion(2)
);
$warehouseId = $service->createUser(
    2,
    'almacen.uno',
    'Almacén Uno',
    'ClaveAlmacenNueva123',
    'almacen',
    $actorVersion(2)
);

// Assert
$assert(
    $users->users[$ordinaryAdminId]['rol'] === 'administrador'
        && (int) $users->users[$ordinaryAdminId]['es_administrador_raiz'] === 0
        && $users->users[$warehouseId]['rol'] === 'almacen',
    'Deben aceptarse únicamente roles predeterminados sin elevar usuarios a raíz.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $service->listUsers($warehouseId, $actorVersion($warehouseId)),
    'Una cuenta Almacén no debe poder administrar usuarios.'
);

// Arrange
$bootstrapUsers = new InMemoryUserRepository();
$bootstrapAudit = new InMemoryAuditRepository();
$bootstrap = new RootAdministratorBootstrapService(
    $bootstrapUsers,
    $roles,
    $bootstrapAudit
);

// Act
$bootstrappedId = $bootstrap->createInitialRoot(
    'root.inicial',
    'ClaveInicialSegura789',
    'ClaveInicialSegura789'
);

// Assert
$assert(
    $bootstrapUsers->users[$bootstrappedId]['rol'] === 'administrador'
        && (int) $bootstrapUsers->users[$bootstrappedId]['activo'] === 1
        && (int) $bootstrapUsers->users[$bootstrappedId]['es_administrador_raiz'] === 1,
    'El bootstrap debe crear un Administrador Raíz activo con rol Administrador.'
);
$assert(
    password_verify('ClaveInicialSegura789', $bootstrapUsers->users[$bootstrappedId]['password_hash']),
    'El bootstrap debe almacenar solo el hash de la contraseña.'
);
$assert(
    $bootstrapAudit->events[0]['event'] === 'usuario.raiz_creado'
        && $bootstrapAudit->events[0]['actor_id'] === null,
    'El bootstrap debe auditar la creación inicial sin inventar un actor.'
);
$bootstrapAuditJson = json_encode(
    $bootstrapAudit->events,
    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
$assert(
    !str_contains($bootstrapAuditJson, 'ClaveInicialSegura789')
        && !str_contains($bootstrapAuditJson, $bootstrapUsers->users[$bootstrappedId]['password_hash']),
    'La auditoría del bootstrap no debe contener la contraseña ni su hash.'
);
$auditRepositoryWithoutConnection = (new ReflectionClass(AuditRepository::class))
    ->newInstanceWithoutConstructor();
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $auditRepositoryWithoutConnection->recordUserModified(
        1,
        $bootstrappedId,
        ['password_hash']
    ),
    'El repositorio debe rechazar campos secretos antes de intentar persistir auditoría.'
);
$assertThrows(
    RuntimeException::class,
    static fn () => $bootstrap->createInitialRoot(
        'root.segundo',
        'OtraClaveSegura7890',
        'OtraClaveSegura7890'
    ),
    'El bootstrap debe rechazar una creación si ya existe un raíz activo'
);
$assertThrows(
    InvalidArgumentException::class,
    static fn () => $bootstrap->createInitialRoot(
        'root.distinto',
        'ClaveInicialSegura789',
        'NoCoincideSegura789'
    ),
    'El bootstrap debe exigir confirmación de contraseña'
);

// Act
$cliAccepted = CliGuard::isCli('cli');

// Assert
$assert($cliAccepted, 'El bootstrap debe aceptar la ejecución CLI.');

// Act
$httpAccepted = CliGuard::isCli('cli-server');

// Assert
$assert(
    !$httpAccepted,
    'El bootstrap debe rechazar una petición servida por HTTP.'
);

// Act
$audit->recordPermissionExceptionChanged(
    1,
    $createdId,
    'ventas',
    'consultar',
    'modificada',
    'denegar'
);
$permissionAudit = end($audit->events);

// Assert
$assert(
    $permissionAudit['event'] === 'permiso_usuario.excepcion_cambiada'
        && !array_key_exists('password', $permissionAudit['details'])
        && !array_key_exists('password_hash', $permissionAudit['details']),
    'La auditoría debe admitir cambios futuros de excepciones sin campos secretos.'
);

echo "UserAdministrationService y RootAdministratorBootstrapService: {$assertions} comprobaciones OK." . PHP_EOL;
