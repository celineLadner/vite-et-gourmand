<?php
declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Catalog\MenuFilters;
use App\Repository\MenuRepository;
use Tests\Integration\DatabaseTestCase;

/**
 * Jeu de démonstration (prix pour le minimum de personnes) :
 * jardin 150 (6, Évènement, Végétarien) · bord 168 (6, Classique, Classique) · escapade 174 (6, Classique, Vegan)
 * paques 192 (6, Pâques, Végétarien) · fête 210 (8, Évènement, Classique) · brunch 230 (10, Évènement, Sans gluten)
 * réveillon 288 (6, Noël, Classique)
 */
final class MenuRepositoryTest extends DatabaseTestCase
{
    private MenuRepository $menus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->menus = new MenuRepository($this->pdo);
    }

    public function testListsAllActiveMenusSortedByPrice(): void
    {
        $prices = array_column($this->menus->search(MenuFilters::none()), 'price');

        $this->assertCount(7, $prices);
        $sorted = $prices;
        sort($sorted);
        $this->assertSame($sorted, $prices);
    }

    public function testSummaryContainsWhatTheGlobalViewNeeds(): void
    {
        $menu = $this->menus->search(MenuFilters::none())[0];

        foreach (['slug', 'title', 'description', 'minPeople', 'price', 'pricePerPerson', 'theme', 'diet', 'stock', 'image'] as $key) {
            $this->assertArrayHasKey($key, $menu);
        }
        $this->assertSame('jardin-de-saison', $menu['slug']);
        $this->assertSame(25.0, $menu['pricePerPerson']);
    }

    public function testFiltersByMaximumPrice(): void
    {
        $this->assertSlugs(['jardin-de-saison', 'bord-de-garonne'], ['maxPrice' => '170']);
    }

    public function testFiltersByPriceRange(): void
    {
        $this->assertSlugs(['escapade-vegetale', 'douceur-de-paques', 'fete-en-famille'], ['minPrice' => '170', 'maxPrice' => '210']);
    }

    public function testFiltersByTheme(): void
    {
        $this->assertSlugs(['reveillon-bordelais'], ['theme' => $this->idOf('themes', 'Noël')]);
    }

    public function testFiltersByDiet(): void
    {
        $this->assertSlugs(['jardin-de-saison', 'douceur-de-paques'], ['diet' => $this->idOf('diets', 'Végétarien')]);
    }

    public function testFiltersByNumberOfGuests(): void
    {
        // Pour 7 convives : exclut la fête (min 8) et le brunch (min 10)
        $slugs = array_column($this->search(['people' => '7']), 'slug');

        $this->assertCount(5, $slugs);
        $this->assertNotContains('fete-en-famille', $slugs);
        $this->assertNotContains('brunch-des-beaux-jours', $slugs);
    }

    public function testCombinesFilters(): void
    {
        $this->assertSlugs(['fete-en-famille'], [
            'theme' => $this->idOf('themes', 'Évènement'),
            'diet' => $this->idOf('diets', 'Classique'),
            'maxPrice' => '250',
        ]);
    }

    public function testReturnsEmptyListWhenNothingMatches(): void
    {
        $this->assertSame([], $this->search(['maxPrice' => '10']));
    }

    public function testInactiveMenuIsHidden(): void
    {
        $this->pdo->exec("UPDATE menus SET is_active = 0 WHERE slug = 'jardin-de-saison'");

        $this->assertNotContains('jardin-de-saison', array_column($this->search([]), 'slug'));
        $this->assertNull($this->menus->findBySlug('jardin-de-saison'));
    }

    public function testDetailContainsAllInformation(): void
    {
        $menu = $this->menus->findBySlug('reveillon-bordelais');

        $this->assertSame('Le Réveillon bordelais', $menu['title']);
        $this->assertSame('Noël', $menu['theme']);
        $this->assertSame(14, $menu['leadDays']);
        $this->assertStringContainsString('14 jours', $menu['conditions']);
        $this->assertCount(2, $menu['images']);
        $this->assertSame(['starter', 'main', 'dessert'], array_column($menu['courses'], 'course'));
    }

    public function testDetailListsAllergensOfEachDish(): void
    {
        $menu = $this->menus->findBySlug('reveillon-bordelais');
        $desserts = $menu['courses'][2]['dishes'];
        $buche = array_values(array_filter($desserts, static fn ($dish) => str_starts_with($dish['name'], 'Bûche')))[0];

        $this->assertSame(['Fruits à coque', 'Gluten', 'Lait', 'Œufs'], $buche['allergens']);
    }

    public function testDishWithoutAllergenHasEmptyList(): void
    {
        $menu = $this->menus->findBySlug('escapade-vegetale');
        $curry = array_values(array_filter($menu['courses'][1]['dishes'], static fn ($dish) => str_starts_with($dish['name'], 'Curry')))[0];

        $this->assertSame([], $curry['allergens']);
    }

    public function testUnknownSlugReturnsNull(): void
    {
        $this->assertNull($this->menus->findBySlug('menu-inexistant'));
    }

    public function testFilterOptionsListThemesAndDiets(): void
    {
        $options = $this->menus->filterOptions();

        $this->assertCount(4, $options['themes']);
        $this->assertContains('Sans gluten', array_column($options['diets'], 'label'));
    }

    /** @return list<array<string, mixed>> */
    private function search(array $query): array
    {
        return $this->menus->search(MenuFilters::fromQuery($query));
    }

    private function assertSlugs(array $expected, array $query): void
    {
        $this->assertSame($expected, array_column($this->search($query), 'slug'));
    }

    private function idOf(string $table, string $label): string
    {
        $statement = $this->pdo->prepare("SELECT id FROM $table WHERE label = ?");
        $statement->execute([$label]);
        return (string) $statement->fetchColumn();
    }
}
