<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lecture de la configuration depuis les variables d'environnement.
 *
 * - Avec Docker, les variables sont injectées par docker compose (fichier .env).
 * - Chez un hébergeur sans Docker, le fichier .env à la racine du projet
 *   (hors du dossier public/) est lu une seule fois.
 * Une variable déjà définie dans l'environnement n'est jamais écrasée.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(string $file): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        if (!is_file($file) || !is_readable($file)) {
            return;
        }

        foreach (self::parse((string) file_get_contents($file)) as $name => $value) {
            if (getenv($name) === false) {
                putenv("$name=$value");
            }
        }
    }

    /**
     * Analyse le contenu d'un fichier .env (lignes NOM=valeur).
     * Ignore les lignes vides et les commentaires, retire les guillemets.
     *
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $variables = [];
        foreach (preg_split('/\R/', $contents) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$name, $value] = array_map('trim', explode('=', $line, 2));
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            if (preg_match('/^[A-Z_][A-Z0-9_]*$/i', $name) === 1) {
                $variables[$name] = $value;
            }
        }
        return $variables;
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        $value = getenv($name);
        return $value === false || $value === '' ? $default : $value;
    }

    /** Variable obligatoire : lève une exception si elle est absente. */
    public static function require(string $name): string
    {
        $value = self::get($name);
        if ($value === null) {
            throw new \RuntimeException("Variable d'environnement manquante : $name");
        }
        return $value;
    }
}
