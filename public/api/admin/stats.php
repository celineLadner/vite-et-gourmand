<?php
declare(strict_types=1);

// Espace administrateur : statistiques (calculées par MongoDB via le service interne)
// GET  /api/admin/stats.php?from=2026-01-01&to=2026-12-31&menuId=3 : commandes et chiffre d'affaires par menu
// POST /api/admin/stats.php                                          : resynchronisation complète depuis MariaDB

use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Response;
use App\Stats\HttpStatsApi;
use App\Stats\OrderStatsSync;
use App\Stats\StatsReport;
use App\Stats\StatsUnavailable;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'GET' => static function (): never {
        Auth::require([Auth::ROLE_ADMIN]);
        $api = HttpStatsApi::fromEnv();
        $report = new StatsReport($api, new OrderStatsSync(Database::connection(), $api));

        Response::json($report->byMenu($_GET));
    },
    'POST' => static function (): never {
        Auth::require([Auth::ROLE_ADMIN]);
        try {
            $count = (new OrderStatsSync(Database::connection(), HttpStatsApi::fromEnv(timeoutSeconds: 30)))->syncAll();
        } catch (StatsUnavailable $exception) {
            error_log('[STATS] ' . $exception->getMessage());
            throw new HttpException('Le service de statistiques est indisponible. Merci de réessayer plus tard.', 503);
        }

        Response::json(['count' => $count, 'message' => sprintf('%d commandes recopiées dans la base de statistiques.', $count)]);
    },
]);
