<?php
declare(strict_types=1);

namespace Tests\Integration\Order;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\MailTemplates;
use App\Order\OrderStatus;
use App\Order\OrderWorkflow;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\RecordingMailer;

/**
 * Commandes du jeu de démonstration utilisées :
 * 5 awaiting_equipment, 6 preparing, 7 accepted, 8 pending, 9 cancelled, 10 completed.
 */
final class OrderWorkflowTest extends DatabaseTestCase
{
    private const JULIE = 2;

    private RecordingMailer $mailer;
    private OrderWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer();
        $this->workflow = new OrderWorkflow($this->pdo, $this->mailer, new MailTemplates('http://localhost:8080'));
    }

    private function order(int $id): array
    {
        return $this->pdo->query("SELECT status, equipment_loan, cancellation_reason, cancellation_contact, cancelled_by FROM orders WHERE id = $id")->fetch();
    }

    private function lastHistory(int $orderId): array
    {
        return $this->pdo->query("SELECT status, changed_by, note FROM order_status_history WHERE order_id = $orderId ORDER BY id DESC LIMIT 1")->fetch();
    }

    private function stock(int $menuId): int
    {
        return (int) $this->pdo->query("SELECT stock FROM menus WHERE id = $menuId")->fetchColumn();
    }

    private function expectHttpStatus(int $status, callable $action): HttpException
    {
        try {
            $action();
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->status);
            return $exception;
        }
        self::fail("HttpException $status attendue.");
    }

    public function testAcceptingAPendingOrderIsRecordedInTheHistory(): void
    {
        $status = $this->workflow->changeStatus(self::JULIE, 8, ['status' => 'accepted', 'note' => 'Validée avec la cuisine']);

        self::assertSame(OrderStatus::Accepted, $status);
        self::assertSame('accepted', $this->order(8)['status']);
        self::assertSame(['status' => 'accepted', 'changed_by' => self::JULIE, 'note' => 'Validée avec la cuisine'], $this->lastHistory(8));
        self::assertSame([], $this->mailer->sent, 'Aucun courriel prévu pour cette étape.');
    }

    public function testStepsCannotBeSkipped(): void
    {
        $exception = $this->expectHttpStatus(409, fn () => $this->workflow->changeStatus(self::JULIE, 8, ['status' => 'delivered']));

        self::assertStringContainsString('En attente de validation', $exception->getMessage());
        self::assertSame('pending', $this->order(8)['status']);
    }

    public function testUnknownStatusOrCancellationThroughTheWorkflowIsRefused(): void
    {
        $this->expectHttpStatus(422, fn () => $this->workflow->changeStatus(self::JULIE, 8, ['status' => 'shipped']));
        $this->expectHttpStatus(422, fn () => $this->workflow->changeStatus(self::JULIE, 8, ['status' => 'cancelled']));
    }

    public function testEquipmentLoanSendsTheReturnReminder(): void
    {
        $this->pdo->exec("UPDATE orders SET status = 'delivered' WHERE id = 7");

        $this->workflow->changeStatus(self::JULIE, 7, ['status' => 'awaiting_equipment']);

        self::assertSame(['awaiting_equipment', 1], [$this->order(7)['status'], (int) $this->order(7)['equipment_loan']]);
        self::assertCount(1, $this->mailer->sent);
        self::assertSame('marie.dupont@exemple.test', $this->mailer->sent[0]->toAddress);
        self::assertStringContainsString('10 jours ouvrés', $this->mailer->sent[0]->text);
        self::assertStringContainsString('600 €', $this->mailer->sent[0]->text);
    }

    public function testCompletingAnOrderInvitesTheCustomerToReview(): void
    {
        $this->workflow->changeStatus(self::JULIE, 5, ['status' => 'completed', 'note' => 'Matériel restitué']);

        self::assertSame('completed', $this->order(5)['status']);
        self::assertCount(1, $this->mailer->sent);
        self::assertStringContainsString('avis', $this->mailer->sent[0]->subject);
        self::assertStringContainsString('/#/mon-espace/commande/5', $this->mailer->sent[0]->text);
    }

    public function testFinishedOrdersCannotMoveAnymore(): void
    {
        $this->expectHttpStatus(409, fn () => $this->workflow->changeStatus(self::JULIE, 10, ['status' => 'completed']));
        $this->expectHttpStatus(409, fn () => $this->workflow->changeStatus(self::JULIE, 9, ['status' => 'accepted']));
    }

    public function testUnknownOrderIsNotFound(): void
    {
        $this->expectHttpStatus(404, fn () => $this->workflow->changeStatus(self::JULIE, 999, ['status' => 'accepted']));
    }

    public function testCancellationRequiresTheContactModeAndAReason(): void
    {
        try {
            $this->workflow->cancel(self::JULIE, 7, ['contactMode' => 'fax', 'reason' => 'court']);
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['contactMode', 'reason'], array_keys($exception->errors));
        }
        self::assertSame('accepted', $this->order(7)['status']);
    }

    public function testStaffCancellationKeepsTheContactRestoresStockAndWarnsTheCustomer(): void
    {
        $stockBefore = $this->stock(2);

        $this->workflow->cancel(self::JULIE, 7, ['contactMode' => 'phone', 'reason' => 'La cliente reporte sa fête à l\'année prochaine.']);

        $order = $this->order(7);
        self::assertSame('cancelled', $order['status']);
        self::assertSame('phone', $order['cancellation_contact']);
        self::assertSame(self::JULIE, $order['cancelled_by']);
        self::assertSame($stockBefore + 1, $this->stock(2));
        self::assertStringStartsWith('Client contacté par téléphone : La cliente reporte', $this->lastHistory(7)['note']);
        self::assertCount(1, $this->mailer->sent);
        self::assertStringContainsString('Motif : La cliente reporte sa fête', $this->mailer->sent[0]->text);
    }

    public function testOrdersOutForDeliveryCannotBeCancelled(): void
    {
        $this->pdo->exec("UPDATE orders SET status = 'delivering' WHERE id = 6");

        $this->expectHttpStatus(409, fn () => $this->workflow->cancel(self::JULIE, 6, ['contactMode' => 'email', 'reason' => 'Le client ne sera pas présent.']));
    }
}
