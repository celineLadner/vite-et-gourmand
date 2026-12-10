<?php
declare(strict_types=1);

// POST /api/account/cancel-order.php : annulation d'une commande par son client (tant qu'elle est en attente)

use App\Auth\Auth;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Order\OrderService;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        $user = Auth::require([Auth::ROLE_USER]);
        $orderId = filter_var(Request::json()['orderId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($orderId === false) {
            throw new HttpException('Cette commande est introuvable.', 404);
        }

        OrderService::fromEnv()->cancel($user['id'], $orderId);
        Response::json(['message' => 'Votre commande a bien été annulée.']);
    },
]);
