<?php
declare(strict_types=1);

namespace App\Order;

use App\Http\HttpException;
use App\Http\ValidationException;
use JsonException;

/**
 * Distance de livraison calculée avec les services publics et gratuits de l'IGN (Géoplateforme) :
 * 1. géocodage de l'adresse (Base Adresse Nationale) ;
 * 2. calcul de l'itinéraire routier le plus court depuis nos cuisines.
 *
 * Le client ne saisit donc jamais lui-même la distance : elle ne peut pas être falsifiée.
 */
final class GeoplateformeDistance implements DistanceCalculator
{
    private const GEOCODE_URL = 'https://data.geopf.fr/geocodage/search';
    private const ROUTE_URL = 'https://data.geopf.fr/navigation/itineraire';

    /** Code INSEE de Bordeaux : la livraison y est gratuite. */
    public const BORDEAUX_CITY_CODE = '33063';

    /** Nos cuisines : 12 quai des Chartrons, Bordeaux (longitude, latitude). */
    private const ORIGIN = [-0.570534, 44.849434];

    /** En dessous de ce score, la Base Adresse Nationale n'a pas vraiment reconnu l'adresse. */
    private const MIN_SCORE = 0.5;

    /** @var callable(string): string */
    private $httpGet;

    /**
     * @param (callable(string): string)|null $httpGet requête HTTP GET renvoyant le corps de la réponse
     *                                                 (remplaçable dans les tests)
     */
    public function __construct(?callable $httpGet = null)
    {
        $this->httpGet = $httpGet ?? self::defaultHttpGet(...);
    }

    public function locate(string $address, string $postalCode, string $city): DeliveryLocation
    {
        $place = $this->geocode($address, $postalCode, $city);
        $inBordeaux = $place['citycode'] === self::BORDEAUX_CITY_CODE;

        return new DeliveryLocation(
            $place['label'],
            $place['postcode'],
            $place['city'],
            $inBordeaux,
            $inBordeaux ? 0.0 : $this->routeDistance($place['coordinates']),
        );
    }

    /**
     * @return array{label: string, postcode: string, city: string, citycode: string, coordinates: array{float, float}}
     */
    private function geocode(string $address, string $postalCode, string $city): array
    {
        $url = self::GEOCODE_URL . '?' . http_build_query([
            'q' => "$address $postalCode $city",
            'postcode' => $postalCode,
            'index' => 'address',
            'limit' => 1,
        ]);
        $feature = $this->getJson($url)['features'][0] ?? null;
        $properties = $feature['properties'] ?? [];

        if (
            !is_array($feature)
            || (float) ($properties['score'] ?? 0) < self::MIN_SCORE
            || !in_array($properties['type'] ?? '', ['housenumber', 'street', 'locality'], true)
            || ($properties['postcode'] ?? '') !== $postalCode
        ) {
            throw new ValidationException([
                'deliveryAddress' => 'Nous ne trouvons pas cette adresse. Vérifiez le numéro, la voie, le code postal et la ville.',
            ]);
        }

        return [
            'label' => (string) $properties['label'],
            'postcode' => (string) $properties['postcode'],
            'city' => (string) $properties['city'],
            'citycode' => (string) ($properties['citycode'] ?? ''),
            'coordinates' => [(float) $feature['geometry']['coordinates'][0], (float) $feature['geometry']['coordinates'][1]],
        ];
    }

    /** @param array{float, float} $destination longitude, latitude */
    private function routeDistance(array $destination): float
    {
        $url = self::ROUTE_URL . '?' . http_build_query([
            'resource' => 'bdtopo-osrm',
            'profile' => 'car',
            'optimization' => 'shortest',
            'start' => implode(',', self::ORIGIN),
            'end' => implode(',', $destination),
            'distanceUnit' => 'kilometer',
            'getSteps' => 'false',
        ]);
        $distance = $this->getJson($url)['distance'] ?? null;

        if (!is_numeric($distance)) {
            throw self::unavailable();
        }

        return round((float) $distance, 1);
    }

    /** @return array<string, mixed> */
    private function getJson(string $url): array
    {
        try {
            $data = json_decode(($this->httpGet)($url), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::unavailable();
        }

        return is_array($data) ? $data : throw self::unavailable();
    }

    private static function defaultHttpGet(string $url): string
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "Accept: application/json\r\nUser-Agent: ViteEtGourmand/1.0\r\n",
            'ignore_errors' => false,
        ]]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            error_log('[GEO] Service injoignable : ' . strtok($url, '?'));
            throw self::unavailable();
        }

        return $body;
    }

    private static function unavailable(): HttpException
    {
        return new HttpException(
            'Le calcul des frais de livraison est momentanément indisponible. Réessayez dans quelques instants ou appelez-nous au 05 56 00 00 00.',
            503
        );
    }
}
