<?php
declare(strict_types=1);

namespace App\Catalog;

use App\Http\ValidationException;

/**
 * Filtres de la vue globale des menus, validés à partir des paramètres de l'URL.
 *
 * - prix maximum seul ou fourchette (minPrice + maxPrice) sur le prix affiché
 *   (prix pour le nombre minimum de personnes) ;
 * - thème et régime par identifiant ;
 * - people : nombre de convives prévu → menus commandables pour ce nombre
 *   (nombre minimum de personnes du menu ≤ people).
 */
final class MenuFilters
{
    private function __construct(
        public readonly ?float $minPrice = null,
        public readonly ?float $maxPrice = null,
        public readonly ?int $themeId = null,
        public readonly ?int $dietId = null,
        public readonly ?int $people = null,
    ) {
    }

    /** @param array<string, mixed> $query paramètres bruts ($_GET) */
    public static function fromQuery(array $query): self
    {
        $errors = [];

        $minPrice = self::number($query, 'minPrice', $errors);
        $maxPrice = self::number($query, 'maxPrice', $errors);
        $themeId = self::positiveInt($query, 'theme', $errors);
        $dietId = self::positiveInt($query, 'diet', $errors);
        $people = self::positiveInt($query, 'people', $errors, 1000);

        if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
            $errors['minPrice'] = 'Le prix minimum doit être inférieur ou égal au prix maximum.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors, 'Les filtres sont invalides.');
        }

        return new self($minPrice, $maxPrice, $themeId, $dietId, $people);
    }

    public static function none(): self
    {
        return new self();
    }

    /** @param array<string, string> $errors */
    private static function number(array $query, string $key, array &$errors): ?float
    {
        $raw = self::raw($query, $key);
        if ($raw === null) {
            return null;
        }
        $value = filter_var(str_replace(',', '.', $raw), FILTER_VALIDATE_FLOAT);
        if ($value === false || $value < 0 || $value > 100000) {
            $errors[$key] = 'Veuillez saisir un montant positif.';
            return null;
        }
        return $value;
    }

    /** @param array<string, string> $errors */
    private static function positiveInt(array $query, string $key, array &$errors, int $max = PHP_INT_MAX): ?int
    {
        $raw = self::raw($query, $key);
        if ($raw === null) {
            return null;
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($value === false) {
            $errors[$key] = 'Valeur invalide.';
            return null;
        }
        return $value;
    }

    private static function raw(array $query, string $key): ?string
    {
        $value = $query[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null; // paramètre absent, vide ou tableau (?x[]=) : ignoré
        }
        return trim($value);
    }
}
