<?php

use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Services\PermissionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PermissionServiceTest extends TestCase
{
    private function service(?array $context, int $active = 1): PermissionService
    {
        $permissions = $this->createStub(PermissionRepository::class);
        $permissions->method('findUserPermissionContext')->willReturn($context);
        $modules = $this->createStub(ModuleRepository::class);
        $module = ['id' => 1, 'codigo' => 'productos', 'activo' => $active];
        $modules->method('findByCode')->willReturn($module);
        $modules->method('listAll')->willReturn([$module]);

        return new PermissionService($permissions, $modules);
    }

    public static function precedenceCases(): array
    {
        $base = ['activo' => true, 'es_administrador_raiz' => false, 'permisos_rol' => [], 'excepciones' => []];
        $role = [['modulo' => 'productos', 'accion' => 'consultar']];
        $deny = [['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'denegar']];
        $allow = [['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'permitir']];
        return [
            'sin usuario' => [null, 1, false],
            'sin permiso' => [$base, 1, false],
            'permiso heredado' => [array_replace($base, ['permisos_rol' => $role]), 1, true],
            'denegacion individual' => [array_replace($base, ['permisos_rol' => $role, 'excepciones' => $deny]), 1, false],
            'concesion individual' => [array_replace($base, ['excepciones' => $allow]), 1, true],
            'raiz prevalece' => [array_replace($base, ['es_administrador_raiz' => true, 'excepciones' => $deny]), 1, true],
            'raiz inactivo' => [array_replace($base, ['activo' => false, 'es_administrador_raiz' => true]), 1, false],
            'modulo inactivo' => [array_replace($base, ['es_administrador_raiz' => true]), 0, false],
        ];
    }

    #[DataProvider('precedenceCases')]
    public function testAllowsAppliesPrecedence(?array $context, int $active, bool $expected): void
    {
        self::assertSame($expected, $this->service($context, $active)->allows(1, 'productos', 'consultar'));
    }

    #[DataProvider('writeActions')]
    public function testWritingAllowsOperationalReadingButNotOtherActions(string $action): void
    {
        $context = [
            'activo' => true, 'es_administrador_raiz' => false,
            'permisos_rol' => [['modulo' => 'productos', 'accion' => $action]], 'excepciones' => [],
        ];
        $service = $this->service($context);
        self::assertTrue($service->allowsReading(1, 'productos'));
        foreach (PermissionService::ACTIONS as $candidate) {
            self::assertSame($candidate === $action, $service->allows(1, 'productos', $candidate));
        }
    }

    public static function writeActions(): array
    {
        return [['agregar'], ['modificar'], ['eliminar']];
    }

    public function testMatrixReflectsRoleAndDenial(): void
    {
        $context = [
            'activo' => true, 'es_administrador_raiz' => false,
            'permisos_rol' => [['modulo' => 'productos', 'accion' => 'consultar']],
            'excepciones' => [['modulo' => 'productos', 'accion' => 'consultar', 'efecto' => 'denegar']],
        ];
        $matrix = $this->service($context)->permissionMatrixForUser(1);
        self::assertSame(['consultar', 'agregar', 'modificar', 'eliminar'], $matrix['acciones']);
        self::assertSame(['consultar' => false, 'agregar' => false, 'modificar' => false, 'eliminar' => false], $matrix['permisos']['productos']);
    }

    public function testRejectsOldAction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service(null)->allows(1, 'productos', 'insertar');
    }
}
