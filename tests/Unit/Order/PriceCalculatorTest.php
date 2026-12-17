<?php
declare(strict_types=1);

namespace Tests\Unit\Order;

use App\Order\PriceCalculator;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase
{
    public function testMinimumPeopleInBordeauxCostsTheMenuPrice(): void
    {
        $quote = PriceCalculator::quote(168.0, 6, 6, true, 0);

        self::assertSame(28.0, $quote['pricePerPerson']);
        self::assertSame(168.0, $quote['menuPrice']);
        self::assertSame(0.0, $quote['discount']);
        self::assertSame(0.0, $quote['deliveryFee']);
        self::assertSame(168.0, $quote['total']);
    }

    public function testNoDiscountJustBelowTheThreshold(): void
    {
        $quote = PriceCalculator::quote(168.0, 6, 10, true, 0);

        self::assertFalse($quote['discountApplied']);
        self::assertSame(11, $quote['discountThreshold']);
        self::assertSame(280.0, $quote['total']);
    }

    public function testTenPercentDiscountFromMinimumPlusFivePeople(): void
    {
        $quote = PriceCalculator::quote(168.0, 6, 11, true, 0);

        self::assertTrue($quote['discountApplied']);
        self::assertSame(308.0, $quote['menuPrice']);
        self::assertSame(30.8, $quote['discount']);
        self::assertSame(277.2, $quote['total']);
    }

    public function testDeliveryOutsideBordeauxCostsFiveEurosPlus59CentsPerKm(): void
    {
        $quote = PriceCalculator::quote(168.0, 6, 6, false, 4.6);

        // 5 € + 4,6 km × 0,59 € = 7,714 € arrondis à 7,71 €
        self::assertSame(7.71, $quote['deliveryFee']);
        self::assertSame(175.71, $quote['total']);
    }

    public function testDeliveryFeeIsNotDiscounted(): void
    {
        $quote = PriceCalculator::quote(168.0, 6, 11, false, 10);

        self::assertSame(30.8, $quote['discount']);
        self::assertSame(10.9, $quote['deliveryFee']);
        self::assertSame(288.1, $quote['total']);
    }

    public function testPricePerPersonWithCents(): void
    {
        // Fête en famille : 210 € pour 8 personnes, soit 26,25 € par personne
        $quote = PriceCalculator::quote(210.0, 8, 9, true, 0);

        self::assertSame(26.25, $quote['pricePerPerson']);
        self::assertSame(236.25, $quote['total']);
    }
}
