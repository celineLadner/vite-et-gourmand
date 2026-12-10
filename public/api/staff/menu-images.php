<?php
declare(strict_types=1);

// POST /api/staff/menu-images.php (multipart/form-data, champ « image ») : envoi d'une photo de menu.
// Renvoie l'adresse de l'image, enregistrée dans la galerie à l'enregistrement du menu.

use App\Auth\Auth;
use App\Catalog\ImageStorage;
use App\Http\Api;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        Response::json(['url' => ImageStorage::default()->store($_FILES['image'] ?? null)], 201);
    },
]);
