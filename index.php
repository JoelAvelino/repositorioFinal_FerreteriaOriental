<?php

use App\Database;
use App\Controllers\PermissionExceptionController;
use App\Repositories\AuditRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\PriceHistoryRepository;
use App\Repositories\RoleRepository;
use App\Repositories\SalesRepository;
use App\Repositories\UserRepository;
use App\Services\AuthenticationService;
use App\Services\CatalogService;
use App\Services\ModuleAccessService;
use App\Services\PriceHistoryService;
use App\Services\PriceProductNotFoundException;
use App\Services\PriceService;
use App\Services\PriceValidationException;
use App\Services\PermissionAdministrationService;
use App\Services\PermissionService;
use App\Services\SalesException;
use App\Services\SalesService;
use App\Services\UserAdministrationService;
use App\Support\LoginAttemptLimiter;
use App\Support\SessionManager;

require __DIR__ . '/app/Database.php';
require __DIR__ . '/app/Controllers/PermissionExceptionController.php';
require __DIR__ . '/app/Repositories/AuditRepository.php';
require __DIR__ . '/app/Repositories/CatalogRepository.php';
require __DIR__ . '/app/Repositories/ModuleRepository.php';
require __DIR__ . '/app/Repositories/PermissionRepository.php';
require __DIR__ . '/app/Repositories/PriceHistoryRepository.php';
require __DIR__ . '/app/Repositories/RoleRepository.php';
require __DIR__ . '/app/Repositories/UserRepository.php';
require __DIR__ . '/app/Services/AuthenticationService.php';
require __DIR__ . '/app/Services/CatalogService.php';
require __DIR__ . '/app/Services/ModuleAccessService.php';
require __DIR__ . '/app/Services/PriceHistoryService.php';
require __DIR__ . '/app/Services/PriceService.php';
require __DIR__ . '/app/Services/PermissionAdministrationService.php';
require __DIR__ . '/app/Services/PermissionService.php';
require __DIR__ . '/app/Repositories/SalesRepository.php';
require __DIR__ . '/app/Services/SalesService.php';
require __DIR__ . '/app/Services/UserAdministrationService.php';
require __DIR__ . '/app/Services/UserInputValidator.php';
require __DIR__ . '/app/Support/SessionManager.php';
require __DIR__ . '/app/Support/LoginAttemptLimiter.php';

session_cache_limiter('nocache');
$session = new SessionManager();
$session->start();
$authCsrfToken = $session->prepareAnonymousSession();
$escape = static fn ($value): string => htmlspecialchars(
    is_scalar($value) ? (string) $value : '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$config = require __DIR__ . '/config/database.php';
$createConnection = static function () use ($config) {
    return (new Database($config))->getConnection();
};

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['_auth_action'] ?? '') === 'logout'
) {
    $submittedToken = $_POST['_auth_csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($authCsrfToken, $submittedToken)) {
        http_response_code(400);
        echo 'La solicitud para cerrar sesión no es válida.';
        exit;
    }

    $logoutUserId = $session->authenticatedUserId();
    if ($logoutUserId !== null) {
        try {
            $logoutConnection = $createConnection();
            (new AuditRepository($logoutConnection))->recordLogout($logoutUserId);
        } catch (Throwable $exception) {
            error_log('No se pudo registrar el evento de cierre de sesión.');
        }
    }

    $session->destroy();
    header('Location: index.php', true, 303);
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['_auth_action'] ?? '') === 'login'
    && $session->authenticatedUserId() !== null
) {
    header('Location: index.php', true, 303);
    exit;
}

$loginError = null;
$requestedModule = $_GET['modulo'] ?? null;
$isModuleRequest = $requestedModule !== null;

try {
    $connection = $createConnection();
} catch (Throwable $exception) {
    error_log('No se pudo conectar con la base de datos.');
    http_response_code(503);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Servicio no disponible</title>';
    echo '<body><h1>No se pudo conectar con la base de datos</h1>';
    echo '<p>Verifica que MySQL esté iniciado en XAMPP y que la configuración sea correcta.</p></body></html>';
    exit;
}

$userRepository = new UserRepository($connection);
$roleRepository = new RoleRepository($connection);
$permissionRepository = new PermissionRepository($connection);
$moduleRepository = new ModuleRepository($connection);
$auditRepository = new AuditRepository($connection);
$permissionService = new PermissionService(
    $permissionRepository,
    $moduleRepository
);
$moduleAccess = new ModuleAccessService($permissionService);
$userAdministrationService = new UserAdministrationService(
    $userRepository,
    $roleRepository,
    $auditRepository,
    $permissionService
);
$permissionAdministrationService = new PermissionAdministrationService(
    $userRepository,
    $roleRepository,
    $moduleRepository,
    $permissionRepository,
    $permissionService,
    $auditRepository
);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['_auth_action'] ?? '') === 'login'
    && $session->authenticatedUserId() === null
) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $submittedToken = $_POST['_auth_csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($authCsrfToken, $submittedToken)) {
        http_response_code(400);
        $loginError = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
        unset($password, $_POST['password']);
    } else {
        if (is_string($username) && is_string($password)) {
            try {
                $loginAttemptLimiter = new LoginAttemptLimiter();
                $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
                $attemptIdentity = null;
                $retryAfter = 0;
                $authentication = new AuthenticationService($userRepository);
                $authenticatedUser = $authentication->authenticate(
                    $username,
                    $password,
                    static function (?int $accountId, string $normalizedUsername) use (
                        $loginAttemptLimiter,
                        $remoteAddress,
                        &$attemptIdentity,
                        &$retryAfter
                    ): bool {
                        $attemptIdentity = $accountId === null
                            ? 'username:' . $normalizedUsername
                            : 'account:' . $accountId;
                        $retryAfter = $loginAttemptLimiter->reserveAttempt(
                            $remoteAddress,
                            $attemptIdentity
                        );
                        if ($retryAfter > 0) {
                            http_response_code(429);
                            header('Retry-After: ' . $retryAfter);

                            return false;
                        }

                        return true;
                    }
                );
                if ($authenticatedUser === null && $attemptIdentity !== null && $retryAfter === 0) {
                    $retryAfter = $loginAttemptLimiter->retryAfter(
                        $remoteAddress,
                        $attemptIdentity
                    );
                    if ($retryAfter > 0) {
                        http_response_code(429);
                        header('Retry-After: ' . $retryAfter);
                    }
                } elseif ($authenticatedUser !== null && $attemptIdentity !== null) {
                    $loginAttemptLimiter->clear($remoteAddress, $attemptIdentity);
                }
            } catch (Throwable $exception) {
                error_log('No se pudo completar la autenticación.');
                http_response_code(503);
                $loginError = 'No se pudo iniciar sesión. Inténtalo de nuevo más tarde.';
                $authenticatedUser = null;
            }
        } else {
            $authenticatedUser = null;
        }
        unset($password, $_POST['password']);

        if ($authenticatedUser === null && http_response_code() !== 503) {
            if ($session->shouldAudit('login_failure')) {
                try {
                    $auditRepository->recordLoginFailed();
                } catch (Throwable $exception) {
                    error_log('No se pudo registrar el intento de autenticación fallido.');
                    http_response_code(503);
                }
            }
            $loginError = http_response_code() === 503
                ? 'No se pudo iniciar sesión. Inténtalo de nuevo más tarde.'
                : (http_response_code() === 429
                    ? 'Se alcanzó el límite de intentos. Espera antes de volver a intentarlo.'
                    : 'El nombre de usuario o la contraseña no son correctos.');
        } elseif ($authenticatedUser !== null) {
            try {
                $auditRepository->recordLoginSucceeded($authenticatedUser['id']);
                if (!$session->authenticate(
                    $authenticatedUser['id'],
                    $authenticatedUser['version_sesion']
                )) {
                    throw new RuntimeException('No se pudo renovar la sesión autenticada.');
                }
            } catch (Throwable $exception) {
                error_log('No se pudo completar el inicio de sesión.');
                http_response_code(503);
                $loginError = 'No se pudo iniciar sesión. Inténtalo de nuevo más tarde.';
            }

            if (http_response_code() !== 503) {
                header('Location: index.php', true, 303);
                exit;
            }
        }
    }
}

if ($session->authenticatedUserId() === null) {
    if ($isModuleRequest || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (http_response_code() < 400) {
            http_response_code(401);
        }
    }
    require __DIR__ . '/app/Views/login.php';
    exit;
}

$userId = $session->authenticatedUserId();
$identity = $userRepository->findAuthorizationIdentity($userId);
if (
    $identity === null
    || (int) $identity['activo'] !== 1
    || !$session->hasCurrentVersion((int) $identity['version_sesion'])
) {
    $authCsrfToken = $session->resetAsAnonymous();
    $loginError = 'La sesión expiró o ya no está vigente. Inicia sesión nuevamente.';
    if ($isModuleRequest || $_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(401);
    }
    require __DIR__ . '/app/Views/login.php';
    exit;
}

$roleLabels = [
    'administrador' => 'Administrador',
    'ventas' => 'Ventas',
    'almacen' => 'Almacén',
];
$actorSessionVersion = (int) $identity['version_sesion'];
$activeRoleLabel = $roleLabels[$identity['rol']] ?? 'Rol asignado';
$activeUserName = (string) $identity['nombre'];
$authCsrfToken = (string) $_SESSION['auth_csrf_token'];

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$catalogRepository = new CatalogRepository($connection);
$service = new CatalogService($catalogRepository);
$priceService = new PriceService($catalogRepository);

$allModules = $service->modules();
$modules = $moduleAccess->visibleRoutes($userId, $allModules);
$isAdministratorOrRoot = ($identity['rol'] ?? null) === 'administrador'
    || (int) ($identity['es_administrador_raiz'] ?? 0) === 1;
if (!$isAdministratorOrRoot) {
    unset($modules['usuarios'], $modules['roles_permisos']);
} else {
    foreach (['usuarios', 'roles_permisos'] as $adminRoute) {
        if (!$moduleAccess->allowsReadingRoute($userId, $adminRoute)) {
            unset($modules[$adminRoute]);
        }
    }
}
$requestedModule = $_GET['modulo'] ?? null;
if ($requestedModule === null) {
    $moduleKey = isset($modules['categorias'])
        ? 'categorias'
        : (isset($modules['productos'])
            ? 'productos'
            : (string) (array_key_first($modules) ?? ''));
} else {
    $moduleKey = is_string($requestedModule) ? $requestedModule : '';
}

if ($moduleKey === '' || $moduleAccess->permissionModuleForRoute($moduleKey) === null) {
    http_response_code(404);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Módulo no encontrado</title>';
    echo '<body><main><h1>Módulo no encontrado</h1><p>El módulo solicitado no existe.</p></main></body></html>';
    exit;
}

$denyAccess = static function (string $route, string $action) use (
    $userId,
    $moduleAccess,
    $auditRepository,
    $session,
    $escape,
    $authCsrfToken
): void {
    $moduleCode = $moduleAccess->permissionModuleForRoute($route);
    if (
        $moduleCode !== null
        && $session->shouldAudit('denied:' . $route . ':' . $action)
    ) {
        try {
            $auditRepository->recordAccessDenied(
                $userId,
                $route,
                $moduleCode,
                $action
            );
        } catch (Throwable $exception) {
            error_log('No se pudo registrar una denegación de acceso.');
        }
    }

    http_response_code(403);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Acceso no autorizado | Ferretería Oriental</title><link rel="stylesheet" href="assets/css/styles.css">';
    echo '<body><main><h1>Acceso no autorizado</h1><p>No tienes permiso para realizar esta operación.</p>';
    echo '<p><a href="index.php">Volver a mis módulos</a></p>';
    echo '<form method="post" action="index.php"><input type="hidden" name="_auth_action" value="logout">';
    echo '<input type="hidden" name="_auth_csrf_token" value="' . $escape($authCsrfToken) . '">';
    echo '<button type="submit">Cerrar sesión</button></form></main></body></html>';
    exit;
};

$administratorRoutes = ['usuarios', 'roles_permisos'];
if (in_array($moduleKey, $administratorRoutes, true)) {
    if (!$isAdministratorOrRoot) {
        $denyAccess($moduleKey, 'consultar');
    }
    if (!$moduleAccess->allowsReadingRoute($userId, $moduleKey)) {
        $denyAccess($moduleKey, 'consultar');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requiredAction = $moduleAccess->requiredPostAction($moduleKey, $_POST);
    if ($requiredAction === null) {
        http_response_code(400);
        echo 'La operación solicitada no es válida.';
        exit;
    }
    if (!$moduleAccess->allowsRoute($userId, $moduleKey, $requiredAction)) {
        $denyAccess($moduleKey, $requiredAction);
    }
} elseif (!$moduleAccess->allowsReadingRoute($userId, $moduleKey)) {
    $denyAccess($moduleKey, 'consultar');
}

$module = $service->getModule($moduleKey);

if ($module === null) {
    http_response_code(404);
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Módulo no encontrado | Ferretería Oriental</title><link rel="stylesheet" href="assets/css/styles.css">';
    echo '<body><main><h1>Módulo no encontrado</h1><p>El módulo solicitado no existe.</p>';
    echo '<p><a href="?modulo=categorias">Volver a Categorías</a></p></main></body></html>';
    exit;
}

if ($moduleKey === 'productos' && ($_GET['accion'] ?? null) === 'editar') {
    if (
        !$moduleAccess->allowsReadingRoute($userId, 'productos')
        || !$moduleAccess->allowsRoute($userId, 'productos', 'modificar')
    ) {
        $denyAccess('productos', 'modificar');
    }
}

$message = $_SESSION['flash_message'] ?? null;
$messageType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

if (in_array($moduleKey, $administratorRoutes, true)
    && !$moduleAccess->allowsReadingRoute($userId, $moduleKey)) {
    $denyAccess($moduleKey, 'consultar');
}

if ($moduleKey === 'usuarios') {
    $adminErrors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $submittedToken = $_POST['csrf_token'] ?? '';
            if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
                http_response_code(400);
                throw new RuntimeException('La sesión del formulario venció. Recarga la página e inténtalo de nuevo.');
            }

            $readPostString = static function (string $key): string {
                $value = $_POST[$key] ?? null;
                if (!is_string($value)) {
                    throw new InvalidArgumentException('Los datos enviados no son válidos.');
                }

                return $value;
            };
            $readPostUserId = static function () use ($readPostString): int {
                $value = filter_var($readPostString('usuario_id'), FILTER_VALIDATE_INT);
                if ($value === false || $value < 1) {
                    throw new InvalidArgumentException('Selecciona un usuario válido.');
                }

                return $value;
            };
            $operation = $readPostString('_accion');

            switch ($operation) {
                case 'crear_usuario':
                    $newPassword = $readPostString('contrasena');
                    if (!hash_equals($newPassword, $readPostString('confirmar_contrasena'))) {
                        throw new InvalidArgumentException('La confirmación de contraseña no coincide.');
                    }
                    $userAdministrationService->createUser(
                        $userId,
                        $readPostString('nombre_usuario'),
                        $readPostString('nombre'),
                        $newPassword,
                        $readPostString('rol'),
                        $actorSessionVersion
                    );
                    $_SESSION['flash_message'] = 'El usuario se creó correctamente.';
                    break;
                case 'modificar_usuario':
                    $userAdministrationService->modifyUser(
                        $userId,
                        $readPostUserId(),
                        $readPostString('nombre_usuario'),
                        $readPostString('nombre'),
                        $actorSessionVersion,
                        isset($_POST['contrasena_actual'])
                            ? $readPostString('contrasena_actual')
                            : null
                    );
                    $_SESSION['flash_message'] = 'Los datos del usuario se actualizaron correctamente.';
                    break;
                case 'cambiar_rol':
                    $userAdministrationService->changeRole(
                        $userId,
                        $readPostUserId(),
                        $readPostString('rol'),
                        $actorSessionVersion
                    );
                    $_SESSION['flash_message'] = 'El rol del usuario se actualizó correctamente.';
                    break;
                case 'cambiar_contrasena':
                    $userAdministrationService->changePassword(
                        $userId,
                        $readPostUserId(),
                        $readPostString('contrasena'),
                        $readPostString('confirmar_contrasena'),
                        $actorSessionVersion,
                        isset($_POST['contrasena_actual'])
                            ? $readPostString('contrasena_actual')
                            : null
                    );
                    $_SESSION['flash_message'] = 'La contraseña se cambió correctamente.';
                    break;
                case 'activar_usuario':
                case 'desactivar_usuario':
                    $userAdministrationService->setActive(
                        $userId,
                        $readPostUserId(),
                        $operation === 'activar_usuario',
                        $actorSessionVersion
                    );
                    $_SESSION['flash_message'] = $operation === 'activar_usuario'
                        ? 'La cuenta se activó correctamente.'
                        : 'La cuenta se desactivó correctamente.';
                    break;
                default:
                    throw new InvalidArgumentException('La operación solicitada no es válida.');
            }

            $_SESSION['flash_type'] = 'success';
            $redirect = '?modulo=usuarios';
            if (isset($_POST['usuario_id']) && is_string($_POST['usuario_id'])) {
                $redirect .= '&usuario_id=' . rawurlencode($_POST['usuario_id']);
            }
            header('Location: ' . $redirect, true, 303);
            exit;
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $adminErrors['_form'] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('No se pudo completar la operación de administración de usuarios.');
            http_response_code(500);
            $adminErrors['_form'] = 'No se pudo completar la operación. Inténtalo nuevamente.';
        } finally {
            unset(
                $_POST['contrasena'],
                $_POST['confirmar_contrasena'],
                $_POST['contrasena_actual'],
                $newPassword
            );
        }
    }

    $adminUsers = [];
    $adminRoles = [];
    $selectedUser = null;
    try {
        $adminUsers = $userAdministrationService->listUsers($userId, $actorSessionVersion);
        $adminRoles = array_values(array_filter(
            $roleRepository->listAll(),
            static fn (array $role): bool => in_array(
                $role['codigo'] ?? null,
                ['administrador', 'ventas', 'almacen'],
                true
            )
        ));
        $rawSelectedUserId = $_GET['usuario_id'] ?? null;
        $selectedUserId = is_string($rawSelectedUserId)
            ? filter_var($rawSelectedUserId, FILTER_VALIDATE_INT)
            : false;
        if ($selectedUserId !== false && $selectedUserId > 0) {
            $selectedUser = $userAdministrationService->findUser(
                $userId,
                $selectedUserId,
                $actorSessionVersion
            );
        }
    } catch (Throwable $exception) {
        error_log('No se pudo cargar el módulo de administración de usuarios.');
        http_response_code(500);
        $adminErrors['_form'] = 'No se pudo cargar la información de usuarios.';
    }

    $userSearch = isset($_GET['buscar']) && is_string($_GET['buscar'])
        ? trim($_GET['buscar'])
        : '';
    $userRoleFilter = isset($_GET['rol']) && is_string($_GET['rol'])
        ? $_GET['rol']
        : '';
    $userActiveFilter = isset($_GET['activo']) && is_string($_GET['activo'])
        ? $_GET['activo']
        : '';
    if (!in_array($userRoleFilter, ['', 'administrador', 'ventas', 'almacen'], true)) {
        $userRoleFilter = '';
    }
    if (!in_array($userActiveFilter, ['', '0', '1'], true)) {
        $userActiveFilter = '';
    }
    $filteredUsers = array_values(array_filter(
        $adminUsers,
        static function (array $user) use ($userSearch, $userRoleFilter, $userActiveFilter): bool {
            $matchesSearch = $userSearch === ''
                || mb_stripos($user['nombre_usuario'], $userSearch, 0, 'UTF-8') !== false
                || mb_stripos($user['nombre'], $userSearch, 0, 'UTF-8') !== false;
            $matchesRole = $userRoleFilter === '' || $user['rol'] === $userRoleFilter;
            $matchesActive = $userActiveFilter === ''
                || (int) $user['activo'] === (int) $userActiveFilter;

            return $matchesSearch && $matchesRole && $matchesActive;
        }
    ));
    $module = $service->getModule('usuarios');
    $canInsertUsers = $moduleAccess->allowsRoute($userId, 'usuarios', 'agregar');
    $canModifyUsers = $moduleAccess->allowsRoute($userId, 'usuarios', 'modificar');
    $currentUserId = $userId;
    $actorIsRoot = (int) $identity['es_administrador_raiz'] === 1;
    require __DIR__ . '/app/Views/users.php';
    exit;
}

if ($moduleKey === 'roles_permisos') {
    $permissionAdminErrors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $submittedToken = $_POST['csrf_token'] ?? '';
            if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
                http_response_code(400);
                throw new RuntimeException('La sesión del formulario venció. Recarga la página e inténtalo de nuevo.');
            }

            $result = (new PermissionExceptionController($permissionAdministrationService))->handle(
                $_POST,
                $userId,
                $actorSessionVersion
            );
            $_SESSION['flash_message'] = $result['message'];
            $_SESSION['flash_type'] = 'success';
            header('Location: ' . $result['redirect'], true, 303);
            exit;
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $permissionAdminErrors['_form'] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('No se pudo completar la operación de administración de permisos.');
            http_response_code(500);
            $permissionAdminErrors['_form'] = 'No se pudo completar la operación. Inténtalo nuevamente.';
        }
    }

    $rolePermissionMatrix = [
        'roles' => [],
        'modulos' => [],
        'acciones' => ['consultar', 'agregar', 'modificar', 'eliminar'],
        'permisos' => [],
    ];
    $moduleOptions = [];
    $adminUsers = [];
    $selectedPermissionUser = null;
    try {
        $rolePermissionMatrix = $permissionAdministrationService->roleMatrix(
            $userId,
            $actorSessionVersion
        );
        $moduleOptions = $rolePermissionMatrix['modulos'];
        $adminUsers = $permissionAdministrationService->listUsers(
            $userId,
            $actorSessionVersion
        );
        $rawSelectedUserId = $_GET['usuario_id'] ?? null;
        $selectedPermissionUserId = is_string($rawSelectedUserId)
            ? filter_var($rawSelectedUserId, FILTER_VALIDATE_INT)
            : false;
        if ($selectedPermissionUserId !== false && $selectedPermissionUserId > 0) {
            $selectedPermissionUser = $permissionAdministrationService->userPermissionDetails(
                $userId,
                $selectedPermissionUserId,
                $actorSessionVersion
            );
        }
    } catch (Throwable $exception) {
        error_log('No se pudo cargar el módulo de roles y permisos.');
        http_response_code(500);
        $permissionAdminErrors['_form'] = 'No se pudo cargar la información de roles y permisos.';
    }

    $selectedPermissionModule = PermissionExceptionController::selectedModule(
        $_GET,
        $_POST,
        $_SERVER['REQUEST_METHOD']
    );
    $permissionUserSearch = isset($_GET['buscar']) && is_string($_GET['buscar'])
        ? trim($_GET['buscar'])
        : '';
    $filteredPermissionUsers = array_values(array_filter(
        $adminUsers,
        static fn (array $user): bool => $permissionUserSearch === ''
            || mb_stripos($user['nombre_usuario'], $permissionUserSearch, 0, 'UTF-8') !== false
            || mb_stripos($user['nombre'], $permissionUserSearch, 0, 'UTF-8') !== false
    ));
    $module = $service->getModule('roles_permisos');
    $canModifyPermissions = $moduleAccess->allowsRoute(
        $userId,
        'roles_permisos',
        'modificar'
    );
    require __DIR__ . '/app/Views/role_permissions.php';
    exit;
}

if ($moduleKey === 'historial_ventas') {
    $salesService = new SalesService(new SalesRepository($connection));
    $module = $service->getModule('historial_ventas');
    $canRead = $moduleAccess->allowsReadingRoute($userId, $moduleKey);
    $sales = [];
    $sale = null;
    $folioRequested = array_key_exists('folio', $_GET);
    $historyError = null;

    if ($canRead) {
        try {
            $sales = $salesService->listSales();
        } catch (Throwable $exception) {
            error_log('Error al consultar el historial de ventas: ' . $exception->getMessage());
            $historyError = 'No se pudo cargar el historial de ventas. Verifica la conexión e inténtalo nuevamente.';
        }
    } else {
        $historyError = 'No tienes permiso para leer el historial de ventas.';
    }

    if ($folioRequested && $canRead) {
        $rawFolio = $_GET['folio'];
        if (!is_string($rawFolio)) {
            http_response_code(400);
            $historyError = 'El folio no es válido. Usa el formato V-000001.';
        } else {
            try {
                $sale = $salesService->findSaleByFolio($rawFolio);
                if ($sale === null) {
                    http_response_code(404);
                    $historyError = 'No se encontró una venta con ese folio.';
                }
            } catch (SalesException $exception) {
                http_response_code(400);
                $historyError = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Error al consultar el detalle de venta: ' . $exception->getMessage());
                http_response_code(500);
                $historyError = 'No se pudo consultar el detalle de la venta. Verifica la conexión e inténtalo nuevamente.';
            }
        }
    }

    require __DIR__ . '/app/Views/sales_history.php';
    exit;
}

if ($moduleKey === 'historial_precios') {
    $historyService = new PriceHistoryService(new PriceHistoryRepository($connection));
    $canRead = $moduleAccess->allowsReadingRoute($userId, $moduleKey);
    $filterInput = [
        'producto' => $_GET['producto'] ?? '',
        'fecha_inicio' => $_GET['fecha_inicio'] ?? '',
        'fecha_fin' => $_GET['fecha_fin'] ?? '',
    ];
    [$filters, $filterErrors] = $historyService->validateFilters($filterInput);
    $historyRecords = [];
    $historyError = null;

    if (!$canRead) {
        $historyError = 'No tienes permiso para leer el historial de precios.';
    } elseif (!$filterErrors) {
        try {
            $historyRecords = $historyService->search($filters);
        } catch (Throwable $exception) {
            error_log('Error al consultar el historial de precios: ' . $exception->getMessage());
            $historyError = 'No se pudo consultar el historial de precios. Verifica la conexión e inténtalo nuevamente.';
        }
    }

    $module = $service->getModule('historial_precios');
    require __DIR__ . '/app/Views/price_history.php';
    exit;
}

if ($moduleKey === 'ubicaciones') {
    $canRead = $moduleAccess->allowsReadingRoute($userId, 'ubicaciones');
    $canModify = $moduleAccess->allowsRoute($userId, 'ubicaciones', 'modificar');
    $locationFormError = null;
    $locationFormProductId = null;
    $locationFormValues = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $locationFormValues = $_POST;
        $rawProductId = $_POST['_id'] ?? null;
        $locationFormProductId = is_string($rawProductId)
            ? filter_var($rawProductId, FILTER_VALIDATE_INT)
            : false;
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
            $locationFormError = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
        } elseif (
            $locationFormProductId === false
            || $locationFormProductId < 1
            || !array_key_exists('pasillo', $_POST)
            || !array_key_exists('estante', $_POST)
        ) {
            $locationFormProductId = null;
            $locationFormError = 'Los datos de ubicación del producto no son válidos.';
        } else {
            try {
                if (!$service->updateProductLocation(
                    (int) $locationFormProductId,
                    $_POST['pasillo'],
                    $_POST['estante']
                )) {
                    http_response_code(404);
                    $locationFormError = 'El producto solicitado ya no existe.';
                } else {
                    $_SESSION['flash_message'] = 'La ubicación del producto se actualizó correctamente.';
                    $_SESSION['flash_type'] = 'success';
                    $redirectFilters = ['modulo' => 'ubicaciones'];
                    foreach (['busqueda', 'pasillo'] as $filter) {
                        if (isset($_GET[$filter]) && is_string($_GET[$filter]) && $_GET[$filter] !== '') {
                            $redirectFilters[$filter] = $_GET[$filter];
                        }
                    }
                    header('Location: ?' . http_build_query($redirectFilters), true, 303);
                    exit;
                }
            } catch (RuntimeException $exception) {
                $locationFormError = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Error al actualizar la ubicación del producto.');
                http_response_code(500);
                $locationFormError = 'No se pudo actualizar la ubicación. Inténtalo nuevamente.';
            }
        }
    }

    $filterInput = [
        'busqueda' => $_GET['busqueda'] ?? '',
        'pasillo' => $_GET['pasillo'] ?? '',
    ];
    [$locationFilters, $locationErrors] = $service->validateLocationFilters($filterInput);
    $locationProducts = [];
    $locationError = null;

    if (!$canRead) {
        $locationError = 'No tienes permiso para leer las ubicaciones.';
    } elseif (!$locationErrors) {
        try {
            $locationProducts = $service->searchProductsForLocations($locationFilters);
        } catch (Throwable $exception) {
            error_log('Error al consultar las ubicaciones de productos.');
            $locationError = 'No se pudieron consultar los productos. Verifica la conexión e inténtalo nuevamente.';
        }
    }

    $locationOptions = $service->locationOptions();
    $locationFormAction = '?' . http_build_query([
        'modulo' => 'ubicaciones',
        'busqueda' => $locationFilters['busqueda'],
        'pasillo' => $locationFilters['pasillo'],
    ]);
    $module = $service->getModule('ubicaciones');
    require __DIR__ . '/app/Views/locations.php';
    exit;
}

if ($moduleKey === 'ventas') {
    $salesService = new SalesService(new SalesRepository($connection));
    $salesModule = $service->getModule('ventas');
    $canInsert = $moduleAccess->allowsRoute($userId, 'ventas', 'agregar');
    $errors = [];
    $values = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
            $errors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
        } else {
            try {
                [$validatedValues, $errors] = $salesService->validate($_POST);
                if (!$errors) {
                    $folio = $salesService->register($validatedValues);
                    $_SESSION['flash_message'] = 'Venta registrada correctamente. Folio: ' . $folio . '.';
                    $_SESSION['flash_type'] = 'success';
                    header('Location: ?modulo=ventas', true, 303);
                    exit;
                }
            } catch (SalesException $exception) {
                $errors['_form'] = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Error al registrar venta: ' . $exception->getMessage());
                $errors['_form'] = 'No se pudo registrar la venta. No se guardaron cambios; inténtalo nuevamente.';
            }
        }
    }

    $options = ['clientes' => [], 'metodos_pago' => [], 'productos' => []];
    if ($canInsert) {
        try {
            $options = $salesService->formOptions();
        } catch (Throwable $exception) {
            error_log('Error al cargar opciones de venta.');
            $errors['_form'] = 'No se pudieron cargar los datos de la venta. Verifica la conexión e inténtalo nuevamente.';
        }
    }

    $module = $salesModule;
    $csrfToken = $_SESSION['csrf_token'];
    require __DIR__ . '/app/Views/sales.php';
    exit;
}

if ($moduleKey === 'precios') {
    $canRead = $moduleAccess->allowsReadingRoute($userId, 'precios');
    $canModify = $moduleAccess->allowsRoute($userId, 'precios', 'modificar');
    $errors = [];
    $searchResults = [];
    $selectedProduct = null;
    $searchInput = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['busqueda'] ?? '')
        : ($_GET['busqueda'] ?? '');
    $searchTerm = '';

    if (!is_string($searchInput)) {
        $errors['busqueda'] = 'El texto de búsqueda no tiene un formato válido.';
    } else {
        $searchTerm = trim($searchInput);
    }

    $rawProductId = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['id_producto'] ?? null)
        : ($_GET['id'] ?? null);
    $selectedProductId = null;
    if ($rawProductId !== null && $rawProductId !== '') {
        $selectedProductId = is_string($rawProductId)
            ? filter_var($rawProductId, FILTER_VALIDATE_INT)
            : false;
        if ($selectedProductId === false || $selectedProductId < 1) {
            $selectedProductId = null;
            $errors['_form'] = 'Selecciona un producto válido.';
        }
    }

    $newPrice = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['precio_nuevo'] ?? '')
        : '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
            $errors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
        } elseif (($_POST['_accion'] ?? '') !== 'actualizar_precio') {
            $errors['_form'] = 'La operación solicitada no es válida.';
        } elseif ($selectedProductId === null) {
            $errors['_form'] = 'Selecciona un producto válido.';
        } else {
            try {
                $priceService->updatePrice((int) $selectedProductId, $newPrice);
                $_SESSION['flash_message'] = 'El precio del producto se actualizó correctamente.';
                $_SESSION['flash_type'] = 'success';
                $redirectParameters = ['modulo' => 'precios', 'id' => $selectedProductId];
                if ($searchTerm !== '') {
                    $redirectParameters['busqueda'] = $searchTerm;
                }
                header('Location: ?' . http_build_query($redirectParameters), true, 303);
                exit;
            } catch (PriceValidationException $exception) {
                $errors['precio_nuevo'] = $exception->getMessage();
            } catch (PriceProductNotFoundException $exception) {
                $errors['_form'] = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Error al actualizar el precio del producto: ' . $exception->getMessage());
                $errors['_form'] = 'No se pudo actualizar el precio. No se guardaron cambios; inténtalo nuevamente.';
            }
        }
    }

    if ($selectedProductId !== null && $canRead) {
        try {
            $selectedProduct = $service->findProduct((int) $selectedProductId);
            if ($selectedProduct === null) {
                http_response_code(404);
                $errors['_form'] = 'El producto solicitado ya no existe. Vuelve a buscarlo.';
            }
        } catch (Throwable $exception) {
            error_log('Error al cargar producto para actualizar su precio: ' . $exception->getMessage());
            http_response_code(500);
            $errors['_form'] = 'No se pudo cargar el producto. Verifica la conexión e inténtalo nuevamente.';
        }
    }

    if ($searchTerm !== '' && !isset($errors['busqueda']) && $canRead) {
        try {
            $searchResults = $priceService->searchProducts($searchTerm);
        } catch (PriceValidationException $exception) {
            $errors['busqueda'] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Error al buscar productos para actualizar precios: ' . $exception->getMessage());
            $errors['_form'] = 'No se pudieron consultar los productos. Verifica la conexión e inténtalo nuevamente.';
        }
    }

    if (!$canRead) {
        $errors['_form'] = 'No tienes permiso para leer los precios de productos.';
    }
    $module = $service->getModule('precios');
    $csrfToken = $_SESSION['csrf_token'];
    require __DIR__ . '/app/Views/prices.php';
    exit;
}

$errors = [];
$values = [];
$requestedAction = $_GET['accion'] ?? 'listar';
$productAction = $moduleKey === 'productos' && is_string($requestedAction) ? $requestedAction : 'crear';
$canRead = $moduleAccess->allowsReadingRoute($userId, $moduleKey);
$canInsert = $moduleAccess->allowsRoute($userId, $moduleKey, 'agregar');
$canModify = $moduleAccess->allowsRoute($userId, $moduleKey, 'modificar');
$canDelete = $moduleAccess->allowsRoute($userId, $moduleKey, 'eliminar');
$canShowForm = $moduleKey === 'productos'
    ? ($productAction === 'editar' ? $canModify : $canInsert)
    : $canInsert;
$editingProductId = null;
$productFormError = null;

if ($moduleKey === 'productos' && $productAction === 'editar' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $rawId = $_GET['id'] ?? null;
    $requestedId = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT) : false;
    try {
        $product = $requestedId === false ? null : $service->findProduct((int) $requestedId);
    } catch (Throwable $exception) {
        error_log('Error al cargar producto para edición: ' . $exception->getMessage());
        http_response_code(500);
        $product = null;
        $productFormError = 'No se pudo cargar el producto para edición. Verifica la conexión e inténtalo nuevamente.';
    }
    if ($product === null && $productFormError === null) {
        http_response_code(404);
        $productFormError = 'El producto solicitado no existe.';
    } elseif ($product !== null) {
        $editingProductId = (int) $product['id'];
        $values = $product;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && http_response_code() !== 404) {
    $values = $_POST;
    $operation = $_POST['_accion'] ?? 'crear';
    if (!is_string($operation)) {
        $operation = '';
    }
    if ($moduleKey === 'productos' && $operation === 'actualizar') {
        $productAction = 'editar';
        $rawId = $_POST['_id'] ?? null;
        $editingProductId = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT) : false;
        if ($editingProductId === false || $editingProductId < 1) {
            $editingProductId = null;
            $productFormError = 'No se identificó el producto que se intenta actualizar.';
        }
    } elseif ($moduleKey === 'productos') {
        $productAction = 'crear';
    }
    if ($moduleKey === 'productos') {
        $canShowForm = $productAction === 'editar' ? $canModify : $canInsert;
    }

    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $errors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
    } elseif ($operation === 'eliminar') {
        $rawId = $_POST['_id'] ?? null;
        $recordId = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT) : false;
        if ($recordId === false || $recordId < 1) {
            $errors['_form'] = 'No se identificó un registro válido para eliminar.';
        } else {
            try {
                if (!$service->delete($moduleKey, (int) $recordId)) {
                    $errors['_form'] = 'El registro ya no existe o ya fue eliminado.';
                } else {
                    $_SESSION['flash_message'] = 'Registro eliminado correctamente.';
                    $_SESSION['flash_type'] = 'success';
                    header('Location: ?modulo=' . rawurlencode($moduleKey) . ($moduleKey === 'productos' ? '#catalogo' : ''), true, 303);
                    exit;
                }
            } catch (\PDOException $exception) {
                error_log('Error al eliminar registro de ' . $moduleKey . ': ' . $exception->getMessage());
                $errors['_form'] = 'No se pudo eliminar el registro. Verifica sus relaciones e inténtalo nuevamente.';
            } catch (RuntimeException $exception) {
                $errors['_form'] = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Error al eliminar registro de ' . $moduleKey . ': ' . $exception->getMessage());
                $errors['_form'] = 'No se pudo eliminar el registro. Inténtalo nuevamente.';
            }
        }
    } elseif ($productFormError !== null) {
        $errors['_form'] = $productFormError;
    } else {
        try {
            [$validatedValues, $errors] = $service->validate($moduleKey, $_POST);
        } catch (Throwable $exception) {
            error_log('Error al validar ' . $moduleKey . ': ' . $exception->getMessage());
            $errors = ['_form' => 'No se pudieron validar los datos. Verifica la conexión e inténtalo nuevamente.'];
        }

        if (!$errors) {
            try {
                if ($moduleKey === 'productos' && $operation === 'actualizar') {
                    if (!$service->updateProduct((int) $editingProductId, $validatedValues)) {
                        $errors['_form'] = 'El producto ya no existe y no se pudo actualizar.';
                    } else {
                        $_SESSION['flash_message'] = 'Producto actualizado correctamente.';
                    }
                } elseif ($moduleKey === 'productos' && $operation !== 'crear') {
                    $errors['_form'] = 'La operación solicitada no es válida.';
                } else {
                    $service->create($moduleKey, $validatedValues);
                    $_SESSION['flash_message'] = $module['success_message'] ?? $module['title'] . ' guardado correctamente.';
                }

                if ($errors) {
                    throw new RuntimeException($errors['_form']);
                }

                $_SESSION['flash_type'] = 'success';
                header('Location: ?modulo=' . rawurlencode($moduleKey) . ($moduleKey === 'productos' ? '#catalogo' : ''), true, 303);
                exit;
            } catch (RuntimeException $exception) {
                if (!$errors) {
                    $errors['_form'] = $exception->getMessage();
                }
            } catch (Throwable $exception) {
                error_log('Error al guardar ' . $moduleKey . ': ' . $exception->getMessage());
                $errors['_form'] = 'No se pudo guardar el registro. Verifica la conexión e inténtalo nuevamente.';
            }
        }
    }
}

$options = [];
$prerequisiteMessage = null;
$showListing = $module['show_listing'] ?? true;
$productFilters = [
    'busqueda' => '',
    'id_categoria' => null,
    'id_marca' => null,
    'id_proveedor' => null,
];
$filterErrors = [];
$productRecords = [];

if ($canRead) {
    try {
        $records = $showListing && $moduleKey !== 'productos' ? $service->list($moduleKey) : [];
    } catch (Throwable $exception) {
        error_log('Error al listar ' . $moduleKey . ': ' . $exception->getMessage());
        $records = [];
        $message = 'No se pudo cargar el listado. Verifica la conexión con MySQL.';
        $messageType = 'error';
    }
} else {
    $records = [];
}

if ($moduleKey === 'productos') {
    if ($canRead) {
        try {
            [$productFilters, $filterErrors] = $service->validateProductFilters($_GET);
            if (!$filterErrors) {
                $productRecords = $service->searchProducts($productFilters);
            }
        } catch (Throwable $exception) {
            error_log('Error al consultar productos: ' . $exception->getMessage());
            $message = 'No se pudo cargar el catálogo de productos. Verifica la conexión e inténtalo nuevamente.';
            $messageType = 'error';
        }
    } elseif ($canShowForm) {
        $prerequisiteMessage = 'Se requiere permiso de lectura para cargar categorías, marcas y proveedores.';
    }
}

if ($canRead) {
    try {
        $options = $service->options($moduleKey);
        foreach ($module['fields'] as $name => $field) {
            if (($field['type'] ?? '') === 'select' && $field['required'] && empty($options[$name])) {
                $prerequisiteMessage = 'Registra primero al menos una categoría, una marca y un proveedor antes de crear productos.';
                break;
            }
        }
    } catch (Throwable $exception) {
        error_log('Error al cargar opciones de ' . $moduleKey . ': ' . $exception->getMessage());
        $message = 'No se pudieron cargar los datos relacionados. Verifica la conexión e inténtalo nuevamente.';
        $messageType = 'error';
    }
}

$productFormTitle = $productAction === 'editar' ? 'Modificar producto' : 'Registrar producto';

require __DIR__ . '/app/Views/catalog.php';
