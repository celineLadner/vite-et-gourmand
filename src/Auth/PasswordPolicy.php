<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Politique de mot de passe imposée par le cahier des charges :
 * 10 caractères minimum, dont au moins une majuscule, une minuscule, un chiffre et un caractère spécial.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    /** bcrypt ignore tout ce qui dépasse 72 octets : on refuse plutôt que tronquer en silence. */
    public const MAX_BYTES = 72;

    /**
     * @return string|null message d'erreur, ou null si le mot de passe est conforme
     */
    public static function check(string $password): ?string
    {
        $missing = [];
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $missing[] = self::MIN_LENGTH . ' caractères minimum';
        }
        if (preg_match('/\p{Lu}/u', $password) !== 1) {
            $missing[] = 'une majuscule';
        }
        if (preg_match('/\p{Ll}/u', $password) !== 1) {
            $missing[] = 'une minuscule';
        }
        if (preg_match('/\d/', $password) !== 1) {
            $missing[] = 'un chiffre';
        }
        // Caractère spécial : tout ce qui n'est ni une lettre, ni un chiffre, ni un espace
        if (preg_match('/[^\p{L}\p{N}\s]/u', $password) !== 1) {
            $missing[] = 'un caractère spécial';
        }

        if ($missing !== []) {
            return 'Le mot de passe doit contenir : ' . implode(', ', $missing) . '.';
        }
        if (strlen($password) > self::MAX_BYTES) {
            return 'Le mot de passe est trop long (' . self::MAX_BYTES . ' caractères maximum).';
        }

        return null;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
