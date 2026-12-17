<?php
declare(strict_types=1);

// POST /api/auth/logout.php : déconnexion (la session est vidée et son identifiant renouvelé)

use App\Auth\Auth;
use App\Core\Session;
use App\Http\Api;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        Session::logout();
        Response::json(Auth::state());
    },
]);
