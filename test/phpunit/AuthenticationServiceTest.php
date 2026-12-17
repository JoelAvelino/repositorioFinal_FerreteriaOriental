<?php

use App\Repositories\UserRepository;
use App\Services\AuthenticationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthenticationServiceTest extends TestCase
{
    public function testAuthenticatesAtUsernameAndPasswordLimits(): void
    {
        $username = str_repeat('u', 80);
        $password = str_repeat('p', 72);
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())->method('findForAuthenticationByUsername')
            ->with($username)
            ->willReturn([
                'id' => 7, 'activo' => 1, 'version_sesion' => 4,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

        self::assertSame(
            ['id' => 7, 'version_sesion' => 4],
            (new AuthenticationService($users))->authenticate(' ' . $username . ' ', $password)
        );
    }

    public static function malformedUsernames(): array
    {
        return [
            '81 caracteres' => [str_repeat('u', 81)],
            'control interior' => ["usuario\tficticio"],
            'utf8 invalido' => ["usuario\xFF"],
        ];
    }

    #[DataProvider('malformedUsernames')]
    public function testRejectsMalformedUsernameWithoutLookup(string $username): void
    {
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::never())->method('findForAuthenticationByUsername');

        self::assertNull((new AuthenticationService($users))->authenticate($username, 'clave-ficticia'));
    }

    public static function invalidIdentities(): array
    {
        return [
            'id cero' => [0, 4],
            'version cero' => [7, 0],
            'version no numerica' => [7, 'invalida'],
        ];
    }

    #[DataProvider('invalidIdentities')]
    public function testRejectsInvalidIdentityEvenWithCorrectPassword(int $id, int|string $version): void
    {
        $password = 'clave-ficticia-valida';
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())->method('findForAuthenticationByUsername')
            ->with('usuario')
            ->willReturn([
                'id' => $id, 'activo' => 1, 'version_sesion' => $version,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

        self::assertNull((new AuthenticationService($users))->authenticate('usuario', $password));
    }
}
