<?php
declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Repository\OrderRepository;
use Tests\Integration\DatabaseTestCase;

final class OrderRepositoryTest extends DatabaseTestCase
{
    private const MARIE = 3;
    private const THOMAS = 4;

    public function testListContainsOnlyTheCustomersOrdersNewestFirst(): void
    {
        $orders = (new OrderRepository($this->pdo))->listForUser(self::THOMAS);

        self::assertSame(['VG-2026-0008', 'VG-2026-0010', 'VG-2026-0005', 'VG-2026-0003', 'VG-2026-0001'], array_column($orders, 'orderNumber'));
    }

    public function testListTellsWhatTheCustomerCanDo(): void
    {
        $orders = array_column((new OrderRepository($this->pdo))->listForUser(self::THOMAS), null, 'orderNumber');

        self::assertTrue($orders['VG-2026-0008']['canEdit'], 'Commande en attente : modifiable.');
        self::assertFalse($orders['VG-2026-0005']['canEdit'], 'Commande acceptée : plus modifiable.');
        self::assertTrue($orders['VG-2026-0010']['canReview'], 'Terminée sans avis.');
        self::assertFalse($orders['VG-2026-0001']['canReview'], 'Terminée mais déjà évaluée.');
        self::assertSame('En attente du retour de matériel', $orders['VG-2026-0005']['statusLabel']);
    }

    public function testDetailContainsHistoryInChronologicalOrder(): void
    {
        $order = (new OrderRepository($this->pdo))->findForUser(self::THOMAS, 3);

        self::assertSame(
            ['pending', 'accepted', 'preparing', 'delivering', 'delivered', 'awaiting_equipment', 'completed'],
            array_column($order['history'], 'status')
        );
        self::assertSame('Matériel restitué complet.', end($order['history'])['note']);
        self::assertSame(530.48, $order['price']['total']);
        self::assertSame(4, $order['review']['rating']);
        self::assertSame('Publié sur le site', $order['review']['statusLabel']);
    }

    public function testCustomerCannotReadSomeoneElsesOrder(): void
    {
        self::assertNull((new OrderRepository($this->pdo))->findForUser(self::MARIE, 3));
    }
}
