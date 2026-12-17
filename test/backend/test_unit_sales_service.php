<?php

declare(strict_types=1);

use App\Repositories\SalesRepository;
use App\Services\SalesException;
use App\Services\SalesService;

$autoload = __DIR__ . '/../../vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $file = __DIR__ . '/../../app/' . $relative;
    if (file_exists($file)) {
        require_once $file;
    }
});

assert(true);
ini_set('zend.assertions', '1');
ini_set('assert.exception', '1');

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("FALLÓ: $message");
    }
}

function assertThrowsSalesException(callable $fn, string $message): void
{
    // Act
    $caught = null;
    try {
        $fn();
    } catch (SalesException $exception) {
        $caught = $exception;
    }

    // Assert
    if ($caught !== null) {
        return;
    }
    throw new RuntimeException("FALLÓ (se esperaba SalesException): $message");
}

/**
 * Doble en memoria de SalesRepository para pruebas unitarias aisladas.
 */
final class InMemorySalesRepository extends SalesRepository
{
    public array $customers = [1 => ['id' => 1, 'nombre' => 'Cliente Mostrador']];
    public array $paymentMethods = [1 => ['id' => 1, 'nombre' => 'Efectivo']];
    public array $products = [
        10 => ['id' => 10, 'nombre' => 'Martillo 16oz', 'stock' => 5, 'stock_reservado' => 0, 'precio_venta' => '150.50'],
        20 => ['id' => 20, 'nombre' => 'Clavo 2in kg', 'stock' => 2, 'stock_reservado' => 0, 'precio_venta' => '45.00'],
    ];
    public array $insertedSales = [];
    public array $insertedDetails = [];
    public array $decrements = [];
    public ?array $saleByFolio = ['folio' => 'V-000001', 'total' => '301.00'];
    public bool $failDecrement = false;

    public function __construct()
    {
        // Evita abrir conexión real a BD en pruebas unitarias
    }

    public function formOptions(): array
    {
        return [
            'customers' => $this->customers,
            'payment_methods' => $this->paymentMethods,
            'products' => $this->products,
        ];
    }

    public function listSales(): array
    {
        return $this->insertedSales;
    }

    public function findSaleByFolio(string $folio): ?array
    {
        return $this->saleByFolio;
    }

    public function transaction(callable $callback): mixed
    {
        return $callback();
    }

    public function referenceExists(string $table, int $id): bool
    {
        return match ($table) {
            'cliente' => isset($this->customers[$id]),
            'metodo_pago' => isset($this->paymentMethods[$id]),
            default => false,
        };
    }

    public function lockProducts(array $productIds): array
    {
        $found = [];
        foreach ($productIds as $id) {
            if (isset($this->products[(int) $id])) {
                $found[(int) $id] = $this->products[(int) $id];
            }
        }
        return $found;
    }

    public function insertSale(int $customerId, int $paymentMethodId, string $total): array
    {
        $folio = sprintf('V-%06d', count($this->insertedSales) + 1);
        $sale = [
            'id' => count($this->insertedSales) + 1,
            'folio' => $folio,
            'id_cliente' => $customerId,
            'id_metodo_pago' => $paymentMethodId,
            'total' => $total,
        ];
        $this->insertedSales[] = $sale;
        return $sale;
    }

    public function insertSaleDetail(int $saleId, array $item): void
    {
        $this->insertedDetails[] = ['sale_id' => $saleId] + $item;
    }

    public function decrementStock(int $productId, int $quantity): bool
    {
        if ($this->failDecrement
            || $quantity > $this->products[$productId]['stock'] - $this->products[$productId]['stock_reservado']) {
            return false;
        }
        $this->decrements[] = ['id' => $productId, 'cantidad' => $quantity];
        $this->products[$productId]['stock'] -= $quantity;
        return true;
    }
}

// Arrange
$repo = new InMemorySalesRepository();
$service = new SalesService($repo);

// 1. findSaleByFolio: formato válido y formato inválido
// Act
$found = $service->findSaleByFolio('  V-000001  ');

// Assert
assertTrue(is_array($found) && $found['folio'] === 'V-000001', 'Debe encontrar folio válido con espacios recortados');

// Act y Assert
assertThrowsSalesException(
    static fn () => $service->findSaleByFolio('123'),
    'Folio sin prefijo V- y 6 dígitos debe lanzar SalesException'
);
assertThrowsSalesException(
    static fn () => $service->findSaleByFolio('V-12'),
    'Folio con menos de 6 dígitos debe lanzar SalesException'
);

// 2. validate(): entrada válida
// Act
[$clean, $errors] = $service->validate([
    'id_cliente' => '1',
    'id_metodo_pago' => '1',
    'producto_id' => ['10', '20'],
    'cantidad' => ['2', '1'],
]);

// Assert
assertTrue($errors === [], 'Entrada válida no debe generar errores');
assertTrue($clean['id_cliente'] === 1 && count($clean['items']) === 2, 'Debe normalizar cliente e items');

// 3. validate(): productos duplicados y cantidad inválida
// Act
[, $dupErrors] = $service->validate([
    'id_cliente' => '1',
    'id_metodo_pago' => '1',
    'producto_id' => ['10', '10'],
    'cantidad' => ['1', '1'],
]);

// Assert
assertTrue(isset($dupErrors['productos']), 'Debe marcar error cuando se repite un producto');

// Act
[, $qtyErrors] = $service->validate([
    'id_cliente' => '1',
    'id_metodo_pago' => '1',
    'producto_id' => ['10'],
    'cantidad' => ['0'],
]);

// Assert
assertTrue(isset($qtyErrors['productos']), 'Debe marcar error cuando la cantidad es 0');

// 4. register(): venta exitosa calcula total y descuenta stock
// Act
$folio = $service->register([
    'id_cliente' => 1,
    'id_metodo_pago' => 1,
    'items' => [
        ['id' => 10, 'cantidad' => 2], // 2 * 150.50 = 301.00
        ['id' => 20, 'cantidad' => 1], // 1 * 45.00  = 45.00 -> total 346.00
    ],
]);

// Assert
assertTrue($folio === 'V-000001', 'Debe regresar el folio generado');
assertTrue($repo->insertedSales[0]['total'] === '346.00', 'Total calculado debe ser 346.00');
assertTrue($repo->products[10]['stock'] === 3, 'Stock del producto 10 debe bajar de 5 a 3');
assertTrue($repo->products[20]['stock'] === 1, 'Stock del producto 20 debe bajar de 2 a 1');

// 5. register(): precio cero es válido y conserva los importes de cero
// Arrange
$repo->products[30] = [
    'id' => 30,
    'nombre' => 'Producto gratuito',
    'stock' => 2,
    'stock_reservado' => 0,
    'precio_venta' => '0.00',
];

// Act
$zeroFolio = $service->register([
    'id_cliente' => 1,
    'id_metodo_pago' => 1,
    'items' => [['id' => 30, 'cantidad' => 1]],
]);

// Assert
assertTrue($zeroFolio === 'V-000002', 'Debe registrar una venta con precio de cero.');
assertTrue($repo->insertedSales[1]['total'] === '0.00', 'La venta de precio cero debe tener total cero.');
assertTrue(
    $repo->insertedDetails[2]['precio_unitario'] === '0.00' && $repo->insertedDetails[2]['subtotal'] === '0.00',
    'La línea de precio cero debe conservar sus importes como cero.'
);

// 6. register(): precios negativos no se aceptan aunque lleguen de persistencia
// Arrange
$repo->products[40] = [
    'id' => 40,
    'nombre' => 'Precio inválido',
    'stock' => 2,
    'stock_reservado' => 0,
    'precio_venta' => '-0.01',
];
$saleCountBeforeNegativePrice = count($repo->insertedSales);

// Act y Assert
assertThrowsSalesException(
    static fn () => $service->register([
        'id_cliente' => 1,
        'id_metodo_pago' => 1,
        'items' => [['id' => 40, 'cantidad' => 1]],
    ]),
    'Un precio de venta negativo debe lanzar SalesException'
);
assertTrue(
    count($repo->insertedSales) === $saleCountBeforeNegativePrice,
    'Un precio de venta negativo no debe crear una venta.'
);

// 7. register(): stock insuficiente lanza SalesException
// Act y Assert
assertThrowsSalesException(
    static fn () => $service->register([
        'id_cliente' => 1,
        'id_metodo_pago' => 1,
        'items' => [['id' => 20, 'cantidad' => 50]],
    ]),
    'Cantidad mayor al stock disponible debe lanzar SalesException'
);

// Arrange
$repo->products[50] = [
    'id' => 50,
    'nombre' => 'Producto con reservas',
    'stock' => 10,
    'stock_reservado' => 7,
    'precio_venta' => '2.00',
];

// Act
$reservedStockSale = $service->register([
    'id_cliente' => 1,
    'id_metodo_pago' => 1,
    'items' => [['id' => 50, 'cantidad' => 3]],
]);

// Assert
assertTrue($reservedStockSale === 'V-000003', 'Debe vender solo las unidades no reservadas.');
assertTrue(
    $repo->products[50]['stock'] === 7 && $repo->products[50]['stock_reservado'] === 7,
    'La venta tradicional no debe consumir unidades reservadas.'
);
// Arrange
$salesBeforeReservedOverage = count($repo->insertedSales);

// Act
$reservedOverageException = null;
try {
    $service->register([
        'id_cliente' => 1,
        'id_metodo_pago' => 1,
        'items' => [['id' => 50, 'cantidad' => 1]],
    ]);
} catch (SalesException $exception) {
    $reservedOverageException = $exception;
}

// Assert
if ($reservedOverageException === null) {
    throw new RuntimeException('FALLÓ: se vendió inventario completamente reservado.');
}
assertTrue(
    str_contains($reservedOverageException->getMessage(), 'Disponibles para vender: 0'),
    'El mensaje debe indicar el disponible neto.'
);
assertTrue(
    count($repo->insertedSales) === $salesBeforeReservedOverage,
    'Un exceso sobre el disponible reservado no debe registrar una venta.'
);

// Arrange
$repo->products[60] = [
    'id' => 60,
    'nombre' => 'Producto de ventas concurrentes',
    'stock' => 10,
    'stock_reservado' => 1,
    'precio_venta' => '1.00',
];

// Act
$firstConcurrentSale = $service->register([
    'id_cliente' => 1,
    'id_metodo_pago' => 1,
    'items' => [['id' => 60, 'cantidad' => 5]],
]);

// Assert
assertTrue($firstConcurrentSale !== '', 'La primera venta con unidades disponibles debe registrarse.');

// Act y Assert
assertThrowsSalesException(
    static fn () => $service->register([
        'id_cliente' => 1,
        'id_metodo_pago' => 1,
        'items' => [['id' => 60, 'cantidad' => 5]],
    ]),
    'Una segunda venta no debe consumir las reservas tras agotarse el disponible.'
);
assertTrue(
    $repo->products[60]['stock'] === 5 && $repo->products[60]['stock_reservado'] === 1,
    'Las ventas competidoras deben dejar intacto el inventario reservado.'
);

// 8. register(): cliente inexistente lanza SalesException
// Act y Assert
assertThrowsSalesException(
    static fn () => $service->register([
        'id_cliente' => 999,
        'id_metodo_pago' => 1,
        'items' => [['id' => 10, 'cantidad' => 1]],
    ]),
    'Cliente inexistente debe lanzar SalesException'
);

echo "OK: Todas las pruebas unitarias de SalesService (backend) pasaron correctamente.\n";