<?php
declare(strict_types=1);

// POST /api/staff/cancel-order.php { orderId, contactMode: phone|email, reason } : annulation après contact du client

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

        OrderWorkflow::fromEnv()->cancel($staff['id'], $orderId, $data);

        Response::json(['message' => 'La commande a été annulée et le client a été prévenu par e-mail.']);
    },
]);
