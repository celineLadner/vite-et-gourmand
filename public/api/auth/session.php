<?php
declare(strict_types=1);

// GET /api/auth/session.php : utilisateur connecté (ou null) et jeton CSRF à joindre aux requêtes d'écriture

use App\Auth\Auth;
use App\Http\Api;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'GET' => static fn (): never => Response::json(Auth::state()),
]);
