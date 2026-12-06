<?php
declare(strict_types=1);

namespace Tests\Unit\Order;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Order\GeoplateformeDistance;
use PHPUnit\Framework\TestCase;

/**
 * Le service réel n'est jamais appelé : les réponses de l'IGN sont simulées.
 */
final class GeoplateformeDistanceTest extends TestCase
{
    private static function geocodeResponse(string $citycode, string $postcode, string $city, float $score = 0.9, string $type = 'housenumber'): string
    {
        return json_encode(['features' => [[
            'geometry' => ['coordinates' => [-0.6440, 44.8378]],
            'properties' => compact('score', 'type', 'postcode', 'city', 'citycode') + ['label' => "1 rue Test $postcode $city"],
        ]]]);
    }

    public function testAddressInBordeauxIsFreeAndDoesNotNeedARoute(): void
    {
        $urls = [];
        $service = new GeoplateformeDistance(function (string $url) use (&$urls): string {
            $urls[] = $url;
            return self::geocodeResponse('33063', '33000', 'Bordeaux');
        });

        $location = $service->locate('1 rue Test', '33000', 'Bordeaux');

        self::assertTrue($location->inBordeaux);
        self::assertSame(0.0, $location->distanceKm);
        self::assertCount(1, $urls, 'Pas de calcul d\'itinéraire pour Bordeaux.');
    }

    public function testRoadDistanceIsUsedOutsideBordeaux(): void
    {
        $service = new GeoplateformeDistance(fn (string $url): string => str_contains($url, 'itineraire')
            ? json_encode(['distance' => 6.9522, 'distanceUnit' => 'kilometer'])
            : self::geocodeResponse('33281', '33700', 'Mérignac'));

        $location = $service->locate('1 rue Test', '33700', 'Mérignac');

        self::assertFalse($location->inBordeaux);
        self::assertSame(7.0, $location->distanceKm);
        self::assertSame('Mérignac', $location->city);
    }

    public function testPoorlyRecognisedAddressIsRefused(): void
    {
        $this->expectException(ValidationException::class);

        (new GeoplateformeDistance(fn (): string => self::geocodeResponse('33281', '33700', 'Mérignac', 0.3)))
            ->locate('999 rue inconnue', '33700', 'Mérignac');
    }

    public function testPostcodeMismatchIsRefused(): void
    {
        $this->expectException(ValidationException::class);

        (new GeoplateformeDistance(fn (): string => self::geocodeResponse('33063', '33000', 'Bordeaux')))
            ->locate('1 rue Test', '33700', 'Mérignac');
    }

    public function testUnreadableAnswerMeansServiceUnavailable(): void
    {
        try {
            (new GeoplateformeDistance(fn (): string => '<html>Erreur</html>'))->locate('1 rue Test', '33000', 'Bordeaux');
            self::fail('Une HttpException était attendue.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->status);
        }
    }
}
