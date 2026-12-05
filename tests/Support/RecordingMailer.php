<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Mail\Mailer;
use App\Mail\Message;

/**
 * Remplace l'envoi SMTP dans les tests : les courriels sont seulement mémorisés.
 */
final class RecordingMailer implements Mailer
{
    /** @var list<Message> */
    public array $sent = [];

    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }
}
