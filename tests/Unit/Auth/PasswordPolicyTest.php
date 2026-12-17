<?php
declare(strict_types=1);

namespace Tests\Unit\Auth;

use App\Auth\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    #[DataProvider('validPasswords')]
    public function testAcceptsCompliantPasswords(string $password): void
    {
        self::assertNull(PasswordPolicy::check($password));
    }

    public static function validPasswords(): iterable
    {
        yield 'exactement 10 caractères' => ['Abcdefg1!x'];
        yield 'lettres accentuées' => ['Éléphant#2026'];
        yield 'espace comme caractère spécial non requis' => ['Gourmand 33?'];
    }

    #[DataProvider('invalidPasswords')]
    public function testRejectsPasswordsMissingARule(string $password, string $expectedFragment): void
    {
        $message = PasswordPolicy::check($password);

        self::assertNotNull($message);
        self::assertStringContainsString($expectedFragment, $message);
    }

    public static function invalidPasswords(): iterable
    {
        yield 'trop court' => ['Abc!1defg', '10 caractères minimum'];
        yield 'sans majuscule' => ['abcdefgh!1', 'une majuscule'];
        yield 'sans minuscule' => ['ABCDEFGH!1', 'une minuscule'];
        yield 'sans chiffre' => ['Abcdefghi!', 'un chiffre'];
        yield 'sans caractère spécial' => ['Abcdefghi1', 'un caractère spécial'];
        yield 'au-delà de 72 octets' => [str_repeat('Ab1!', 19), 'trop long'];
    }

    public function testListsEveryMissingRule(): void
    {
        self::assertSame(
            'Le mot de passe doit contenir : 10 caractères minimum, une majuscule, un chiffre, un caractère spécial.',
            PasswordPolicy::check('abc')
        );
    }

    public function testHashIsVerifiableAndNeverThePlainPassword(): void
    {
        $hash = PasswordPolicy::hash('Gourmand!2026');

        self::assertNotSame('Gourmand!2026', $hash);
        self::assertTrue(password_verify('Gourmand!2026', $hash));
        self::assertFalse(PasswordPolicy::needsRehash($hash));
    }
}
