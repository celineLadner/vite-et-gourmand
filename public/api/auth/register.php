<?php
declare(strict_types=1);

// POST /api/auth/register.php : création d'un compte utilisateur, courriel de bienvenue, puis connexion

use App\Auth\Auth;
use App\Auth\AuthService;
use App\Auth\Registration;
use App\Core\Session;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        $userId = AuthService::fromEnv()->register(Registration::fromArray(Request::json()));
        Session::login($userId);
        Response::json(Auth::state(), 201);
    },
]);
