<?php
declare(strict_types=1);

// PUT /api/account/profile.php : modification des informations personnelles de l'utilisateur connecté

use App\Account\ProfileService;
use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'PUT' => static function (): never {
        $user = Auth::require();
        (new ProfileService(Database::connection()))->update($user['id'], Request::json());

        Response::json(Auth::state());
    },
]);
