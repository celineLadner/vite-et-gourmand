<?php
declare(strict_types=1);

namespace App\Auth;

use App\Http\ValidationException;

/**
 * Données du formulaire d'inscription, validées et normalisées.
 * Champs exigés par le cahier des charges : nom, prénom, GSM, adresse e-mail,
 * adresse postale et mot de passe sécurisé.
 */
final class Registration
{
    private function __construct(
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $address,
        public readonly string $postalCode,
        public readonly string $city,
        public readonly string $password,
    ) {
    }

    /**
     * @param array<string, mixed> $data corps JSON de la requête
     * @throws ValidationException avec un message par champ invalide
     */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): string => is_string($data[$key] ?? null)
            ? trim((string) preg_replace('/\s+/u', ' ', $data[$key]))
            : '';

        $errors = [];

        $firstName = $text('firstName');
        $lastName = $text('lastName');
        foreach (['firstName' => [$firstName, 'Le prénom'], 'lastName' => [$lastName, 'Le nom']] as $field => [$value, $label]) {
            if ($value === '') {
                $errors[$field] = "$label est obligatoire.";
            } elseif (mb_strlen($value) > 100) {
                $errors[$field] = "$label ne doit pas dépasser 100 caractères.";
            } elseif (preg_match("/^[\p{L}][\p{L}'’ .-]*$/u", $value) !== 1) {
                $errors[$field] = "$label ne peut contenir que des lettres, des espaces, des apostrophes et des tirets.";
            }
        }

        $email = self::normalizeEmail($text('email'));
        if ($email === '') {
            $errors['email'] = 'L\'adresse e-mail est obligatoire.';
        } elseif (!self::isValidEmail($email)) {
            $errors['email'] = 'L\'adresse e-mail n\'est pas valide.';
        }

        $phone = self::normalizePhone($text('phone'));
        if ($phone === '') {
            $errors['phone'] = 'Le numéro de téléphone est obligatoire.';
        } elseif (preg_match('/^0[1-9]\d{8}$/', $phone) !== 1) {
            $errors['phone'] = 'Le numéro de téléphone doit comporter 10 chiffres (ex. 06 12 34 56 78).';
        }

        $address = $text('address');
        if ($address === '') {
            $errors['address'] = 'L\'adresse est obligatoire.';
        } elseif (mb_strlen($address) > 255) {
            $errors['address'] = 'L\'adresse ne doit pas dépasser 255 caractères.';
        }

        $postalCode = $text('postalCode');
        if (preg_match('/^\d{5}$/', $postalCode) !== 1) {
            $errors['postalCode'] = 'Le code postal doit comporter 5 chiffres.';
        }

        $city = $text('city');
        if ($city === '') {
            $errors['city'] = 'La ville est obligatoire.';
        } elseif (mb_strlen($city) > 100) {
            $errors['city'] = 'La ville ne doit pas dépasser 100 caractères.';
        }

        // Le mot de passe n'est jamais modifié (pas de trim) : les espaces sont des caractères comme les autres
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $passwordError = PasswordPolicy::check($password);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new self($firstName, $lastName, $email, $phone, $address, $postalCode, $city, $password);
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

    /** "06 12 34 56 78", "06.12.34.56.78" ou "+33 6 12 34 56 78" → "0612345678" */
    private static function normalizePhone(string $phone): string
    {
        $digits = (string) preg_replace('/[\s.\-()]/', '', $phone);
        return str_starts_with($digits, '+33') ? '0' . substr($digits, 3) : $digits;
    }
}
