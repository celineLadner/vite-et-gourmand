<?php
declare(strict_types=1);

namespace App\Order;

/**
 * Adresse de livraison reconnue par le service de géocodage, avec la distance depuis nos cuisines.
 */
final class DeliveryLocation
{
    public function __construct(
        public readonly string $label,
        public readonly string $postalCode,
        public readonly string $city,
        public readonly bool $inBordeaux,
        public readonly float $distanceKm,
    ) {
    }

    /** @return array{label: string, postalCode: string, city: string, inBordeaux: bool, distanceKm: float} */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'inBordeaux' => $this->inBordeaux,
            'distanceKm' => $this->distanceKm,
        ];
    }
}
