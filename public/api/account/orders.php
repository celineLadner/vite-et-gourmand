<?php
declare(strict_types=1);

// GET /api/account/orders.php        : commandes du client connecté
// GET /api/account/orders.php?id=12  : détail d'une commande (prestation, prix, suivi, avis)
// PUT /api/account/orders.php?id=12  : modification (tout sauf le menu) tant que la commande est en attente

use App\Auth\Auth;
use App\Core\Database;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Order\OrderService;
use App\Repository\OrderRepository;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

function requestedOrderId(): ?int
{
    if (!isset($_GET['id'])) {
        return null;
    }
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $id === false ? throw new HttpException('Cette commande est introuvable.', 404) : $id;
}

Api::handle([
    'GET' => static function (): never {
        $user = Auth::require([Auth::ROLE_USER]);
        $orders = new OrderRepository(Database::connection());
        $orderId = requestedOrderId();

        if ($orderId === null) {
            Response::json(['orders' => $orders->listForUser($user['id'])]);
        }

        $order = $orders->findForUser($user['id'], $orderId);
        $order === null
            ? Response::error('Cette commande est introuvable.', 404)
            : Response::json(['order' => $order]);
    },
    'PUT' => static function (): never {
        $user = Auth::require([Auth::ROLE_USER]);
        $orderId = requestedOrderId() ?? throw new HttpException('Cette commande est introuvable.', 404);

        Response::json(['order' => OrderService::fromEnv()->update($user['id'], $orderId, Request::json())]);
    },
]);
