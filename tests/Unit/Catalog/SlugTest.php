<?php
declare(strict_types=1);

namespace Tests\Unit\Catalog;

use App\Catalog\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function titles(): iterable
    {
        yield ['L\'Escapade végétale', 'l-escapade-vegetale'];
        yield ['Le Réveillon bordelais', 'le-reveillon-bordelais'];
        yield ['  Œufs & crème — été 2026 ! ', 'oeufs-creme-ete-2026'];
        yield ['???', 'menu'];
    }

    #[DataProvider('titles')]
    public function testSlugIsReadableAndSafeForUrls(string $title, string $expected): void
    {
        self::assertSame($expected, Slug::from($title));
    }

    public function testSlugIsTruncatedWithoutTrailingDash(): void
    {
        self::assertSame('abc', Slug::from('abc def', 4));
    }
}
