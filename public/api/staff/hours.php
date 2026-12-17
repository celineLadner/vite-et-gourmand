<?php
declare(strict_types=1);

// PUT /api/staff/hours.php { hours: [...] } : modification des horaires d'ouverture (lecture publique : /api/hours.php)

use App\Auth\Auth;
use App\Company\OpeningHoursService;
use App\Core\Database;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;
use App\Repository\OpeningHoursRepository;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'PUT' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $pdo = Database::connection();
        (new OpeningHoursService($pdo))->update(Request::json());

        Response::json(['hours' => (new OpeningHoursRepository($pdo))->all(), 'message' => 'Les horaires ont été enregistrés.']);
    },
]);
