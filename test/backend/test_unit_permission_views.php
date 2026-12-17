<?php

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
// Arrange
$activeUserName = 'Usuario ficticio';
$activeRoleLabel = 'Ventas';
$authCsrfToken = 'test-auth-csrf-token';
$csrfToken = 'test-csrf-token';

$modules = ['productos' => ['title' => 'Productos']];
$module = ['title' => 'Productos', 'fields' => [], 'show_listing' => false];
$records = [];
$values = [];
$errors = [];
$options = [];
$message = null;
$messageType = 'success';
$prerequisiteMessage = null;
$showListing = false;
$canRead = true;
$canInsert = false;
$canModify = false;
$canDelete = false;
$canShowForm = false;
$productAction = 'listar';
$editingProductId = null;
$productFormTitle = 'Registrar producto';
$productFormError = null;
$productFilters = [
    'busqueda' => '',
    'id_categoria' => null,
    'id_marca' => null,
    'id_proveedor' => null,
];
$filterErrors = [];
$productRecords = [[
    'id' => 17,
    'nombre' => 'Producto ficticio de prueba',
    'descripcion' => 'Solo para la prueba de vista',
    'precio_compra' => '1.00',
    'precio_venta' => '2.00',
    'stock' => 3,
    'pasillo' => 2,
    'categoria' => 'Categoría ficticia',
    'marca' => 'Marca ficticia',
    'proveedor' => 'Proveedor ficticio',
]];
$_GET = ['modulo' => 'productos'];
$moduleKey = 'productos';

// Act
ob_start();
require __DIR__ . '/../../app/Views/catalog.php';
$productPage = ob_get_clean();

// Assert
$assert(
    !str_contains($productPage, 'name="_accion"')
        && !str_contains($productPage, 'Editar</a>')
        && !str_contains($productPage, 'Eliminar</button>')
        && str_contains($productPage, 'Producto ficticio de prueba'),
    'La vista de Productos debe permitir lectura y ocultar operaciones no autorizadas.'
);

// Arrange
$errors = ['_form' => 'Error ficticio de operación.'];

// Act
ob_start();
require __DIR__ . '/../../app/Views/catalog.php';
$productErrorPage = ob_get_clean();

// Assert
$assert(
    str_contains($productErrorPage, 'Error ficticio de operación.')
        && !str_contains($productErrorPage, 'name="_accion"'),
    'Los errores de una operación deben mostrarse aunque no se permita el formulario de alta.'
);

// Arrange
$modules = ['ventas' => ['title' => 'Ventas']];
$options = ['clientes' => [], 'metodos_pago' => [], 'productos' => []];
$values = [];
$errors = [];
$canInsert = false;
$message = null;
$messageType = 'success';
$csrfToken = 'test-csrf-token';

// Act
ob_start();
require __DIR__ . '/../../app/Views/sales.php';
$salesPage = ob_get_clean();

// Assert
$assert(
    !str_contains($salesPage, '<form method="post" action="?modulo=ventas">')
        && str_contains($salesPage, 'No tienes permiso para registrar ventas.'),
    'La vista de Ventas debe ocultar el formulario cuando falta Agregar.'
);

// Arrange
$canInsert = true;
$options = [
    'clientes' => [['id' => 17, 'nombre' => 'Cliente ficticio']],
    'metodos_pago' => [['id' => 3, 'nombre' => 'Pago ficticio']],
    'productos' => [
        ['id' => 8, 'nombre' => 'Producto ficticio', 'precio_venta' => '2.00', 'stock_disponible' => 1],
        ['id' => 9, 'nombre' => 'Sin precio ficticio', 'precio_venta' => null, 'stock_disponible' => 1],
        ['id' => 10, 'nombre' => 'Sin stock ficticio', 'precio_venta' => '2.00', 'stock_disponible' => 0],
    ],
];

// Act
ob_start();
require __DIR__ . '/../../app/Views/sales.php';
$salesPage = ob_get_clean();

// Assert
$assert(
    str_contains($salesPage, '<form method="post" action="?modulo=ventas">')
        && str_contains($salesPage, '17 — Cliente ficticio')
        && !str_contains($salesPage, 'correo'),
    'Agregar Ventas debe permitir seleccionar datos mínimos sin exponer correos.'
);
$assert(
    str_contains($salesPage, 'value="9" data-price="" data-stock="1" disabled')
        && str_contains($salesPage, 'value="10" data-price="2.00" data-stock="0" disabled'),
    'Los productos sin precio o existencias deben mostrarse deshabilitados.'
);

// Arrange
$modules = ['historial_ventas' => ['title' => 'Historial de ventas']];
$historyError = null;
$sale = null;
$sales = [['folio' => 'V-000001', 'created_at' => '2026-01-01', 'cliente' => 'Cliente ficticio', 'total' => '2.00']];

// Act
ob_start();
require __DIR__ . '/../../app/Views/sales_history.php';
$historyPage = ob_get_clean();

// Assert
$assert(
    str_contains($historyPage, 'V-000001')
        && str_contains($historyPage, 'historial_ventas&amp;folio=V-000001')
        && !str_contains($historyPage, '<form method="post" action="?modulo=historial_ventas"'),
    'El historial debe mostrar ventas y su detalle sin habilitar escrituras.'
);

// Arrange
$modules = ['precios' => ['title' => 'Precios']];
$canRead = true;
$canModify = false;
$errors = [];
$searchTerm = 'ficticio';
$searchResults = [[
    'id' => 17,
    'nombre' => 'Producto ficticio de prueba',
    'precio_venta' => '2.00',
]];
$selectedProduct = null;
$message = null;
$messageType = 'success';

// Act
ob_start();
require __DIR__ . '/../../app/Views/prices.php';
$pricesPage = ob_get_clean();

// Assert
$assert(
    !str_contains($pricesPage, '<form method="post" action="?modulo=precios"')
        && !str_contains($pricesPage, 'href="?modulo=precios&amp;id=')
        && str_contains($pricesPage, 'Producto ficticio de prueba'),
    'La vista de Precios debe permitir lectura sin exponer controles de modificación.'
);

// Arrange
$modules = ['ubicaciones' => ['title' => 'Ubicaciones']];
$canRead = true;
$canModify = true;
$locationProducts = [[
    'id' => 17,
    'nombre' => 'Producto ficticio de prueba',
    'categoria' => 'Categoría ficticia',
    'pasillo' => 2,
    'estante' => 4,
    'stock' => 3,
]];
$locationError = null;
$locationErrors = [];
$locationFormError = null;
$locationFormProductId = null;
$locationFormValues = [];
$locationFilters = ['busqueda' => '', 'pasillo' => ''];
$locationOptions = [
    'pasillo' => [['id' => '2', 'nombre' => 'Pasillo 2']],
    'estante' => [['id' => '4', 'nombre' => 'Estante 4']],
];
$locationFormAction = '?modulo=ubicaciones';
$activeRoleLabel = 'Almacén';
$message = null;
$messageType = 'success';
$_GET = ['modulo' => 'ubicaciones'];

// Act
ob_start();
require __DIR__ . '/../../app/Views/locations.php';
$locationsPage = ob_get_clean();

// Assert
$assert(
    str_contains($locationsPage, 'name="_accion" value="actualizar_ubicacion"')
        && str_contains($locationsPage, 'name="pasillo"')
        && str_contains($locationsPage, 'name="estante"')
        && !str_contains($locationsPage, 'name="precio_venta"')
        && !str_contains($locationsPage, 'name="stock"'),
    'La vista de Ubicaciones debe ofrecer solo controles de pasillo y estante.'
);

echo "Vistas con permisos efectivos: {$assertions} comprobaciones OK." . PHP_EOL;
