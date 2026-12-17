<?php
declare(strict_types=1);

namespace App\Catalog;

use App\Core\Transaction;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Validation\Rules;
use PDO;
use PDOException;

/**
 * Gestion des plats par l'équipe : un plat (entrée, plat ou dessert) a ses allergènes
 * et peut figurer dans plusieurs menus.
 */
final class DishService
{
    public const COURSES = ['starter' => 'Entrée', 'main' => 'Plat', 'dessert' => 'Dessert'];
    private const NAME_MAX_LENGTH = 150;
    private const DESCRIPTION_MAX_LENGTH = 255;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Tous les plats, par catégorie puis par nom, avec leurs allergènes et les menus qui les proposent.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rows = $this->pdo->query(
            "SELECT d.id, d.name, d.description, d.course,
                    (SELECT GROUP_CONCAT(da.allergen_id ORDER BY da.allergen_id) FROM dish_allergens da WHERE da.dish_id = d.id) AS allergen_ids,
                    (SELECT GROUP_CONCAT(a.label ORDER BY a.label SEPARATOR '|') FROM dish_allergens da JOIN allergens a ON a.id = da.allergen_id WHERE da.dish_id = d.id) AS allergens,
                    (SELECT GROUP_CONCAT(m.title ORDER BY m.title SEPARATOR '|') FROM menu_dishes md JOIN menus m ON m.id = md.menu_id WHERE md.dish_id = d.id) AS menus
             FROM dishes d
             ORDER BY FIELD(d.course, 'starter', 'main', 'dessert'), d.name"
        )->fetchAll();

        $split = static fn (?string $value, string $separator = '|'): array => $value === null ? [] : explode($separator, $value);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'description' => $row['description'],
            'course' => $row['course'],
            'courseLabel' => self::COURSES[$row['course']],
            'allergenIds' => array_map('intval', $split($row['allergen_ids'], ',')),
            'allergens' => $split($row['allergens']),
            'menus' => $split($row['menus']),
        ], $rows);
    }

    /** @return list<array{id: int, label: string}> */
    public function allergens(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'label' => $row['label']],
            $this->pdo->query('SELECT id, label FROM allergens ORDER BY id')->fetchAll()
        );
    }

    /**
     * Création (id null) ou modification d'un plat.
     *
     * @param array<string, mixed> $data corps JSON : name, description, course, allergenIds
     * @return int identifiant du plat
     * @throws ValidationException
     * @throws HttpException 404 si le plat à modifier n'existe pas
     */
    public function save(?int $dishId, array $data): int
    {
        $name = Rules::text($data, 'name');
        $description = Rules::text($data, 'description');
        $course = Rules::text($data, 'course');
        $allergenIds = self::ids($data['allergenIds'] ?? []);

        $errors = array_filter([
            'name' => match (true) {
                mb_strlen($name) < 3 => 'Le nom du plat doit contenir au moins 3 caractères.',
                mb_strlen($name) > self::NAME_MAX_LENGTH => sprintf('Le nom du plat ne doit pas dépasser %d caractères.', self::NAME_MAX_LENGTH),
                default => null,
            },
            'description' => mb_strlen($description) > self::DESCRIPTION_MAX_LENGTH
                ? sprintf('La description ne doit pas dépasser %d caractères.', self::DESCRIPTION_MAX_LENGTH) : null,
            'course' => isset(self::COURSES[$course]) ? null : 'Choisissez entrée, plat ou dessert.',
            'allergenIds' => $allergenIds === null || !$this->allExist('allergens', $allergenIds) ? 'Un allergène choisi est inconnu.' : null,
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        try {
            return Transaction::run($this->pdo, function () use ($dishId, $name, $description, $course, $allergenIds): int {
                $values = ['name' => $name, 'description' => $description === '' ? null : $description, 'course' => $course];
                if ($dishId === null) {
                    $this->pdo->prepare('INSERT INTO dishes (name, description, course) VALUES (:name, :description, :course)')->execute($values);
                    $dishId = (int) $this->pdo->lastInsertId();
                } else {
                    $this->assertExists($dishId);
                    $this->pdo->prepare('UPDATE dishes SET name = :name, description = :description, course = :course WHERE id = :id')
                        ->execute($values + ['id' => $dishId]);
                    $this->pdo->prepare('DELETE FROM dish_allergens WHERE dish_id = :id')->execute(['id' => $dishId]);
                }

                $insert = $this->pdo->prepare('INSERT INTO dish_allergens (dish_id, allergen_id) VALUES (:dish_id, :allergen_id)');
                foreach ($allergenIds as $allergenId) {
                    $insert->execute(['dish_id' => $dishId, 'allergen_id' => $allergenId]);
                }

                return $dishId;
            });
        } catch (PDOException $exception) {
            if ($exception->errorInfo[1] === 1062) {
                throw new ValidationException(['name' => 'Un plat porte déjà ce nom.']);
            }
            throw $exception;
        }
    }

    /**
     * Suppression d'un plat qui ne figure plus dans aucun menu.
     *
     * @throws HttpException 404 (plat introuvable) ou 409 (plat encore proposé dans un menu)
     */
    public function delete(int $dishId): void
    {
        $this->assertExists($dishId);

        $statement = $this->pdo->prepare(
            'SELECT m.title FROM menu_dishes md JOIN menus m ON m.id = md.menu_id WHERE md.dish_id = :id ORDER BY m.title'
        );
        $statement->execute(['id' => $dishId]);
        $menus = $statement->fetchAll(PDO::FETCH_COLUMN);
        if ($menus !== []) {
            throw new HttpException(
                sprintf('Ce plat figure dans %s : « %s ». Retirez-le d\'abord de ces menus.', count($menus) > 1 ? 'les menus' : 'le menu', implode(' », « ', $menus)),
                409
            );
        }

        $this->pdo->prepare('DELETE FROM dishes WHERE id = :id')->execute(['id' => $dishId]);
    }

    private function assertExists(int $dishId): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM dishes WHERE id = :id');
        $statement->execute(['id' => $dishId]);
        if ($statement->fetchColumn() === false) {
            throw new HttpException('Ce plat est introuvable.', 404);
        }
    }

    /**
     * Liste d'identifiants entiers positifs sans doublon, ou null si la valeur n'en est pas une.
     *
     * @return list<int>|null
     */
    public static function ids(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $ids = [];
        foreach ($value as $item) {
            $id = filter_var($item, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /** @param list<int> $ids */
    private function allExist(string $table, array $ids): bool
    {
        if ($ids === []) {
            return true;
        }
        // $table est une constante du code ; les identifiants sont liés
        $statement = $this->pdo->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE id IN (%s)', $table, implode(',', array_fill(0, count($ids), '?'))));
        $statement->execute($ids);

        return (int) $statement->fetchColumn() === count($ids);
    }
}
