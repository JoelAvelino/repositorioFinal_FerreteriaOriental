<?php

use App\Database;
use App\Repositories\CatalogRepository;
use App\Services\CatalogService;

require __DIR__ . '/../app/Database.php';
require __DIR__ . '/../app/Repositories/CatalogRepository.php';
require __DIR__ . '/../app/Services/CatalogService.php';

$config = require __DIR__ . '/../config/database.php';
$connection = (new Database($config))->getConnection();
$service = new CatalogService(new CatalogRepository($connection));
$suffix = bin2hex(random_bytes(5));
$tests = 0;

$assert = static function (bool $condition, string $message) use (&$tests): void {
    $tests++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$connection->beginTransaction();

try {
    $cases = [
        ['categorias', ['nombre' => 'Prueba categoria ' . $suffix, 'descripcion' => 'Dato ficticio de prueba']],
        ['marcas', ['nombre' => 'Prueba marca ' . $suffix, 'pais_origen' => 'Pais ficticio']],
        ['proveedores', ['nombre' => 'Prueba proveedor ' . $suffix, 'contacto' => 'Contacto de prueba', 'telefono' => (string) random_int(1000000000, 9999999999), 'correo' => 'prueba-' . $suffix . '@gmail.com']],
    ];

    foreach ($cases as [$module, $input]) {
        [$values, $errors] = $service->validate($module, $input);
        $assert($errors === [], "La validación de {$module} rechazó datos de prueba válidos.");
        $service->create($module, $values);
        $listedNames = array_column($service->list($module), 'nombre');
        $assert(in_array($input['nombre'], $listedNames, true), "El registro de {$module} no apareció en el listado.");
    }

    foreach ($cases as [$module, $input]) {
        $duplicateRejected = false;
        try {
            $service->create($module, $input);
        } catch (RuntimeException $exception) {
            $duplicateRejected = $exception->getMessage() === 'Ya existe un registro con ese nombre.';
        }
        $assert($duplicateRejected, "No se informó correctamente un nombre duplicado en {$module}.");
    }

    [, $categoryErrors] = $service->validate('categorias', ['nombre' => ' ', 'descripcion' => '']);
    $assert(isset($categoryErrors['nombre']), 'No se rechazó el nombre vacío de categoría.');

    [, $malformedCategoryErrors] = $service->validate('categorias', ['nombre' => ['valor no permitido'], 'descripcion' => '']);
    $assert(isset($malformedCategoryErrors['nombre']), 'No se rechazó el nombre con tipo de dato inválido.');

    [, $brandErrors] = $service->validate('marcas', ['nombre' => 'Marca ficticia', 'pais_origen' => '']);
    $assert(isset($brandErrors['pais_origen']), 'No se rechazó el país de origen vacío.');

    [, $supplierErrors] = $service->validate('proveedores', [
        'nombre' => 'Proveedor ficticio',
        'contacto' => 'Contacto',
        'telefono' => '9511234567',
        'correo' => 'no-es-correo',
    ]);
    $assert(isset($supplierErrors['correo']), 'No se rechazó el correo inválido.');

    [, $phoneErrors] = $service->validate('proveedores', [
        'nombre' => 'Proveedor ficticio',
        'contacto' => 'Contacto',
        'telefono' => '12',
        'correo' => 'valido@gmail.com',
    ]);
    $assert(isset($phoneErrors['telefono']), 'No se rechazó el teléfono con formato inválido.');

    $referenceIds = [];
    foreach (['id_categoria' => 'categorias', 'id_marca' => 'marcas', 'id_proveedor' => 'proveedores'] as $field => $module) {
        $options = $service->options('productos')[$field];
        $fixtureName = [
            'id_categoria' => $cases[0][1]['nombre'],
            'id_marca' => $cases[1][1]['nombre'],
            'id_proveedor' => $cases[2][1]['nombre'],
        ][$field];
        $option = array_values(array_filter(
            $options,
            static fn (array $item): bool => $item['nombre'] === $fixtureName
        ));
        $assert(count($option) === 1, "No se encontró en el selector la opción de prueba para {$module}.");
        $referenceIds[$field] = (int) $option[0]['id'];
    }

    $aisleOptions = $service->options('productos')['pasillo'];
    $assert(
        count($aisleOptions) === 10
        && $aisleOptions[0] === ['id' => '1', 'nombre' => 'Pasillo 1']
        && $aisleOptions[9] === ['id' => '10', 'nombre' => 'Pasillo 10'],
        'El selector no presentó exactamente los pasillos del 1 al 10.'
    );
    $shelfOptions = $service->options('productos')['estante'];
    $assert(
        count($shelfOptions) === 15
        && $shelfOptions[0] === ['id' => '1', 'nombre' => 'Estante 1']
        && $shelfOptions[14] === ['id' => '15', 'nombre' => 'Estante 15'],
        'El selector no presentó exactamente los estantes del 1 al 15.'
    );

    $productInput = array_merge([
        'nombre' => 'Prueba producto ' . $suffix,
        'descripcion' => 'Producto ficticio para prueba',
        'precio_compra' => '12.50',
        'precio_venta' => '20.00',
        'stock' => '7',
        'pasillo' => '1',
        'estante' => '1',
    ], $referenceIds);
    [$productValues, $productErrors] = $service->validate('productos', $productInput);
    $assert($productErrors === [], 'La validación de producto rechazó campos o referencias válidas.');
    $service->create('productos', $productValues);
    $productQuery = $connection->prepare(
        'SELECT id, nombre, id_categoria, id_marca, id_proveedor, stock, precio_compra, precio_venta, pasillo, estante FROM producto WHERE nombre = :nombre'
    );
    $productQuery->execute([':nombre' => $productInput['nombre']]);
    $savedProduct = $productQuery->fetch();
    $assert($savedProduct !== false, 'El producto de prueba no se persistió.');
    $savedProductId = (int) $savedProduct['id'];
    $assert((int) $savedProduct['id_categoria'] === $referenceIds['id_categoria'], 'No se persistió el id de categoría seleccionado.');
    $assert((int) $savedProduct['id_marca'] === $referenceIds['id_marca'], 'No se persistió el id de marca seleccionado.');
    $assert((int) $savedProduct['id_proveedor'] === $referenceIds['id_proveedor'], 'No se persistió el id de proveedor seleccionado.');
    $assert((int) $savedProduct['stock'] === 7, 'No se persistió el stock ingresado.');
    $assert($savedProduct['pasillo'] === '1', 'No se persistió el pasillo seleccionado al registrar.');
    $assert($savedProduct['estante'] === '1', 'No se persistió el estante seleccionado al registrar.');

    $productAt10 = $productInput;
    $productAt10['nombre'] = 'Producto límite pasillo 10 estante 15 ' . $suffix;
    $productAt10['pasillo'] = '10';
    $productAt10['estante'] = '15';
    [$productAt10Values, $productAt10Errors] = $service->validate('productos', $productAt10);
    $assert($productAt10Errors === [], 'La validación rechazó el pasillo 10.');
    $service->create('productos', $productAt10Values);
    $productAt10Query = $connection->prepare('SELECT pasillo, estante FROM producto WHERE nombre = :nombre');
    $productAt10Query->execute([':nombre' => $productAt10['nombre']]);
    $savedProductAt10 = $productAt10Query->fetch();
    $assert(
        $savedProductAt10 !== false && $savedProductAt10['pasillo'] === '10' && $savedProductAt10['estante'] === '15',
        'No se guardó la combinación del pasillo 10 con el estante 15.'
    );

    [$filters, $filterErrors] = $service->validateProductFilters([
        'busqueda' => $productInput['nombre'],
        'id_categoria' => (string) $referenceIds['id_categoria'],
        'id_marca' => (string) $referenceIds['id_marca'],
        'id_proveedor' => (string) $referenceIds['id_proveedor'],
    ]);
    $assert($filterErrors === [], 'Los filtros válidos de catálogo fueron rechazados.');
    $filteredProducts = $service->searchProducts($filters);
    $assert(count($filteredProducts) === 1, 'La búsqueda y los filtros no encontraron únicamente el producto coincidente.');
    $assert($filteredProducts[0]['pasillo'] === '1', 'El catálogo no muestra el pasillo del producto.');
    $assert($filteredProducts[0]['categoria'] === $cases[0][1]['nombre'], 'El catálogo no muestra la categoría relacionada.');
    $assert($filteredProducts[0]['marca'] === $cases[1][1]['nombre'], 'El catálogo no muestra la marca relacionada.');
    $assert($filteredProducts[0]['proveedor'] === $cases[2][1]['nombre'], 'El catálogo no muestra el proveedor relacionado.');
    $assert((int) $filteredProducts[0]['stock'] === 7, 'El catálogo no muestra la existencia del producto.');

    [$noMatchFilters, $noMatchErrors] = $service->validateProductFilters(['busqueda' => 'producto inexistente ' . $suffix]);
    $assert($noMatchErrors === [] && $service->searchProducts($noMatchFilters) === [], 'La búsqueda sin coincidencias no devolvió un resultado vacío.');

    [$invalidFilterValues, $invalidFilterErrors] = $service->validateProductFilters(['id_categoria' => '999999999']);
    $assert(isset($invalidFilterErrors['id_categoria']), 'Se aceptó un filtro con categoría inexistente.');

    $loadedProduct = $service->findProduct($savedProductId);
    $assert($loadedProduct !== null && $loadedProduct['nombre'] === $productInput['nombre'], 'No se cargaron los datos del producto para edición.');
    $assert($loadedProduct['pasillo'] === '1', 'No se cargó el pasillo actual para editar.');
    $assert($loadedProduct['estante'] === '1', 'No se cargó el estante actual para editar.');
    $editedInput = array_merge($productInput, [
        'nombre' => 'Producto editado ' . $suffix,
        'descripcion' => 'Descripción modificada de prueba',
        'precio_compra' => '15.75',
        'precio_venta' => '25.50',
        'stock' => '9',
        'pasillo' => '10',
        'estante' => '15',
        '_accion' => 'actualizar',
        '_id' => (string) $savedProductId,
    ]);
    [$editedValues, $editErrors] = $service->validate('productos', $editedInput);
    $assert($editErrors === [], 'La validación de la edición rechazó valores válidos.');
    $assert($service->updateProduct($savedProductId, $editedValues), 'La actualización del producto no reportó que el registro existe.');
    $updatedProduct = $service->findProduct($savedProductId);
    $assert($updatedProduct['nombre'] === $editedInput['nombre'], 'El nombre actualizado no se persistió.');
    $assert($updatedProduct['descripcion'] === $editedInput['descripcion'], 'La descripción actualizada no se persistió.');
    $assert((int) $updatedProduct['stock'] === 9, 'La existencia actualizada no se persistió.');
    $assert((int) $updatedProduct['id_categoria'] === $referenceIds['id_categoria'], 'La edición no mantuvo la categoría asociada.');
    $assert((int) $updatedProduct['id_marca'] === $referenceIds['id_marca'], 'La edición no mantuvo la marca asociada.');
    $assert((int) $updatedProduct['id_proveedor'] === $referenceIds['id_proveedor'], 'La edición no mantuvo el proveedor asociado.');
    $assert($updatedProduct['pasillo'] === '10', 'La edición no actualizó el pasillo de 1 a 10.');
    $assert($updatedProduct['estante'] === '15', 'La edición no actualizó el estante de 1 a 15.');
    [$updatedFilters] = $service->validateProductFilters(['busqueda' => $editedInput['nombre']]);
    $assert(count($service->searchProducts($updatedFilters)) === 1, 'La búsqueda no refleja el producto con sus datos actualizados.');
    $assert(!$service->updateProduct(4294967295, $editedValues), 'Se indicó éxito al actualizar un producto inexistente.');

    $unlocatedProductName = 'Producto existente sin ubicación ' . $suffix;
    $insertUnlocated = $connection->prepare(
        'INSERT INTO producto (nombre, id_categoria, id_marca, id_proveedor, stock) '
        . 'VALUES (:nombre, :categoria, :marca, :proveedor, 2)'
    );
    $insertUnlocated->execute([
        ':nombre' => $unlocatedProductName,
        ':categoria' => $referenceIds['id_categoria'],
        ':marca' => $referenceIds['id_marca'],
        ':proveedor' => $referenceIds['id_proveedor'],
    ]);
    $unlocatedProductId = (int) $connection->lastInsertId();
    $unlocatedEditInput = array_merge($productInput, [
        'nombre' => $unlocatedProductName . ' editado',
        'pasillo' => '',
        'estante' => '',
        '_accion' => 'actualizar',
        '_id' => (string) $unlocatedProductId,
    ]);
    [$unlocatedValues, $unlocatedErrors] = $service->validate('productos', $unlocatedEditInput);
    $assert($unlocatedErrors === [], 'La edición no permitió conservar un producto sin ubicación.');
    $assert(
        !array_key_exists('pasillo', $unlocatedValues) && !array_key_exists('estante', $unlocatedValues),
        'La edición de un producto sin ubicación asignó valores automáticamente.'
    );
    $assert($service->updateProduct($unlocatedProductId, $unlocatedValues), 'No se actualizó el producto ficticio sin ubicación.');
    $unlocatedAfterEdit = $service->findProduct($unlocatedProductId);
    $assert(
        $unlocatedAfterEdit['pasillo'] === null && $unlocatedAfterEdit['estante'] === null,
        'La edición modificó la ubicación vacía del producto existente.'
    );

    $productWithoutStock = $productInput;
    $productWithoutStock['nombre'] .= ' sin stock';
    $productWithoutStock['stock'] = '';
    [$defaultStockValues, $defaultStockErrors] = $service->validate('productos', $productWithoutStock);
    $assert($defaultStockErrors === [] && !array_key_exists('stock', $defaultStockValues), 'El stock vacío no usa el valor predeterminado documentado.');
    $service->create('productos', $defaultStockValues);
    $defaultStockQuery = $connection->prepare('SELECT stock FROM producto WHERE nombre = :nombre');
    $defaultStockQuery->execute([':nombre' => $productWithoutStock['nombre']]);
    $assert((int) $defaultStockQuery->fetchColumn() === 0, 'La base de datos no aplicó el stock predeterminado.');

    $invalidReferenceInput = $productInput;
    $invalidReferenceInput['id_marca'] = '4294967295';
    [, $invalidReferenceErrors] = $service->validate('productos', $invalidReferenceInput);
    $assert(isset($invalidReferenceErrors['id_marca']), 'Se aceptó un identificador de marca inexistente.');

    $invalidPriceInput = $productInput;
    $invalidPriceInput['precio_compra'] = '12.345';
    [, $invalidPriceErrors] = $service->validate('productos', $invalidPriceInput);
    $assert(isset($invalidPriceErrors['precio_compra']), 'Se aceptó un precio con más decimales que DECIMAL(10,2).');

    foreach (['precio_compra', 'precio_venta'] as $priceField) {
        $negativePriceInput = $productInput;
        $negativePriceInput[$priceField] = '-0.01';
        [, $negativePriceErrors] = $service->validate('productos', $negativePriceInput);
        $assert(isset($negativePriceErrors[$priceField]), "Se aceptó un valor negativo para {$priceField}.");
    }

    foreach (['', '0', '11', '-1', '1.5', '1e0'] as $invalidAisle) {
        $invalidAisleInput = $productInput;
        $invalidAisleInput['pasillo'] = $invalidAisle;
        [, $invalidAisleErrors] = $service->validate('productos', $invalidAisleInput);
        $assert(isset($invalidAisleErrors['pasillo']), "Se aceptó el pasillo inválido '{$invalidAisle}'.");
    }

    $decimalAisleInput = $productInput;
    $decimalAisleInput['pasillo'] = 1.5;
    [, $decimalAisleErrors] = $service->validate('productos', $decimalAisleInput);
    $assert(isset($decimalAisleErrors['pasillo']), 'Se aceptó un pasillo decimal con tipo numérico.');

    foreach (['0', '16', '-1', '1.5', '1e0'] as $invalidShelf) {
        $invalidShelfInput = $productInput;
        $invalidShelfInput['estante'] = $invalidShelf;
        [, $invalidShelfErrors] = $service->validate('productos', $invalidShelfInput);
        $assert(isset($invalidShelfErrors['estante']), "Se aceptó el estante inválido '{$invalidShelf}'.");
    }

    $decimalShelfInput = $productInput;
    $decimalShelfInput['estante'] = 1.5;
    [, $decimalShelfErrors] = $service->validate('productos', $decimalShelfInput);
    $assert(isset($decimalShelfErrors['estante']), 'Se aceptó un estante decimal con tipo numérico.');

    $shelfWithoutAisleInput = $productInput;
    $shelfWithoutAisleInput['pasillo'] = '';
    [, $shelfWithoutAisleErrors] = $service->validate('productos', $shelfWithoutAisleInput);
    $assert(isset($shelfWithoutAisleErrors['estante']), 'Se aceptó asignar un estante sin pasillo.');

    $zeroPriceInput = $productInput;
    $zeroPriceInput['precio_compra'] = '0.00';
    $zeroPriceInput['precio_venta'] = '0.00';
    [, $zeroPriceErrors] = $service->validate('productos', $zeroPriceInput);
    $assert($zeroPriceErrors === [], 'Se rechazó el precio permitido de $0.00.');

    $invalidStockInput = $productInput;
    $invalidStockInput['stock'] = '2147483648';
    [, $invalidStockErrors] = $service->validate('productos', $invalidStockInput);
    $assert(isset($invalidStockErrors['stock']), 'Se aceptó un stock fuera del rango INT de MySQL.');

    $missingProductFields = $productInput;
    $missingProductFields['nombre'] = '';
    $missingProductFields['id_categoria'] = '';
    [, $missingProductErrors] = $service->validate('productos', $missingProductFields);
    $assert(isset($missingProductErrors['nombre'], $missingProductErrors['id_categoria']), 'No se validaron los campos obligatorios del producto.');

    $foreignKeyRejected = false;
    try {
        $invalidInsert = $connection->prepare(
            'INSERT INTO producto (nombre, id_categoria, id_marca, id_proveedor) VALUES (:nombre, :id_categoria, :id_marca, :id_proveedor)'
        );
        $invalidInsert->execute([
            ':nombre' => 'FK inválida ' . $suffix,
            ':id_categoria' => 4294967295,
            ':id_marca' => $referenceIds['id_marca'],
            ':id_proveedor' => $referenceIds['id_proveedor'],
        ]);
    } catch (PDOException $exception) {
        $foreignKeyRejected = isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1452;
    }
    $assert($foreignKeyRejected, 'MySQL no rechazó la referencia foránea inválida.');

    echo "Pruebas de módulos de catálogo: {$tests} comprobaciones OK." . PHP_EOL;
} finally {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }
}
