<?php
declare(strict_types=1);

// GET  /api/staff/reviews.php?status=pending      : avis à modérer (pending, approved, rejected ou tous) + compteurs
// POST /api/staff/reviews.php { reviewId, decision } : validation (approve) ou refus (reject) d'un avis

use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ReviewRepository;
use App\Review\ReviewService;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'GET' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $reviews = new ReviewRepository(Database::connection());
        $status = in_array($_GET['status'] ?? null, ['pending', 'approved', 'rejected'], true) ? $_GET['status'] : null;

        Response::json(['reviews' => $reviews->forModeration($status), 'counts' => $reviews->countByStatus()]);
    },
    'POST' => static function (): never {
        $staff = Auth::require(Auth::STAFF_ROLES);
        $status = (new ReviewService(Database::connection()))->moderate($staff['id'], Request::json());

        Response::json([
            'status' => $status,
            'message' => $status === 'approved' ? 'Avis validé : il est publié sur la page d\'accueil.' : 'Avis refusé : il ne sera pas publié.',
        ]);
    },
]);
