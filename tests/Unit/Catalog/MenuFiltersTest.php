<?php
declare(strict_types=1);

namespace Tests\Unit\Catalog;

use App\Catalog\MenuFilters;
use App\Http\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MenuFiltersTest extends TestCase
{
    public function testNoParameterMeansNoFilter(): void
    {
        $filters = MenuFilters::fromQuery([]);

        $this->assertNull($filters->minPrice);
        $this->assertNull($filters->maxPrice);
        $this->assertNull($filters->themeId);
        $this->assertNull($filters->dietId);
        $this->assertNull($filters->people);
    }

    public function testEmptyValuesAreIgnored(): void
    {
        $filters = MenuFilters::fromQuery(['maxPrice' => '', 'theme' => '  ']);

        $this->assertNull($filters->maxPrice);
        $this->assertNull($filters->themeId);
    }

    public function testParsesAllFilters(): void
    {
        $filters = MenuFilters::fromQuery([
            'minPrice' => '100', 'maxPrice' => '199.50', 'theme' => '2', 'diet' => '3', 'people' => '8',
        ]);

        $this->assertSame(100.0, $filters->minPrice);
        $this->assertSame(199.5, $filters->maxPrice);
        $this->assertSame(2, $filters->themeId);
        $this->assertSame(3, $filters->dietId);
        $this->assertSame(8, $filters->people);
    }

    public function testAcceptsFrenchDecimalComma(): void
    {
        $this->assertSame(150.5, MenuFilters::fromQuery(['maxPrice' => '150,5'])->maxPrice);
    }

    public function testRejectsMinimumAboveMaximum(): void
    {
        try {
            MenuFilters::fromQuery(['minPrice' => '200', 'maxPrice' => '100']);
            $this->fail('Une ValidationException était attendue.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('minPrice', $exception->errors);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidValues(): iterable
    {
        yield 'prix négatif' => ['maxPrice', '-5'];
        yield 'prix non numérique' => ['minPrice', 'abc'];
        yield 'thème décimal' => ['theme', '1.5'];
        yield 'thème zéro' => ['theme', '0'];
        yield 'régime texte' => ['diet', 'vegan'];
        yield 'injection SQL' => ['theme', '1 OR 1=1'];
        yield 'convives négatifs' => ['people', '-3'];
        yield 'convives démesurés' => ['people', '5000'];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValues(string $key, string $value): void
    {
        $this->expectException(ValidationException::class);
        MenuFilters::fromQuery([$key => $value]);
    }

    public function testIgnoresArrayParameters(): void
    {
        // ?theme[]=1 ne doit pas provoquer d'erreur PHP
        $this->assertNull(MenuFilters::fromQuery(['theme' => ['1']])->themeId);
    }
}
