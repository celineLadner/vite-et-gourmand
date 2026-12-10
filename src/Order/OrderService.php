<?php
declare(strict_types=1);

namespace App\Order;

use App\Core\Database;
use App\Core\Env;
use App\Core\FrenchDate;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\Mailer;
use App\Mail\MailTemplates;
use App\Mail\SmtpMailer;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Passage d'une commande : contrôles liés au menu, calcul du prix côté serveur,
 * enregistrement, décompte du stock et courriel de confirmation.
 */
final class OrderService
{
    /** Zone de livraison (interprétation) : au-delà, la commande se fait par téléphone. */
    public const MAX_DISTANCE_KM = 100;

    private readonly DateTimeImmutable $today;

    public function __construct(
        private readonly PDO $pdo,
        private readonly DistanceCalculator $distance,
        private readonly Mailer $mailer,
        private readonly MailTemplates $templates,
        ?DateTimeImmutable $today = null,
    ) {
        $this->today = $today ?? new DateTimeImmutable('today');
    }

    public static function fromEnv(): self
    {
        return new self(
            Database::connection(),
            new GeoplateformeDistance(),
            SmtpMailer::fromEnv(),
            new MailTemplates(Env::require('APP_URL')),
        );
    }

    public function today(): DateTimeImmutable
    {
        return $this->today;
    }

    /**
     * Frais de livraison pour une adresse (affichés avant validation).
     *
     * @return array{location: array<string, mixed>, deliveryFee: float}
     */
    public function deliveryQuote(string $address, string $postalCode, string $city): array
    {
        $location = $this->locate($address, $postalCode, $city);
        $fee = PriceCalculator::quote(0, 1, 1, $location->inBordeaux, $location->distanceKm)['deliveryFee'];

        return ['location' => $location->toArray(), 'deliveryFee' => $fee];
    }

    /**
     * Enregistre la commande d'un client.
     *
     * @return array{id: int, orderNumber: string, total: float}
     * @throws ValidationException si une règle du menu n'est pas respectée
     * @throws HttpException 409 si le stock vient d'être épuisé
     */
    public function place(int $userId, OrderRequest $request): array
    {
        $menu = $this->findMenu($request->menuId);
        $this->checkMenuRules($menu, $request);

        // Appel au service de géocodage avant la transaction : on ne bloque pas la base pendant un appel réseau
        $location = $this->locate($request->deliveryAddress, $request->deliveryPostalCode, $request->deliveryCity);
        $price = PriceCalculator::quote(
            (float) $menu['base_price'],
            (int) $menu['min_people'],
            $request->peopleCount,
            $location->inBordeaux,
            $location->distanceKm
        );

        [$orderId, $orderNumber] = $this->transaction(function () use ($userId, $request, $menu, $location, $price): array {
            // Verrou sur la ligne du menu : deux clients ne peuvent pas prendre la dernière place en même temps
            $statement = $this->pdo->prepare('SELECT stock FROM menus WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $menu['id']]);
            if ((int) $statement->fetchColumn() <= 0) {
                throw new HttpException('Désolé, ce menu vient d\'être épuisé. Choisissez un autre menu.', 409);
            }

            $orderId = $this->insertOrder($userId, $request, $location, $price);
            $orderNumber = sprintf('VG-%s-%04d', $this->today->format('Y'), $orderId);
            $this->pdo->prepare('UPDATE orders SET order_number = :number WHERE id = :id')
                ->execute(['number' => $orderNumber, 'id' => $orderId]);

            $this->pdo->prepare(
                "INSERT INTO order_status_history (order_id, status, changed_by, note)
                 VALUES (:order_id, 'pending', :user_id, 'Commande passée en ligne')"
            )->execute(['order_id' => $orderId, 'user_id' => $userId]);

            $this->pdo->prepare('UPDATE menus SET stock = stock - 1 WHERE id = :id')->execute(['id' => $menu['id']]);

            return [$orderId, $orderNumber];
        });

        $this->sendConfirmation($request, $orderNumber, $menu, $location, $price);

        return ['id' => $orderId, 'orderNumber' => $orderNumber, 'total' => $price['total']];
    }

    /**
     * Modification d'une commande par son client : tout est modifiable sauf le menu,
     * tant qu'un employé ne l'a pas acceptée. Le prix et la distance sont recalculés.
     *
     * @param array<string, mixed> $data corps JSON de la requête
     * @return array{id: int, orderNumber: string, total: float}
     * @throws HttpException 404 (commande introuvable) ou 409 (commande déjà acceptée)
     */
    public function update(int $userId, int $orderId, array $data): array
    {
        $order = $this->findOwnOrder($userId, $orderId);
        self::assertEditable($order);

        // Le menu ne peut pas être changé : celui de la commande remplace toute valeur envoyée
        $request = OrderRequest::fromArray(['menuId' => (int) $order['menu_id']] + $data, $this->today);
        $menu = $this->findMenu((int) $order['menu_id'], activeOnly: false);
        $this->checkMenuRules(
            $menu,
            $request,
            checkStock: false,
            // Le délai ne s'applique qu'à une nouvelle date : changer un téléphone reste possible à l'approche de la prestation
            checkLeadTime: $request->deliveryDate->format('Y-m-d') !== $order['delivery_date'],
        );

        $location = $this->locate($request->deliveryAddress, $request->deliveryPostalCode, $request->deliveryCity);
        $price = PriceCalculator::quote((float) $menu['base_price'], (int) $menu['min_people'], $request->peopleCount, $location->inBordeaux, $location->distanceKm);

        $this->transaction(function () use ($userId, $orderId, $request, $location, $price): void {
            // Verrou puis nouvelle vérification : un employé a pu accepter la commande entre-temps
            self::assertEditable($this->findOwnOrder($userId, $orderId, lock: true));

            $this->pdo->prepare(
                'UPDATE orders SET
                     customer_first_name = :first_name, customer_last_name = :last_name,
                     customer_email = :email, customer_phone = :phone,
                     delivery_address = :address, delivery_postal_code = :postal_code, delivery_city = :city,
                     delivery_date = :delivery_date, delivery_time = :delivery_time, distance_km = :distance_km,
                     people_count = :people_count, menu_price = :menu_price, discount_amount = :discount_amount,
                     delivery_fee = :delivery_fee, total_price = :total_price, customer_notes = :notes
                 WHERE id = :id'
            )->execute([
                'first_name' => $request->firstName,
                'last_name' => $request->lastName,
                'email' => $request->email,
                'phone' => $request->phone,
                'address' => $request->deliveryAddress,
                'postal_code' => $location->postalCode,
                'city' => $location->city,
                'delivery_date' => $request->deliveryDate->format('Y-m-d'),
                'delivery_time' => $request->deliveryTime,
                'distance_km' => $location->distanceKm,
                'people_count' => $request->peopleCount,
                'menu_price' => $price['menuPrice'],
                'discount_amount' => $price['discount'],
                'delivery_fee' => $price['deliveryFee'],
                'total_price' => $price['total'],
                'notes' => $request->notes,
                'id' => $orderId,
            ]);
        });

        return ['id' => $orderId, 'orderNumber' => $order['order_number'], 'total' => $price['total']];
    }

    /**
     * Annulation par le client, tant qu'un employé n'a pas accepté la commande.
     * Le menu redevient disponible (stock rendu) et un courriel confirme l'annulation.
     *
     * @throws HttpException 404 (commande introuvable) ou 409 (commande déjà acceptée)
     */
    public function cancel(int $userId, int $orderId): void
    {
        $order = $this->transaction(function () use ($userId, $orderId): array {
            $order = $this->findOwnOrder($userId, $orderId, lock: true);
            self::assertEditable($order);

            $this->pdo->prepare(
                "UPDATE orders SET status = 'cancelled', cancelled_by = :user_id,
                     cancellation_reason = 'Annulée par le client depuis son espace'
                 WHERE id = :id"
            )->execute(['user_id' => $userId, 'id' => $orderId]);

            $this->pdo->prepare(
                "INSERT INTO order_status_history (order_id, status, changed_by, note)
                 VALUES (:order_id, 'cancelled', :user_id, 'Annulée par le client')"
            )->execute(['order_id' => $orderId, 'user_id' => $userId]);

            $this->pdo->prepare('UPDATE menus SET stock = stock + 1 WHERE id = :id')->execute(['id' => $order['menu_id']]);

            return $order;
        });

        try {
            $this->mailer->send($this->templates->orderCancelled([
                'email' => $order['customer_email'],
                'firstName' => $order['customer_first_name'],
                'lastName' => $order['customer_last_name'],
            ], $order['order_number']));
        } catch (Throwable $exception) {
            error_log('[MAIL] ' . $exception->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private function findOwnOrder(int $userId, int $orderId, bool $lock = false): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, order_number, menu_id, status, delivery_date,
                    customer_email, customer_first_name, customer_last_name
             FROM orders WHERE id = :id AND user_id = :user_id' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $orderId, 'user_id' => $userId]);
        $order = $statement->fetch();

        // Même réponse si la commande n'existe pas ou appartient à un autre client
        return $order === false ? throw new HttpException('Cette commande est introuvable.', 404) : $order;
    }

    private static function assertEditable(array $order): void
    {
        if (!OrderStatus::from($order['status'])->isEditableByCustomer()) {
            throw new HttpException(
                'Cette commande a déjà été prise en charge par notre équipe : elle ne peut plus être modifiée ni annulée en ligne. Contactez-nous au 05 56 00 00 00.',
                409
            );
        }
    }

    /**
     * Exécute $work dans une transaction (ou dans celle déjà ouverte, par exemple pendant les tests).
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $work();
            if ($ownTransaction) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    private function findMenu(int $menuId, bool $activeOnly = true): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, title, min_people, base_price, stock, lead_days FROM menus WHERE id = :id'
            . ($activeOnly ? ' AND is_active = 1' : '')
        );
        $statement->execute(['id' => $menuId]);
        $menu = $statement->fetch();

        if ($menu === false) {
            throw new ValidationException(['menuId' => 'Ce menu n\'est plus proposé. Choisissez un autre menu.']);
        }

        return $menu;
    }

    /** Règles propres au menu : stock, nombre minimum de personnes et délai de commande. */
    private function checkMenuRules(array $menu, OrderRequest $request, bool $checkStock = true, bool $checkLeadTime = true): void
    {
        $errors = [];

        if ($checkStock && (int) $menu['stock'] <= 0) {
            $errors['menuId'] = 'Ce menu est épuisé pour le moment. Choisissez un autre menu.';
        }

        if ($request->peopleCount < (int) $menu['min_people']) {
            $errors['peopleCount'] = sprintf('Ce menu se commande pour %d personnes minimum.', $menu['min_people']);
        }

        $leadDays = (int) $menu['lead_days'];
        $earliest = $this->today->modify("+$leadDays days");
        if ($checkLeadTime && $request->deliveryDate < $earliest) {
            $errors['deliveryDate'] = sprintf(
                'Ce menu doit être commandé au moins %d jours à l\'avance : livraison possible à partir du %s.',
                $leadDays,
                FrenchDate::long($earliest)
            );
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function locate(string $address, string $postalCode, string $city): DeliveryLocation
    {
        $location = $this->distance->locate($address, $postalCode, $city);

        // Garde-fou : une distance aberrante signale une adresse mal reconnue (livraison en Gironde et alentours)
        if ($location->distanceKm > self::MAX_DISTANCE_KM) {
            throw new ValidationException([
                'deliveryAddress' => sprintf('Nous livrons jusqu\'à %d km de Bordeaux. Pour une livraison plus lointaine, contactez-nous.', self::MAX_DISTANCE_KM),
            ]);
        }

        return $location;
    }

    private function insertOrder(int $userId, OrderRequest $request, DeliveryLocation $location, array $price): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO orders (
                 order_number, user_id, menu_id, status,
                 customer_first_name, customer_last_name, customer_email, customer_phone,
                 delivery_address, delivery_postal_code, delivery_city, delivery_date, delivery_time, distance_km,
                 people_count, menu_price, discount_amount, delivery_fee, total_price, customer_notes
             ) VALUES (
                 :order_number, :user_id, :menu_id, \'pending\',
                 :first_name, :last_name, :email, :phone,
                 :address, :postal_code, :city, :delivery_date, :delivery_time, :distance_km,
                 :people_count, :menu_price, :discount_amount, :delivery_fee, :total_price, :notes
             )'
        );
        $statement->execute([
            // Numéro provisoire unique, remplacé juste après par VG-<année>-<identifiant>
            'order_number' => 'TMP-' . bin2hex(random_bytes(8)),
            'user_id' => $userId,
            'menu_id' => $request->menuId,
            'first_name' => $request->firstName,
            'last_name' => $request->lastName,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->deliveryAddress,
            'postal_code' => $location->postalCode,
            'city' => $location->city,
            'delivery_date' => $request->deliveryDate->format('Y-m-d'),
            'delivery_time' => $request->deliveryTime,
            'distance_km' => $location->distanceKm,
            'people_count' => $request->peopleCount,
            'menu_price' => $price['menuPrice'],
            'discount_amount' => $price['discount'],
            'delivery_fee' => $price['deliveryFee'],
            'total_price' => $price['total'],
            'notes' => $request->notes,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function sendConfirmation(OrderRequest $request, string $orderNumber, array $menu, DeliveryLocation $location, array $price): void
    {
        $money = static fn (float $amount): string => number_format($amount, 2, ',', ' ') . ' €';

        $details = [
            ['Menu', $menu['title']],
            ['Nombre de personnes', (string) $request->peopleCount],
            ['Date de livraison', FrenchDate::long($request->deliveryDate) . ' à ' . FrenchDate::time($request->deliveryTime)],
            ['Adresse', sprintf('%s, %s %s', $request->deliveryAddress, $location->postalCode, $location->city)],
            ['Prix du menu', $money($price['menuPrice'])],
        ];
        if ($price['discountApplied']) {
            $details[] = ['Remise de 10 %', '- ' . $money($price['discount'])];
        }
        $details[] = ['Frais de livraison', $location->inBordeaux
            ? 'Offerte (Bordeaux)'
            : sprintf('%s (%s km)', $money($price['deliveryFee']), number_format($location->distanceKm, 1, ',', ' '))];
        $details[] = ['Total', $money($price['total'])];

        try {
            $this->mailer->send($this->templates->orderConfirmation(
                ['email' => $request->email, 'firstName' => $request->firstName, 'lastName' => $request->lastName],
                $orderNumber,
                $details
            ));
        } catch (Throwable $exception) {
            // La commande est enregistrée : un courriel qui ne part pas ne doit pas la faire échouer
            error_log('[MAIL] ' . $exception->getMessage());
        }
    }
}
