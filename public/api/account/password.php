<?php
declare(strict_types=1);

// POST /api/account/password.php : changement du mot de passe (l'ancien mot de passe est exigé)

use App\Account\ProfileService;
use App\Auth\Auth;
use App\Core\Database;
use App\Core\Session;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        $user = Auth::require();
        $data = Request::json();
        (new ProfileService(Database::connection()))->changePassword(
            $user['id'],
            Request::string($data, 'currentPassword'),
            Request::string($data, 'newPassword')
        );

        // Nouvel identifiant de session après un changement de mot de passe
        Session::login($user['id']);
        Response::json(Auth::state() + ['message' => 'Votre mot de passe a été modifié.']);
    },
]);
