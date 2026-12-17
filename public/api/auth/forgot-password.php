<?php
declare(strict_types=1);

// POST /api/auth/forgot-password.php : envoi d'un lien de réinitialisation du mot de passe

use App\Auth\AuthService;
use App\Http\Api;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'POST' => static function (): never {
        AuthService::fromEnv()->requestPasswordReset(Request::string(Request::json(), 'email'));

        // Réponse identique que le compte existe ou non : impossible de savoir qui est inscrit
        Response::json([
            'message' => 'Si un compte correspond à cette adresse, vous allez recevoir un e-mail avec un lien pour choisir un nouveau mot de passe.',
        ]);
    },
]);
