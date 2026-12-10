<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Lecture de la requête HTTP en cours.
 */
final class Request
{
    /** Taille maximale acceptée pour un corps JSON (protection contre les envois massifs). */
    private const MAX_BODY_BYTES = 65536;

    /**
     * Corps JSON de la requête, décodé en tableau associatif.
     *
     * @return array<string, mixed>
     */
    public static function json(): array
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw new HttpException('La requête est trop volumineuse.', 413);
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new HttpException('Le corps de la requête doit être un objet JSON.', 400);
        }

        return $data;
    }

    /** Champ texte du corps JSON (les autres types sont ignorés). */
    public static function string(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }

    /**
     * Identifiant entier positif passé dans l'URL (ex. ?id=12), ou null s'il est absent.
     *
     * @throws HttpException 404 si la valeur n'est pas un identifiant valide
     */
    public static function queryId(string $key, string $notFoundMessage): ?int
    {
        if (!isset($_GET[$key])) {
            return null;
        }
        $id = filter_var($_GET[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? throw new HttpException($notFoundMessage, 404) : $id;
    }

    /** Identifiant entier positif du corps JSON (ex. orderId), ou null s'il est invalide. */
    public static function intId(array $data, string $key): ?int
    {
        $id = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    /** Adresse IP du client (celle vue par le serveur, non falsifiable par un en-tête). */
    public static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }
}
