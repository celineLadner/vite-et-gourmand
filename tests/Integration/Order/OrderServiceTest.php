<?php
declare(strict_types=1);

namespace Tests\Integration\Order;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\MailTemplates;
use App\Order\OrderRequest;
use App\Order\OrderService;
use DateTimeImmutable;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\FakeDistanceCalculator;
use Tests\Support\RecordingMailer;

final class OrderServiceTest extends DatabaseTestCase
{
    private const THOMAS = 4;
    private const BORD_DE_GARONNE = 1;   // 168 € pour 6 personnes, délai 3 jours
    private const REVEILLON = 6;         // 288 € pour 6 personnes, délai 14 jours

    private RecordingMailer $mailer;
    private FakeDistanceCalculator $distance;
    private OrderService $orders;
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = new DateTimeImmutable('today');
        $this->mailer = new RecordingMailer();
        $this->distance = new FakeDistanceCalculator(10.0);
        $this->orders = new OrderService($this->pdo, $this->distance, $this->mailer, new MailTemplates('http://localhost:8080'), $this->today);
    }

    private function request(array $overrides = []): OrderRequest
    {
        return OrderRequest::fromArray($overrides + [
            'menuId' => self::BORD_DE_GARONNE,
            'firstName' => 'Thomas',
            'lastName' => 'Martin',
            'email' => 'thomas.martin@exemple.test',
            'phone' => '0698765432',
            'deliveryAddress' => '25 avenue de la Marne',
            'deliveryPostalCode' => '33700',
            'deliveryCity' => 'Mérignac',
            'deliveryDate' => $this->today->modify('+10 days')->format('Y-m-d'),
            'deliveryTime' => '12:30',
            'peopleCount' => 11,
        ], $this->today);
    }

    private function stock(int $menuId): int
    {
        return (int) $this->pdo->query("SELECT stock FROM menus WHERE id = $menuId")->fetchColumn();
    }

    public function testPlacingAnOrderStoresItWithServerSidePrices(): void
    {
        $result = $this->orders->place(self::THOMAS, $this->request());

        $order = $this->pdo->query("SELECT * FROM orders WHERE id = {$result['id']}")->fetch();
        self::assertSame(sprintf('VG-%s-%04d', $this->today->format('Y'), $result['id']), $result['orderNumber']);
        self::assertSame($result['orderNumber'], $order['order_number']);
        self::assertSame('pending', $order['status']);
        self::assertSame(self::THOMAS, (int) $order['user_id']);
        self::assertSame('308.00', $order['menu_price']);       // 11 × 28 €
        self::assertSame('30.80', $order['discount_amount']);   // 10 % dès 6 + 5 personnes
        self::assertSame('10.90', $order['delivery_fee']);      // 5 € + 10 km × 0,59 €
        self::assertSame('288.10', $order['total_price']);
        self::assertSame('10.0', $order['distance_km']);
        self::assertSame(288.1, $result['total']);
    }

    public function testDeliveryInBordeauxIsFree(): void
    {
        $result = $this->orders->place(self::THOMAS, $this->request([
            'deliveryAddress' => '8 rue Sainte-Catherine', 'deliveryPostalCode' => '33000', 'deliveryCity' => 'Bordeaux', 'peopleCount' => 6,
        ]));

        $order = $this->pdo->query("SELECT delivery_fee, total_price, distance_km FROM orders WHERE id = {$result['id']}")->fetch();
        self::assertSame('0.00', $order['delivery_fee']);
        self::assertSame('168.00', $order['total_price']);
        self::assertSame('0.0', $order['distance_km']);
    }

    public function testOrderDecrementsStockAndStartsTheHistory(): void
    {
        $stockBefore = $this->stock(self::BORD_DE_GARONNE);

        $result = $this->orders->place(self::THOMAS, $this->request());

        self::assertSame($stockBefore - 1, $this->stock(self::BORD_DE_GARONNE));
        $history = $this->pdo->query("SELECT status, changed_by FROM order_status_history WHERE order_id = {$result['id']}")->fetchAll();
        self::assertSame([['status' => 'pending', 'changed_by' => self::THOMAS]], $history);
    }

    public function testConfirmationEmailSummarisesTheOrder(): void
    {
        $result = $this->orders->place(self::THOMAS, $this->request());

        self::assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        self::assertSame('thomas.martin@exemple.test', $mail->toAddress);
        self::assertStringContainsString($result['orderNumber'], $mail->subject);
        self::assertStringContainsString('Le Bord de Garonne', $mail->text);
        self::assertStringContainsString('Remise de 10 % : - 30,80 €', $mail->text);
        self::assertStringContainsString('Total : 288,10 €', $mail->text);
    }

    public function testPeopleCountBelowTheMenuMinimumIsRefused(): void
    {
        $errors = $this->errorsFor(fn () => $this->orders->place(self::THOMAS, $this->request(['peopleCount' => 5])));

        self::assertSame('Ce menu se commande pour 6 personnes minimum.', $errors['peopleCount']);
    }

    public function testMenuLeadTimeIsEnforced(): void
    {
        $errors = $this->errorsFor(fn () => $this->orders->place(self::THOMAS, $this->request([
            'menuId' => self::REVEILLON,
            'deliveryDate' => $this->today->modify('+13 days')->format('Y-m-d'),
        ])));

        self::assertStringContainsString('au moins 14 jours à l\'avance', $errors['deliveryDate']);
    }

    public function testSoldOutMenuCannotBeOrdered(): void
    {
        $this->pdo->exec('UPDATE menus SET stock = 0 WHERE id = ' . self::BORD_DE_GARONNE);

        $errors = $this->errorsFor(fn () => $this->orders->place(self::THOMAS, $this->request()));

        self::assertArrayHasKey('menuId', $errors);
        self::assertSame(0, $this->distance->calls, 'Aucun appel au géocodage si le menu est épuisé.');
    }

    public function testInactiveMenuCannotBeOrdered(): void
    {
        $this->pdo->exec('UPDATE menus SET is_active = 0 WHERE id = ' . self::BORD_DE_GARONNE);

        self::assertArrayHasKey('menuId', $this->errorsFor(fn () => $this->orders->place(self::THOMAS, $this->request())));
    }

    public function testUnknownAddressIsRefusedWithoutCreatingAnOrder(): void
    {
        $ordersBefore = (int) $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();

        $errors = $this->errorsFor(fn () => $this->orders->place(self::THOMAS, $this->request(['deliveryAddress' => 'Adresse inconnue'])));

        self::assertArrayHasKey('deliveryAddress', $errors);
        self::assertSame($ordersBefore, (int) $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    }

    public function testAddressesTooFarAwayAreRefused(): void
    {
        $orders = new OrderService($this->pdo, new FakeDistanceCalculator(250.0), $this->mailer, new MailTemplates('http://localhost'), $this->today);

        self::assertArrayHasKey('deliveryAddress', $this->errorsFor(fn () => $orders->deliveryQuote('1 rue X', '75001', 'Paris')));
    }

    public function testDeliveryQuote(): void
    {
        self::assertSame(10.9, $this->orders->deliveryQuote('25 avenue de la Marne', '33700', 'Mérignac')['deliveryFee']);
        self::assertSame(0.0, $this->orders->deliveryQuote('8 rue Sainte-Catherine', '33000', 'Bordeaux')['deliveryFee']);
    }

    public function testLastAvailableMenuCannotBeOrderedTwice(): void
    {
        $this->pdo->exec('UPDATE menus SET stock = 1 WHERE id = ' . self::BORD_DE_GARONNE);
        $this->orders->place(self::THOMAS, $this->request());

        $this->expectException(ValidationException::class);
        $this->orders->place(self::THOMAS, $this->request());
    }

    // --- Modification et annulation par le client (commande 8 : Thomas, en attente) ---

    private function updateData(array $overrides = []): array
    {
        return $overrides + [
            'firstName' => 'Thomas', 'lastName' => 'Martin', 'email' => 'thomas.martin@exemple.test', 'phone' => '0698765432',
            'deliveryAddress' => '8 rue Sainte-Catherine', 'deliveryPostalCode' => '33000', 'deliveryCity' => 'Bordeaux',
            'deliveryDate' => $this->today->modify('+20 days')->format('Y-m-d'), 'deliveryTime' => '19:00',
            'peopleCount' => 11, 'notes' => 'Interphone Martin',
        ];
    }

    public function testCustomerCanUpdateAPendingOrderAndPricesAreRecalculated(): void
    {
        // Douceur de Pâques : 192 € pour 6, soit 32 € par personne
        $this->orders->update(self::THOMAS, 8, $this->updateData(['menuId' => self::BORD_DE_GARONNE]));

        $order = $this->pdo->query('SELECT * FROM orders WHERE id = 8')->fetch();
        self::assertSame(5, (int) $order['menu_id'], 'Le menu ne peut pas être changé.');
        self::assertSame('Bordeaux', $order['delivery_city']);
        self::assertSame(11, (int) $order['people_count']);
        self::assertSame('352.00', $order['menu_price']);
        self::assertSame('35.20', $order['discount_amount']);
        self::assertSame('0.00', $order['delivery_fee']);
        self::assertSame('316.80', $order['total_price']);
        self::assertSame('Interphone Martin', $order['customer_notes']);
        self::assertSame('pending', $order['status']);
    }

    public function testKeepingTheSameDateSkipsTheLeadTimeCheck(): void
    {
        $this->pdo->exec('UPDATE orders SET delivery_date = CURDATE() + INTERVAL 2 DAY WHERE id = 8');
        $sameDate = $this->pdo->query('SELECT delivery_date FROM orders WHERE id = 8')->fetchColumn();

        $this->orders->update(self::THOMAS, 8, $this->updateData(['deliveryDate' => $sameDate, 'peopleCount' => 6]));

        self::assertSame('6', (string) $this->pdo->query('SELECT people_count FROM orders WHERE id = 8')->fetchColumn());
    }

    public function testAcceptedOrderCannotBeUpdatedOrCancelled(): void
    {
        foreach ([fn () => $this->orders->update(self::THOMAS, 5, $this->updateData()), fn () => $this->orders->cancel(self::THOMAS, 5)] as $action) {
            try {
                $action();
                self::fail('HttpException 409 attendue.');
            } catch (HttpException $exception) {
                self::assertSame(409, $exception->status);
            }
        }
    }

    public function testCustomerCannotTouchSomeoneElsesOrder(): void
    {
        // Commande 6 : Marie
        try {
            $this->orders->cancel(self::THOMAS, 6);
            self::fail('HttpException 404 attendue.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status);
        }
    }

    public function testCancellationRestoresStockRecordsHistoryAndSendsAnEmail(): void
    {
        $stockBefore = $this->stock(5);

        $this->orders->cancel(self::THOMAS, 8);

        $order = $this->pdo->query('SELECT status, cancelled_by FROM orders WHERE id = 8')->fetch();
        self::assertSame(['status' => 'cancelled', 'cancelled_by' => self::THOMAS], $order);
        self::assertSame($stockBefore + 1, $this->stock(5));
        self::assertSame('cancelled', $this->pdo->query('SELECT status FROM order_status_history WHERE order_id = 8 ORDER BY id DESC LIMIT 1')->fetchColumn());
        self::assertCount(1, $this->mailer->sent);
        self::assertStringContainsString('Annulation de votre commande VG-2026-0008', $this->mailer->sent[0]->subject);
    }

    // --- Modification par l'équipe après contact du client ---

    public function testStaffCanUpdateAnAcceptedOrderWithoutTheLeadTimeAndTheChangeIsTraced(): void
    {
        // Commande 7 : Marie, acceptée, Jardin de saison (150 € pour 6, délai 4 jours)
        $tomorrow = $this->today->modify('+1 day')->format('Y-m-d');

        $result = $this->orders->updateByStaff(2, 7, $this->updateData([
            'firstName' => 'Marie', 'lastName' => 'Dupont', 'email' => 'marie.dupont@exemple.test', 'phone' => '0612345678',
            'deliveryDate' => $tomorrow, 'peopleCount' => 8,
            'contactMode' => 'email', 'reason' => 'Deux invités de plus, livraison avancée à demain.',
        ]));

        $order = $this->pdo->query('SELECT status, people_count, delivery_date, total_price FROM orders WHERE id = 7')->fetch();
        self::assertSame(['status' => 'accepted', 'people_count' => 8, 'delivery_date' => $tomorrow, 'total_price' => '200.00'], $order);
        self::assertSame(200.0, $result['total']);
        $history = $this->pdo->query('SELECT status, changed_by, note FROM order_status_history WHERE order_id = 7 ORDER BY id DESC LIMIT 1')->fetch();
        self::assertSame('accepted', $history['status']);
        self::assertSame(2, $history['changed_by']);
        self::assertStringContainsString('Client contacté par e-mail : Deux invités de plus', $history['note']);
        self::assertCount(1, $this->mailer->sent);
        self::assertStringContainsString('Modification de votre commande VG-2026-0007', $this->mailer->sent[0]->subject);
        self::assertStringContainsString('Total : 200,00 €', $this->mailer->sent[0]->text);
    }

    public function testStaffUpdateReportsOrderAndContactErrorsTogether(): void
    {
        $errors = $this->errorsFor(fn () => $this->orders->updateByStaff(2, 7, $this->updateData(['phone' => '12', 'reason' => ''])));

        self::assertArrayHasKey('phone', $errors);
        self::assertArrayHasKey('contactMode', $errors);
        self::assertArrayHasKey('reason', $errors);
    }

    public function testStaffCannotUpdateAnOrderOutForDelivery(): void
    {
        $this->pdo->exec("UPDATE orders SET status = 'delivering' WHERE id = 7");

        try {
            $this->orders->updateByStaff(2, 7, $this->updateData(['contactMode' => 'phone', 'reason' => 'Changement d\'adresse demandé.']));
            self::fail('HttpException 409 attendue.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->status);
        }
    }

    /** @return array<string, string> */
    private function errorsFor(callable $action): array
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            return $exception->errors;
        } catch (HttpException $exception) {
            self::fail('HttpException inattendue : ' . $exception->getMessage());
        }
        self::fail('Une ValidationException était attendue.');
    }
}
