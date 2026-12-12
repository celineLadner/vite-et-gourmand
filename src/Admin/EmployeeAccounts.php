<?php
declare(strict_types=1);

namespace App\Admin;

use App\Auth\PasswordPolicy;
use App\Core\Database;
use App\Core\Env;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\Mailer;
use App\Mail\MailTemplates;
use App\Mail\SmtpMailer;
use App\Validation\Rules;
use PDO;
use PDOException;
use Throwable;

/**
 * Comptes des employés, gérés par l'administrateur.
 * - Seul le rôle « employé » peut être créé : aucun compte administrateur depuis l'application.
 * - Le courriel de bienvenue ne contient pas le mot de passe : l'employé le demande à l'administrateur.
 * - Un compte désactivé (départ de l'entreprise) ne peut plus se connecter ; l'accès est coupé aussitôt.
 */
final class EmployeeAccounts
{
    /** Adresse de l'entreprise, enregistrée pour les employés (champs obligatoires de la table users). */
    private const COMPANY_ADDRESS = ['address' => '12 quai des Chartrons', 'postal_code' => '33000', 'city' => 'Bordeaux'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly MailTemplates $templates,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(Database::connection(), SmtpMailer::fromEnv(), new MailTemplates(Env::require('APP_URL')));
    }

    /**
     * Employés, les comptes actifs d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rows = $this->pdo->query(
            "SELECT u.id, u.first_name, u.last_name, u.email, u.is_active, u.created_at
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.code = 'employee'
             ORDER BY u.is_active DESC, u.last_name, u.first_name"
        )->fetchAll();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'firstName' => $row['first_name'],
            'lastName' => $row['last_name'],
            'email' => $row['email'],
            'isActive' => (bool) $row['is_active'],
            'createdAt' => $row['created_at'],
        ], $rows);
    }

    /**
     * Création d'un compte employé.
     *
     * @param array<string, mixed> $data corps JSON : firstName, lastName, email, password
     * @return int identifiant du compte créé
     * @throws ValidationException
     */
    public function create(array $data): int
    {
        $firstName = Rules::text($data, 'firstName');
        $lastName = Rules::text($data, 'lastName');
        $email = Rules::normalizeEmail(Rules::text($data, 'email'));
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        $errors = array_filter([
            'firstName' => Rules::personName($firstName, 'Le prénom'),
            'lastName' => Rules::personName($lastName, 'Le nom'),
            'email' => Rules::email($email) ?? ($this->emailExists($email) ? 'Cette adresse e-mail est déjà utilisée par un autre compte.' : null),
            'password' => PasswordPolicy::check($password),
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        try {
            // Le rôle est fixé ici : aucune valeur envoyée par le navigateur ne peut le changer
            $this->pdo->prepare(
                "INSERT INTO users (role_id, first_name, last_name, email, phone, address, postal_code, city, password_hash)
                 SELECT id, :first_name, :last_name, :email, '', :address, :postal_code, :city, :password_hash
                 FROM roles WHERE code = 'employee'"
            )->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password_hash' => PasswordPolicy::hash($password),
            ] + self::COMPANY_ADDRESS);
        } catch (PDOException $exception) {
            if ($exception->errorInfo[1] === 1062) {
                throw new ValidationException(['email' => 'Cette adresse e-mail est déjà utilisée par un autre compte.']);
            }
            throw $exception;
        }
        $id = (int) $this->pdo->lastInsertId();

        try {
            $this->mailer->send($this->templates->employeeAccountCreated(['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName]));
        } catch (Throwable $exception) {
            error_log('[MAIL] ' . $exception->getMessage());
        }

        return $id;
    }

    /**
     * Désactive (départ de l'entreprise) ou réactive un compte employé.
     * Les comptes administrateur et client ne sont pas concernés.
     *
     * @throws HttpException 404 si le compte n'est pas un compte employé
     */
    public function setActive(int $employeeId, bool $active): void
    {
        $statement = $this->pdo->prepare(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND r.code = 'employee'"
        );
        $statement->execute(['id' => $employeeId]);
        if ($statement->fetchColumn() === false) {
            throw new HttpException('Ce compte employé est introuvable.', 404);
        }

        $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id')
            ->execute(['active' => (int) $active, 'id' => $employeeId]);

        if (!$active) {
            // Un lien de réinitialisation déjà envoyé ne doit plus permettre de revenir
            $this->pdo->prepare('DELETE FROM password_resets WHERE user_id = :id')->execute(['id' => $employeeId]);
        }
    }

    private function emailExists(string $email): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);

        return $statement->fetchColumn() !== false;
    }
}
