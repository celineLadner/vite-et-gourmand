<?php
declare(strict_types=1);

namespace App\Account;

use App\Auth\PasswordPolicy;
use App\Http\ValidationException;
use App\Validation\Rules;
use PDO;

/**
 * Modification des informations personnelles et du mot de passe par l'utilisateur connecté.
 */
final class ProfileService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $data corps JSON de la requête
     * @throws ValidationException avec un message par champ invalide
     */
    public function update(int $userId, array $data): void
    {
        $values = [
            'first_name' => Rules::text($data, 'firstName'),
            'last_name' => Rules::text($data, 'lastName'),
            'email' => Rules::normalizeEmail(Rules::text($data, 'email')),
            'phone' => Rules::normalizePhone(Rules::text($data, 'phone')),
            'address' => Rules::text($data, 'address'),
            'postal_code' => Rules::text($data, 'postalCode'),
            'city' => Rules::text($data, 'city'),
        ];

        $errors = array_filter([
            'firstName' => Rules::personName($values['first_name'], 'Le prénom'),
            'lastName' => Rules::personName($values['last_name'], 'Le nom'),
            'email' => Rules::email($values['email']),
            'phone' => Rules::phone($values['phone']),
            'address' => Rules::address($values['address']),
            'postalCode' => Rules::postalCode($values['postal_code']),
            'city' => Rules::city($values['city']),
        ]);

        if (!isset($errors['email'])) {
            $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email AND id <> :id');
            $statement->execute(['email' => $values['email'], 'id' => $userId]);
            if ($statement->fetchColumn() !== false) {
                $errors['email'] = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->pdo->prepare(
            'UPDATE users SET first_name = :first_name, last_name = :last_name, email = :email, phone = :phone,
                              address = :address, postal_code = :postal_code, city = :city
             WHERE id = :id'
        )->execute($values + ['id' => $userId]);
    }

    /**
     * Changement de mot de passe : l'ancien est exigé, pour qu'une session laissée ouverte
     * ne suffise pas à prendre le contrôle du compte.
     *
     * @throws ValidationException si l'ancien mot de passe est faux ou le nouveau non conforme
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $statement = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $statement->execute(['id' => $userId]);
        $hash = (string) $statement->fetchColumn();

        $errors = [];
        if (!password_verify($currentPassword, $hash)) {
            $errors['currentPassword'] = 'Le mot de passe actuel est incorrect.';
        }
        $policyError = PasswordPolicy::check($newPassword);
        if ($policyError !== null) {
            $errors['newPassword'] = $policyError;
        } elseif ($newPassword === $currentPassword) {
            $errors['newPassword'] = 'Le nouveau mot de passe doit être différent de l\'actuel.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => PasswordPolicy::hash($newPassword), 'id' => $userId]);
    }
}
