<?php
declare(strict_types=1);

// GET /api/hours.php : horaires d'ouverture (public)

use App\Core\Database;
use App\Http\Api;
use App\Http\Response;
use App\Repository\OpeningHoursRepository;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::handle([
    'GET' => static fn () => Response::json(['hours' => (new OpeningHoursRepository(Database::connection()))->all()]),
]);
