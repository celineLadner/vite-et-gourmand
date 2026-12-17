<?php
declare(strict_types=1);

namespace App\Catalog;

use App\Core\Transaction;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Validation\Rules;
use PDO;

/**
 * Gestion des menus par l'équipe : création, modification (composition, galerie, prix, stock…),
 * retrait de la carte et suppression.
 */
final class MenuManager
{
    public const MAX_IMAGES = 8;
    private const TEXT_MAX_LENGTH = 2000;

    public function __construct(private readonly PDO $pdo, private readonly ?ImageStorage $images = null)
    {
    }

    /**
     * Tous les menus, y compris ceux retirés de la carte, avec leur nombre de commandes.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rows = $this->pdo->query(
            'SELECT m.id, m.slug, m.title, m.min_people, m.base_price, m.stock, m.lead_days, m.is_active,
                    t.label AS theme, d.label AS diet,
                    (SELECT COUNT(*) FROM orders o WHERE o.menu_id = m.id) AS orders_count,
                    (SELECT url FROM menu_images WHERE menu_id = m.id ORDER BY position LIMIT 1) AS image_url,
                    (SELECT alt FROM menu_images WHERE menu_id = m.id ORDER BY position LIMIT 1) AS image_alt
             FROM menus m
             JOIN themes t ON t.id = m.theme_id
             JOIN diets d ON d.id = m.diet_id
             ORDER BY m.is_active DESC, m.title'
        )->fetchAll();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'theme' => $row['theme'],
            'diet' => $row['diet'],
            'minPeople' => (int) $row['min_people'],
            'price' => (float) $row['base_price'],
            'stock' => (int) $row['stock'],
            'leadDays' => (int) $row['lead_days'],
            'isActive' => (bool) $row['is_active'],
            'ordersCount' => (int) $row['orders_count'],
            'image' => $row['image_url'] === null ? null : ['url' => $row['image_url'], 'alt' => $row['image_alt']],
        ], $rows);
    }

    /**
     * Données d'un menu pour le formulaire de modification.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $menuId): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM menus WHERE id = :id');
        $statement->execute(['id' => $menuId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        $dishes = $this->pdo->prepare('SELECT dish_id FROM menu_dishes WHERE menu_id = :id ORDER BY position');
        $dishes->execute(['id' => $menuId]);
        $images = $this->pdo->prepare('SELECT url, alt FROM menu_images WHERE menu_id = :id ORDER BY position');
        $images->execute(['id' => $menuId]);

        return [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'description' => $row['description'],
            'themeId' => (int) $row['theme_id'],
            'dietId' => (int) $row['diet_id'],
            'minPeople' => (int) $row['min_people'],
            'price' => (float) $row['base_price'],
            'stock' => (int) $row['stock'],
            'leadDays' => (int) $row['lead_days'],
            'conditions' => $row['conditions'],
            'isActive' => (bool) $row['is_active'],
            'dishIds' => array_map('intval', $dishes->fetchAll(PDO::FETCH_COLUMN)),
            'images' => $images->fetchAll(),
        ];
    }

    /**
     * Listes nécessaires au formulaire : thèmes, régimes et plats.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function formOptions(): array
    {
        $options = [];
        foreach (['themes', 'diets'] as $table) {
            $options[$table] = array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'label' => $row['label']],
                $this->pdo->query("SELECT id, label FROM $table ORDER BY label")->fetchAll()
            );
        }
        $options['dishes'] = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => $row['name'], 'course' => $row['course']],
            $this->pdo->query("SELECT id, name, course FROM dishes ORDER BY FIELD(course, 'starter', 'main', 'dessert'), name")->fetchAll()
        );

        return $options;
    }

    /**
     * Création (id null) ou modification d'un menu. L'identifiant d'URL (slug) est créé
     * à partir du titre et ne change plus ensuite : les liens déjà partagés restent valables.
     *
     * @param array<string, mixed> $data corps JSON du formulaire
     * @return array{id: int, slug: string}
     * @throws ValidationException
     * @throws HttpException 404 si le menu à modifier n'existe pas
     */
    public function save(?int $menuId, array $data): array
    {
        $existing = null;
        if ($menuId !== null) {
            $existing = $this->find($menuId) ?? throw new HttpException('Ce menu est introuvable.', 404);
        }
        $menu = $this->validate($data);

        [$menuId, $slug] = Transaction::run($this->pdo, function () use ($menuId, $existing, $menu): array {
            $values = [
                'theme_id' => $menu['themeId'],
                'diet_id' => $menu['dietId'],
                'title' => $menu['title'],
                'description' => $menu['description'],
                'min_people' => $menu['minPeople'],
                'base_price' => $menu['price'],
                'stock' => $menu['stock'],
                'lead_days' => $menu['leadDays'],
                'conditions' => $menu['conditions'],
                'is_active' => (int) $menu['isActive'],
            ];

            if ($menuId === null) {
                $slug = $this->uniqueSlug($menu['title']);
                $this->pdo->prepare(
                    'INSERT INTO menus (slug, theme_id, diet_id, title, description, min_people, base_price, stock, lead_days, conditions, is_active)
                     VALUES (:slug, :theme_id, :diet_id, :title, :description, :min_people, :base_price, :stock, :lead_days, :conditions, :is_active)'
                )->execute(['slug' => $slug] + $values);
                $menuId = (int) $this->pdo->lastInsertId();
            } else {
                $slug = $existing['slug'];
                $this->pdo->prepare(
                    'UPDATE menus SET theme_id = :theme_id, diet_id = :diet_id, title = :title, description = :description,
                         min_people = :min_people, base_price = :base_price, stock = :stock, lead_days = :lead_days,
                         conditions = :conditions, is_active = :is_active
                     WHERE id = :id'
                )->execute($values + ['id' => $menuId]);
                $this->pdo->prepare('DELETE FROM menu_dishes WHERE menu_id = :id')->execute(['id' => $menuId]);
                $this->pdo->prepare('DELETE FROM menu_images WHERE menu_id = :id')->execute(['id' => $menuId]);
            }

            $insertDish = $this->pdo->prepare('INSERT INTO menu_dishes (menu_id, dish_id, position) VALUES (:menu_id, :dish_id, :position)');
            foreach ($menu['dishIds'] as $index => $dishId) {
                $insertDish->execute(['menu_id' => $menuId, 'dish_id' => $dishId, 'position' => $index + 1]);
            }
            $insertImage = $this->pdo->prepare('INSERT INTO menu_images (menu_id, url, alt, position) VALUES (:menu_id, :url, :alt, :position)');
            foreach ($menu['images'] as $index => $image) {
                $insertImage->execute(['menu_id' => $menuId, 'url' => $image['url'], 'alt' => $image['alt'], 'position' => $index + 1]);
            }

            return [$menuId, $slug];
        });

        // Les photos retirées du menu sont supprimées du disque si plus aucun menu ne les utilise
        if ($existing !== null) {
            $this->images?->deleteUnused($this->pdo, array_diff(array_column($existing['images'], 'url'), array_column($menu['images'], 'url')));
        }

        return ['id' => $menuId, 'slug' => $slug];
    }

    /**
     * Suppression d'un menu jamais commandé. Un menu déjà commandé est conservé pour l'historique
     * des commandes et les statistiques : il peut seulement être retiré de la carte.
     *
     * @throws HttpException 404 (menu introuvable) ou 409 (menu déjà commandé)
     */
    public function delete(int $menuId): void
    {
        $menu = $this->find($menuId) ?? throw new HttpException('Ce menu est introuvable.', 404);

        $orders = $this->pdo->prepare('SELECT COUNT(*) FROM orders WHERE menu_id = :id');
        $orders->execute(['id' => $menuId]);
        $count = (int) $orders->fetchColumn();
        if ($count > 0) {
            throw new HttpException(
                sprintf('Ce menu a déjà été commandé (%d commande%s) : il est conservé pour l\'historique. Retirez-le plutôt de la carte.', $count, $count > 1 ? 's' : ''),
                409
            );
        }

        // Plats et images du menu sont supprimés en cascade
        $this->pdo->prepare('DELETE FROM menus WHERE id = :id')->execute(['id' => $menuId]);
        $this->images?->deleteUnused($this->pdo, array_column($menu['images'], 'url'));
    }

    /**
     * @return array<string, mixed> données validées et normalisées
     * @throws ValidationException
     */
    private function validate(array $data): array
    {
        $title = Rules::text($data, 'title');
        $description = is_string($data['description'] ?? null) ? trim($data['description']) : '';
        $conditions = is_string($data['conditions'] ?? null) ? trim($data['conditions']) : '';
        $themeId = self::int($data['themeId'] ?? null, 1);
        $dietId = self::int($data['dietId'] ?? null, 1);
        $minPeople = self::int($data['minPeople'] ?? null, 1, 500);
        $stock = self::int($data['stock'] ?? null, 0, 9999);
        $leadDays = self::int($data['leadDays'] ?? null, 0, 365);
        $price = self::price($data['price'] ?? null);
        $dishIds = DishService::ids($data['dishIds'] ?? null);
        [$images, $imagesError] = self::images($data['images'] ?? null);

        $errors = array_filter([
            'title' => match (true) {
                mb_strlen($title) < 3 => 'Le titre doit contenir au moins 3 caractères.',
                mb_strlen($title) > 150 => 'Le titre ne doit pas dépasser 150 caractères.',
                default => null,
            },
            'description' => self::longTextError($description, 'La description', 'doit'),
            'themeId' => $themeId === null || !$this->exists('themes', $themeId) ? 'Choisissez un thème.' : null,
            'dietId' => $dietId === null || !$this->exists('diets', $dietId) ? 'Choisissez un régime.' : null,
            'minPeople' => $minPeople === null ? 'Indiquez un nombre de personnes entre 1 et 500.' : null,
            'price' => $price === null ? 'Indiquez un prix entre 0,01 € et 99 999,99 € (ex. 168,50).' : null,
            'stock' => $stock === null ? 'Indiquez un stock entre 0 et 9 999 commandes.' : null,
            'leadDays' => $leadDays === null ? 'Indiquez un délai entre 0 et 365 jours.' : null,
            'conditions' => self::longTextError($conditions, 'Les conditions', 'doivent'),
            'dishIds' => $this->dishesError($dishIds),
            'images' => $imagesError,
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'title' => $title,
            'description' => $description,
            'conditions' => $conditions,
            'themeId' => $themeId,
            'dietId' => $dietId,
            'minPeople' => $minPeople,
            'price' => $price,
            'stock' => $stock,
            'leadDays' => $leadDays,
            'isActive' => ($data['isActive'] ?? true) !== false,
            'dishIds' => $dishIds,
            'images' => $images,
        ];
    }

    private static function longTextError(string $value, string $label, string $verb): ?string
    {
        return match (true) {
            mb_strlen($value) < 10 => "$label $verb contenir au moins 10 caractères.",
            mb_strlen($value) > self::TEXT_MAX_LENGTH => sprintf('%s ne %s pas dépasser %d caractères.', $label, $verb, self::TEXT_MAX_LENGTH),
            default => null,
        };
    }

    /** Le menu doit proposer au moins une entrée, un plat et un dessert, choisis parmi les plats existants. */
    private function dishesError(?array $dishIds): ?string
    {
        if ($dishIds === null || $dishIds === []) {
            return 'Choisissez les plats du menu : au moins une entrée, un plat et un dessert.';
        }

        $statement = $this->pdo->prepare(sprintf('SELECT id, course FROM dishes WHERE id IN (%s)', implode(',', array_fill(0, count($dishIds), '?'))));
        $statement->execute($dishIds);
        $courses = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

        return match (true) {
            count($courses) !== count($dishIds) => 'Un plat choisi n\'existe plus. Rechargez la page.',
            array_diff(['starter', 'main', 'dessert'], $courses) !== [] => 'Le menu doit proposer au moins une entrée, un plat et un dessert.',
            default => null,
        };
    }

    /**
     * Galerie : de 1 à 8 images, chacune avec un texte alternatif (accessibilité).
     * Seules les images envoyées sur le site et les images de démonstration (Unsplash) sont acceptées.
     *
     * @return array{0: list<array{url: string, alt: string}>, 1: ?string}
     */
    private static function images(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            return [[], 'Ajoutez au moins une photo du menu.'];
        }
        if (count($value) > self::MAX_IMAGES) {
            return [[], sprintf('La galerie est limitée à %d photos.', self::MAX_IMAGES)];
        }

        $images = [];
        foreach ($value as $image) {
            $url = is_array($image) && is_string($image['url'] ?? null) ? $image['url'] : '';
            $alt = is_array($image) ? Rules::text($image, 'alt') : '';
            if (!ImageStorage::isUploadedUrl($url) && preg_match('#^https://images\.unsplash\.com/[\w\-./?=&%]+$#', $url) !== 1) {
                return [[], 'Une photo de la galerie n\'est pas valide. Envoyez-la de nouveau.'];
            }
            if (mb_strlen($alt) < 5 || mb_strlen($alt) > 255) {
                return [[], 'Décrivez chaque photo en 5 à 255 caractères (texte lu aux personnes aveugles).'];
            }
            $images[] = ['url' => $url, 'alt' => $alt];
        }

        return [$images, null];
    }

    private static function int(mixed $value, int $min, int $max = PHP_INT_MAX): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $int === false ? null : $int;
    }

    /** Prix en euros, au centime près : 168, "168.5" ou "168,50". */
    private static function price(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || preg_match('/^\d{1,5}([.,]\d{1,2})?$/', trim($value)) !== 1) {
            return null;
        }
        $price = round((float) str_replace(',', '.', trim($value)), 2);

        return $price > 0 ? $price : null;
    }

    private function exists(string $table, int $id): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM $table WHERE id = :id");
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Slug::from($title);
        $check = $this->pdo->prepare('SELECT 1 FROM menus WHERE slug = :slug');
        for ($suffix = 1; ; $suffix++) {
            $slug = $suffix === 1 ? $base : "$base-$suffix";
            $check->execute(['slug' => $slug]);
            if ($check->fetchColumn() === false) {
                return $slug;
            }
        }
    }
}
