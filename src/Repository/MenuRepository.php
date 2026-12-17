<?php
declare(strict_types=1);

namespace App\Repository;

use App\Catalog\MenuFilters;
use PDO;

final class MenuRepository
{
    private const COURSES = ['starter' => 'Entrées', 'main' => 'Plats', 'dessert' => 'Desserts'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Vue globale : menus actifs correspondant aux filtres, triés par prix.
     *
     * @return list<array<string, mixed>>
     */
    public function search(MenuFilters $filters): array
    {
        $conditions = ['m.is_active = 1'];
        $params = [];

        if ($filters->minPrice !== null) {
            $conditions[] = 'm.base_price >= :minPrice';
            $params['minPrice'] = $filters->minPrice;
        }
        if ($filters->maxPrice !== null) {
            $conditions[] = 'm.base_price <= :maxPrice';
            $params['maxPrice'] = $filters->maxPrice;
        }
        if ($filters->themeId !== null) {
            $conditions[] = 'm.theme_id = :themeId';
            $params['themeId'] = $filters->themeId;
        }
        if ($filters->dietId !== null) {
            $conditions[] = 'm.diet_id = :dietId';
            $params['dietId'] = $filters->dietId;
        }
        if ($filters->people !== null) {
            $conditions[] = 'm.min_people <= :people';
            $params['people'] = $filters->people;
        }

        // Les conditions sont des fragments fixes ; seules les valeurs sont liées (requête préparée)
        $statement = $this->pdo->prepare(
            'SELECT m.id, m.slug, m.title, m.description, m.min_people, m.base_price, m.stock,
                    t.label AS theme, d.label AS diet,
                    (SELECT url FROM menu_images WHERE menu_id = m.id ORDER BY position LIMIT 1) AS image_url,
                    (SELECT alt FROM menu_images WHERE menu_id = m.id ORDER BY position LIMIT 1) AS image_alt
             FROM menus m
             JOIN themes t ON t.id = m.theme_id
             JOIN diets d ON d.id = m.diet_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY m.base_price, m.title'
        );
        $statement->execute($params);

        return array_map(fn (array $row): array => $this->summary($row), $statement->fetchAll());
    }

    /**
     * Vue détaillée : toutes les informations d'un menu actif, ou null s'il n'existe pas.
     *
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT m.id, m.slug, m.title, m.description, m.min_people, m.base_price, m.stock,
                    m.lead_days, m.conditions, t.label AS theme, d.label AS diet
             FROM menus m
             JOIN themes t ON t.id = m.theme_id
             JOIN diets d ON d.id = m.diet_id
             WHERE m.slug = :slug AND m.is_active = 1'
        );
        $statement->execute(['slug' => $slug]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        $menu = $this->summary($row);
        unset($menu['image']);
        $menu['leadDays'] = (int) $row['lead_days'];
        $menu['conditions'] = $row['conditions'];
        $menu['images'] = $this->images((int) $row['id']);
        $menu['courses'] = $this->courses((int) $row['id']);

        return $menu;
    }

    /** @return array{themes: list<array{id: int, label: string}>, diets: list<array{id: int, label: string}>} */
    public function filterOptions(): array
    {
        $options = [];
        foreach (['themes' => 'themes', 'diets' => 'diets'] as $key => $table) {
            $options[$key] = array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'label' => $row['label']],
                $this->pdo->query("SELECT id, label FROM $table ORDER BY label")->fetchAll()
            );
        }
        return $options;
    }

    /** @return array<string, mixed> */
    private function summary(array $row): array
    {
        $price = (float) $row['base_price'];
        $minPeople = (int) $row['min_people'];

        return [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'description' => $row['description'],
            'theme' => $row['theme'],
            'diet' => $row['diet'],
            'minPeople' => $minPeople,
            'price' => $price,
            'pricePerPerson' => round($price / $minPeople, 2),
            'stock' => (int) $row['stock'],
            'image' => isset($row['image_url']) ? ['url' => $row['image_url'], 'alt' => $row['image_alt']] : null,
        ];
    }

    /** @return list<array{url: string, alt: string}> */
    private function images(int $menuId): array
    {
        $statement = $this->pdo->prepare('SELECT url, alt FROM menu_images WHERE menu_id = :id ORDER BY position');
        $statement->execute(['id' => $menuId]);
        return $statement->fetchAll();
    }

    /**
     * Plats du menu regroupés par catégorie (entrées, plats, desserts), avec leurs allergènes.
     *
     * @return list<array{course: string, label: string, dishes: list<array<string, mixed>>}>
     */
    private function courses(int $menuId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT d.id, d.name, d.description, d.course,
                    GROUP_CONCAT(a.label ORDER BY a.label SEPARATOR '|') AS allergens
             FROM menu_dishes md
             JOIN dishes d ON d.id = md.dish_id
             LEFT JOIN dish_allergens da ON da.dish_id = d.id
             LEFT JOIN allergens a ON a.id = da.allergen_id
             WHERE md.menu_id = :id AND d.is_active = 1
             GROUP BY d.id, d.name, d.description, d.course, md.position
             ORDER BY FIELD(d.course, 'starter', 'main', 'dessert'), md.position"
        );
        $statement->execute(['id' => $menuId]);

        $grouped = [];
        foreach ($statement->fetchAll() as $dish) {
            $grouped[$dish['course']][] = [
                'id' => (int) $dish['id'],
                'name' => $dish['name'],
                'description' => $dish['description'],
                'allergens' => $dish['allergens'] === null ? [] : explode('|', $dish['allergens']),
            ];
        }

        $courses = [];
        foreach (self::COURSES as $course => $label) {
            if (isset($grouped[$course])) {
                $courses[] = ['course' => $course, 'label' => $label, 'dishes' => $grouped[$course]];
            }
        }
        return $courses;
    }
}
