<?php

use App\Services\UserInputValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserInputValidatorTest extends TestCase
{
    public static function validUsernames(): array
    {
        return [
            'espacios exteriores' => [' usuario ', 'usuario'],
            '80 caracteres unicode' => [str_repeat('ñ', 80), str_repeat('ñ', 80)],
        ];
    }

    #[DataProvider('validUsernames')]
    public function testAcceptsAndNormalizesUsernames(string $input, string $expected): void
    {
        self::assertSame($expected, UserInputValidator::username($input));
    }

    public static function invalidUsernames(): array
    {
        return [
            'vacio' => ['   '],
            '81 caracteres' => [str_repeat('u', 81)],
            'control interior' => ["usuario\tficticio"],
            'utf8 invalido' => ["usuario\xFF"],
        ];
    }

    #[DataProvider('invalidUsernames')]
    public function testRejectsInvalidUsernames(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        UserInputValidator::username($input);
    }

    public function testAcceptsAndNormalizesNameAtMaximumLength(): void
    {
        $name = str_repeat('ñ', 150);
        self::assertSame($name, UserInputValidator::name(' ' . $name . ' '));
    }

    public static function invalidNames(): array
    {
        return [
            'vacio' => ['   '],
            '151 caracteres' => [str_repeat('n', 151)],
            'control interior' => ["Nombre\nFicticio"],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        UserInputValidator::name($input);
    }

    public static function validPasswords(): array
    {
        return [
            'minimo 12 caracteres' => [str_repeat('a', 12)],
            'maximo 72 bytes ascii' => [str_repeat('a', 72)],
            'maximo 72 bytes unicode' => [str_repeat('ñ', 36)],
        ];
    }

    #[DataProvider('validPasswords')]
    public function testAcceptsPasswordsAtBoundaries(string $password): void
    {
        $this->expectNotToPerformAssertions();
        UserInputValidator::password($password, $password);
    }

    public static function invalidPasswords(): array
    {
        $valid = str_repeat('a', 12);

        return [
            '11 caracteres' => [str_repeat('a', 11), str_repeat('a', 11)],
            '73 bytes ascii' => [str_repeat('a', 73), str_repeat('a', 73)],
            '74 bytes unicode' => [str_repeat('ñ', 37), str_repeat('ñ', 37)],
            'byte nulo' => [$valid . "\0", $valid . "\0"],
            'confirmacion distinta' => [$valid, str_repeat('b', 12)],
            'utf8 invalido' => [$valid . "\xFF", $valid . "\xFF"],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function testRejectsInvalidPasswords(string $password, string $confirmation): void
    {
        $this->expectException(InvalidArgumentException::class);
        UserInputValidator::password($password, $confirmation);
    }
}
