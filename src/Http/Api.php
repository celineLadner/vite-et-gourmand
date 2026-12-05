<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Session;
use Throwable;

/**
 * Point d'entrée des scripts de l'API : aiguillage selon la méthode HTTP,
 * protection CSRF des requêtes qui modifient des données
 * et gestion centralisée des erreurs (aucun détail technique renvoyé au client).
 */
final class Api
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param array<string, callable(): never> $handlers ex. ['GET' => fn () => Response::json(...)]
     */
    public static function handle(array $handlers): never
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if (!isset($handlers[$method])) {
            header('Allow: ' . implode(', ', array_keys($handlers)));
            Response::error('Méthode non autorisée.', 405);
        }

        try {
            if (!in_array($method, self::SAFE_METHODS, true)) {
                self::checkCsrf();
            }
            $handlers[$method]();
        } catch (ValidationException $exception) {
            Response::error($exception->getMessage(), 422, ['errors' => $exception->errors]);
        } catch (HttpException $exception) {
            Response::error($exception->getMessage(), $exception->status, $exception->extra);
        } catch (Throwable $exception) {
            // Le détail est journalisé côté serveur uniquement
            error_log(sprintf('[API] %s: %s in %s:%d', $exception::class, $exception->getMessage(), $exception->getFile(), $exception->getLine()));
            Response::error('Une erreur interne est survenue. Merci de réessayer plus tard.', 500);
        }
    }

    /**
     * Toute requête qui modifie des données doit renvoyer, dans l'en-tête X-CSRF-Token,
     * le jeton lié à la session. Un site tiers ne peut pas le lire : il ne peut donc pas
     * faire agir le navigateur d'un utilisateur connecté à son insu.
     */
    private static function checkCsrf(): void
    {
        Session::start();
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Session::isValidCsrfToken(is_string($token) ? $token : null)) {
            throw new HttpException('Votre session a expiré. Merci de réessayer.', 403, ['code' => 'csrf']);
        }
    }
}
