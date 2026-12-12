<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/**
 * Exécution d'un traitement dans une transaction : tout est enregistré, ou rien.
 */
final class Transaction
{
    /**
     * Exécute $work dans une transaction (ou dans celle déjà ouverte, par exemple pendant les tests).
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function run(PDO $pdo, callable $work): mixed
    {
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $work();
            if ($ownTransaction) {
                $pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
