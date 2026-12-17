<?php
declare(strict_types=1);

// POST /api/orders/delivery-quote.php : frais de livraison pour une adresse (affichés avant validation)
// Client (commande) ou équipe (modification d'une commande après contact du client)

use App\Auth\Auth;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;
use App\Http\ValidationException;
use App\Order\OrderService;
use App\Validation\Rules;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        Auth::require([Auth::ROLE_USER, ...Auth::STAFF_ROLES]);

        $data = Request::json();
        $address = Rules::text($data, 'deliveryAddress');
        $postalCode = Rules::text($data, 'deliveryPostalCode');
        $city = Rules::text($data, 'deliveryCity');

        $errors = array_filter([
            'deliveryAddress' => Rules::address($address),
            'deliveryPostalCode' => Rules::postalCode($postalCode),
            'deliveryCity' => Rules::city($city),
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        Response::json(OrderService::fromEnv()->deliveryQuote($address, $postalCode, $city));
    },
]);
