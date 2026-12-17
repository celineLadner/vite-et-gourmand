<?php
declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Order\OrderStatus;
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

    // --- Espace employé ---

    public function testStaffListCanBeFilteredByStatus(): void
    {
        $orders = (new OrderRepository($this->pdo))->listForStaff(OrderStatus::Completed);

        self::assertSame(['VG-2026-0001', 'VG-2026-0002', 'VG-2026-0003', 'VG-2026-0004', 'VG-2026-0010'], array_column($orders, 'orderNumber'));
    }

    public function testStaffListPutsOrdersToHandleFirstByDeliveryDate(): void
    {
        $numbers = array_column((new OrderRepository($this->pdo))->listForStaff(), 'orderNumber');

        // En cours d'abord (de la livraison la plus ancienne à la plus lointaine), puis terminées et annulées
        self::assertSame(['VG-2026-0005', 'VG-2026-0006', 'VG-2026-0007', 'VG-2026-0008'], array_slice($numbers, 0, 4));
        self::assertCount(10, $numbers);
    }

    public function testStaffCanSearchACustomerByNameEmailOrOrderNumber(): void
    {
        $orders = new OrderRepository($this->pdo);

        self::assertCount(5, $orders->listForStaff(null, 'dupont'));
        self::assertCount(5, $orders->listForStaff(null, 'Thomas Martin'));
        self::assertCount(5, $orders->listForStaff(null, 'Martin Thomas'));
        self::assertSame(['VG-2026-0008'], array_column($orders->listForStaff(null, 'VG-2026-0008'), 'orderNumber'));
        self::assertSame([], $orders->listForStaff(null, '%'), 'Le caractère % est cherché tel quel.');
        self::assertCount(2, $orders->listForStaff(OrderStatus::Completed, 'marie.dupont@'));
    }

    public function testCountsCoverEveryStatus(): void
    {
        $counts = (new OrderRepository($this->pdo))->countByStatus();

        self::assertSame(5, $counts['completed']);
        self::assertSame(1, $counts['pending']);
        self::assertSame(0, $counts['delivering']);
        self::assertCount(8, $counts);
    }

    public function testStaffDetailGivesAuthorsAndPossibleActions(): void
    {
        $order = (new OrderRepository($this->pdo))->findForStaff(9);

        self::assertSame('Julie Bernard', end($order['history'])['author']);
        self::assertSame('phone', $order['cancellationContact']);
        self::assertSame([], $order['nextStatuses']);
        self::assertFalse($order['canStaffEdit']);

        $delivered = (new OrderRepository($this->pdo))->findForStaff(5);
        self::assertSame(['completed'], array_column($delivered['nextStatuses'], 'status'));
        self::assertArrayNotHasKey('canEdit', $delivered);
    }

    public function testCustomerHistoryDoesNotRevealStaffNames(): void
    {
        $order = (new OrderRepository($this->pdo))->findForUser(self::THOMAS, 3);

        self::assertArrayNotHasKey('author', $order['history'][0]);
    }
}
