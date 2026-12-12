<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Stats\StatsApi;
use App\Stats\StatsUnavailable;

/**
 * Remplace le service de statistiques dans les tests : les appels sont mémorisés
 * et les réponses des requêtes GET sont fournies par le test.
 */
final class FakeStatsApi implements StatsApi
{
    /** @var list<array{method: string, path: string, body: ?array}> */
    public array $calls = [];

    /** @var list<array<string, mixed>> réponses successives aux requêtes GET */
    public array $responses = [];

    public bool $down = false;

    public function request(string $method, string $path, ?array $body = null): array
    {
        if ($this->down) {
            throw new StatsUnavailable('Service arrêté (test).');
        }
        $this->calls[] = ['method' => $method, 'path' => $path, 'body' => $body];

        return $method === 'GET' ? (array_shift($this->responses) ?? []) : ['ok' => true];
    }
}
