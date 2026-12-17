<?php
declare(strict_types=1);

namespace App\Company;

use App\Core\Transaction;
use App\Http\ValidationException;
use PDO;

/**
 * Modification des horaires d'ouverture par l'équipe (affichés dans le pied de page).
 */
final class OpeningHoursService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Remplace les horaires des 7 jours. Un jour est soit fermé, soit ouvert avec une heure
     * d'ouverture antérieure à l'heure de fermeture.
     *
     * @param array<string, mixed> $data corps JSON : hours = [{day: 1..7, closed: bool, opensAt: "HH:MM", closesAt: "HH:MM"}]
     * @throws ValidationException erreurs par champ : opensAt-<jour>, closesAt-<jour>
     */
    public function update(array $data): void
    {
        $days = [];
        foreach (is_array($data['hours'] ?? null) ? $data['hours'] : [] as $entry) {
            $day = is_array($entry) ? filter_var($entry['day'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]) : false;
            if ($day !== false) {
                $days[$day] = $entry;
            }
        }
        if (count($days) !== 7) {
            throw new ValidationException([], 'Les horaires des 7 jours de la semaine sont attendus.');
        }

        $errors = [];
        $rows = [];
        foreach ($days as $day => $entry) {
            $closed = ($entry['closed'] ?? false) === true;
            $opensAt = self::time($entry['opensAt'] ?? null);
            $closesAt = self::time($entry['closesAt'] ?? null);

            if (!$closed) {
                if ($opensAt === null) {
                    $errors["opensAt-$day"] = 'Indiquez l\'heure d\'ouverture (ou cochez « Fermé »).';
                }
                if ($closesAt === null) {
                    $errors["closesAt-$day"] = 'Indiquez l\'heure de fermeture (ou cochez « Fermé »).';
                } elseif ($opensAt !== null && $closesAt <= $opensAt) {
                    $errors["closesAt-$day"] = 'L\'heure de fermeture doit être après l\'heure d\'ouverture.';
                }
            }
            $rows[$day] = ['closed' => $closed, 'opens_at' => $closed ? null : $opensAt, 'closes_at' => $closed ? null : $closesAt];
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        Transaction::run($this->pdo, function () use ($rows): void {
            $statement = $this->pdo->prepare(
                'UPDATE opening_hours SET opens_at = :opens_at, closes_at = :closes_at, is_closed = :closed WHERE day_of_week = :day'
            );
            foreach ($rows as $day => $row) {
                $statement->execute(['opens_at' => $row['opens_at'], 'closes_at' => $row['closes_at'], 'closed' => (int) $row['closed'], 'day' => $day]);
            }
        });
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }
}
