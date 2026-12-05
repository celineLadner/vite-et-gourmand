<?php
declare(strict_types=1);

namespace App\Repository;

use App\Auth\Registration;
use PDO;

/**
 * Accès aux comptes utilisateurs.
 */
final class UserRepository
{
    private const ROLE_USER = 'user';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Compte complet, empreinte du mot de passe comprise (usage interne : authentification).
     *
     * @return array<string, mixed>|null
     */
    public function findForLogin(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.password_hash, u.is_active, r.code AS role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email'
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Profil d'un compte actif, sans aucune donnée sensible : c'est ce qui est envoyé au navigateur.
     *
     * @return array{id: int, firstName: string, lastName: string, email: string, phone: string,
     *               address: string, postalCode: string, city: string, role: string}|null
     */
    public function findActiveProfile(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.address, u.postal_code, u.city, r.code AS role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.is_active = 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'firstName' => $row['first_name'],
            'lastName' => $row['last_name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'address' => $row['address'],
            'postalCode' => $row['postal_code'],
            'city' => $row['city'],
            'role' => $row['role'],
        ];
    }

    public function emailExists(string $email): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);

        return $statement->fetchColumn() !== false;
    }

    /** Crée un compte « utilisateur » : l'inscription publique ne peut jamais créer d'employé ni d'administrateur. */
    public function createUser(Registration $registration, string $passwordHash): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (role_id, first_name, last_name, email, phone, address, postal_code, city, password_hash)
             SELECT id, :first_name, :last_name, :email, :phone, :address, :postal_code, :city, :password_hash
             FROM roles WHERE code = :role'
        );
        $statement->execute([
            'first_name' => $registration->firstName,
            'last_name' => $registration->lastName,
            'email' => $registration->email,
            'phone' => $registration->phone,
            'address' => $registration->address,
            'postal_code' => $registration->postalCode,
            'city' => $registration->city,
            'password_hash' => $passwordHash,
            'role' => self::ROLE_USER,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $statement = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $statement->execute(['hash' => $passwordHash, 'id' => $id]);
    }
}
