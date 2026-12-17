<?php

use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Services\ModuleAccessService;
use App\Services\PermissionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleAccessServiceTest extends TestCase
{
    public static function combinations(): array
    {
        return array_map(static fn (int $mask): array => [$mask], range(0, 15));
    }

    #[DataProvider('combinations')]
    public function testEachPostUsesItsOwnAction(int $mask): void
    {
        $actions = ['consultar', 'agregar', 'modificar', 'eliminar'];
        $grants = [];
        foreach ($actions as $bit => $action) {
            if ($mask & (1 << $bit)) {
                $grants[] = ['modulo' => 'productos', 'accion' => $action];
            }
        }
        $repository = $this->createStub(PermissionRepository::class);
        $repository->method('findUserPermissionContext')->willReturn([
            'activo' => true, 'es_administrador_raiz' => false, 'permisos_rol' => $grants, 'excepciones' => [],
        ]);
        $modules = $this->createStub(ModuleRepository::class);
        $modules->method('findByCode')->willReturn(['id' => 1, 'codigo' => 'productos', 'activo' => 1]);
        $access = new ModuleAccessService(new PermissionService($repository, $modules));

        self::assertSame($mask !== 0, $access->allowsReadingRoute(1, 'productos'));
        foreach (['crear' => 1, 'actualizar' => 2, 'eliminar' => 3] as $operation => $bit) {
            $required = $access->requiredPostAction('productos', ['_accion' => $operation]);
            self::assertSame($actions[$bit], $required);
            self::assertSame((bool) ($mask & (1 << $bit)), $access->allowsRoute(1, 'productos', $required));
        }
    }
}
