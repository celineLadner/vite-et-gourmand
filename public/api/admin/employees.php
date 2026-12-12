<?php
declare(strict_types=1);

// Espace administrateur : comptes employés
// GET  /api/admin/employees.php                    : liste des employés
// POST /api/admin/employees.php                    : création { firstName, lastName, email, password }
// PUT  /api/admin/employees.php?id=5 { active }    : désactivation ou réactivation

use App\Admin\EmployeeAccounts;
use App\Auth\Auth;
use App\Http\Api;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__, 3) . '/src/bootstrap.php';

Api::handle([
    'GET' => static function (): never {
        Auth::require([Auth::ROLE_ADMIN]);
        Response::json(['employees' => EmployeeAccounts::fromEnv()->list()]);
    },
    'POST' => static function (): never {
        Auth::require([Auth::ROLE_ADMIN]);
        $id = EmployeeAccounts::fromEnv()->create(Request::json());
        Response::json([
            'id' => $id,
            'message' => 'Le compte a été créé. L\'employé a reçu un e-mail sans son mot de passe : communiquez-le-lui de vive voix.',
        ], 201);
    },
    'PUT' => static function (): never {
        Auth::require([Auth::ROLE_ADMIN]);
        $id = Request::queryId('id', 'Ce compte employé est introuvable.') ?? throw new HttpException('Ce compte employé est introuvable.', 404);
        $data = Request::json();
        if (!is_bool($data['active'] ?? null)) {
            throw new HttpException('Indiquez si le compte doit être actif.', 422);
        }

        EmployeeAccounts::fromEnv()->setActive($id, $data['active']);
        Response::json(['message' => $data['active'] ? 'Le compte a été réactivé.' : 'Le compte a été désactivé : cet employé ne peut plus se connecter.']);
    },
]);
