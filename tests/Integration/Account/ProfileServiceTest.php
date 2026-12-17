<?php
declare(strict_types=1);

namespace Tests\Integration\Account;

use App\Account\ProfileService;
use App\Http\ValidationException;
use Tests\Integration\DatabaseTestCase;

final class ProfileServiceTest extends DatabaseTestCase
{
    private const MARIE = 3;

    private function profile(array $overrides = []): array
    {
        return $overrides + [
            'firstName' => 'Marie', 'lastName' => 'Durand', 'email' => 'Marie.Durand@Exemple.test',
            'phone' => '06 00 11 22 33', 'address' => '3 place Gambetta', 'postalCode' => '33000', 'city' => 'Bordeaux',
        ];
    }

    public function testProfileIsUpdatedAndNormalized(): void
    {
        (new ProfileService($this->pdo))->update(self::MARIE, $this->profile());

        $row = $this->pdo->query('SELECT last_name, email, phone, address FROM users WHERE id = 3')->fetch();
        self::assertSame(['last_name' => 'Durand', 'email' => 'marie.durand@exemple.test', 'phone' => '0600112233', 'address' => '3 place Gambetta'], $row);
    }

    public function testEmailOfAnotherAccountIsRefused(): void
    {
        try {
            (new ProfileService($this->pdo))->update(self::MARIE, $this->profile(['email' => 'thomas.martin@exemple.test']));
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['email'], array_keys($exception->errors));
        }
    }

    public function testKeepingTheSameEmailIsAllowed(): void
    {
        (new ProfileService($this->pdo))->update(self::MARIE, $this->profile(['email' => 'marie.dupont@exemple.test']));

        self::assertSame('marie.dupont@exemple.test', $this->pdo->query('SELECT email FROM users WHERE id = 3')->fetchColumn());
    }

    public function testPasswordChangeRequiresTheCurrentPassword(): void
    {
        try {
            (new ProfileService($this->pdo))->changePassword(self::MARIE, 'Mauvais!Passe1', 'Nouveau!Passe2026');
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['currentPassword'], array_keys($exception->errors));
        }
    }

    public function testPasswordChangeEnforcesThePolicy(): void
    {
        $this->expectException(ValidationException::class);
        (new ProfileService($this->pdo))->changePassword(self::MARIE, 'Client!Gourmand33', 'faible');
    }

    public function testPasswordIsChanged(): void
    {
        (new ProfileService($this->pdo))->changePassword(self::MARIE, 'Client!Gourmand33', 'Nouveau!Passe2026');

        $hash = $this->pdo->query('SELECT password_hash FROM users WHERE id = 3')->fetchColumn();
        self::assertTrue(password_verify('Nouveau!Passe2026', $hash));
    }
}
