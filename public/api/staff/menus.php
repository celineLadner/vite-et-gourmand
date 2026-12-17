<?php
declare(strict_types=1);

// Espace employé : gestion des menus
// GET    /api/staff/menus.php            : tous les menus (y compris retirés de la carte)
// GET    /api/staff/menus.php?options=1  : thèmes, régimes et plats pour le formulaire
// GET    /api/staff/menus.php?id=3       : données d'un menu à modifier
// POST   /api/staff/menus.php            : création
// PUT    /api/staff/menus.php?id=3       : modification
// DELETE /api/staff/menus.php?id=3       : suppression (menu jamais commandé)

use App\Auth\Auth;
use App\Catalog\ImageStorage;
use App\Catalog\MenuManager;
use App\Core\Database;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

const MENU_NOT_FOUND = 'Ce menu est introuvable.';

function menuManager(): MenuManager
{
    return new MenuManager(Database::connection(), ImageStorage::default());
}

function requiredMenuId(): int
{
    return Request::queryId('id', MENU_NOT_FOUND) ?? throw new HttpException(MENU_NOT_FOUND, 404);
}

Api::handle([
    'GET' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $menus = menuManager();

        if (isset($_GET['options'])) {
            Response::json($menus->formOptions());
        }
        $menuId = Request::queryId('id', MENU_NOT_FOUND);
        if ($menuId !== null) {
            $menu = $menus->find($menuId);
            $menu === null ? Response::error(MENU_NOT_FOUND, 404) : Response::json(['menu' => $menu]);
        }

        Response::json(['menus' => $menus->list()]);
    },
    'POST' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        Response::json(['menu' => menuManager()->save(null, Request::json()), 'message' => 'Le menu a été créé.'], 201);
    },
    'PUT' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        Response::json(['menu' => menuManager()->save(requiredMenuId(), Request::json()), 'message' => 'Le menu a été enregistré.']);
    },
    'DELETE' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        menuManager()->delete(requiredMenuId());
        Response::json(['message' => 'Le menu a été supprimé.']);
    },
]);
