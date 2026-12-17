<?php
declare(strict_types=1);

namespace App\Auth;

use PDO;

/**
 * Limitation des tentatives de connexion (protection contre la force brute) :
 * au-delà de 5 échecs en 15 minutes pour une même adresse e-mail,
 * ou de 20 échecs depuis une même adresse IP, la connexion est bloquée temporairement.
 */
final class LoginThrottle
{
    public const WINDOW_MINUTES = 15;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isBlocked(string $email, string $ip): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT
                 SUM(email = :email) AS by_email,
                 SUM(ip_address = :ip) AS by_ip
             FROM login_attempts
             WHERE attempted_at > NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE
               AND (email = :email2 OR ip_address = :ip2)'
        );
        $statement->execute(['email' => $email, 'ip' => $ip, 'email2' => $email, 'ip2' => $ip]);
        $counts = $statement->fetch();

        return (int) $counts['by_email'] >= self::MAX_PER_EMAIL || (int) $counts['by_ip'] >= self::MAX_PER_IP;
    }

    public function recordFailure(string $email, string $ip): void
    {
        $statement = $this->pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)');
        $statement->execute(['email' => mb_substr($email, 0, 254), 'ip' => $ip]);
    }

    /** Après une connexion réussie, les échecs précédents de ce compte sont oubliés. */
    public function clear(string $email): void
    {
        $statement = $this->pdo->prepare('DELETE FROM login_attempts WHERE email = :email');
        $statement->execute(['email' => $email]);

        // Ménage : les tentatives anciennes n'ont plus d'utilité
        $this->pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }
}
