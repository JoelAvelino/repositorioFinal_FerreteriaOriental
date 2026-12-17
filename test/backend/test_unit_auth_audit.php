<?php

use App\Repositories\AuditRepository;

require __DIR__ . '/../../app/Repositories/AuditRepository.php';

class AuditCapturePdo extends PDO
{
    public array $executions = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new AuditCaptureStatement($this, $query);
    }
}

class AuditCaptureStatement extends PDOStatement
{
    private AuditCapturePdo $owner;
    private string $query;

    public function __construct(AuditCapturePdo $owner, string $query)
    {
        $this->owner = $owner;
        $this->query = $query;
    }

    public function execute(?array $params = null): bool
    {
        $this->owner->executions[] = [
            'query' => $this->query,
            'parameters' => $params ?? [],
        ];

        return true;
    }
}

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

function testEventosDeAutenticacion(
    AuditRepository $audit,
    AuditCapturePdo $connection,
    callable $assert
): void {
    // Arrange
    $actorId = 9;

    // Act
    $audit->recordLoginFailed();
    $audit->recordLoginSucceeded($actorId);
    $audit->recordLogout($actorId);
    $audit->recordAccessDenied($actorId, 'productos', 'productos', 'modificar');

    // Assert
    $assert(
        count($connection->executions) === 4,
        'Los eventos de autenticación y denegación deben persistirse mediante el repositorio de auditoría.'
    );
    $failure = $connection->executions[0]['parameters'];
    $assert(
        $failure[':event'] === 'autenticacion.fallida'
            && $failure[':actor_id'] === null
            && $failure[':target_id'] === null,
        'Un login fallido no debe incluir identificadores que revelen la cuenta probada.'
    );
    $denialDetails = json_decode(
        $connection->executions[3]['parameters'][':details'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    $assert(
        $connection->executions[1]['parameters'][':event'] === 'autenticacion.iniciada'
            && $connection->executions[2]['parameters'][':event'] === 'autenticacion.cerrada'
            && $connection->executions[3]['parameters'][':event'] === 'autorizacion.denegada'
            && $denialDetails === [
                'ruta' => 'productos',
                'modulo' => 'productos',
                'accion' => 'modificar',
            ],
        'La auditoría debe guardar actor/evento/objetivo y solo detalles no sensibles.'
    );
    $serializedAudit = json_encode($connection->executions, JSON_THROW_ON_ERROR);
    $assert(
        !str_contains($serializedAudit, 'password')
            && !str_contains($serializedAudit, 'csrf')
            && !str_contains($serializedAudit, 'session_id'),
        'Los eventos de seguridad no deben registrar contraseñas, tokens ni IDs de sesión.'
    );
}

function testAuditoriaNuevasAcciones(
    AuditRepository $audit,
    AuditCapturePdo $connection,
    callable $assert
): void {
    // Arrange
    $actorId = 9;

    // Act
    $audit->recordAccessDenied($actorId, 'productos', 'productos', 'consultar');
    $audit->recordPermissionExceptionChanged($actorId, 10, 'productos', 'agregar', 'creada', 'permitir');
    $newDenial = json_decode($connection->executions[4]['parameters'][':details'], true, 512, JSON_THROW_ON_ERROR);
    $newException = json_decode($connection->executions[5]['parameters'][':details'], true, 512, JSON_THROW_ON_ERROR);

    // Assert
    $assert(
        $newDenial['accion'] === 'consultar' && $newException['accion'] === 'agregar',
        'La auditoría debe aceptar las nuevas acciones sin modificar eventos anteriores.'
    );
}

$connection = new AuditCapturePdo();
$audit = new AuditRepository($connection);
testEventosDeAutenticacion($audit, $connection, $assert);
testAuditoriaNuevasAcciones($audit, $connection, $assert);

echo "Auditoría de autenticación: {$assertions} comprobaciones OK." . PHP_EOL;
