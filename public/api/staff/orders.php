<?php
declare(strict_types=1);

// Espace employé (employé ou administrateur)
// GET /api/staff/orders.php?status=pending&search=dupont : commandes filtrées + nombre de commandes par statut
// GET /api/staff/orders.php?id=12                         : détail d'une commande (historique, actions possibles)
// PUT /api/staff/orders.php?id=12                         : modification après contact du client (contactMode, reason)

use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Order\OrderService;
use App\Order\OrderStatus;
use App\Repository\OrderRepository;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

const ORDER_NOT_FOUND = 'Cette commande est introuvable.';

Api::handle([
    'GET' => static function (): never {
        Auth::require(Auth::STAFF_ROLES);
        $orders = new OrderRepository(Database::connection());
        $orderId = Request::queryId('id', ORDER_NOT_FOUND);

        if ($orderId !== null) {
            $order = $orders->findForStaff($orderId);
            $order === null ? Response::error(ORDER_NOT_FOUND, 404) : Response::json(['order' => $order]);
        }

        $status = is_string($_GET['status'] ?? null) ? OrderStatus::tryFrom($_GET['status']) : null;
        $search = is_string($_GET['search'] ?? null) ? mb_substr($_GET['search'], 0, 100) : '';

        Response::json([
            'orders' => $orders->listForStaff($status, $search),
            'counts' => $orders->countByStatus(),
            'statuses' => array_map(
                static fn (OrderStatus $status): array => ['status' => $status->value, 'label' => $status->label()],
                OrderStatus::cases()
            ),
        ]);
    },
    'PUT' => static function (): never {
        $staff = Auth::require(Auth::STAFF_ROLES);
        $orderId = Request::queryId('id', ORDER_NOT_FOUND) ?? throw new HttpException(ORDER_NOT_FOUND, 404);

        Response::json(['order' => OrderService::fromEnv()->updateByStaff($staff['id'], $orderId, Request::json())]);
    },
]);
