<?php
declare(strict_types=1);

namespace App\Catalog;

/**
 * Identifiant lisible pour les URL : « L'Escapade végétale » → « l-escapade-vegetale ».
 */
final class Slug
{
    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a',
        'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'ñ' => 'n',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y',
        'œ' => 'oe', 'æ' => 'ae',
    ];

    public static function from(string $text, int $maxLength = 100): string
    {
        $slug = strtr(mb_strtolower($text), self::ACCENTS);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
        $slug = rtrim(substr($slug, 0, $maxLength), '-');

        return $slug === '' ? 'menu' : $slug;
    }
}
