<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * Courriel prêt à l'envoi : version HTML et version texte (lisible par tous les clients),
 * avec une adresse de réponse facultative (« Répondre » écrit directement au visiteur).
 */
final class Message
{
    public function __construct(
        public readonly string $toAddress,
        public readonly string $toName,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly ?string $replyTo = null,
    ) {
    }
}
