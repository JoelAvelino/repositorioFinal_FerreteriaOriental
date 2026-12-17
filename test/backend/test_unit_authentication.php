<?php

use App\Repositories\UserRepository;
use App\Services\AuthenticationService;
use App\Support\LoginAttemptLimiter;
use App\Support\SessionManager;

require __DIR__ . '/../../app/Repositories/UserRepository.php';
require __DIR__ . '/../../app/Services/AuthenticationService.php';
require __DIR__ . '/../../app/Support/LoginAttemptLimiter.php';
require __DIR__ . '/../../app/Support/SessionManager.php';

class AuthenticationTestUserRepository extends UserRepository
{
    public array $users = [];
    public int $lookups = 0;

    public function __construct(array $users)
    {
        $this->users = $users;
    }

    public function findForAuthenticationByUsername(string $username): ?array
    {
        $this->lookups++;

        return $this->users[$username] ?? null;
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
$password = 'ClaveIndividualSegura123';
$repository = new AuthenticationTestUserRepository([
    'usuario.activo' => [
        'id' => 7,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'activo' => 1,
        'version_sesion' => 4,
    ],
    'usuario.inactivo' => [
        'id' => 8,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'activo' => 0,
        'version_sesion' => 1,
    ],
]);
$authentication = new AuthenticationService($repository);

// Act
$authenticated = $authentication->authenticate('usuario.activo', $password);

// Assert
$assert(
    $authenticated === ['id' => 7, 'version_sesion' => 4],
    'El login correcto debe devolver solo el ID y la versión de sesión.'
);
// Act
$wrongPassword = $authentication->authenticate('usuario.activo', 'ClaveIncorrecta123');

// Assert
$assert(
    $wrongPassword === null,
    'Una contraseña incorrecta debe rechazarse.'
);
// Act
$missingUser = $authentication->authenticate('usuario.inexistente', $password);

// Assert
$assert(
    $missingUser === null,
    'Un usuario inexistente debe rechazarse.'
);
// Act
$inactiveUser = $authentication->authenticate('usuario.inactivo', $password);

// Assert
$assert(
    $inactiveUser === null,
    'Un usuario inactivo debe rechazarse aunque la contraseña sea correcta.'
);
// Arrange
$oversizedPassword = str_repeat('x', 73);

// Act
$oversizedPasswordResult = $authentication->authenticate('usuario.activo', $oversizedPassword);

// Assert
$assert(
    $oversizedPasswordResult === null,
    'El login debe rechazar contraseñas que excedan el límite de almacenamiento.'
);
// Act
$emptyUsernameResult = $authentication->authenticate('   ', $password);

// Assert
$assert(
    $emptyUsernameResult === null,
    'Un nombre de usuario vacío debe rechazarse.'
);

// Arrange
$repository->users['usuário.activo'] = $repository->users['usuario.activo'];
$attemptStatePath = tempnam(sys_get_temp_dir(), 'ferreteria-login-alias-');
if ($attemptStatePath === false) {
    throw new RuntimeException('No se pudo crear el archivo temporal de prueba.');
}

try {
    $limiter = new LoginAttemptLimiter($attemptStatePath);
    $ipAddress = '192.0.2.20';
    $attemptIdentity = null;
    $retryAfter = 0;
    $attemptAdmission = static function (
        ?int $accountId,
        string $normalizedUsername
    ) use ($limiter, $ipAddress, &$attemptIdentity, &$retryAfter): bool {
        $attemptIdentity = $accountId === null
            ? 'username:' . $normalizedUsername
            : 'account:' . $accountId;
        $retryAfter = $limiter->reserveAttempt($ipAddress, $attemptIdentity);

        return $retryAfter === 0;
    };

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $usernameVariant = $attempt % 2 === 0
            ? 'usuario.activo'
            : 'usuário.activo';
        // Act
        $variantResult = $authentication->authenticate(
            $usernameVariant,
            'ClaveIncorrecta123',
            $attemptAdmission
        );

        // Assert
        $assert(
            $variantResult === null,
            'Las variantes de un usuario deben seguir rechazando una contraseña incorrecta.'
        );
    }

    // Act
    $accountBlocked = $attemptIdentity === 'account:7'
        && $limiter->retryAfter($ipAddress, 'account:7') > 0;
    $otherAccountAvailable = $accountBlocked
        && $limiter->retryAfter($ipAddress, 'account:8') === 0;

    // Assert
    $assert(
        $attemptIdentity === 'account:7'
            && $accountBlocked
            && $otherAccountAvailable,
        'Los nombres equivalentes resueltos a la misma cuenta deben compartir el límite.'
    );
    // Act
    $blockedAuthentication = $authentication->authenticate(
        'usuario.activo',
        $password,
        $attemptAdmission
    );
    $accountStillBlocked = $blockedAuthentication === null && $retryAfter > 0
        && $limiter->retryAfter($ipAddress, 'account:7') > 0;
    // Assert
    $assert(
        $blockedAuthentication === null
            && $retryAfter > 0
            && $accountStillBlocked,
        'El intento posterior a cinco fallos debe rechazarse aunque la contraseña sea correcta.'
    );
} finally {
    if (is_file($attemptStatePath)) {
        unlink($attemptStatePath);
    }
}

// Arrange
ini_set('session.use_cookies', '1');
session_id(bin2hex(random_bytes(16)));
$sessions = new SessionManager();
$previousSecureCookieSetting = getenv('APP_FORCE_SECURE_SESSION_COOKIE');
putenv('APP_FORCE_SECURE_SESSION_COOKIE=true');
try {
    // Act
    $sessions->start();
    $cookieParameters = session_get_cookie_params();

    // Assert
    $assert(
        $cookieParameters['secure'] === true,
        'La cookie de sesión debe poder forzarse a Secure cuando HTTPS termina en un proxy.'
    );
} finally {
    if ($previousSecureCookieSetting === false) {
        putenv('APP_FORCE_SECURE_SESSION_COOKIE');
    } else {
        putenv('APP_FORCE_SECURE_SESSION_COOKIE=' . $previousSecureCookieSetting);
    }
}
// Arrange
$_SESSION = [
    'role' => 'administrador',
    'auth_csrf_token' => 'token-antiguo',
    'csrf_token' => 'csrf-antiguo',
];
$oldSessionId = session_id();

// Act
$anonymousToken = $sessions->prepareAnonymousSession();

// Assert
$assert(
    session_id() !== $oldSessionId
        && !isset($_SESSION['role'])
        && !isset($_SESSION['csrf_token']),
    'Una sesión antigua basada solo en role debe perder su identidad y rotar el ID.'
);
$assert(
    is_string($anonymousToken) && strlen($anonymousToken) === 64,
    'El formulario de login debe recibir un token CSRF válido.'
);
// Arrange
$invalidSessionId = session_id();
$_SESSION = ['user_id' => 'no-valido', 'version_sesion' => 1];

// Act
$sessions->prepareAnonymousSession();

// Assert
$assert(
    session_id() !== $invalidSessionId
        && !isset($_SESSION['user_id'])
        && !isset($_SESSION['version_sesion']),
    'Una identidad malformada en sesión debe limpiarse y no conservar acceso.'
);

// Arrange
$preAuthenticationSessionId = session_id();

// Act
$sessionAuthenticated = $sessions->authenticate($authenticated['id'], $authenticated['version_sesion']);

// Assert
$assert(
    $sessionAuthenticated,
    'La sesión debe establecerse después de un login válido.'
);
$assert(
    session_id() !== $preAuthenticationSessionId,
    'El ID de sesión debe regenerarse al autenticar.'
);
$assert(
    $_SESSION['user_id'] === 7
        && $_SESSION['version_sesion'] === 4
        && !isset($_SESSION['password'])
        && !isset($_SESSION['password_hash'])
        && !isset($_SESSION['role']),
    'La sesión solo debe guardar identidad, versión y tokens técnicos.'
);
// Act
$currentVersionAccepted = $sessions->hasCurrentVersion(4);
$staleVersionRejected = $currentVersionAccepted && !$sessions->hasCurrentVersion(5);

// Assert
$assert(
    $currentVersionAccepted && $staleVersionRejected,
    'La versión almacenada debe invalidarse cuando cambia en la base de datos.'
);
// Act
$firstFailureAudited = $sessions->shouldAudit('login_failure');
$repeatedFailureSuppressed = $firstFailureAudited && !$sessions->shouldAudit('login_failure');
$accessDenialAudited = $repeatedFailureSuppressed && $sessions->shouldAudit('access_denied');

// Assert
$assert(
    $firstFailureAudited && $repeatedFailureSuppressed && $accessDenialAudited,
    'La auditoría repetitiva debe limitarse sin ocultar eventos de otro tipo.'
);

// Act
$sessions->destroy();

// Assert
$assert(
    session_status() === PHP_SESSION_NONE && $_SESSION === [],
    'El logout debe destruir los datos de sesión.'
);

echo "Autenticación y sesiones: {$assertions} comprobaciones OK." . PHP_EOL;
