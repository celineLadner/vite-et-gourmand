<?php
declare(strict_types=1);

namespace App\Stats;

/**
 * Accès au service interne de statistiques (MongoDB).
 * Remplacé par une fausse implémentation dans les tests.
 */
interface StatsApi
{
    /**
     * @param 'GET'|'PUT' $method
     * @param array<string, mixed>|null $body corps JSON
     * @return array<string, mixed> réponse JSON décodée
     * @throws StatsUnavailable si le service ne répond pas correctement
     */
    public function request(string $method, string $path, ?array $body = null): array;
}
