<?php
declare(strict_types=1);

namespace App\Auth;

use App\Http\HttpException;

/**
 * Fabrique des erreurs d'authentification renvoyées au client.
 */
final class AuthErrors
{
    /** Message volontairement identique pour un e-mail inconnu, un mauvais mot de passe ou un compte désactivé. */
    public static function invalidCredentials(): HttpException
    {
        return new HttpException('Adresse e-mail ou mot de passe incorrect.', 401);
    }

    public static function tooManyAttempts(): HttpException
    {
        return new HttpException(
            sprintf('Trop de tentatives de connexion. Réessayez dans %d minutes.', LoginThrottle::WINDOW_MINUTES),
            429
        );
    }

    public static function invalidResetToken(): HttpException
    {
        return new HttpException('Ce lien de réinitialisation n\'est plus valide. Faites une nouvelle demande.', 400, ['code' => 'invalid_token']);
    }
}
