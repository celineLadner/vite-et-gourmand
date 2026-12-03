<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use PDO;

/**
 * Réinitialise la base de test à partir des scripts SQL du projet,
 * afin que chaque classe de test parte d'un état connu.
 */
final class TestDatabase
{
    public static function reset(): void
    {
        $pdo = Database::connection();
        foreach (['01_schema.sql', '02_seed.sql'] as $script) {
            self::runScript($pdo, dirname(__DIR__, 2) . '/database/' . $script);
        }
    }

    private static function runScript(PDO $pdo, string $path): void
    {
        $sql = (string) file_get_contents($path);
        // Une instruction se termine par un point-virgule en fin de ligne
        foreach (preg_split('/;\s*$/m', $sql) as $statement) {
            if (trim(preg_replace('/^\s*--.*$/m', '', $statement)) !== '') {
                $pdo->exec($statement);
            }
        }
    }
}
