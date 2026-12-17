<?php

use App\Repositories\CatalogRepository;
use App\Services\CatalogService;
use PHPUnit\Framework\TestCase;

final class CatalogDeletionIntegrityTest extends TestCase
{
    public function testProductWithSalesKeepsIntegrityMessage(): void
    {
        $foreignKeyError = new class extends PDOException {
            public function __construct()
            {
                parent::__construct('Restricción ficticia');
                $this->code = '23000';
                $this->errorInfo = ['23000', 1451, 'Restricción ficticia'];
            }
        };
        $repository = $this->createMock(CatalogRepository::class);
        $repository->expects(self::once())->method('delete')->with('producto', 1)->willThrowException($foreignKeyError);
        $service = new CatalogService($repository);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se puede eliminar el producto porque tiene ventas asociadas.');
        $service->delete('productos', 1);
    }
}
