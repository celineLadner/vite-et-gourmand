<?php
declare(strict_types=1);

namespace Tests\Integration\Stats;

use App\Mail\MailTemplates;
use App\Order\OrderWorkflow;
use App\Stats\OrderStatsSync;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\FakeStatsApi;
use Tests\Support\RecordingMailer;

final class OrderStatsSyncTest extends DatabaseTestCase
{
    private FakeStatsApi $api;
    private OrderStatsSync $sync;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStatsApi();
        $this->sync = new OrderStatsSync($this->pdo, $this->api);
    }

    public function testOrderIsSentWithAmountsInCentsAndNoPersonalData(): void
    {
        $this->sync->orderChanged(3);

        self::assertSame('PUT', $this->api->calls[0]['method']);
        self::assertSame('/orders/3', $this->api->calls[0]['path']);
        $document = $this->api->calls[0]['body'];
        self::assertSame(6, $document['menuId']);
        self::assertSame('Le Réveillon bordelais', $document['menuTitle']);
        self::assertSame(57600 - 5760, $document['menuRevenueCents'], 'Prix du menu après remise.');
        self::assertSame(1208, $document['deliveryFeeCents']);
        self::assertSame(53048, $document['totalCents']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $document['orderedDay']);
        self::assertArrayNotHasKey('customerEmail', $document);
        self::assertSame([], array_intersect(array_keys($document), ['email', 'customer', 'phone', 'address']));
    }

    public function testUnavailableServiceNeverBreaksTheOrder(): void
    {
        $this->api->down = true;

        $this->sync->orderChanged(3);

        self::assertSame([], $this->api->calls);
    }

    public function testFullSyncSendsEveryOrder(): void
    {
        self::assertSame(10, $this->sync->syncAll());
        self::assertSame('/orders', $this->api->calls[0]['path']);
        self::assertCount(10, $this->api->calls[0]['body']['orders']);
    }

    public function testStatusChangeIsCopiedToTheStatisticsDatabase(): void
    {
        $workflow = new OrderWorkflow($this->pdo, new RecordingMailer(), new MailTemplates('http://localhost'), $this->sync);

        $workflow->changeStatus(2, 8, ['status' => 'accepted']);

        self::assertSame('/orders/8', $this->api->calls[0]['path']);
        self::assertSame('accepted', $this->api->calls[0]['body']['status']);
    }
}
