<?php
declare(strict_types=1);

namespace App\Mail;

use App\Core\Env;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

/**
 * Envoi SMTP avec PHPMailer.
 * En développement, les courriels sont capturés par Mailpit (http://localhost:8025).
 */
final class SmtpMailer implements Mailer
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly string $encryption,
        private readonly string $fromAddress,
        private readonly string $fromName,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(
            Env::get('MAIL_HOST', '127.0.0.1'),
            (int) Env::get('MAIL_PORT', '1025'),
            Env::get('MAIL_USERNAME', ''),
            Env::get('MAIL_PASSWORD', ''),
            Env::get('MAIL_ENCRYPTION', ''),
            Env::require('MAIL_FROM_ADDRESS'),
            Env::get('MAIL_FROM_NAME', 'Vite & Gourmand'),
        );
    }

    public function send(Message $message): void
    {
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $this->host;
            $mail->Port = $this->port;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Timeout = 10;

            if ($this->username !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $this->username;
                $mail->Password = $this->password;
            }

            // tls = STARTTLS (port 587), ssl = SMTPS (port 465), vide = sans chiffrement (Mailpit en local)
            $mail->SMTPSecure = match ($this->encryption) {
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                default => '',
            };
            $mail->SMTPAutoTLS = $this->encryption !== '';

            $mail->setFrom($this->fromAddress, $this->fromName);
            $mail->addAddress($message->toAddress, $message->toName);
            if ($message->replyTo !== null) {
                $mail->addReplyTo($message->replyTo);
            }
            $mail->Subject = $message->subject;
            $mail->isHTML(true);
            $mail->Body = $message->html;
            $mail->AltBody = $message->text;

            $mail->send();
        } catch (MailerException $exception) {
            throw new RuntimeException('Échec de l\'envoi du courriel : ' . $mail->ErrorInfo, 0, $exception);
        }
    }
}
