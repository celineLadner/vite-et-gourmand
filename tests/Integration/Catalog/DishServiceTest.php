<?php
declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Catalog\DishService;
use App\Http\HttpException;
use App\Http\ValidationException;
use Tests\Integration\DatabaseTestCase;

final class DishServiceTest extends DatabaseTestCase
{
    private DishService $dishes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dishes = new DishService($this->pdo);
    }

    private function errors(callable $action): array
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            return $exception->errors;
        }
        self::fail('ValidationException attendue.');
    }

    public function testListShowsAllergensAndMenusOfEachDish(): void
    {
        $dishes = array_column($this->dishes->list(), null, 'id');

        self::assertCount(23, $dishes);
        self::assertSame('Entrée', $dishes[7]['courseLabel']);
        self::assertSame(['Gluten', 'Sulfites'], $dishes[7]['allergens']);
        self::assertSame([1, 12], $dishes[7]['allergenIds']);
        self::assertSame(['Le Bord de Garonne', 'Le Réveillon bordelais'], $dishes[7]['menus']);
    }

    public function testDishIsCreatedWithItsAllergens(): void
    {
        $id = $this->dishes->save(null, ['name' => '  Gaspacho   andalou ', 'description' => '', 'course' => 'starter', 'allergenIds' => [9, 9, 12]]);

        self::assertSame(['Gaspacho andalou', null, 'starter'], array_values($this->pdo->query("SELECT name, description, course FROM dishes WHERE id = $id")->fetch()));
        self::assertSame([9, 12], array_map('intval', $this->pdo->query("SELECT allergen_id FROM dish_allergens WHERE dish_id = $id ORDER BY allergen_id")->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function testUpdateReplacesAllergens(): void
    {
        $this->dishes->save(7, ['name' => 'Foie gras maison', 'description' => 'Chutney de figues', 'course' => 'starter', 'allergenIds' => [12]]);

        self::assertSame('Foie gras maison', $this->pdo->query('SELECT name FROM dishes WHERE id = 7')->fetchColumn());
        self::assertSame(['12'], array_map('strval', $this->pdo->query('SELECT allergen_id FROM dish_allergens WHERE dish_id = 7')->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function testInvalidDishIsRefused(): void
    {
        $errors = $this->errors(fn () => $this->dishes->save(null, ['name' => 'X', 'course' => 'aperitif', 'allergenIds' => [99]]));

        self::assertSame(['name', 'course', 'allergenIds'], array_keys($errors));
    }

    public function testDuplicateNameIsRefused(): void
    {
        $errors = $this->errors(fn () => $this->dishes->save(null, ['name' => 'Pavlova aux fruits de saison', 'course' => 'dessert', 'allergenIds' => []]));

        self::assertSame('Un plat porte déjà ce nom.', $errors['name']);
    }

    public function testDishUsedInAMenuCannotBeDeleted(): void
    {
        try {
            $this->dishes->delete(7);
            self::fail('HttpException 409 attendue.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->status);
            self::assertStringContainsString('« Le Bord de Garonne », « Le Réveillon bordelais »', $exception->getMessage());
        }
    }

    public function testUnusedDishIsDeleted(): void
    {
        $id = $this->dishes->save(null, ['name' => 'Plat éphémère', 'course' => 'main', 'allergenIds' => [7]]);

        $this->dishes->delete($id);

        self::assertFalse($this->pdo->query("SELECT 1 FROM dishes WHERE id = $id")->fetchColumn());
    }
}
