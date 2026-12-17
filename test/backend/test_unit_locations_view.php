<?php

function renderLocationsView(array $variables): string
{
    extract($variables, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/../../app/Views/locations.php';

    return (string) ob_get_clean();
}

// Arrange
$baseVariables = [
    'modules' => ['ubicaciones' => ['title' => 'Ubicaciones']],
    'activeUserName' => 'almacen',
    'activeRoleLabel' => 'Almacén',
    'authCsrfToken' => 'auth-csrf-token',
    'csrfToken' => 'form-csrf-token',
    'message' => 'La ubicación se actualizó.',
    'messageType' => 'success',
    'locationFilters' => ['busqueda' => '', 'pasillo' => ''],
    'locationErrors' => [],
    'locationError' => null,
    'locationFormError' => null,
    'locationFormProductId' => null,
    'locationFormValues' => [],
    'canRead' => true,
    'canModify' => true,
    'locationProducts' => [
        [
            'id' => 12,
            'nombre' => 'Tornillo de prueba',
            'categoria' => 'Fijación',
            'pasillo' => '3',
            'estante' => '7',
            'stock' => 25,
        ],
        [
            'id' => 13,
            'nombre' => 'Clavo de prueba',
            'categoria' => 'Fijación',
            'pasillo' => null,
            'estante' => null,
            'stock' => 0,
        ],
    ],
    'locationOptions' => [
        'pasillo' => [['id' => 3, 'nombre' => 'Pasillo 3']],
        'estante' => [['id' => 7, 'nombre' => 'Estante 7']],
    ],
    'locationFormAction' => '?modulo=ubicaciones',
];

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

function testVistaConPermisoDeModificacion(array $variables, callable $assert): void
{
    // Arrange
    $datos = $variables;

    // Act
    $html = renderLocationsView($datos);

    // Assert
    $assert(
        str_contains($html, 'locations-main')
            && str_contains($html, 'location-filters')
            && str_contains($html, 'locations-table'),
        'La vista debe usar los contenedores específicos para el diseño de ubicaciones.'
    );
    $assert(
        str_contains($html, 'Tornillo de prueba')
            && str_contains($html, 'Fijación')
            && str_contains($html, 'Stock</span>25')
            && str_contains($html, 'Sin ubicación'),
        'La tabla debe conservar los datos de producto y señalar los productos sin ubicación.'
    );
    $assert(
        str_contains($html, 'name="csrf_token"')
            && str_contains($html, 'name="pasillo"')
            && str_contains($html, 'name="estante"')
            && str_contains($html, 'Guardar ubicación'),
        'Almacén debe disponer del formulario protegido para actualizar ubicación.'
    );
}

function testVistaSinPermisoDeModificacion(array $variables, callable $assert): void
{
    // Arrange
    $datos = array_replace($variables, ['canModify' => false]);

    // Act
    $html = renderLocationsView($datos);

    // Assert
    $assert(
        !str_contains($html, 'value="actualizar_ubicacion"')
            && !str_contains($html, 'Guardar ubicación'),
        'Una cuenta sin permiso de modificación no debe recibir el formulario de ubicación.'
    );
}

function testVistaConIdentificadorInvalido(array $variables, callable $assert): void
{
    // Arrange
    $datos = array_replace($variables, [
        'locationFormError' => 'Error ficticio de ubicación.',
        'locationFormProductId' => false,
    ]);

    // Act
    $html = renderLocationsView($datos);

    // Assert
    $assert(
        str_contains($html, 'Error ficticio de ubicación.'),
        'Un error de ubicación debe mostrarse cuando el identificador enviado no es válido.'
    );
}

function testVistaConProductoFueraDelListado(array $variables, callable $assert): void
{
    // Arrange
    $datos = array_replace($variables, [
        'locationFormError' => 'Error ficticio de ubicación.',
        'locationFormProductId' => 999,
    ]);

    // Act
    $html = renderLocationsView($datos);

    // Assert
    $assert(
        str_contains($html, 'Error ficticio de ubicación.'),
        'Un error de ubicación debe mostrarse cuando el producto no aparece en el listado.'
    );
}

testVistaConPermisoDeModificacion($baseVariables, $assert);
testVistaSinPermisoDeModificacion($baseVariables, $assert);
testVistaConIdentificadorInvalido($baseVariables, $assert);
testVistaConProductoFueraDelListado($baseVariables, $assert);

echo "Vista de ubicaciones: {$assertions} comprobaciones OK." . PHP_EOL;
