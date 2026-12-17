<?php

declare(strict_types=1);

use App\Repositories\CatalogRepository;
use App\Repositories\CheckoutOrderRepository;
use App\Repositories\SalesRepository;
use App\Services\CatalogService;
use App\Services\SalesException;
use App\Services\SalesService;

require_once __DIR__ . '/../../app/Repositories/SalesRepository.php';
require_once __DIR__ . '/../../app/Services/SalesService.php';
require_once __DIR__ . '/../../app/Repositories/CatalogRepository.php';
require_once __DIR__ . '/../../app/Services/CatalogService.php';
require_once __DIR__ . '/../../app/Repositories/CheckoutOrderRepositoryInterface.php';
require_once __DIR__ . '/../../app/Repositories/CheckoutOrderRepository.php';

function inventoryTestConnection(): PDO
{
    $database = getenv('INVENTORY_TEST_DB_NAME');
    $username = getenv('INVENTORY_TEST_DB_USER');
    if (!is_string($database)
        || !preg_match('/^ferreteria_oriental_mp_inventory_test_[a-z0-9_]+$/D', $database)
        || in_array($database, [
            'ferreteria_oriental',
            'ferreteria_oriental_mp_test',
            'ferreteria_oriental_mp_migration_test',
        ], true)) {
        throw new RuntimeException('Configura un nombre nuevo y aislado en INVENTORY_TEST_DB_NAME.');
    }
    if (!is_string($username) || $username === '') {
        throw new RuntimeException('Configura INVENTORY_TEST_DB_USER para la base temporal aislada.');
    }

    $host = getenv('INVENTORY_TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('INVENTORY_TEST_DB_PORT') ?: '3307';
    $password = getenv('INVENTORY_TEST_DB_PASSWORD');
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);

    $connection = new PDO($dsn, $username, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($connection->query('SELECT DATABASE()')->fetchColumn() !== $database) {
        throw new RuntimeException('La conexión no corresponde a la base temporal autorizada.');
    }

    return $connection;
}

function assertInventoryTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FALLÓ: ' . $message);
    }
}

function expectInventoryFailure(callable $operation, string $message): Throwable
{
    try {
        $operation();
    } catch (Throwable $exception) {
        return $exception;
    }

    throw new RuntimeException('FALLÓ (se esperaba un rechazo): ' . $message);
}

function runInventoryWorker(string $operation, array $arguments): array
{
    $command = array_merge(
        [PHP_BINARY, __FILE__, '--inventory-worker', $operation],
        array_map('strval', $arguments)
    );
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar el proceso de prueba concurrente.');
    }

    $ready = fgets($pipes[1]);
    if ($ready !== "READY\n") {
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        throw new RuntimeException('El proceso concurrente no quedó listo: ' . $error);
    }

    return [$process, $pipes];
}

function executeInventoryWorkers(array $workers): array
{
    foreach ($workers as [$process, $pipes]) {
        fwrite($pipes[0], "GO\n");
        fclose($pipes[0]);
    }

    $results = [];
    foreach ($workers as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException('Falló el proceso concurrente: ' . $error . $output);
        }
        $results[] = [$output, $error];
    }

    return $results;
}

if (($argv[1] ?? '') === '--inventory-worker') {
    $connection = inventoryTestConnection();
    $operation = (string) ($argv[2] ?? '');

    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'GO') {
        exit(2);
    }

    try {
        if ($operation === 'sale') {
            $service = new SalesService(new SalesRepository($connection));
            $folio = $service->register([
                'id_cliente' => (int) ($argv[3] ?? 0),
                'id_metodo_pago' => (int) ($argv[4] ?? 0),
                'items' => [[
                    'id' => (int) ($argv[5] ?? 0),
                    'cantidad' => (int) ($argv[6] ?? 0),
                ]],
            ]);
            fwrite(STDOUT, 'SOLD:' . $folio . PHP_EOL);
        } elseif ($operation === 'reserve') {
            $checkout = (new CheckoutOrderRepository($connection))->prepareCheckout(
                (int) ($argv[3] ?? 0),
                [['id' => (int) ($argv[4] ?? 0), 'cantidad' => 4]],
                (string) ($argv[5] ?? '')
            );
            fwrite(STDOUT, 'RESERVED:' . $checkout['sale_id'] . PHP_EOL);
        } elseif ($operation === 'edit') {
            (new CatalogRepository($connection))->updateProduct(
                (int) ($argv[3] ?? 0),
                ['stock' => (int) ($argv[4] ?? -1)]
            );
            fwrite(STDOUT, "UPDATED\n");
        } else {
            throw new RuntimeException('Operación concurrente de prueba desconocida.');
        }
    } catch (SalesException $exception) {
        fwrite(STDOUT, 'REJECTED:' . $exception->getMessage() . PHP_EOL);
    } catch (RuntimeException $exception) {
        $expectedFailure = ($operation === 'reserve'
                && str_contains($exception->getMessage(), 'Existencias insuficientes'))
            || ($operation === 'edit'
                && str_contains($exception->getMessage(), 'stock inferior'));
        if (!$expectedFailure) {
            fwrite(STDERR, $exception->getMessage() . PHP_EOL);
            exit(1);
        }
        fwrite(STDOUT, 'REJECTED:' . $exception->getMessage() . PHP_EOL);
    }
    exit(0);
}

$connection = inventoryTestConnection();
$requiredTables = ['producto', 'reserva_inventario', 'orden_mercado_pago'];
$tableCheck = $connection->prepare(
    'SELECT COUNT(*) FROM information_schema.tables '
    . 'WHERE table_schema = DATABASE() AND table_name = :table'
);
foreach ($requiredTables as $table) {
    $tableCheck->execute([':table' => $table]);
    assertInventoryTest((int) $tableCheck->fetchColumn() === 1, 'Falta una tabla de la migración en la base de prueba.');
}

$suffix = bin2hex(random_bytes(6));
$createdProducts = [];
$createdCategory = null;
$createdBrand = null;
$createdSupplier = null;
$createdCustomer = null;
$createdCashMethod = null;

try {
    $category = $connection->prepare(
        'INSERT INTO `categoria` (`nombre`) VALUES (:nombre)'
    );
    $category->execute([':nombre' => 'Fixture inventario ' . $suffix]);
    $createdCategory = (int) $connection->lastInsertId();

    $brand = $connection->prepare(
        'INSERT INTO `marca` (`nombre`, `pais_origen`) VALUES (:nombre, \'Fixture\')'
    );
    $brand->execute([':nombre' => 'Fixture inventario ' . $suffix]);
    $createdBrand = (int) $connection->lastInsertId();

    $supplier = $connection->prepare(
        'INSERT INTO `proveedor` (`nombre`, `contacto`) VALUES (:nombre, \'Fixture\')'
    );
    $supplier->execute([':nombre' => 'Fixture inventario ' . $suffix]);
    $createdSupplier = (int) $connection->lastInsertId();

    $customer = $connection->prepare(
        'INSERT INTO `cliente` (`nombre`) VALUES (:nombre)'
    );
    $customer->execute([':nombre' => 'Fixture inventario ' . $suffix]);
    $createdCustomer = (int) $connection->lastInsertId();

    $cashMethod = $connection->prepare(
        'INSERT INTO `metodo_pago` (`nombre`) VALUES (:nombre)'
    );
    $cashMethod->execute([':nombre' => 'Fixture inventario ' . $suffix]);
    $createdCashMethod = (int) $connection->lastInsertId();

    $mercadoPagoMethodId = $connection->query(
        'SELECT `id` FROM `metodo_pago` WHERE `codigo` = \'mercado_pago\''
    )->fetchColumn();
    assertInventoryTest($mercadoPagoMethodId !== false, 'Falta el método de pago preparado por el esquema.');

    $insertProduct = $connection->prepare(
        'INSERT INTO `producto` '
        . '(`nombre`, `id_categoria`, `id_marca`, `id_proveedor`, `stock`, `precio_venta`) '
        . 'VALUES (:nombre, :categoria, :marca, :proveedor, :stock, \'1.00\')'
    );
    $product = static function (string $name, int $stock) use (
        $connection,
        $insertProduct,
        $suffix,
        $createdCategory,
        $createdBrand,
        $createdSupplier,
        &$createdProducts
    ): int {
        $insertProduct->execute([
            ':nombre' => $name . ' ' . $suffix,
            ':categoria' => $createdCategory,
            ':marca' => $createdBrand,
            ':proveedor' => $createdSupplier,
            ':stock' => $stock,
        ]);
        $id = (int) $connection->lastInsertId();
        $createdProducts[] = $id;

        return $id;
    };

    $insertPendingReservation = static function (
        int $productId,
        int $quantity,
        string $reservationName
    ) use ($connection, $suffix, $createdCustomer, $mercadoPagoMethodId): int {
        $connection->beginTransaction();
        try {
            $sale = $connection->prepare(
                'INSERT INTO `venta` '
                . '(`folio`, `id_cliente`, `id_metodo_pago`, `total`, `estado`) '
                . 'VALUES (:folio, :cliente, :metodo, :total, \'pendiente_pago\')'
            );
            $sale->execute([
                ':folio' => 'IT-' . $suffix . '-' . $reservationName,
                ':cliente' => $createdCustomer,
                ':metodo' => $mercadoPagoMethodId,
                ':total' => number_format($quantity, 2, '.', ''),
            ]);
            $saleId = (int) $connection->lastInsertId();

            $detail = $connection->prepare(
                'INSERT INTO `detalle_venta` '
                . '(`id_venta`, `id_producto`, `cantidad`, `precio_unitario`, `subtotal`) '
                . 'VALUES (:venta, :producto, :cantidad, \'1.00\', :subtotal)'
            );
            $detail->execute([
                ':venta' => $saleId,
                ':producto' => $productId,
                ':cantidad' => $quantity,
                ':subtotal' => number_format($quantity, 2, '.', ''),
            ]);

            $reservation = $connection->prepare(
                'INSERT INTO `reserva_inventario` '
                . '(`id_venta`, `id_producto`, `nombre_producto`, `cantidad`, `estado`, `expira_at`) '
                . 'VALUES (:venta, :producto, :nombre, :cantidad, \'reservada\', '
                . 'DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 180 SECOND))'
            );
            $reservation->execute([
                ':venta' => $saleId,
                ':producto' => $productId,
                ':nombre' => $reservationName,
                ':cantidad' => $quantity,
            ]);

            $reserveStock = $connection->prepare(
                'UPDATE `producto` SET `stock_reservado` = `stock_reservado` + :cantidad '
                . 'WHERE `id` = :producto AND (`stock` - `stock_reservado`) >= :cantidad_minima'
            );
            $reserveStock->execute([
                ':cantidad' => $quantity,
                ':producto' => $productId,
                ':cantidad_minima' => $quantity,
            ]);
            if ($reserveStock->rowCount() !== 1) {
                throw new RuntimeException('No se pudo preparar la fixture de reserva.');
            }

            $order = $connection->prepare(
                'INSERT INTO `orden_mercado_pago` '
                . '(`id_venta`, `referencia_externa`, `clave_idempotencia_creacion`, '
                . '`hash_solicitud`, `estado`, `importe`, `moneda`) '
                . 'VALUES (:venta, :referencia, :clave, :hash, \'pendiente\', :importe, \'MXN\')'
            );
            $order->execute([
                ':venta' => $saleId,
                ':referencia' => 'IT-' . $suffix . '-' . $reservationName,
                ':clave' => sprintf(
                    '%s-%s-%s-%s-%s',
                    bin2hex(random_bytes(4)),
                    bin2hex(random_bytes(2)),
                    bin2hex(random_bytes(2)),
                    bin2hex(random_bytes(2)),
                    bin2hex(random_bytes(6))
                ),
                ':hash' => hash('sha256', $reservationName . $suffix),
                ':importe' => number_format($quantity, 2, '.', ''),
            ]);
            $connection->commit();

            return $saleId;
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    };

    $normalProductId = $product('Sin reserva', 5);
    $reservedProductId = $product('Con reserva', 10);
    $insertPendingReservation($reservedProductId, 7, 'reserva-base');
    $editingProductId = $product('Edición con reserva', 10);
    $insertPendingReservation($editingProductId, 7, 'reserva-edicion');
    $concurrentProductId = $product('Ventas concurrentes', 10);
    $insertPendingReservation($concurrentProductId, 1, 'reserva-concurrencia');
    $concurrentEditProductId = $product('Edición concurrente', 7);
    $consumedProductId = $product('Reserva consumida', 4);
    $consumedSaleId = $insertPendingReservation($consumedProductId, 2, 'reserva-consumida');
    $connection->prepare(
        'UPDATE `producto` SET `stock` = `stock` - 2, `stock_reservado` = `stock_reservado` - 2 '
        . 'WHERE `id` = :id'
    )->execute([':id' => $consumedProductId]);
    $connection->prepare(
        'UPDATE `reserva_inventario` SET `estado` = \'consumida\' WHERE `id_venta` = :venta'
    )->execute([':venta' => $consumedSaleId]);
    $releasedProductId = $product('Reserva liberada', 4);
    $releasedSaleId = $insertPendingReservation($releasedProductId, 2, 'reserva-liberada');
    $connection->prepare(
        'UPDATE `producto` SET `stock_reservado` = `stock_reservado` - 2 WHERE `id` = :id'
    )->execute([':id' => $releasedProductId]);
    $connection->prepare(
        'UPDATE `reserva_inventario` SET `estado` = \'liberada\' WHERE `id_venta` = :venta'
    )->execute([':venta' => $releasedSaleId]);
    $checkoutProductId = $product('Expiración', 4);

    $salesService = new SalesService(new SalesRepository($connection));
    $options = $salesService->formOptions();
    $reservedOption = null;
    foreach ($options['productos'] as $option) {
        if ((int) $option['id'] === $reservedProductId) {
            $reservedOption = $option;
            break;
        }
    }
    assertInventoryTest(
        $reservedOption !== null && (int) $reservedOption['stock_disponible'] === 3,
        'La interfaz debe recibir stock físico menos stock reservado.'
    );

    $normalFolio = $salesService->register([
        'id_cliente' => $createdCustomer,
        'id_metodo_pago' => $createdCashMethod,
        'items' => [['id' => $normalProductId, 'cantidad' => 2]],
    ]);
    $stockQuery = $connection->prepare(
        'SELECT `stock`, `stock_reservado` FROM `producto` WHERE `id` = :id'
    );
    $stockQuery->execute([':id' => $normalProductId]);
    $normalStock = $stockQuery->fetch();
    assertInventoryTest(
        $normalFolio !== '' && (int) $normalStock['stock'] === 3
            && (int) $normalStock['stock_reservado'] === 0,
        'Una venta sin reservas debe conservar el descuento tradicional.'
    );

    $reservedFolio = $salesService->register([
        'id_cliente' => $createdCustomer,
        'id_metodo_pago' => $createdCashMethod,
        'items' => [['id' => $reservedProductId, 'cantidad' => 3]],
    ]);
    $stockQuery->execute([':id' => $reservedProductId]);
    $reservedStock = $stockQuery->fetch();
    assertInventoryTest(
        $reservedFolio !== '' && (int) $reservedStock['stock'] === 7
            && (int) $reservedStock['stock_reservado'] === 7,
        'La venta tradicional no debe consumir unidades reservadas.'
    );

    $insufficient = expectInventoryFailure(
        static fn () => $salesService->register([
            'id_cliente' => $createdCustomer,
            'id_metodo_pago' => $createdCashMethod,
            'items' => [['id' => $reservedProductId, 'cantidad' => 1]],
        ]),
        'No debe vender unidades reservadas.'
    );
    assertInventoryTest(
        $insufficient instanceof SalesException
            && str_contains($insufficient->getMessage(), 'Disponibles para vender: 0'),
        'El rechazo debe informar el inventario neto disponible.'
    );

    $catalogRepository = new CatalogRepository($connection);
    $catalogService = new CatalogService($catalogRepository);
    assertInventoryTest(
        $catalogRepository->updateProduct($editingProductId, ['stock' => 8]),
        'Se debe permitir editar stock sin bajar de las reservas.'
    );
    assertInventoryTest(
        $catalogRepository->updateProduct($editingProductId, ['stock' => 7]),
        'Se debe permitir que el stock físico iguale las reservas.'
    );
    $belowReserved = expectInventoryFailure(
        static fn () => $catalogRepository->updateProduct($editingProductId, ['stock' => 6]),
        'No debe permitir bajar stock por debajo de lo reservado.'
    );
    assertInventoryTest(
        $belowReserved instanceof RuntimeException
            && str_contains($belowReserved->getMessage(), 'stock inferior'),
        'El rechazo del stock menor a reservas debe ser explícito.'
    );
    $negativeStock = expectInventoryFailure(
        static fn () => $catalogService->updateProduct($editingProductId, ['stock' => -1]),
        'No debe permitir stock negativo.'
    );
    assertInventoryTest(
        $negativeStock instanceof RuntimeException
            && str_contains($negativeStock->getMessage(), 'no negativo'),
        'El rechazo de stock negativo debe ser explícito.'
    );
    assertInventoryTest(
        $catalogRepository->updateProduct($normalProductId, ['stock' => 2]),
        'Se debe permitir editar stock cuando no hay reservas.'
    );

    $workers = [
        runInventoryWorker('sale', [
            $createdCustomer,
            $createdCashMethod,
            $concurrentProductId,
            5,
        ]),
        runInventoryWorker('sale', [
            $createdCustomer,
            $createdCashMethod,
            $concurrentProductId,
            5,
        ]),
    ];
    $workerResults = array_map(
        static fn (array $result): string => $result[0],
        executeInventoryWorkers($workers)
    );
    $soldCount = count(array_filter($workerResults, static fn (string $output): bool => str_contains($output, 'SOLD:')));
    $rejectedCount = count(array_filter($workerResults, static fn (string $output): bool => str_contains($output, 'REJECTED:')));
    $stockQuery->execute([':id' => $concurrentProductId]);
    $concurrentStock = $stockQuery->fetch();
    assertInventoryTest(
        $soldCount === 1 && $rejectedCount === 1
            && (int) $concurrentStock['stock'] === 5
            && (int) $concurrentStock['stock_reservado'] === 1,
        'Dos ventas competidoras no deben consumir la última unidad reservada.'
    );

    $raceWorkers = [
        runInventoryWorker('reserve', [
            $createdCustomer,
            $concurrentEditProductId,
            'race-' . bin2hex(random_bytes(12)),
        ]),
        runInventoryWorker('edit', [$concurrentEditProductId, 3]),
    ];
    $raceResults = array_map(
        static fn (array $result): string => $result[0],
        executeInventoryWorkers($raceWorkers)
    );
    $raceStockQuery = $connection->prepare(
        'SELECT `stock`, `stock_reservado` FROM `producto` WHERE `id` = :id'
    );
    $raceStockQuery->execute([':id' => $concurrentEditProductId]);
    $raceStock = $raceStockQuery->fetch();
    $reservationWon = count(array_filter(
        $raceResults,
        static fn (string $result): bool => str_contains($result, 'RESERVED:')
    )) === 1;
    $editWon = count(array_filter(
        $raceResults,
        static fn (string $result): bool => str_contains($result, 'UPDATED')
    )) === 1;
    assertInventoryTest(
        ($reservationWon xor $editWon)
            && (int) $raceStock['stock'] >= (int) $raceStock['stock_reservado'],
        'La edición y la reserva concurrentes deben preservar stock físico >= stock reservado.'
    );

    $checkoutRepository = new CheckoutOrderRepository($connection);
    $checkoutRepository->releaseReservations($consumedSaleId);
    $checkoutRepository->releaseReservations($releasedSaleId);
    $checkoutRepository->releaseReservations($releasedSaleId);
    $inactiveReservationQuery = $connection->prepare(
        'SELECT r.`estado`, p.`stock`, p.`stock_reservado` '
        . 'FROM `reserva_inventario` r INNER JOIN `producto` p ON p.`id` = r.`id_producto` '
        . 'WHERE r.`id_venta` = :venta'
    );
    foreach ([
        [$consumedSaleId, 'consumida', 2, 0],
        [$releasedSaleId, 'liberada', 4, 0],
    ] as [$saleId, $reservationState, $physicalStock, $reservedStock]) {
        $inactiveReservationQuery->execute([':venta' => $saleId]);
        $inactive = $inactiveReservationQuery->fetch();
        assertInventoryTest(
            $inactive['estado'] === $reservationState
                && (int) $inactive['stock'] === $physicalStock
                && (int) $inactive['stock_reservado'] === $reservedStock,
            'No se debe alterar inventario de reservas consumidas ni liberarlas dos veces.'
        );
    }

    $requestKey = sprintf(
        '%s-%s-%s-%s-%s',
        bin2hex(random_bytes(4)),
        bin2hex(random_bytes(2)),
        bin2hex(random_bytes(2)),
        bin2hex(random_bytes(2)),
        bin2hex(random_bytes(6))
    );
    $checkout = $checkoutRepository->prepareCheckout(
        $createdCustomer,
        [['id' => $checkoutProductId, 'cantidad' => 2]],
        $requestKey
    );
    $expiryQuery = $connection->prepare(
        'SELECT r.`id`, r.`estado`, r.`expira_at`, r.`created_at`, '
        . 'TIMESTAMPDIFF(SECOND, r.`created_at`, r.`expira_at`) AS `ttl_seconds`, '
        . 'v.`estado` AS `venta_estado`, o.`estado` AS `orden_estado`, p.`stock_reservado` '
        . 'FROM `reserva_inventario` r '
        . 'INNER JOIN `venta` v ON v.`id` = r.`id_venta` '
        . 'INNER JOIN `orden_mercado_pago` o ON o.`id_venta` = v.`id` '
        . 'INNER JOIN `producto` p ON p.`id` = r.`id_producto` '
        . 'WHERE r.`id_venta` = :venta'
    );
    $expiryQuery->execute([':venta' => $checkout['sale_id']]);
    $expiry = $expiryQuery->fetch();
    assertInventoryTest(
        $expiry !== false && (int) $expiry['ttl_seconds'] === 180
            && $expiry['estado'] === 'reservada',
        'La reserva debe usar hora de MariaDB y expirar exactamente 180 segundos después.'
    );

    $checkoutRepository->prepareCheckout(
        $createdCustomer,
        [['id' => $checkoutProductId, 'cantidad' => 2]],
        $requestKey
    );
    $expiryQuery->execute([':venta' => $checkout['sale_id']]);
    $expiryAfterRetry = $expiryQuery->fetch();
    assertInventoryTest(
        $expiryAfterRetry['expira_at'] === $expiry['expira_at'],
        'Reintentar una clave local no debe extender la reserva.'
    );

    $expireFixture = $connection->prepare(
        'UPDATE `reserva_inventario` SET `expira_at` = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 SECOND) '
        . 'WHERE `id_venta` = :venta AND `estado` = \'reservada\''
    );
    $expireFixture->execute([':venta' => $checkout['sale_id']]);
    $expiredResult = $checkoutRepository->processExpiredReservations(10);
    assertInventoryTest(
        $expiredResult['liberadas'] === 0
            && count($expiredResult['reconciliacion_requerida']) === 1
            && (int) $expiredResult['reconciliacion_requerida'][0]['venta_id'] === (int) $checkout['sale_id'],
        'Una reserva vencida con orden pendiente debe quedar en reconciliación, no liberarse.'
    );
    $expiredRetry = expectInventoryFailure(
        static fn () => $checkoutRepository->prepareCheckout(
            $createdCustomer,
            [['id' => $checkoutProductId, 'cantidad' => 2]],
            $requestKey
        ),
        'Un reintento vencido no debe reutilizar ni extender la reserva.'
    );
    assertInventoryTest(
        $expiredRetry instanceof RuntimeException
            && str_contains($expiredRetry->getMessage(), 'requiere reconciliación'),
        'Un checkout vencido debe detenerse para reconciliación.'
    );
    $pendingRelease = expectInventoryFailure(
        static fn () => $checkoutRepository->releaseReservations((int) $checkout['sale_id']),
        'No debe liberar una orden pendiente o de estado desconocido.'
    );
    assertInventoryTest(
        $pendingRelease instanceof RuntimeException
            && str_contains($pendingRelease->getMessage(), 'no confirma'),
        'El método de liberación debe exigir un estado terminal confirmado.'
    );
    $expiryQuery->execute([':venta' => $checkout['sale_id']]);
    $expiryAfterBlockedRelease = $expiryQuery->fetch();
    assertInventoryTest(
        $expiryAfterBlockedRelease['estado'] === 'reservada'
            && $expiryAfterBlockedRelease['venta_estado'] === 'pendiente_pago'
            && $expiryAfterBlockedRelease['orden_estado'] === 'pendiente'
            && (int) $expiryAfterBlockedRelease['stock_reservado'] === 2,
        'El vencimiento sin reconciliación debe conservar venta, reserva e inventario.'
    );

    echo "Integración de inventario y reservas: comprobaciones OK." . PHP_EOL;
} finally {
    if ($createdCustomer !== null) {
        $sales = $connection->prepare('SELECT `id` FROM `venta` WHERE `id_cliente` = :cliente');
        $sales->execute([':cliente' => $createdCustomer]);
        $saleIds = array_map('intval', $sales->fetchAll(PDO::FETCH_COLUMN));
        if ($saleIds !== []) {
            $placeholders = [];
            $parameters = [];
            foreach ($saleIds as $index => $saleId) {
                $placeholder = ':sale_' . $index;
                $placeholders[] = $placeholder;
                $parameters[$placeholder] = $saleId;
            }
            $saleList = implode(', ', $placeholders);
            foreach (['reserva_inventario', 'detalle_venta', 'orden_mercado_pago'] as $table) {
                $cleanup = $connection->prepare(
                    'DELETE FROM `' . $table . '` WHERE `id_venta` IN (' . $saleList . ')'
                );
                $cleanup->execute($parameters);
            }
            $removeSales = $connection->prepare(
                'DELETE FROM `venta` WHERE `id` IN (' . $saleList . ')'
            );
            $removeSales->execute($parameters);
        }
        if ($createdProducts !== []) {
            $placeholders = [];
            $parameters = [];
            foreach ($createdProducts as $index => $productId) {
                $placeholder = ':product_' . $index;
                $placeholders[] = $placeholder;
                $parameters[$placeholder] = $productId;
            }
            $removeProducts = $connection->prepare(
                'DELETE FROM `producto` WHERE `id` IN (' . implode(', ', $placeholders) . ')'
            );
            $removeProducts->execute($parameters);
        }
        $connection->prepare('DELETE FROM `cliente` WHERE `id` = :id')->execute([':id' => $createdCustomer]);
        $connection->prepare('DELETE FROM `metodo_pago` WHERE `id` = :id')->execute([':id' => $createdCashMethod]);
        $connection->prepare('DELETE FROM `proveedor` WHERE `id` = :id')->execute([':id' => $createdSupplier]);
        $connection->prepare('DELETE FROM `marca` WHERE `id` = :id')->execute([':id' => $createdBrand]);
        $connection->prepare('DELETE FROM `categoria` WHERE `id` = :id')->execute([':id' => $createdCategory]);
    }
}
