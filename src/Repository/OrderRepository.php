<?php
declare(strict_types=1);

namespace App\Repository;

use App\Order\OrderStatus;
use PDO;

/**
 * Lecture des commandes d'un client (espace utilisateur).
 * Chaque requête filtre sur l'identifiant du client : impossible de consulter la commande d'un autre.
 */
final class OrderRepository
{
    private const REVIEW_STATUS_LABELS = [
        'pending' => 'En attente de validation par notre équipe',
        'approved' => 'Publié sur le site',
        'rejected' => 'Non publié',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Commandes d'un client, de la plus récente à la plus ancienne.
     *
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT o.id, o.order_number, o.status, o.delivery_date, o.delivery_time, o.people_count,
                    o.total_price, o.created_at, m.title AS menu_title, m.slug AS menu_slug,
                    r.id AS review_id
             FROM orders o
             JOIN menus m ON m.id = o.menu_id
             LEFT JOIN reviews r ON r.order_id = o.id
             WHERE o.user_id = :user_id
             ORDER BY o.created_at DESC, o.id DESC'
        );
        $statement->execute(['user_id' => $userId]);

        return array_map(function (array $row): array {
            $status = OrderStatus::from($row['status']);

            return [
                'id' => (int) $row['id'],
                'orderNumber' => $row['order_number'],
                'status' => $status->value,
                'statusLabel' => $status->label(),
                'menu' => ['title' => $row['menu_title'], 'slug' => $row['menu_slug']],
                'deliveryDate' => $row['delivery_date'],
                'deliveryTime' => substr($row['delivery_time'], 0, 5),
                'peopleCount' => (int) $row['people_count'],
                'total' => (float) $row['total_price'],
                'createdAt' => $row['created_at'],
                'canEdit' => $status->isEditableByCustomer(),
                'canReview' => $status->allowsReview() && $row['review_id'] === null,
            ];
        }, $statement->fetchAll());
    }

    /**
     * Détail d'une commande du client : prestation, prix, historique des états et avis éventuel.
     *
     * @return array<string, mixed>|null null si la commande n'existe pas ou appartient à un autre client
     */
    public function findForUser(int $userId, int $orderId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT o.*, m.title AS menu_title, m.slug AS menu_slug, m.min_people AS menu_min_people,
                    m.base_price AS menu_base_price, m.lead_days AS menu_lead_days
             FROM orders o
             JOIN menus m ON m.id = o.menu_id
             WHERE o.id = :id AND o.user_id = :user_id'
        );
        $statement->execute(['id' => $orderId, 'user_id' => $userId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        $status = OrderStatus::from($row['status']);
        $review = $this->review($orderId);

        return [
            'id' => (int) $row['id'],
            'orderNumber' => $row['order_number'],
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'createdAt' => $row['created_at'],
            'menu' => [
                'id' => (int) $row['menu_id'],
                'title' => $row['menu_title'],
                'slug' => $row['menu_slug'],
                'minPeople' => (int) $row['menu_min_people'],
                'price' => (float) $row['menu_base_price'],
                'leadDays' => (int) $row['menu_lead_days'],
            ],
            'customer' => [
                'firstName' => $row['customer_first_name'],
                'lastName' => $row['customer_last_name'],
                'email' => $row['customer_email'],
                'phone' => $row['customer_phone'],
            ],
            'delivery' => [
                'address' => $row['delivery_address'],
                'postalCode' => $row['delivery_postal_code'],
                'city' => $row['delivery_city'],
                'date' => $row['delivery_date'],
                'time' => substr($row['delivery_time'], 0, 5),
                'distanceKm' => (float) $row['distance_km'],
                'notes' => $row['customer_notes'],
            ],
            'peopleCount' => (int) $row['people_count'],
            'price' => [
                'menuPrice' => (float) $row['menu_price'],
                'discount' => (float) $row['discount_amount'],
                'deliveryFee' => (float) $row['delivery_fee'],
                'total' => (float) $row['total_price'],
            ],
            'equipmentLoan' => (bool) $row['equipment_loan'],
            'cancellationReason' => $row['cancellation_reason'],
            'history' => $this->history($orderId),
            'review' => $review,
            'canEdit' => $status->isEditableByCustomer(),
            'canReview' => $status->allowsReview() && $review === null,
        ];
    }

    /** @return list<array{status: string, label: string, changedAt: string, note: ?string}> */
    private function history(int $orderId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT status, changed_at, note FROM order_status_history WHERE order_id = :id ORDER BY changed_at, id'
        );
        $statement->execute(['id' => $orderId]);

        return array_map(static fn (array $row): array => [
            'status' => $row['status'],
            'label' => OrderStatus::from($row['status'])->label(),
            'changedAt' => $row['changed_at'],
            'note' => $row['note'],
        ], $statement->fetchAll());
    }

    /** @return array{rating: int, comment: string, status: string, statusLabel: string, createdAt: string}|null */
    private function review(int $orderId): ?array
    {
        $statement = $this->pdo->prepare('SELECT rating, comment, status, created_at FROM reviews WHERE order_id = :id');
        $statement->execute(['id' => $orderId]);
        $row = $statement->fetch();

        return $row === false ? null : [
            'rating' => (int) $row['rating'],
            'comment' => $row['comment'],
            'status' => $row['status'],
            'statusLabel' => self::REVIEW_STATUS_LABELS[$row['status']],
            'createdAt' => $row['created_at'],
        ];
    }
}
