<?php
declare(strict_types=1);

// POST /api/contact.php : message du formulaire de contact, envoyé par e-mail à l'entreprise

use App\Contact\ContactService;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        ContactService::fromEnv()->send(Request::json(), Request::clientIp());

        Response::json(['message' => 'Merci, votre message a bien été envoyé. Nous vous répondrons par e-mail sous 48 heures.'], 201);
    },
]);
