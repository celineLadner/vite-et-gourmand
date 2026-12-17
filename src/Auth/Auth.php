<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Database;
use App\Core\Session;
use App\Http\HttpException;
use App\Repository\UserRepository;

/**
 * Utilisateur connecté et contrôle d'accès des scripts de l'API.
 */
final class Auth
{
    public const ROLE_USER = 'user';
    public const ROLE_EMPLOYEE = 'employee';
    public const ROLE_ADMIN = 'admin';

    /** Rôles qui ont accès à l'espace de gestion (l'administrateur peut tout ce que peut un employé). */
    public const STAFF_ROLES = [self::ROLE_EMPLOYEE, self::ROLE_ADMIN];

    /** @var array<string, mixed>|null|false false = pas encore chargé */
    private static array|null|false $user = false;

    /**
     * Profil de l'utilisateur connecté, relu en base à chaque requête :
     * un compte désactivé par l'administrateur perd immédiatement l'accès.
     *
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$user === false) {
            $userId = Session::userId();
            self::$user = $userId === null ? null : (new UserRepository(Database::connection()))->findActiveProfile($userId);

            if ($userId !== null && self::$user === null) {
                Session::logout();
            }
        }

        return self::$user;
    }

    /**
     * Exige un utilisateur connecté, éventuellement avec l'un des rôles indiqués.
     *
     * @param list<string> $roles rôles autorisés (vide = tout utilisateur connecté)
     * @return array<string, mixed>
     * @throws HttpException 401 si personne n'est connecté, 403 si le rôle ne convient pas
     */
    public static function require(array $roles = []): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpException('Vous devez être connecté pour accéder à cette page.', 401);
        }
        if ($roles !== [] && !in_array($user['role'], $roles, true)) {
            throw new HttpException('Vous n\'avez pas accès à cette fonctionnalité.', 403);
        }

        return $user;
    }

    /**
     * État de la session envoyé au navigateur : utilisateur connecté (ou null) et jeton CSRF.
     *
     * @return array{user: array<string, mixed>|null, csrfToken: string}
     */
    public static function state(): array
    {
        self::forget();

        return ['user' => self::user(), 'csrfToken' => Session::csrfToken()];
    }

    /** À appeler après une connexion ou une déconnexion. */
    public static function forget(): void
    {
        self::$user = false;
    }
}
