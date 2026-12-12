<?php
declare(strict_types=1);

// POST /api/staff/order-status.php { orderId, status, note? } : passage de la commande à l'état suivant

use App\Auth\Auth;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Order\OrderWorkflow;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        $staff = Auth::require(Auth::STAFF_ROLES);
        $data = Request::json();
        $orderId = Request::intId($data, 'orderId') ?? throw new HttpException('Cette commande est introuvable.', 404);

        $status = OrderWorkflow::fromEnv()->changeStatus($staff['id'], $orderId, $data);

        Response::json(['status' => $status->value, 'message' => sprintf('Commande passée à l\'état « %s ».', $status->label())]);
    },
]);
