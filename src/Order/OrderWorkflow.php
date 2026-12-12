<?php
declare(strict_types=1);

namespace App\Order;

use App\Core\Database;
use App\Core\Env;
use App\Core\Transaction;
use App\Http\HttpException;
use App\Mail\Mailer;
use App\Mail\MailTemplates;
use App\Mail\Message;
use App\Mail\SmtpMailer;
use App\Stats\OrderStatsSync;
use App\Validation\Rules;
use PDO;
use Throwable;

/**
 * Suivi des commandes par l'équipe : passage d'un état au suivant et annulation après contact du client.
 * Chaque changement est daté dans l'historique (affiché au client) et les courriels prévus sont envoyés.
 */
final class OrderWorkflow
{
    public const NOTE_MAX_LENGTH = 500;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly MailTemplates $templates,
        // Copie des commandes vers MongoDB pour les statistiques (facultative, absente des tests)
        private readonly ?OrderStatsSync $stats = null,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(Database::connection(), SmtpMailer::fromEnv(), new MailTemplates(Env::require('APP_URL')), OrderStatsSync::fromEnv());
    }

    /**
     * Fait passer une commande à l'état suivant du cycle de vie.
     * - « en attente du retour de matériel » : courriel rappelant les 10 jours ouvrés et les 600 € de frais ;
     * - « terminée » : courriel invitant le client à donner son avis.
     *
     * @param array<string, mixed> $data corps JSON : status, note (facultative)
     * @return OrderStatus le nouvel état
     * @throws HttpException 404 (commande introuvable), 409 (changement impossible depuis l'état actuel), 422 (état inconnu)
     */
    public function changeStatus(int $staffId, int $orderId, array $data): OrderStatus
    {
        $next = OrderStatus::tryFrom(Rules::text($data, 'status'));
        if ($next === null || $next === OrderStatus::Cancelled) {
            throw new HttpException('Cet état de commande est inconnu.', 422);
        }
        $note = mb_substr(Rules::text($data, 'note'), 0, self::NOTE_MAX_LENGTH);

        $order = Transaction::run($this->pdo, function () use ($staffId, $orderId, $next, $note): array {
            // Verrou : deux employés ne peuvent pas faire avancer la même commande en même temps
            $order = $this->findOrder($orderId, lock: true);
            $current = OrderStatus::from($order['status']);
            if (!$current->canBecome($next)) {
                throw new HttpException(
                    sprintf('La commande est « %s » : elle ne peut pas passer à « %s ». Rechargez la page.', $current->label(), $next->label()),
                    409
                );
            }

            $this->pdo->prepare(
                'UPDATE orders SET status = :status'
                . ($next === OrderStatus::AwaitingEquipment ? ', equipment_loan = 1' : '')
                . ' WHERE id = :id'
            )->execute(['status' => $next->value, 'id' => $orderId]);
            $this->addHistory($orderId, $next, $staffId, $note === '' ? null : $note);

            return $order;
        });

        $this->stats?->orderChanged($orderId);
        $customer = self::customer($order);
        match ($next) {
            OrderStatus::AwaitingEquipment => $this->sendSafely(fn () => $this->templates->equipmentReturn($customer, $order['order_number'])),
            OrderStatus::Completed => $this->sendSafely(fn () => $this->templates->reviewInvitation($customer, $order['order_number'], $orderId)),
            default => null,
        };

        return $next;
    }

    /**
     * Annulation par l'équipe, uniquement après avoir contacté le client (mode de contact et motif obligatoires).
     * Le menu redevient disponible et le client reçoit le motif par courriel.
     *
     * @param array<string, mixed> $data corps JSON : contactMode, reason
     * @throws HttpException 404 (commande introuvable) ou 409 (commande déjà en livraison, terminée ou annulée)
     */
    public function cancel(int $staffId, int $orderId, array $data): void
    {
        $contact = StaffContact::fromArray($data);

        $order = Transaction::run($this->pdo, function () use ($staffId, $orderId, $contact): array {
            $order = $this->findOrder($orderId, lock: true);
            if (!OrderStatus::from($order['status'])->isEditableByStaff()) {
                throw new HttpException('Cette commande est déjà partie en livraison, terminée ou annulée : elle ne peut plus être annulée.', 409);
            }

            $this->pdo->prepare(
                "UPDATE orders SET status = 'cancelled', cancelled_by = :staff_id,
                     cancellation_reason = :reason, cancellation_contact = :contact
                 WHERE id = :id"
            )->execute(['staff_id' => $staffId, 'reason' => $contact->reason, 'contact' => $contact->mode, 'id' => $orderId]);
            $this->addHistory($orderId, OrderStatus::Cancelled, $staffId, $contact->note());
            $this->pdo->prepare('UPDATE menus SET stock = stock + 1 WHERE id = :id')->execute(['id' => $order['menu_id']]);

            return $order;
        });

        $this->stats?->orderChanged($orderId);
        $this->sendSafely(fn () => $this->templates->orderCancelledByStaff(self::customer($order), $order['order_number'], $contact->reason));
    }

    /** @return array<string, mixed> */
    private function findOrder(int $orderId, bool $lock = false): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, order_number, menu_id, status, customer_email, customer_first_name, customer_last_name
             FROM orders WHERE id = :id' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $orderId]);
        $order = $statement->fetch();

        return $order === false ? throw new HttpException('Cette commande est introuvable.', 404) : $order;
    }

    private function addHistory(int $orderId, OrderStatus $status, int $staffId, ?string $note): void
    {
        $this->pdo->prepare(
            'INSERT INTO order_status_history (order_id, status, changed_by, note) VALUES (:order_id, :status, :staff_id, :note)'
        )->execute(['order_id' => $orderId, 'status' => $status->value, 'staff_id' => $staffId, 'note' => $note]);
    }

    /** @return array{email: string, firstName: string, lastName: string} */
    private static function customer(array $order): array
    {
        return ['email' => $order['customer_email'], 'firstName' => $order['customer_first_name'], 'lastName' => $order['customer_last_name']];
    }

    /** @param callable(): Message $buildMessage */
    private function sendSafely(callable $buildMessage): void
    {
        try {
            $this->mailer->send($buildMessage());
        } catch (Throwable $exception) {
            // Le changement d'état est enregistré : un courriel qui ne part pas ne doit pas l'annuler
            error_log('[MAIL] ' . $exception->getMessage());
        }
    }
}
