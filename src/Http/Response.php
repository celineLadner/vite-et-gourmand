<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Réponses JSON de l'API, avec des en-têtes de sécurité systématiques.
 */
final class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    public static function error(string $message, int $status, array $extra = []): never
    {
        self::json(['error' => $message] + $extra, $status);
    }
}
