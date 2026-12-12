<?php
declare(strict_types=1);

namespace App\Stats;

use PDO;
use Throwable;

/**
 * Copie des commandes de MariaDB vers MongoDB, où sont calculées les statistiques.
 *
 * MariaDB reste la source de vérité : chaque création, modification ou changement d'état
 * d'une commande est recopié aussitôt. Si le service est indisponible, la commande n'échoue pas ;
 * une resynchronisation complète (bouton de l'espace administrateur) rétablit les données.
 */
final class OrderStatsSync
{
    public function __construct(private readonly PDO $pdo, private readonly StatsApi $api)
    {
    }

    public static function fromEnv(): ?self
    {
        try {
            return new self(\App\Core\Database::connection(), HttpStatsApi::fromEnv(timeoutSeconds: 3));
        } catch (Throwable $exception) {
            error_log('[STATS] ' . $exception->getMessage());
            return null;
        }
    }

    /** Recopie une commande ; une erreur est journalisée sans interrompre l'action de l'utilisateur. */
    public function orderChanged(int $orderId): void
    {
        try {
            $documents = $this->documents($orderId);
            if ($documents !== []) {
                $this->api->request('PUT', '/orders/' . $orderId, $documents[0]);
            }
        } catch (Throwable $exception) {
            error_log('[STATS] Commande ' . $orderId . ' non synchronisée : ' . $exception->getMessage());
        }
    }

    /**
     * Remplace toutes les commandes de MongoDB par celles de MariaDB.
     *
     * @return int nombre de commandes recopiées
     * @throws StatsUnavailable
     */
    public function syncAll(): int
    {
        $documents = $this->documents();
        $this->api->request('PUT', '/orders', ['orders' => $documents]);

        return count($documents);
    }

    public function relationalOrderCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    }

    /**
     * Document envoyé pour chaque commande : uniquement ce qui sert aux statistiques
     * (aucune donnée personnelle du client n'est recopiée).
     *
     * @return list<array<string, mixed>>
     */
    private function documents(?int $orderId = null): array
    {
        $statement = $this->pdo->prepare(
            "SELECT o.id, o.order_number, o.menu_id, m.title AS menu_title, o.status, o.people_count,
                    o.menu_price, o.discount_amount, o.delivery_fee, o.total_price,
                    DATE_FORMAT(o.created_at, '%Y-%m-%d') AS ordered_day
             FROM orders o
             JOIN menus m ON m.id = o.menu_id"
            . ($orderId === null ? '' : ' WHERE o.id = :id') . '
             ORDER BY o.id'
        );
        $statement->execute($orderId === null ? [] : ['id' => $orderId]);

        $cents = static fn (string $amount): int => (int) round((float) $amount * 100);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'orderNumber' => $row['order_number'],
            'menuId' => (int) $row['menu_id'],
            'menuTitle' => $row['menu_title'],
            'status' => $row['status'],
            'peopleCount' => (int) $row['people_count'],
            'menuRevenueCents' => $cents($row['menu_price']) - $cents($row['discount_amount']),
            'deliveryFeeCents' => $cents($row['delivery_fee']),
            'totalCents' => $cents($row['total_price']),
            'orderedDay' => $row['ordered_day'],
        ], $statement->fetchAll());
    }
}
