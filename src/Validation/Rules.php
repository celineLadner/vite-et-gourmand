<?php
declare(strict_types=1);

namespace App\Validation;

/**
 * Règles de validation partagées (inscription, commande, profil…).
 * Chaque méthode renvoie un message d'erreur, ou null si la valeur est correcte.
 */
final class Rules
{
    /** Texte d'un champ JSON : espaces superflus retirés, autres types ignorés. */
    public static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $data[$key])) : '';
    }

    public static function personName(string $value, string $label): ?string
    {
        return match (true) {
            $value === '' => "$label est obligatoire.",
            mb_strlen($value) > 100 => "$label ne doit pas dépasser 100 caractères.",
            preg_match("/^\p{L}[\p{L}'’ .-]*$/u", $value) !== 1 => "$label ne peut contenir que des lettres, des espaces, des apostrophes et des tirets.",
            default => null,
        };
    }

    /** L'adresse e-mail sert d'identifiant : elle est enregistrée en minuscules. */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function isValidEmail(string $email): bool
    {
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function email(string $email): ?string
    {
        return match (true) {
            $email === '' => 'L\'adresse e-mail est obligatoire.',
            !self::isValidEmail($email) => 'L\'adresse e-mail n\'est pas valide.',
            default => null,
        };
    }

    /** "06 12 34 56 78", "06.12.34.56.78" ou "+33 6 12 34 56 78" → "0612345678" */
    public static function normalizePhone(string $phone): string
    {
        $digits = (string) preg_replace('/[\s.\-()]/', '', $phone);
        return str_starts_with($digits, '+33') ? '0' . substr($digits, 3) : $digits;
    }

    public static function phone(string $normalizedPhone): ?string
    {
        return match (true) {
            $normalizedPhone === '' => 'Le numéro de téléphone est obligatoire.',
            preg_match('/^0[1-9]\d{8}$/', $normalizedPhone) !== 1 => 'Le numéro de téléphone doit comporter 10 chiffres (ex. 06 12 34 56 78).',
            default => null,
        };
    }

    public static function address(string $value): ?string
    {
        return match (true) {
            $value === '' => 'L\'adresse est obligatoire.',
            mb_strlen($value) > 255 => 'L\'adresse ne doit pas dépasser 255 caractères.',
            default => null,
        };
    }

    public static function postalCode(string $value): ?string
    {
        return preg_match('/^\d{5}$/', $value) === 1 ? null : 'Le code postal doit comporter 5 chiffres.';
    }

    public static function city(string $value): ?string
    {
        return match (true) {
            $value === '' => 'La ville est obligatoire.',
            mb_strlen($value) > 100 => 'La ville ne doit pas dépasser 100 caractères.',
            default => null,
        };
    }
}
