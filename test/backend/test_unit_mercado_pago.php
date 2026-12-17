<?php

declare(strict_types=1);

use App\Payments\MercadoPago\MercadoPagoClient;
use App\Payments\MercadoPago\MercadoPagoException;
use App\Payments\MercadoPago\MercadoPagoHttpResponse;
use App\Payments\MercadoPago\MercadoPagoHttpTransport;
use App\Repositories\CheckoutOrderRepositoryInterface;
use App\Services\CheckoutException;
use App\Services\CheckoutService;

require __DIR__ . '/../../app/Payments/MercadoPago/MercadoPagoException.php';
require __DIR__ . '/../../app/Payments/MercadoPago/MercadoPagoHttpResponse.php';
require __DIR__ . '/../../app/Payments/MercadoPago/MercadoPagoHttpTransport.php';
require __DIR__ . '/../../app/Payments/MercadoPago/MercadoPagoClient.php';
require __DIR__ . '/../../app/Repositories/CheckoutOrderRepositoryInterface.php';
require __DIR__ . '/../../app/Services/CheckoutService.php';

function assertCheckout(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FALLÓ: ' . $message);
    }
}

function expectMercadoPagoException(callable $operation, string $message): MercadoPagoException
{
    // Act
    $caught = null;
    try {
        $operation();
    } catch (MercadoPagoException $exception) {
        $caught = $exception;
    }

    // Assert
    if ($caught !== null) {
        return $caught;
    }

    throw new RuntimeException('FALLÓ (se esperaba MercadoPagoException): ' . $message);
}

final class FakeMercadoPagoTransport implements MercadoPagoHttpTransport
{
    public array $requests = [];
    public MercadoPagoHttpResponse $response;

    public function request(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $timeoutSeconds
    ): MercadoPagoHttpResponse {
        $this->requests[] = compact('method', 'url', 'headers', 'body', 'timeoutSeconds');

        return $this->response;
    }
}

final class FakeCheckoutOrderRepository implements CheckoutOrderRepositoryInterface
{
    public int $prepareCalls = 0;
    public int $orderSaveCalls = 0;
    public int $releaseCalls = 0;
    public int $expiredReservationCalls = 0;
    public int $eventCalls = 0;
    public int $stockDecrementCalls = 0;
    public int $reservedQuantity = 0;
    public array $preparedCheckout = [];
    public array $savedOrder = [];

    public function prepareCheckout(int $customerId, array $items, string $requestKey): array
    {
        $this->prepareCalls++;
        $this->reservedQuantity += array_sum(array_column($items, 'cantidad'));

        return $this->preparedCheckout;
    }

    public function saveOrder(int $saleId, string $orderId, string $checkoutUrl): void
    {
        $this->orderSaveCalls++;
        $this->savedOrder = compact('saleId', 'orderId', 'checkoutUrl');
        $this->preparedCheckout['order_id'] = $orderId;
        $this->preparedCheckout['checkout_url'] = $checkoutUrl;
    }

    public function releaseReservations(int $saleId): void
    {
        $this->releaseCalls++;
    }

    public function processExpiredReservations(int $limit = 100): array
    {
        $this->expiredReservationCalls++;

        return [
            'liberadas' => 0,
            'reconciliacion_requerida' => [],
        ];
    }

    public function recordProviderEvent(
        string $eventId,
        ?string $orderId,
        string $eventType,
        string $payloadHash
    ): bool {
        $this->eventCalls++;

        return true;
    }
}

// Arrange
$tests = 0;
$transport = new FakeMercadoPagoTransport();
$transport->response = new MercadoPagoHttpResponse(
    201,
    '{"id":"order-test-001","checkout_url":"https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=order-test-001"}'
);
$client = new MercadoPagoClient('test-only-token', 'https://api.mercadopago.com', 8, $transport);
$repository = new FakeCheckoutOrderRepository();
$repository->preparedCheckout = [
    'sale_id' => 42,
    'sale_status' => 'pendiente_pago',
    'order_status' => 'pendiente',
    'amount' => '30.00',
    'payer_email' => 'buyer@example.test',
    'external_reference' => 'FO-V-000042',
    'creation_idempotency_key' => '4c879080-9f62-4b89-a663-1df9bca1b93f',
    'order_id' => null,
    'checkout_url' => null,
    'items' => [[
        'id_producto' => 5,
        'nombre' => 'Producto ficticio de prueba',
        'cantidad' => 2,
        'precio_unitario' => '15.00',
    ]],
];
$service = new CheckoutService($repository, $client, true);
$requestKey = '1cbd2bbd-7402-4939-a615-7dc17e411e06';

// Act
$result = $service->createOrder(7, [[
    'id' => '5',
    'cantidad' => '2',
    'precio' => '0.01',
    'total' => '0.02',
]], $requestKey);

// Assert
$tests++;
assertCheckout(
    $result['sale_id'] === 42
        && $result['order_id'] === 'order-test-001'
        && str_starts_with($result['checkout_url'], 'https://www.mercadopago.com.mx/'),
    'El checkout debe devolver el identificador y la URL de la order simulada.'
);

$request = $transport->requests[0];
$headers = implode("\n", $request['headers']);
$payload = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
$tests++;
assertCheckout(
    $request['method'] === 'POST'
        && $request['url'] === 'https://api.mercadopago.com/v1/orders'
        && str_contains($headers, 'Authorization: Bearer test-only-token')
        && str_contains($headers, 'X-Idempotency-Key: 4c879080-9f62-4b89-a663-1df9bca1b93f'),
    'El cliente debe enviar la ruta de Orders y sus encabezados.'
);
$tests++;
assertCheckout(
    $payload['type'] === 'online'
        && $payload['processing_mode'] === 'manual'
        && $payload['total_amount'] === '30.00'
        && $payload['items'][0]['title'] === 'Producto ficticio de prueba'
        && $payload['items'][0]['unit_price'] === '15.00'
        && $payload['items'][0]['quantity'] === 2
        && $payload['external_reference'] === 'FO-V-000042'
        && !isset($payload['currency_id'], $payload['total']),
    'El cuerpo de Orders debe usar datos del repositorio y no el importe del navegador.'
);
$tests++;
assertCheckout(
    $repository->orderSaveCalls === 1
        && $repository->savedOrder['orderId'] === 'order-test-001'
        && $repository->reservedQuantity === 2
        && $repository->stockDecrementCalls === 0,
    'La preparación reserva unidades y no descuenta inventario.'
);

// Act
$expiredResult = $service->processExpiredReservations(25);

// Assert
$tests++;
assertCheckout(
    $repository->expiredReservationCalls === 1
        && $expiredResult === ['liberadas' => 0, 'reconciliacion_requerida' => []],
    'El servicio debe delegar el procesamiento acotado de reservas vencidas.'
);

// Act
$sameCheckout = $service->createOrder(7, [['id' => 5, 'cantidad' => 2]], $requestKey);

// Assert
$tests++;
assertCheckout(
    $sameCheckout['order_id'] === 'order-test-001' && count($transport->requests) === 1,
    'Reintentar una clave local ya completada debe reutilizar la order sin otra llamada.'
);

// Arrange
$disabledService = new CheckoutService($repository, $client, false);

// Act
$disabledException = null;
try {
    $disabledService->createOrder(7, [['id' => 5, 'cantidad' => 2]], $requestKey);
} catch (CheckoutException $exception) {
    $disabledException = $exception;
}

// Assert
if ($disabledException === null) {
    throw new RuntimeException('FALLÓ: el checkout deshabilitado aceptó una solicitud.');
}
$tests++;

// Arrange
$transport->response = new MercadoPagoHttpResponse(503, '{"message":"test failure"}');

// Act y Assert
$httpException = expectMercadoPagoException(
    static fn () => $client->createOrder(['items' => []], $requestKey),
    'debe rechazar respuestas HTTP de error'
);
$tests++;
assertCheckout(
    $httpException->getHttpStatus() === 503
        && !str_contains($httpException->getMessage(), 'test failure'),
    'El error HTTP informa el estado sin propagar el cuerpo del proveedor.'
);

// Arrange
$transport->response = new MercadoPagoHttpResponse(200, '{invalid');

// Act y Assert
expectMercadoPagoException(
    static fn () => $client->createOrder(['items' => []], $requestKey),
    'debe rechazar JSON inválido'
);
$tests++;

// Arrange
$transport->response = new MercadoPagoHttpResponse(200, '"unexpected"');

// Act y Assert
expectMercadoPagoException(
    static fn () => $client->createOrder(['items' => []], $requestKey),
    'debe rechazar una forma JSON inesperada'
);
$tests++;

// Arrange
$missingTokenClient = new MercadoPagoClient(null, 'https://api.mercadopago.com', 8, $transport);

// Act y Assert
expectMercadoPagoException(
    static fn () => $missingTokenClient->createOrder(['items' => []], $requestKey),
    'debe rechazar la falta de token sin realizar una solicitud'
);
$tests++;
$missingTokenRepository = new FakeCheckoutOrderRepository();
$missingTokenService = new CheckoutService($missingTokenRepository, $missingTokenClient, true);

// Act
$missingTokenException = null;
try {
    $missingTokenService->createOrder(7, [['id' => 5, 'cantidad' => 2]], $requestKey);
} catch (CheckoutException $exception) {
    $missingTokenException = $exception;
}

// Assert
if ($missingTokenException === null) {
    throw new RuntimeException('FALLÓ: un checkout sin token no debió preparar una venta.');
}
$tests++;
assertCheckout(
    $missingTokenRepository->prepareCalls === 0,
    'Sin configuración de token no se deben crear ventas ni reservas.'
);

// Arrange
$zeroRepository = new FakeCheckoutOrderRepository();
$zeroRepository->preparedCheckout = $repository->preparedCheckout;
$zeroRepository->preparedCheckout['amount'] = '0.00';
$zeroRepository->preparedCheckout['order_id'] = null;
$zeroRepository->preparedCheckout['checkout_url'] = null;
$zeroTransport = new FakeMercadoPagoTransport();
$zeroTransport->response = new MercadoPagoHttpResponse(201, '{}');
$zeroService = new CheckoutService(
    $zeroRepository,
    new MercadoPagoClient('test-only-token', 'https://api.mercadopago.com', 8, $zeroTransport),
    true
);

// Act
$zeroAmountException = null;
try {
    $zeroService->createOrder(7, [['id' => 5, 'cantidad' => 2]], $requestKey);
} catch (CheckoutException $exception) {
    $zeroAmountException = $exception;
}

// Assert
if ($zeroAmountException === null) {
    throw new RuntimeException('FALLÓ: se aceptó una order de total cero.');
}
$tests++;
assertCheckout(count($zeroTransport->requests) === 0, 'Un total cero no debe llamar al transporte.');

echo "Pruebas de Mercado Pago simuladas: {$tests} comprobaciones OK." . PHP_EOL;
