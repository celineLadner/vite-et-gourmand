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

    /** Un avis peut être donné une fois la commande terminée. */
    public function allowsReview(): bool
    {
        return $this === self::Completed;
    }
}
