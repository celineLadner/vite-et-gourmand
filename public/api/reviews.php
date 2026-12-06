<?php
declare(strict_types=1);

// GET  /api/reviews.php : avis clients validés (public)
// POST /api/reviews.php : avis d'un client sur l'une de ses commandes terminées (publié après validation)

use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ReviewRepository;
use App\Review\ReviewService;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::handle([
    'GET' => static fn () => Response::json(['reviews' => (new ReviewRepository(Database::connection()))->approved()]),
    'POST' => static function (): never {
        $user = Auth::require([Auth::ROLE_USER]);
        (new ReviewService(Database::connection()))->submit($user['id'], Request::json());

        Response::json(['message' => 'Merci pour votre avis ! Il sera publié après validation par notre équipe.'], 201);
    },
]);
