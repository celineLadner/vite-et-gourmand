<?php
declare(strict_types=1);

namespace App\Auth;

use App\Http\ValidationException;
use App\Validation\Rules;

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
        $firstName = Rules::text($data, 'firstName');
        $lastName = Rules::text($data, 'lastName');
        $email = Rules::normalizeEmail(Rules::text($data, 'email'));
        $phone = Rules::normalizePhone(Rules::text($data, 'phone'));
        $address = Rules::text($data, 'address');
        $postalCode = Rules::text($data, 'postalCode');
        $city = Rules::text($data, 'city');
        // Le mot de passe n'est jamais modifié (pas de trim) : les espaces sont des caractères comme les autres
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        $errors = array_filter([
            'firstName' => Rules::personName($firstName, 'Le prénom'),
            'lastName' => Rules::personName($lastName, 'Le nom'),
            'email' => Rules::email($email),
            'phone' => Rules::phone($phone),
            'address' => Rules::address($address),
            'postalCode' => Rules::postalCode($postalCode),
            'city' => Rules::city($city),
            'password' => PasswordPolicy::check($password),
        ]);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new self($firstName, $lastName, $email, $phone, $address, $postalCode, $city, $password);
    }
}
