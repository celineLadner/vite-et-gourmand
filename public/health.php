<?php
declare(strict_types=1);

// Page de vérification de l'environnement Docker : PHP et connexion MariaDB.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$status = ['php' => PHP_VERSION, 'database' => 'ko'];

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: 'db',
        (int) (getenv('DB_PORT') ?: 3306),
        getenv('DB_NAME') ?: ''
    );
    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $status['database'] = 'ok (MariaDB ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ')';
} catch (PDOException) {
    http_response_code(503);
}

echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
