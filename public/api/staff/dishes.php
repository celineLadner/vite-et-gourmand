<?php
declare(strict_types=1);

// Espace employé : gestion des plats
// GET    /api/staff/dishes.php       : tous les plats (allergènes, menus qui les proposent) et liste des allergènes
// POST   /api/staff/dishes.php       : création
// PUT    /api/staff/dishes.php?id=4  : modification
// DELETE /api/staff/dishes.php?id=4  : suppression (plat présent dans aucun menu)

use App\Auth\Auth;
use App\Catalog\DishService;
use App\Core\Database;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

const DISH_NOT_FOUND = 'Ce plat est introuvable.';

function requiredDishId(): int
{
    return Request::queryId('id', DISH_NOT_FOUND) ?? throw new HttpException(DISH_NOT_FOUND, 404);
}

Api::handle([
    'GET' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $dishes = new DishService(Database::connection());

        Response::json(['dishes' => $dishes->list(), 'allergens' => $dishes->allergens(), 'courses' => DishService::COURSES]);
    },
    'POST' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $id = (new DishService(Database::connection()))->save(null, Request::json());
        Response::json(['id' => $id, 'message' => 'Le plat a été créé.'], 201);
    },
    'PUT' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $id = (new DishService(Database::connection()))->save(requiredDishId(), Request::json());
        Response::json(['id' => $id, 'message' => 'Le plat a été enregistré.']);
    },
    'DELETE' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        (new DishService(Database::connection()))->delete(requiredDishId());
        Response::json(['message' => 'Le plat a été supprimé.']);
    },
]);
