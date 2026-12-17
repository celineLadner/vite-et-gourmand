<?php
declare(strict_types=1);

namespace App\Stats;

use App\Core\Env;

/**
 * Appels HTTP au service Node.js de statistiques, authentifiés par un jeton partagé.
 * Le service n'est jamais exposé au navigateur : seule l'API PHP l'interroge.
 */
final class HttpStatsApi implements StatsApi
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly int $timeoutSeconds = 5,
    ) {
    }

    public static function fromEnv(int $timeoutSeconds = 5): self
    {
        return new self(Env::require('STATS_URL'), Env::require('STATS_TOKEN'), $timeoutSeconds);
    }

    public function request(string $method, string $path, ?array $body = null): array
    {
        $curl = curl_init(rtrim($this->baseUrl, '/') . $path);
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->token];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);

        $response = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (!is_string($response) || $error !== '') {
            throw new StatsUnavailable("Service de statistiques injoignable : $error");
        }
        $data = json_decode($response, true);
        if ($status !== 200 || !is_array($data)) {
            throw new StatsUnavailable(sprintf('Service de statistiques : réponse %d (%s)', $status, is_array($data) ? ($data['error'] ?? '') : 'non JSON'));
        }

        return $data;
    }
}
