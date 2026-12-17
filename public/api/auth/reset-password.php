<?php
declare(strict_types=1);

// GET  /api/auth/reset-password.php?token=… : le lien est-il encore valide ?
// POST /api/auth/reset-password.php         : enregistrement du nouveau mot de passe

use App\Auth\AuthErrors;
use App\Auth\AuthService;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'GET' => static function (): never {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        if (!AuthService::fromEnv()->isResetTokenValid($token)) {
            throw AuthErrors::invalidResetToken();
        }
        Response::json(['valid' => true]);
    },
    'POST' => static function (): never {
        $data = Request::json();
        AuthService::fromEnv()->resetPassword(Request::string($data, 'token'), Request::string($data, 'password'));
        Response::json(['message' => 'Votre mot de passe a été modifié. Vous pouvez maintenant vous connecter.']);
    },
]);
