<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Connexion unique (singleton) à MariaDB via PDO.
 */
final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                Env::get('DB_HOST', '127.0.0.1'),
                (int) Env::get('DB_PORT', '3306'),
                Env::require('DB_NAME')
            );

            self::$connection = new PDO($dsn, Env::require('DB_USER'), Env::get('DB_PASSWORD', ''), [
                // Les erreurs SQL lèvent des exceptions (jamais d'échec silencieux)
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Vraies requêtes préparées côté serveur : protection contre l'injection SQL
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            self::$connection->exec("SET time_zone = '" . date('P') . "'");
        }

        return self::$connection;
    }
}
