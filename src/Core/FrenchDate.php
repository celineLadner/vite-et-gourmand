<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeInterface;

/**
 * Dates et heures en toutes lettres, à la française (sans dépendre de l'extension intl).
 */
final class FrenchDate
{
    private const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août',
        'septembre', 'octobre', 'novembre', 'décembre'];

    /** « samedi 19 décembre 2026 » */
    public static function long(DateTimeInterface $date): string
    {
        $day = (int) $date->format('j');

        return sprintf(
            '%s %s %s %s',
            self::DAYS[(int) $date->format('w')],
            $day === 1 ? '1er' : (string) $day,
            self::MONTHS[(int) $date->format('n') - 1],
            $date->format('Y')
        );
    }

    /** « 19 h 30 », « 12 h » */
    public static function time(string $time): string
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $minutes === 0 ? "$hours h" : sprintf('%d h %02d', $hours, $minutes);
    }
}
