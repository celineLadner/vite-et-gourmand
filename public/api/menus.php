<?php
declare(strict_types=1);

// GET /api/menus.php                        : vue globale (filtres : minPrice, maxPrice, theme, diet, people)
// GET /api/menus.php?slug=bord-de-garonne   : vue détaillée d'un menu
// GET /api/menus.php?options=1              : listes des thèmes et régimes pour les filtres

use App\Catalog\MenuFilters;
use App\Core\Database;
use App\Http\Api;
use App\Http\Response;
use App\Repository\MenuRepository;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::handle([
    'GET' => static function (): never {
        $menus = new MenuRepository(Database::connection());

        if (isset($_GET['options'])) {
            Response::json($menus->filterOptions());
        }

        if (isset($_GET['slug'])) {
            $slug = is_string($_GET['slug']) ? $_GET['slug'] : '';
            $menu = preg_match('/^[a-z0-9-]{1,120}$/', $slug) === 1 ? $menus->findBySlug($slug) : null;
            $menu === null
                ? Response::error('Ce menu est introuvable.', 404)
                : Response::json(['menu' => $menu]);
        }

        Response::json(['menus' => $menus->search(MenuFilters::fromQuery($_GET))]);
    },
]);
