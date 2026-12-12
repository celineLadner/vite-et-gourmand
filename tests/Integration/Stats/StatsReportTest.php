<?php
declare(strict_types=1);

namespace Tests\Integration\Stats;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Stats\OrderStatsSync;
use App\Stats\StatsReport;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\FakeStatsApi;

final class StatsReportTest extends DatabaseTestCase
{
    private FakeStatsApi $api;
    private StatsReport $report;

    private const RESPONSE = [
        'documents' => 10,
        'menus' => [
            ['menuId' => 6, 'menuTitle' => 'Le Réveillon bordelais', 'orders' => 1, 'cancelled' => 1, 'people' => 12,
                'menuRevenueCents' => 51840, 'deliveryFeeCents' => 1208, 'totalCents' => 53048],
            ['menuId' => 2, 'menuTitle' => 'Le Jardin de saison', 'orders' => 2, 'cancelled' => 0, 'people' => 12,
                'menuRevenueCents' => 30000, 'deliveryFeeCents' => 1208, 'totalCents' => 31208],
        ],
        'allMenus' => [['menuId' => 2, 'menuTitle' => 'Le Jardin de saison'], ['menuId' => 6, 'menuTitle' => 'Le Réveillon bordelais']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStatsApi();
        $this->report = new StatsReport($this->api, new OrderStatsSync($this->pdo, $this->api));
    }

    public function testFiguresAreConvertedToEurosWithTotals(): void
    {
        $this->api->responses[] = self::RESPONSE;

        $result = $this->report->byMenu(['from' => '2026-01-01', 'to' => '2026-12-31', 'menuId' => '']);

        self::assertSame('/stats/menus?from=2026-01-01&to=2026-12-31', $this->api->calls[0]['path']);
        self::assertSame(518.4, $result['menus'][0]['menuRevenue']);
        self::assertSame(['orders' => 3, 'cancelled' => 1, 'menuRevenue' => 818.4, 'deliveryFees' => 24.16, 'total' => 842.56], $result['totals']);
        self::assertSame([['id' => 2, 'title' => 'Le Jardin de saison'], ['id' => 6, 'title' => 'Le Réveillon bordelais']], $result['menuOptions']);
    }

    public function testEmptyStatisticsDatabaseIsFilledFromMariaDbFirst(): void
    {
        $this->api->responses = [['documents' => 0, 'menus' => [], 'allMenus' => []], self::RESPONSE];

        $result = $this->report->byMenu(['menuId' => '6']);

        self::assertSame(['GET', 'PUT', 'GET'], array_column($this->api->calls, 'method'));
        self::assertSame('/stats/menus?menuId=6', $this->api->calls[2]['path']);
        self::assertCount(2, $result['menus']);
    }

    public function testInvalidFiltersAreRefusedBeforeCallingTheService(): void
    {
        try {
            $this->report->byMenu(['from' => '2026-02-30', 'to' => '2025-01-01', 'menuId' => 'abc']);
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['from', 'menuId'], array_keys($exception->errors));
        }
        try {
            $this->report->byMenu(['from' => '2026-06-01', 'to' => '2026-01-01']);
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['to'], array_keys($exception->errors));
        }
        self::assertSame([], $this->api->calls);
    }

    public function testUnavailableServiceGivesAClearMessage(): void
    {
        $this->api->down = true;

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('momentanément indisponibles');
        $this->report->byMenu([]);
    }
}
