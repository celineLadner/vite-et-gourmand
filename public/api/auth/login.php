<?php
declare(strict_types=1);

// POST /api/auth/login.php : connexion par adresse e-mail et mot de passe

use App\Auth\Auth;
use App\Auth\AuthService;
use App\Core\Session;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        $data = Request::json();
        $userId = AuthService::fromEnv()->login(
            Request::string($data, 'email'),
            Request::string($data, 'password'),
            Request::clientIp()
        );
        Session::login($userId);
        Response::json(Auth::state());
    },
]);
