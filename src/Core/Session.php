<?php
declare(strict_types=1);

namespace App\Core;

use App\Http\Request;

/**
 * Session PHP sécurisée : cookie HttpOnly / SameSite, identifiant régénéré à la connexion,
 * expiration après inactivité et jeton anti-CSRF.
 */
final class Session
{
    /** Déconnexion automatique après 2 heures sans activité. */
    private const IDLE_TIMEOUT = 7200;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');   // refuse un identifiant inventé (fixation de session)
        ini_set('session.use_only_cookies', '1');  // jamais d'identifiant dans l'URL
        session_name('vg_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            // Cookie réservé au HTTPS dès que le site est publié en HTTPS (même derrière le proxy de l'hébergeur)
            'secure' => Request::isHttps() || str_starts_with((string) Env::get('APP_URL', ''), 'https://'),
            'httponly' => true,    // illisible par JavaScript (limite l'impact d'une faille XSS)
            'samesite' => 'Lax',   // non envoyé par les requêtes d'un autre site
        ]);
        session_start();

        $now = time();
        if (isset($_SESSION['last_activity']) && $now - $_SESSION['last_activity'] > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_activity'] = $now;
    }

    public static function userId(): ?int
    {
        self::start();
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /** Connexion : nouvel identifiant de session et nouveau jeton CSRF. */
    public static function login(int $userId): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['csrf_token'] = self::newToken();
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['last_activity'] = time();
    }

    public static function csrfToken(): string
    {
        self::start();
        if (!is_string($_SESSION['csrf_token'] ?? null)) {
            $_SESSION['csrf_token'] = self::newToken();
        }
        return $_SESSION['csrf_token'];
    }

    public static function isValidCsrfToken(?string $token): bool
    {
        $expected = $_SESSION['csrf_token'] ?? null;
        // Comparaison en temps constant
        return is_string($expected) && $token !== null && hash_equals($expected, $token);
    }

    private static function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
