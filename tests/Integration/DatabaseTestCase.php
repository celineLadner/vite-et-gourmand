<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

/**
 * Classe de base des tests d'intégration :
 * - base rechargée une fois par classe de test ;
 * - chaque test s'exécute dans une transaction annulée à la fin (isolation).
 */
abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        TestDatabase::reset();
    }

    protected function setUp(): void
    {
        $this->pdo = Database::connection();
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
