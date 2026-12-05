<?php
declare(strict_types=1);

namespace App\Http;

use Throwable;

/**
 * Point d'entrée des scripts de l'API : aiguillage selon la méthode HTTP
 * et gestion centralisée des erreurs (aucun détail technique renvoyé au client).
 */
final class Api
{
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
            $handlers[$method]();
        } catch (ValidationException $exception) {
            Response::error($exception->getMessage(), 422, ['errors' => $exception->errors]);
        } catch (Throwable $exception) {
            // Le détail est journalisé côté serveur uniquement
            error_log(sprintf('[API] %s: %s in %s:%d', $exception::class, $exception->getMessage(), $exception->getFile(), $exception->getLine()));
            Response::error('Une erreur interne est survenue. Merci de réessayer plus tard.', 500);
        }
    }
}
