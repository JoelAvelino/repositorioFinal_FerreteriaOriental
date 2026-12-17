<?php

use App\Repositories\CatalogRepository;
use App\Services\CatalogService;

require __DIR__ . '/../../app/Repositories/CatalogRepository.php';
require __DIR__ . '/../../app/Services/CatalogService.php';

class LocationUpdateTestRepository extends CatalogRepository
{
    public array $updates = [];
    public array $locationSearches = [];
    public bool $productExists = true;

    public function __construct()
    {
    }

    public function updateProductLocation(int $id, ?int $aisle, ?int $shelf): bool
    {
        $this->updates[] = [
            'id' => $id,
            'pasillo' => $aisle,
            'estante' => $shelf,
        ];

        return $this->productExists;
    }

    public function searchProductsForLocations(array $filters): array
    {
        $this->locationSearches[] = $filters;

        return [];
    }
}

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$assertThrows = static function (callable $operation, string $message) use ($assert): void {
    // Act
    $caught = null;
    try {
        $operation();
    } catch (RuntimeException $exception) {
        $caught = $exception;
    }

    // Assert
    $assert($caught !== null, $message);
};

// Arrange
$repository = new LocationUpdateTestRepository();
$service = new CatalogService($repository);

// Act
$filters = $service->validateLocationFilters([
    'busqueda' => '  taladro  ',
    'pasillo' => ' 3 ',
]);

// Assert
$assert(
    $filters === [[
        'busqueda' => 'taladro',
        'id_producto' => null,
        'pasillo' => '3',
    ], []],
    'La búsqueda y el filtro de pasillo deben conservar la normalización existente.'
);
// Act
$service->searchProductsForLocations($filters[0]);

// Assert
$assert(
    $repository->locationSearches === [[
        'busqueda' => 'taladro',
        'id_producto' => null,
        'pasillo' => '3',
    ]],
    'Los filtros validados deben llegar a la consulta de ubicaciones.'
);
// Act
$idFilters = $service->validateLocationFilters([
    'busqueda' => ' 0012 ',
    'pasillo' => '',
]);

// Assert
$assert(
    $idFilters[0]['id_producto'] === 12 && $idFilters[0]['busqueda'] === '0012',
    'La búsqueda por código debe mantener el identificador normalizado para la consulta.'
);
// Act
$assignedLocation = $service->updateProductLocation(12, '3', '7');

// Assert
$assert(
    $assignedLocation,
    'Debe ser posible asignar o modificar pasillo y estante.'
);
$assert(
    $repository->updates[0] === ['id' => 12, 'pasillo' => 3, 'estante' => 7],
    'La operación específica debe enviar únicamente el producto y sus dos campos de ubicación.'
);
// Act
$clearedLocation = $service->updateProductLocation(12, '', '');

// Assert
$assert(
    $clearedLocation,
    'Debe ser posible limpiar ambas ubicaciones.'
);
$assert(
    $repository->updates[1] === ['id' => 12, 'pasillo' => null, 'estante' => null],
    'La limpieza debe persistir valores nulos solo en los campos de ubicación.'
);

// Arrange
$beforeInvalidRequests = count($repository->updates);

// Act y Assert
$assertThrows(
    static fn () => $service->updateProductLocation(12, '11', '1'),
    'El pasillo debe respetar el rango existente.'
);
$assertThrows(
    static fn () => $service->updateProductLocation(12, '1', '16'),
    'El estante debe respetar el rango existente.'
);
$assertThrows(
    static fn () => $service->updateProductLocation(12, '', '2'),
    'No debe permitirse un estante sin pasillo.'
);
$assertThrows(
    static fn () => $service->updateProductLocation(12, ['precio_venta' => '0.01'], ''),
    'La operación no debe aceptar campos arbitrarios del producto.'
);

// Assert
$assert(
    count($repository->updates) === $beforeInvalidRequests,
    'Los valores inválidos no deben llegar al repositorio.'
);

// Arrange
$repository->productExists = false;

// Act
$missingProductUpdated = $service->updateProductLocation(999, '1', '1');

// Assert
$assert(
    !$missingProductUpdated,
    'La operación debe informar si el producto ya no existe.'
);

echo "Actualización aislada de ubicaciones: {$assertions} comprobaciones OK." . PHP_EOL;
