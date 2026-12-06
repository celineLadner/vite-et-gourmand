<?php
declare(strict_types=1);

namespace App\Order;

/**
 * Calcul du prix d'une commande (règles de gestion du cahier des charges) :
 * - prix par personne = prix du menu ÷ nombre minimum de personnes ;
 * - remise de 10 % sur le prix du menu dès « minimum + 5 » personnes ;
 * - livraison gratuite à Bordeaux, sinon 5 € + 0,59 € par kilomètre parcouru.
 *
 * Les calculs sont faits en centimes (entiers) pour éviter les erreurs d'arrondi des nombres à virgule.
 */
final class PriceCalculator
{
    public const DISCOUNT_RATE_PERCENT = 10;
    public const DISCOUNT_EXTRA_PEOPLE = 5;
    public const DELIVERY_BASE_CENTS = 500;
    public const DELIVERY_PER_KM_CENTS = 59;

    /**
     * @param float $basePrice prix du menu pour le nombre minimum de personnes
     * @param float $distanceKm distance parcourue (ignorée à Bordeaux)
     * @return array{pricePerPerson: float, menuPrice: float, discount: float, discountApplied: bool,
     *               deliveryFee: float, total: float, discountThreshold: int}
     */
    public static function quote(float $basePrice, int $minPeople, int $people, bool $inBordeaux, float $distanceKm): array
    {
        $pricePerPersonCents = (int) round($basePrice * 100 / $minPeople);
        $menuCents = $pricePerPersonCents * $people;

        $threshold = $minPeople + self::DISCOUNT_EXTRA_PEOPLE;
        $discountApplied = $people >= $threshold;
        $discountCents = $discountApplied ? (int) round($menuCents * self::DISCOUNT_RATE_PERCENT / 100) : 0;

        $deliveryCents = $inBordeaux
            ? 0
            : self::DELIVERY_BASE_CENTS + (int) round(self::DELIVERY_PER_KM_CENTS * max(0.0, $distanceKm));

        return [
            'pricePerPerson' => self::euros($pricePerPersonCents),
            'menuPrice' => self::euros($menuCents),
            'discount' => self::euros($discountCents),
            'discountApplied' => $discountApplied,
            'discountThreshold' => $threshold,
            'deliveryFee' => self::euros($deliveryCents),
            'total' => self::euros($menuCents - $discountCents + $deliveryCents),
        ];
    }

    /** Centimes → euros, toujours sous forme de nombre décimal (float). */
    private static function euros(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
