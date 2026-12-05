<?php
declare(strict_types=1);

// GET /api/reviews.php : avis clients validés (public)

use App\Core\Database;
use App\Http\Api;
use App\Http\Response;
use App\Repository\ReviewRepository;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::handle([
    'GET' => static fn () => Response::json(['reviews' => (new ReviewRepository(Database::connection()))->approved()]),
]);
