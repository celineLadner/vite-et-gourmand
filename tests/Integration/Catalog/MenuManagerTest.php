<?php
declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Catalog\MenuManager;
use App\Http\HttpException;
use App\Http\ValidationException;
use Tests\Integration\DatabaseTestCase;

final class MenuManagerTest extends DatabaseTestCase
{
    private MenuManager $menus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->menus = new MenuManager($this->pdo);
    }

    private function data(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'L\'Été en terrasse',
            'description' => 'Un menu frais et léger pour les beaux jours.',
            'themeId' => 4,
            'dietId' => 2,
            'minPeople' => 8,
            'price' => '199,50',
            'stock' => 10,
            'leadDays' => 3,
            'conditions' => 'À commander 3 jours avant. À conserver au frais.',
            'isActive' => true,
            'dishIds' => [2, 10, 23],
            'images' => [['url' => 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=900', 'alt' => 'Salade colorée de légumes frais']],
        ];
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

    public function testMenuIsCreatedWithItsDishesAndGallery(): void
    {
        $menu = $this->menus->save(null, $this->data());

        self::assertSame('l-ete-en-terrasse', $menu['slug']);
        $saved = $this->menus->find($menu['id']);
        self::assertSame(199.5, $saved['price']);
        self::assertSame([2, 10, 23], $saved['dishIds']);
        self::assertSame('Salade colorée de légumes frais', $saved['images'][0]['alt']);
        self::assertTrue($saved['isActive']);
    }

    public function testSameTitleGetsADistinctSlug(): void
    {
        self::assertSame('bord-de-garonne-2', $this->menus->save(null, $this->data(['title' => 'Bord de Garonne']))['slug']);
    }

    public function testUpdateKeepsTheSlugAndReplacesCompositionAndGallery(): void
    {
        $this->menus->save(1, $this->data(['title' => 'Le Bord de Garonne revisité', 'dishIds' => [1, 9, 17, 20], 'stock' => 0, 'isActive' => false]));

        $menu = $this->menus->find(1);
        self::assertSame('bord-de-garonne', $menu['slug'], 'Les liens déjà partagés restent valables.');
        self::assertSame('Le Bord de Garonne revisité', $menu['title']);
        self::assertSame([1, 9, 17, 20], $menu['dishIds']);
        self::assertCount(1, $menu['images']);
        self::assertSame([0, false], [$menu['stock'], $menu['isActive']]);
    }

    public function testInvalidMenuReportsEveryError(): void
    {
        $errors = $this->errors(fn () => $this->menus->save(null, [
            'title' => 'A', 'description' => 'court', 'themeId' => 99, 'dietId' => 'x', 'minPeople' => 0,
            'price' => '-3', 'stock' => -1, 'leadDays' => 400, 'conditions' => '', 'dishIds' => [], 'images' => [],
        ]));

        self::assertSame(
            ['title', 'description', 'themeId', 'dietId', 'minPeople', 'price', 'stock', 'leadDays', 'conditions', 'dishIds', 'images'],
            array_keys($errors)
        );
    }

    public function testMenuNeedsAStarterAMainCourseAndADessert(): void
    {
        $errors = $this->errors(fn () => $this->menus->save(null, $this->data(['dishIds' => [1, 2, 9]])));

        self::assertSame('Le menu doit proposer au moins une entrée, un plat et un dessert.', $errors['dishIds']);
    }

    public function testExternalImagesFromUnknownSitesAreRefused(): void
    {
        $errors = $this->errors(fn () => $this->menus->save(null, $this->data([
            'images' => [['url' => 'https://exemple.test/photo.jpg', 'alt' => 'Photo externe']],
        ])));

        self::assertArrayHasKey('images', $errors);
    }

    public function testListIncludesInactiveMenusAndOrderCounts(): void
    {
        $this->pdo->exec('UPDATE menus SET is_active = 0 WHERE id = 5');

        $menus = array_column($this->menus->list(), null, 'id');

        self::assertCount(7, $menus);
        self::assertFalse($menus[5]['isActive']);
        self::assertSame(2, $menus[6]['ordersCount']);
    }

    public function testOrderedMenuCannotBeDeleted(): void
    {
        try {
            $this->menus->delete(6);
            self::fail('HttpException 409 attendue.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->status);
            self::assertStringContainsString('2 commandes', $exception->getMessage());
        }
    }

    public function testMenuNeverOrderedIsDeletedWithItsCompositionAndGallery(): void
    {
        $id = $this->menus->save(null, $this->data())['id'];

        $this->menus->delete($id);

        self::assertNull($this->menus->find($id));
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM menu_dishes WHERE menu_id = $id")->fetchColumn());
    }
}
