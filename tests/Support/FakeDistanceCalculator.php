<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Http\ValidationException;
use App\Order\DeliveryLocation;
use App\Order\DistanceCalculator;

/**
 * Remplace le service de géocodage dans les tests : Bordeaux (33000 à 33300) est à 0 km,
 * les autres codes postaux à une distance fixe, et « Adresse inconnue » est introuvable.
 */
final class FakeDistanceCalculator implements DistanceCalculator
{
    public int $calls = 0;

    public function __construct(private readonly float $distanceOutsideBordeaux = 12.0)
    {
    }

    public function locate(string $address, string $postalCode, string $city): DeliveryLocation
    {
        $this->calls++;
        if ($address === 'Adresse inconnue') {
            throw new ValidationException(['deliveryAddress' => 'Nous ne trouvons pas cette adresse.']);
        }

        $inBordeaux = in_array($postalCode, ['33000', '33100', '33200', '33300', '33800'], true);

        return new DeliveryLocation("$address $postalCode $city", $postalCode, $city, $inBordeaux, $inBordeaux ? 0.0 : $this->distanceOutsideBordeaux);
    }
}
