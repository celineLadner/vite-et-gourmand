<?php
declare(strict_types=1);

// Vérification de l'environnement : version de PHP et accès à la base de données.

use App\Core\Database;

require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$status = ['php' => PHP_VERSION, 'database' => 'ko'];

try {
    $pdo = Database::connection();
    $status['database'] = 'ok (MariaDB ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ')';
    $status['menus'] = (int) $pdo->query('SELECT COUNT(*) FROM menus')->fetchColumn();
} catch (Throwable) {
    // Aucun détail technique n'est renvoyé au navigateur
    http_response_code(503);
}

echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
