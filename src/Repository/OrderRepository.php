<?php
declare(strict_types=1);

namespace App\Repository;

use App\Order\OrderStatus;
use PDO;

/**
 * Lecture des commandes.
 * - Espace client : chaque requête filtre sur l'identifiant du client (impossible de consulter la commande d'un autre).
 * - Espace employé : toutes les commandes, filtrables par statut et par client.
 */
final class OrderRepository
{
    private const REVIEW_STATUS_LABELS = [
        'pending' => 'En attente de validation par notre équipe',
        'approved' => 'Publié sur le site',
        'rejected' => 'Non publié',
    ];

    /** Nombre maximal de commandes renvoyées par la recherche de l'espace employé. */
    public const STAFF_LIST_LIMIT = 200;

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
        $row = $this->findRow($orderId, $userId);

        return $row === null ? null : $this->detail($row);
    }

    /**
     * Commandes pour l'espace employé : filtre par statut et recherche d'un client
     * (nom, prénom, e-mail ou numéro de commande). Les prochaines livraisons d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function listForStaff(?OrderStatus $status = null, string $search = ''): array
    {
        $conditions = [];
        $params = [];
        if ($status !== null) {
            $conditions[] = 'o.status = :status';
            $params['status'] = $status->value;
        }
        $search = trim($search);
        if ($search !== '') {
            // Les caractères spéciaux de LIKE saisis par l'employé sont recherchés tels quels
            // (requêtes préparées natives : un marqueur nommé ne peut servir qu'une fois)
            $pattern = '%' . addcslashes($search, '%_\\') . '%';
            $params += ['search1' => $pattern, 'search2' => $pattern, 'search3' => $pattern, 'search4' => $pattern];
            $conditions[] = "(o.order_number LIKE :search1 OR o.customer_email LIKE :search2
                OR CONCAT(o.customer_first_name, ' ', o.customer_last_name) LIKE :search3
                OR CONCAT(o.customer_last_name, ' ', o.customer_first_name) LIKE :search4)";
        }

        $statement = $this->pdo->prepare(
            'SELECT o.id, o.order_number, o.status, o.delivery_date, o.delivery_time, o.delivery_city, o.people_count,
                    o.total_price, o.created_at, o.customer_first_name, o.customer_last_name, o.customer_email,
                    o.customer_phone, m.title AS menu_title
             FROM orders o
             JOIN menus m ON m.id = o.menu_id'
            . ($conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions)) . "
             ORDER BY FIELD(o.status, 'completed', 'cancelled'), o.delivery_date, o.delivery_time, o.id
             LIMIT " . self::STAFF_LIST_LIMIT
        );
        $statement->execute($params);

        return array_map(static function (array $row): array {
            $status = OrderStatus::from($row['status']);

            return [
                'id' => (int) $row['id'],
                'orderNumber' => $row['order_number'],
                'status' => $status->value,
                'statusLabel' => $status->label(),
                'menuTitle' => $row['menu_title'],
                'customer' => [
                    'firstName' => $row['customer_first_name'],
                    'lastName' => $row['customer_last_name'],
                    'email' => $row['customer_email'],
                    'phone' => $row['customer_phone'],
                ],
                'deliveryDate' => $row['delivery_date'],
                'deliveryTime' => substr($row['delivery_time'], 0, 5),
                'deliveryCity' => $row['delivery_city'],
                'peopleCount' => (int) $row['people_count'],
                'total' => (float) $row['total_price'],
                'createdAt' => $row['created_at'],
            ];
        }, $statement->fetchAll());
    }

    /**
     * Nombre de commandes par statut (tous les statuts, même à zéro).
     *
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (OrderStatus $status): string => $status->value, OrderStatus::cases()), 0);
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS total FROM orders GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Détail d'une commande pour l'espace employé : en plus du détail client,
     * l'auteur de chaque changement d'état, le mode de contact d'une annulation
     * et les actions possibles.
     *
     * @return array<string, mixed>|null
     */
    public function findForStaff(int $orderId): ?array
    {
        $row = $this->findRow($orderId);
        if ($row === null) {
            return null;
        }

        $status = OrderStatus::from($row['status']);
        $order = $this->detail($row, withAuthors: true);
        unset($order['canEdit'], $order['canReview']);

        return $order + [
            'cancellationContact' => $row['cancellation_contact'],
            'nextStatuses' => array_map(static fn (OrderStatus $next): array => [
                'status' => $next->value,
                'label' => $next->label(),
                'action' => $next->actionLabel(),
            ], $status->nextStatuses()),
            'canStaffEdit' => $status->isEditableByStaff(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function findRow(int $orderId, ?int $userId = null): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT o.*, m.title AS menu_title, m.slug AS menu_slug, m.min_people AS menu_min_people,
                    m.base_price AS menu_base_price, m.lead_days AS menu_lead_days
             FROM orders o
             JOIN menus m ON m.id = o.menu_id
             WHERE o.id = :id' . ($userId === null ? '' : ' AND o.user_id = :user_id')
        );
        $statement->execute(['id' => $orderId] + ($userId === null ? [] : ['user_id' => $userId]));
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed> */
    private function detail(array $row, bool $withAuthors = false): array
    {
        $orderId = (int) $row['id'];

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
            'history' => $this->history($orderId, $withAuthors),
            'review' => $review,
            'canEdit' => $status->isEditableByCustomer(),
            'canReview' => $status->allowsReview() && $review === null,
        ];
    }

    /**
     * Historique des états. L'auteur de chaque changement n'est donné qu'à l'équipe.
     *
     * @return list<array<string, mixed>>
     */
    private function history(int $orderId, bool $withAuthors): array
    {
        $statement = $this->pdo->prepare(
            "SELECT h.status, h.changed_at, h.note, CONCAT(u.first_name, ' ', u.last_name) AS author
             FROM order_status_history h
             LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.order_id = :id
             ORDER BY h.changed_at, h.id"
        );
        $statement->execute(['id' => $orderId]);

        return array_map(static fn (array $row): array => [
            'status' => $row['status'],
            'label' => OrderStatus::from($row['status'])->label(),
            'changedAt' => $row['changed_at'],
            'note' => $row['note'],
        ] + ($withAuthors ? ['author' => $row['author']] : []), $statement->fetchAll());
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
