<?php
declare(strict_types=1);

namespace Tests\Unit\Auth;

use App\Auth\Registration;
use App\Http\ValidationException;
use PHPUnit\Framework\TestCase;

final class RegistrationTest extends TestCase
{
    private const VALID = [
        'firstName' => '  Anne-Sophie ',
        'lastName' => "D'Arcy",
        'email' => ' Anne.Darcy@Exemple.TEST ',
        'phone' => '+33 6 12 34 56 78',
        'address' => '4   rue du Palais-Gallien',
        'postalCode' => '33000',
        'city' => 'Bordeaux',
        'password' => 'Gourmand!2026',
    ];

    public function testNormalizesValidData(): void
    {
        $registration = Registration::fromArray(self::VALID);

        self::assertSame('Anne-Sophie', $registration->firstName);
        self::assertSame("D'Arcy", $registration->lastName);
        self::assertSame('anne.darcy@exemple.test', $registration->email);
        self::assertSame('0612345678', $registration->phone);
        self::assertSame('4 rue du Palais-Gallien', $registration->address);
        self::assertSame('Gourmand!2026', $registration->password);
    }

    public function testReportsEveryMissingField(): void
    {
        $errors = $this->errorsFor([]);

        self::assertSame(
            ['firstName', 'lastName', 'email', 'phone', 'address', 'postalCode', 'city', 'password'],
            array_keys($errors)
        );
    }

    public function testRejectsInvalidFormats(): void
    {
        $errors = $this->errorsFor([
            'firstName' => '<script>',
            'email' => 'pas-une-adresse',
            'phone' => '06 12',
            'postalCode' => '3300',
            'password' => 'motdepasse',
        ] + self::VALID);

        self::assertArrayHasKey('firstName', $errors);
        self::assertArrayHasKey('email', $errors);
        self::assertArrayHasKey('phone', $errors);
        self::assertArrayHasKey('postalCode', $errors);
        self::assertArrayHasKey('password', $errors);
        self::assertArrayNotHasKey('city', $errors);
    }

    public function testIgnoresNonTextValues(): void
    {
        $errors = $this->errorsFor(['email' => ['tableau'], 'password' => 123] + self::VALID);

        self::assertSame(['email', 'password'], array_keys($errors));
    }

    /** @return array<string, string> */
    private function errorsFor(array $data): array
    {
        try {
            Registration::fromArray($data);
        } catch (ValidationException $exception) {
            return $exception->errors;
        }
        self::fail('Une ValidationException était attendue.');
    }
}
