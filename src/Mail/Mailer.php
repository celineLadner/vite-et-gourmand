<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * Envoi de courriels. L'interface permet de remplacer l'envoi réel
 * par un enregistreur dans les tests automatisés.
 */
interface Mailer
{
    /** @throws \RuntimeException si l'envoi échoue */
    public function send(Message $message): void;
}
