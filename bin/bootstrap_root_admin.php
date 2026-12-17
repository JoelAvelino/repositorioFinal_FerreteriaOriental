<?php

require_once __DIR__ . '/../app/Support/CliGuard.php';

if (!\App\Support\CliGuard::isCli(PHP_SAPI)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/Database.php';
require_once __DIR__ . '/../app/Repositories/UserRepository.php';
require_once __DIR__ . '/../app/Repositories/RoleRepository.php';
require_once __DIR__ . '/../app/Repositories/AuditRepository.php';
require_once __DIR__ . '/../app/Services/UserInputValidator.php';
require_once __DIR__ . '/../app/Services/RootAdministratorBootstrapService.php';
require_once __DIR__ . '/../app/Support/HiddenPrompt.php';

use App\Database;
use App\Repositories\AuditRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\RootAdministratorBootstrapService;
use App\Support\HiddenPrompt;

$exitCode = 0;
try {
    fwrite(STDOUT, 'Nombre de usuario: ');
    $usernameInput = fgets(STDIN);
    if (!is_string($usernameInput)) {
        throw new InvalidArgumentException('No se pudo leer el nombre de usuario.');
    }

    $username = rtrim($usernameInput, "\r\n");
    $password = HiddenPrompt::readPassword();
    $confirmation = HiddenPrompt::readPassword();

    $config = require __DIR__ . '/../config/database.php';
    $connection = (new Database($config))->getConnection();
    $users = new UserRepository($connection);
    $roles = new RoleRepository($connection);
    $audit = new AuditRepository($connection);
    $service = new RootAdministratorBootstrapService($users, $roles, $audit);
    $userId = $service->createInitialRoot($username, $password, $confirmation);

    $password = '';
    $confirmation = '';
    fwrite(STDOUT, 'Administrador Raíz creado correctamente (ID ' . $userId . ').' . PHP_EOL);
} catch (\InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} catch (\PDOException $exception) {
    fwrite(STDERR, 'No fue posible acceder al almacenamiento; confirme que la migración esté aplicada.' . PHP_EOL);
    $exitCode = 1;
} catch (\RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    $password = '';
    $confirmation = '';
}

if ($exitCode !== 0) {
    exit($exitCode);
}
