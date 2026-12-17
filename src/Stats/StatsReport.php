<?php
declare(strict_types=1);

namespace App\Stats;

use App\Http\HttpException;
use App\Http\ValidationException;

/**
 * Statistiques de l'espace administrateur : nombre de commandes et chiffre d'affaires par menu,
 * filtrables par menu et par période. Les chiffres sont calculés par MongoDB.
 */
final class StatsReport
{
    public function __construct(private readonly StatsApi $api, private readonly OrderStatsSync $sync)
    {
    }

    /**
     * @param array<string, mixed> $query paramètres d'URL : from, to (AAAA-MM-JJ), menuId
     * @return array<string, mixed>
     * @throws ValidationException filtres invalides
     * @throws HttpException 503 si le service de statistiques est indisponible
     */
    public function byMenu(array $query): array
    {
        $filters = self::filters($query);
        $path = '/stats/menus' . ($filters === [] ? '' : '?' . http_build_query($filters));

        try {
            $data = $this->api->request('GET', $path);
            // Base NoSQL encore vide (premier lancement) : elle est alimentée depuis MariaDB
            if (($data['documents'] ?? 0) === 0 && $this->sync->relationalOrderCount() > 0) {
                $this->sync->syncAll();
                $data = $this->api->request('GET', $path);
            }
        } catch (StatsUnavailable $exception) {
            error_log('[STATS] ' . $exception->getMessage());
            throw new HttpException('Les statistiques sont momentanément indisponibles. Merci de réessayer plus tard.', 503);
        }

        $euros = static fn (int $cents): float => round($cents / 100, 2);
        $menus = array_map(static fn (array $menu): array => [
            'menuId' => (int) $menu['menuId'],
            'menuTitle' => (string) $menu['menuTitle'],
            'orders' => (int) $menu['orders'],
            'cancelled' => (int) $menu['cancelled'],
            'people' => (int) $menu['people'],
            'menuRevenue' => $euros((int) $menu['menuRevenueCents']),
            'deliveryFees' => $euros((int) $menu['deliveryFeeCents']),
            'total' => $euros((int) $menu['totalCents']),
        ], $data['menus'] ?? []);

        $sum = static fn (string $key): int => array_sum(array_map(static fn (array $menu): int => (int) $menu[$key], $data['menus'] ?? []));

        return [
            'filters' => $filters,
            'menus' => $menus,
            'totals' => [
                'orders' => $sum('orders'),
                'cancelled' => $sum('cancelled'),
                'menuRevenue' => $euros($sum('menuRevenueCents')),
                'deliveryFees' => $euros($sum('deliveryFeeCents')),
                'total' => $euros($sum('totalCents')),
            ],
            'menuOptions' => array_map(
                static fn (array $menu): array => ['id' => (int) $menu['menuId'], 'title' => (string) $menu['menuTitle']],
                $data['allMenus'] ?? []
            ),
        ];
    }

    /**
     * @return array<string, string|int>
     * @throws ValidationException
     */
    private static function filters(array $query): array
    {
        $filters = [];
        $errors = [];
        foreach (['from' => 'La date de début', 'to' => 'La date de fin'] as $key => $label) {
            $value = is_string($query[$key] ?? null) ? trim($query[$key]) : '';
            if ($value === '') {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                $errors[$key] = "$label n'est pas valide.";
                continue;
            }
            $filters[$key] = $value;
        }
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            $errors['to'] = 'La date de fin doit être postérieure à la date de début.';
        }

        $menuId = $query['menuId'] ?? '';
        if ($menuId !== '' && $menuId !== null) {
            $id = filter_var($menuId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $id === false ? $errors['menuId'] = 'Ce menu est inconnu.' : $filters['menuId'] = $id;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $filters;
    }
}
