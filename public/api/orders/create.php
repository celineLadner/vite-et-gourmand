<?php
declare(strict_types=1);

// POST /api/orders/create.php : passage d'une commande par un client connecté

use App\Auth\Auth;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;
use App\Order\OrderRequest;
use App\Order\OrderService;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        // Les commandes se font depuis un compte client (les employés et l'administrateur gèrent les commandes)
        $user = Auth::require([Auth::ROLE_USER]);

        $orders = OrderService::fromEnv();
        $order = $orders->place($user['id'], OrderRequest::fromArray(Request::json(), $orders->today()));

        Response::json(['order' => $order], 201);
    },
]);
