<?php
declare(strict_types=1);

namespace App\Contact;

use App\Core\Database;
use App\Core\Env;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\Mailer;
use App\Mail\MailTemplates;
use App\Mail\SmtpMailer;
use App\Validation\Rules;
use PDO;
use RuntimeException;

/**
 * Formulaire de contact : le message est envoyé par e-mail à l'entreprise, puis conservé en base.
 *
 * Protections contre les abus :
 * - champ piège invisible (« website ») : un robot qui le remplit reçoit une réponse normale, sans envoi ;
 * - nombre de messages limité par adresse IP et par heure ;
 * - aucun accusé de réception n'est envoyé à l'adresse saisie (le formulaire ne peut pas servir
 *   à écrire à des inconnus).
 */
final class ContactService
{
    public const TITLE_MIN_LENGTH = 5;
    public const TITLE_MAX_LENGTH = 150;
    public const MESSAGE_MIN_LENGTH = 20;
    public const MESSAGE_MAX_LENGTH = 2000;
    public const MAX_MESSAGES_PER_HOUR = 5;
    public const HONEYPOT_FIELD = 'website';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly MailTemplates $templates,
        private readonly string $companyEmail,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(
            Database::connection(),
            SmtpMailer::fromEnv(),
            new MailTemplates(Env::require('APP_URL')),
            Env::get('CONTACT_EMAIL', 'contact@vite-gourmand.test'),
        );
    }

    /**
     * @param array<string, mixed> $data corps JSON : email, title, message (et le champ piège)
     * @throws ValidationException si un champ est invalide
     * @throws HttpException 429 si trop de messages ont été envoyés depuis cette adresse IP, 503 si l'e-mail n'a pas pu partir
     */
    public function send(array $data, string $ip): void
    {
        if (Rules::text($data, self::HONEYPOT_FIELD) !== '') {
            return;
        }

        $email = Rules::normalizeEmail(Rules::text($data, 'email'));
        $title = Rules::text($data, 'title');
        $message = self::multilineText($data, 'message');

        $errors = array_filter([
            'email' => Rules::email($email),
            'title' => self::lengthError($title, 'Le titre', self::TITLE_MIN_LENGTH, self::TITLE_MAX_LENGTH),
            'message' => self::lengthError($message, 'Votre message', self::MESSAGE_MIN_LENGTH, self::MESSAGE_MAX_LENGTH),
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($this->recentMessageCount($ip) >= self::MAX_MESSAGES_PER_HOUR) {
            throw new HttpException('Vous avez déjà envoyé plusieurs messages. Merci de réessayer dans une heure, ou de nous appeler au 05 56 00 00 00.', 429);
        }

        // L'e-mail part d'abord : si l'envoi échoue, rien n'est enregistré et le visiteur peut réessayer
        try {
            $this->mailer->send($this->templates->contactMessage($this->companyEmail, $email, $title, $message));
        } catch (RuntimeException $exception) {
            error_log('[CONTACT] ' . $exception->getMessage());
            throw new HttpException('Votre message n\'a pas pu être envoyé. Merci de réessayer dans quelques minutes, ou de nous appeler au 05 56 00 00 00.', 503);
        }

        $this->pdo->prepare('INSERT INTO contact_messages (email, title, message, ip_address) VALUES (:email, :title, :message, :ip)')
            ->execute(['email' => $email, 'title' => $title, 'message' => $message, 'ip' => $ip]);
    }

    private function recentMessageCount(string $ip): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip_address = :ip AND created_at > NOW() - INTERVAL 1 HOUR');
        $statement->execute(['ip' => $ip]);

        return (int) $statement->fetchColumn();
    }

    /** Texte sur plusieurs lignes : retours à la ligne conservés (3 au plus d'affilée), espaces superflus retirés. */
    private static function multilineText(array $data, string $key): string
    {
        if (!is_string($data[$key] ?? null)) {
            return '';
        }
        $lines = array_map(
            static fn (string $line): string => trim((string) preg_replace('/[^\S\n]+/u', ' ', $line)),
            explode("\n", str_replace(["\r\n", "\r"], "\n", $data[$key]))
        );

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    private static function lengthError(string $value, string $label, int $min, int $max): ?string
    {
        return match (true) {
            $value === '' => "$label est obligatoire.",
            mb_strlen($value) < $min => sprintf('%s doit contenir au moins %d caractères.', $label, $min),
            mb_strlen($value) > $max => sprintf('%s ne doit pas dépasser %d caractères.', $label, $max),
            default => null,
        };
    }
}
