<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

final class OpeningHoursRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Horaires du lundi (1) au dimanche (7).
     *
     * @return list<array{day: int, label: string, opensAt: ?string, closesAt: ?string, closed: bool}>
     */
    public function all(): array
    {
        $rows = $this->pdo->query(
            "SELECT day_of_week, day_label,
                    TIME_FORMAT(opens_at, '%H:%i') AS opens_at,
                    TIME_FORMAT(closes_at, '%H:%i') AS closes_at,
                    is_closed
             FROM opening_hours
             ORDER BY day_of_week"
        )->fetchAll();

        return array_map(static fn (array $row): array => [
            'day' => (int) $row['day_of_week'],
            'label' => $row['day_label'],
            'opensAt' => $row['is_closed'] ? null : $row['opens_at'],
            'closesAt' => $row['is_closed'] ? null : $row['closes_at'],
            'closed' => (bool) $row['is_closed'],
        ], $rows);
    }
}
