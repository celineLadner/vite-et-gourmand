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
}
