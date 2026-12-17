<?php
declare(strict_types=1);

namespace App\Order;

/**
 * États d'une commande, dans l'ordre du cycle de vie décrit par le cahier des charges.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Delivering = 'delivering';
    case Delivered = 'delivered';
    case AwaitingEquipment = 'awaiting_equipment';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente de validation',
            self::Accepted => 'Acceptée',
            self::Preparing => 'En préparation',
            self::Delivering => 'En cours de livraison',
            self::Delivered => 'Livrée',
            self::AwaitingEquipment => 'En attente du retour de matériel',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    /** Le client peut modifier ou annuler sa commande tant qu'un employé ne l'a pas acceptée. */
    public function isEditableByCustomer(): bool
    {
        return $this === self::Pending;
    }

    /**
     * États suivants possibles, dans l'ordre du cycle de vie.
     * Après la livraison : « en attente du retour de matériel » si du matériel a été prêté, sinon « terminée ».
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Pending => [self::Accepted],
            self::Accepted => [self::Preparing],
            self::Preparing => [self::Delivering],
            self::Delivering => [self::Delivered],
            self::Delivered => [self::AwaitingEquipment, self::Completed],
            self::AwaitingEquipment => [self::Completed],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->nextStatuses(), true);
    }

    /**
     * Libellé du bouton qui fait passer la commande dans cet état (espace employé).
     */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Accepted => 'Accepter la commande',
            self::Preparing => 'Passer en préparation',
            self::Delivering => 'Partir en livraison',
            self::Delivered => 'Marquer comme livrée',
            self::AwaitingEquipment => 'Matériel prêté : attendre son retour',
            self::Completed => 'Terminer la commande',
            self::Pending, self::Cancelled => $this->label(),
        };
    }

    /**
     * L'équipe peut modifier ou annuler une commande, après avoir contacté le client,
     * tant qu'elle n'est pas partie en livraison (interprétation).
     */
    public function isEditableByStaff(): bool
    {
        return in_array($this, [self::Pending, self::Accepted, self::Preparing], true);
    }

    /** Un avis peut être donné une fois la commande terminée. */
    public function allowsReview(): bool
    {
        return $this === self::Completed;
    }
}
