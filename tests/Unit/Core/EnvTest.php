<?php
declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    public function testParsesSimpleVariables(): void
    {
        $this->assertSame(
            ['DB_NAME' => 'vite_gourmand', 'DB_PORT' => '3306'],
            Env::parse("DB_NAME=vite_gourmand\nDB_PORT=3306")
        );
    }

    public function testIgnoresCommentsAndBlankLines(): void
    {
        $this->assertSame(['A' => '1'], Env::parse("# commentaire\n\nA=1\n   # autre"));
    }

    public function testRemovesSurroundingQuotes(): void
    {
        $this->assertSame(
            ['NAME' => 'Vite & Gourmand', 'OTHER' => 'x y'],
            Env::parse("NAME=\"Vite & Gourmand\"\nOTHER='x y'")
        );
    }

    public function testKeepsEqualSignsInsideValue(): void
    {
        $this->assertSame(['TOKEN' => 'abc=def=='], Env::parse('TOKEN=abc=def=='));
    }

    public function testHandlesWindowsLineEndings(): void
    {
        $this->assertSame(['A' => '1', 'B' => '2'], Env::parse("A=1\r\nB=2\r\n"));
    }

    public function testRejectsInvalidVariableNames(): void
    {
        $this->assertSame([], Env::parse("1ABC=x\nBAD NAME=y"));
    }

    public function testRequireThrowsWhenVariableIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        Env::require('VARIABLE_QUI_N_EXISTE_PAS_' . bin2hex(random_bytes(4)));
    }
}
