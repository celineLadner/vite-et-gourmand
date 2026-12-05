<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Database;
use App\Core\Env;
use App\Http\ValidationException;
use App\Mail\Mailer;
use App\Mail\MailTemplates;
use App\Mail\SmtpMailer;
use App\Repository\UserRepository;
use PDO;
use Throwable;

/**
 * Cas d'utilisation de l'authentification : inscription, connexion,
 * mot de passe oublié et réinitialisation.
 * La session PHP n'est pas manipulée ici (voir les scripts de public/api/auth/),
 * ce qui permet de tester toute la logique avec PHPUnit.
 */
final class AuthService
{
    public const RESET_VALIDITY_MINUTES = 60;

    /** Au plus 3 liens de réinitialisation par heure et par compte (évite d'inonder une boîte mail). */
    private const MAX_RESETS_PER_HOUR = 3;

    /**
     * Empreinte factice : quand l'e-mail est inconnu, on vérifie quand même un mot de passe
     * pour que le temps de réponse ne révèle pas quels comptes existent.
     */
    private const DUMMY_HASH = '$2y$12$oQdjVf.nWLKtYNL7inBIGuIR9If7eZ84jRTdGB57XeM5yFScKtDY6';

    private readonly UserRepository $users;
    private readonly LoginThrottle $throttle;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly MailTemplates $templates,
    ) {
        $this->users = new UserRepository($pdo);
        $this->throttle = new LoginThrottle($pdo);
    }

    /** Service configuré pour l'application (base de données et serveur SMTP du fichier .env). */
    public static function fromEnv(): self
    {
        return new self(Database::connection(), SmtpMailer::fromEnv(), new MailTemplates(Env::require('APP_URL')));
    }

    /**
     * Crée un compte utilisateur et envoie le courriel de bienvenue.
     *
     * @return int identifiant du nouveau compte
     * @throws ValidationException si l'adresse e-mail est déjà utilisée
     */
    public function register(Registration $registration): int
    {
        if ($this->users->emailExists($registration->email)) {
            throw new ValidationException([
                'email' => 'Un compte existe déjà avec cette adresse e-mail. Vous pouvez vous connecter ou réinitialiser votre mot de passe.',
            ]);
        }

        $userId = $this->users->createUser($registration, PasswordPolicy::hash($registration->password));

        $this->sendSafely(fn () => $this->templates->welcome([
            'email' => $registration->email,
            'firstName' => $registration->firstName,
            'lastName' => $registration->lastName,
        ]));

        return $userId;
    }

    /**
     * Vérifie les identifiants.
     *
     * @return int identifiant du compte connecté
     * @throws \App\Http\HttpException 401 (identifiants incorrects) ou 429 (trop de tentatives)
     */
    public function login(string $email, string $password, string $ip): int
    {
        $email = Registration::normalizeEmail($email);

        if ($this->throttle->isBlocked($email, $ip)) {
            throw AuthErrors::tooManyAttempts();
        }

        $user = Registration::isValidEmail($email) ? $this->users->findForLogin($email) : null;
        $passwordMatches = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH);

        if ($user === null || !$passwordMatches || !(bool) $user['is_active']) {
            $this->throttle->recordFailure($email, $ip);
            throw AuthErrors::invalidCredentials();
        }

        $this->throttle->clear($email);

        // Si le coût de hachage a été relevé depuis la création du compte, l'empreinte est mise à jour
        if (PasswordPolicy::needsRehash($user['password_hash'])) {
            $this->users->updatePasswordHash((int) $user['id'], PasswordPolicy::hash($password));
        }

        return (int) $user['id'];
    }

    /**
     * Envoie un lien de réinitialisation si le compte existe et est actif.
     * Ne signale jamais au client si l'adresse est connue (pas d'énumération des comptes).
     */
    public function requestPasswordReset(string $email): void
    {
        $email = Registration::normalizeEmail($email);
        if (!Registration::isValidEmail($email)) {
            throw new ValidationException(['email' => 'L\'adresse e-mail n\'est pas valide.']);
        }

        $user = $this->users->findForLogin($email);
        if ($user === null || !(bool) $user['is_active'] || $this->recentResetCount((int) $user['id']) >= self::MAX_RESETS_PER_HOUR) {
            return;
        }

        // Le jeton (256 bits aléatoires) part par courriel ; seule son empreinte SHA-256 est stockée.
        // Une fuite de la base ne permet donc pas de réinitialiser un mot de passe.
        $token = bin2hex(random_bytes(32));
        $statement = $this->pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (:user_id, :token_hash, NOW() + INTERVAL ' . self::RESET_VALIDITY_MINUTES . ' MINUTE)'
        );
        $statement->execute(['user_id' => $user['id'], 'token_hash' => hash('sha256', $token)]);

        $this->sendSafely(fn () => $this->templates->passwordReset([
            'email' => $user['email'],
            'firstName' => $user['first_name'],
            'lastName' => $user['last_name'],
        ], $token, self::RESET_VALIDITY_MINUTES));
    }

    /** Indique si un lien de réinitialisation est encore utilisable (avant d'afficher le formulaire). */
    public function isResetTokenValid(string $token): bool
    {
        return $this->findValidReset($token) !== null;
    }

    /**
     * Remplace le mot de passe à partir d'un lien valide, puis invalide tous les liens du compte.
     *
     * @throws ValidationException si le nouveau mot de passe ne respecte pas la politique
     * @throws \App\Http\HttpException 400 si le lien est inconnu, expiré ou déjà utilisé
     */
    public function resetPassword(string $token, string $newPassword): void
    {
        $passwordError = PasswordPolicy::check($newPassword);
        if ($passwordError !== null) {
            throw new ValidationException(['password' => $passwordError]);
        }

        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $reset = $this->findValidReset($token, lock: true);
            if ($reset === null) {
                throw AuthErrors::invalidResetToken();
            }

            $this->users->updatePasswordHash($reset['user_id'], PasswordPolicy::hash($newPassword));

            $statement = $this->pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL');
            $statement->execute(['user_id' => $reset['user_id']]);

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array{user_id: int}|null
     */
    private function findValidReset(string $token, bool $lock = false): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT pr.user_id
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id AND u.is_active = 1
             WHERE pr.token_hash = :token_hash AND pr.used_at IS NULL AND pr.expires_at > NOW()'
            . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['token_hash' => hash('sha256', $token)]);
        $userId = $statement->fetchColumn();

        return $userId === false ? null : ['user_id' => (int) $userId];
    }

    private function recentResetCount(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM password_resets WHERE user_id = :user_id AND created_at > NOW() - INTERVAL 1 HOUR'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Un courriel qui ne part pas ne doit pas faire échouer l'action (le compte est bien créé) :
     * l'erreur est journalisée côté serveur.
     *
     * @param callable(): \App\Mail\Message $build
     */
    private function sendSafely(callable $build): void
    {
        try {
            $this->mailer->send($build());
        } catch (Throwable $exception) {
            error_log('[MAIL] ' . $exception->getMessage());
        }
    }
}
