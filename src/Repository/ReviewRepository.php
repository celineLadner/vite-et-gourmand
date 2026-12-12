<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ReviewRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Avis validés par l'équipe, du plus récent au plus ancien.
     * Seuls le prénom et l'initiale du nom sont publiés (minimisation RGPD).
     *
     * @return list<array{rating: int, comment: string, author: string, menu: string, date: string}>
     */
    public function approved(int $limit = 6): array
    {
        $statement = $this->pdo->prepare(
            "SELECT r.rating, r.comment, u.first_name, u.last_name, m.title AS menu,
                    DATE_FORMAT(r.created_at, '%Y-%m-%d') AS created
             FROM reviews r
             JOIN users u ON u.id = r.user_id
             JOIN orders o ON o.id = r.order_id
             JOIN menus m ON m.id = o.menu_id
             WHERE r.status = 'approved'
             ORDER BY r.created_at DESC
             LIMIT :limit"
        );
        $statement->bindValue('limit', max(1, min($limit, 20)), PDO::PARAM_INT);
        $statement->execute();

        return array_map(static fn (array $row): array => [
            'rating' => (int) $row['rating'],
            'comment' => $row['comment'],
            'author' => $row['first_name'] . ' ' . mb_substr($row['last_name'], 0, 1) . '.',
            'menu' => $row['menu'],
            'date' => $row['created'],
        ], $statement->fetchAll());
    }

    /**
     * Avis à modérer (espace employé), du plus ancien au plus récent pour traiter d'abord ceux qui attendent.
     * L'équipe voit le nom complet du client et la commande concernée.
     *
     * @param 'pending'|'approved'|'rejected'|null $status null = tous les avis
     * @return list<array<string, mixed>>
     */
    public function forModeration(?string $status = null): array
    {
        $statement = $this->pdo->prepare(
            "SELECT r.id, r.rating, r.comment, r.status, r.created_at, r.moderated_at,
                    u.first_name, u.last_name, o.id AS order_id, o.order_number, m.title AS menu,
                    CONCAT(mod_user.first_name, ' ', mod_user.last_name) AS moderator
             FROM reviews r
             JOIN users u ON u.id = r.user_id
             JOIN orders o ON o.id = r.order_id
             JOIN menus m ON m.id = o.menu_id
             LEFT JOIN users mod_user ON mod_user.id = r.moderated_by"
            . ($status === null ? '' : ' WHERE r.status = :status') . '
             ORDER BY r.created_at, r.id'
        );
        $statement->execute($status === null ? [] : ['status' => $status]);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'rating' => (int) $row['rating'],
            'comment' => $row['comment'],
            'status' => $row['status'],
            'customer' => $row['first_name'] . ' ' . $row['last_name'],
            'publicAuthor' => $row['first_name'] . ' ' . mb_substr($row['last_name'], 0, 1) . '.',
            'order' => ['id' => (int) $row['order_id'], 'orderNumber' => $row['order_number'], 'menu' => $row['menu']],
            'createdAt' => $row['created_at'],
            'moderatedAt' => $row['moderated_at'],
            'moderator' => $row['moderator'],
        ], $statement->fetchAll());
    }

    /** @return array{pending: int, approved: int, rejected: int} */
    public function countByStatus(): array
    {
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS total FROM reviews GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        return $counts;
    }
}
