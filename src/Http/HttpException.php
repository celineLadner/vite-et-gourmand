<?php
declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/**
 * Erreur métier destinée au client, avec son code HTTP
 * (401 non connecté, 403 interdit, 404 introuvable, 429 trop de requêtes…).
 */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $extra données ajoutées à la réponse JSON
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }
}
