<?php
declare(strict_types=1);

namespace App\Order;

use App\Http\ValidationException;
use App\Validation\Rules;
use DateTimeImmutable;

/**
 * Données du formulaire de commande, validées et normalisées.
 * Les règles qui dépendent du menu (minimum de personnes, délai, stock) sont vérifiées par OrderService.
 */
final class OrderRequest
{
    /** Créneau de livraison accepté (interprétation : horaires raisonnables pour un traiteur). */
    public const EARLIEST_TIME = '08:00';
    public const LATEST_TIME = '21:00';
    public const MAX_PEOPLE = 500;
    public const MAX_DAYS_AHEAD = 365;
    public const NOTES_MAX_LENGTH = 1000;

    private function __construct(
        public readonly int $menuId,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $deliveryAddress,
        public readonly string $deliveryPostalCode,
        public readonly string $deliveryCity,
        public readonly DateTimeImmutable $deliveryDate,
        public readonly string $deliveryTime,
        public readonly int $peopleCount,
        public readonly ?string $notes,
    ) {
    }

    /**
     * @param array<string, mixed> $data corps JSON de la requête
     * @throws ValidationException avec un message par champ invalide
     */
    public static function fromArray(array $data, DateTimeImmutable $today): self
    {
        $firstName = Rules::text($data, 'firstName');
        $lastName = Rules::text($data, 'lastName');
        $email = Rules::normalizeEmail(Rules::text($data, 'email'));
        $phone = Rules::normalizePhone(Rules::text($data, 'phone'));
        $address = Rules::text($data, 'deliveryAddress');
        $postalCode = Rules::text($data, 'deliveryPostalCode');
        $city = Rules::text($data, 'deliveryCity');
        $time = Rules::text($data, 'deliveryTime');
        $notes = is_string($data['notes'] ?? null) ? trim($data['notes']) : '';

        $menuId = filter_var($data['menuId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $people = filter_var($data['peopleCount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PEOPLE]]);

        $dateText = Rules::text($data, 'deliveryDate');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateText);
        $dateIsValid = $date !== false && $date->format('Y-m-d') === $dateText;

        $errors = array_filter([
            'menuId' => $menuId === false ? 'Choisissez un menu.' : null,
            'firstName' => Rules::personName($firstName, 'Le prénom'),
            'lastName' => Rules::personName($lastName, 'Le nom'),
            'email' => Rules::email($email),
            'phone' => Rules::phone($phone),
            'deliveryAddress' => Rules::address($address),
            'deliveryPostalCode' => Rules::postalCode($postalCode),
            'deliveryCity' => Rules::city($city),
            'deliveryDate' => match (true) {
                !$dateIsValid => 'Indiquez une date de livraison valide.',
                $date <= $today => 'La date de livraison doit être postérieure à aujourd\'hui.',
                $date > $today->modify('+' . self::MAX_DAYS_AHEAD . ' days') => 'Les commandes sont ouvertes un an à l\'avance au maximum.',
                default => null,
            },
            'deliveryTime' => match (true) {
                preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1 => 'Indiquez une heure de livraison valide (ex. 12:30).',
                $time < self::EARLIEST_TIME || $time > self::LATEST_TIME => 'Nous livrons entre 8 h et 21 h.',
                default => null,
            },
            'peopleCount' => $people === false ? 'Indiquez un nombre de personnes entre 1 et ' . self::MAX_PEOPLE . '.' : null,
            'notes' => mb_strlen($notes) > self::NOTES_MAX_LENGTH ? 'Les précisions ne doivent pas dépasser ' . self::NOTES_MAX_LENGTH . ' caractères.' : null,
        ]);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new self(
            $menuId, $firstName, $lastName, $email, $phone, $address, $postalCode, $city,
            $date, $time, $people, $notes === '' ? null : $notes,
        );
    }
}
