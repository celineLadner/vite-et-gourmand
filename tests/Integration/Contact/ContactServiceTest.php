<?php
declare(strict_types=1);

namespace Tests\Integration\Contact;

use App\Contact\ContactService;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\MailTemplates;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\RecordingMailer;

final class ContactServiceTest extends DatabaseTestCase
{
    private const IP = '203.0.113.7';
    private const COMPANY = 'contact@vite-gourmand.test';

    private RecordingMailer $mailer;
    private ContactService $contact;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer();
        $this->contact = new ContactService($this->pdo, $this->mailer, new MailTemplates('http://localhost:8080'), self::COMPANY);
    }

    private function data(array $overrides = []): array
    {
        return $overrides + [
            'email' => ' Claire.Petit@Exemple.test ',
            'title' => '  Mariage   en juin ',
            'message' => "Bonjour,\r\n\r\nProposez-vous des menus pour 80 personnes ?\r\nMerci.",
        ];
    }

    /** @return list<array<string, mixed>> */
    private function storedMessages(): array
    {
        $statement = $this->pdo->prepare('SELECT email, title, message, ip_address FROM contact_messages WHERE ip_address = :ip ORDER BY id');
        $statement->execute(['ip' => self::IP]);

        return $statement->fetchAll();
    }

    public function testMessageIsMailedToTheCompanyAndStored(): void
    {
        $this->contact->send($this->data(), self::IP);

        self::assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        self::assertSame(self::COMPANY, $mail->toAddress);
        self::assertSame('Contact : Mariage en juin', $mail->subject);
        self::assertSame('claire.petit@exemple.test', $mail->replyTo, 'Répondre écrit directement au visiteur.');
        self::assertStringContainsString("Proposez-vous des menus pour 80 personnes ?\nMerci.", $mail->text);

        self::assertSame([[
            'email' => 'claire.petit@exemple.test',
            'title' => 'Mariage en juin',
            'message' => "Bonjour,\n\nProposez-vous des menus pour 80 personnes ?\nMerci.",
            'ip_address' => self::IP,
        ]], $this->storedMessages());
    }

    public function testMessageIsEscapedInTheHtmlMail(): void
    {
        $this->contact->send($this->data(['message' => "<script>alert('x')</script> merci de me rappeler"]), self::IP);

        $html = $this->mailer->sent[0]->html;
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testInvalidFieldsAreReported(): void
    {
        try {
            $this->contact->send(['email' => 'pas-un-email', 'title' => 'Bof', 'message' => str_repeat('a', 2001)], self::IP);
            self::fail('Une ValidationException était attendue.');
        } catch (ValidationException $exception) {
            self::assertSame([
                'email' => 'L\'adresse e-mail n\'est pas valide.',
                'title' => 'Le titre doit contenir au moins 5 caractères.',
                'message' => 'Votre message ne doit pas dépasser 2000 caractères.',
            ], $exception->errors);
        }

        self::assertSame([], $this->mailer->sent);
        self::assertSame([], $this->storedMessages());
    }

    public function testEmptyFormListsEveryRequiredField(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->contact->send([], self::IP);
        } catch (ValidationException $exception) {
            self::assertSame(['email', 'title', 'message'], array_keys($exception->errors));
            throw $exception;
        }
    }

    public function testRobotFillingTheHoneypotIsSilentlyIgnored(): void
    {
        $this->contact->send($this->data([ContactService::HONEYPOT_FIELD => 'https://spam.example']), self::IP);

        self::assertSame([], $this->mailer->sent);
        self::assertSame([], $this->storedMessages());
    }

    public function testMessagesAreLimitedPerIpAndPerHour(): void
    {
        for ($i = 0; $i < ContactService::MAX_MESSAGES_PER_HOUR; $i++) {
            $this->contact->send($this->data(), self::IP);
        }

        try {
            $this->contact->send($this->data(), self::IP);
            self::fail('Une HttpException 429 était attendue.');
        } catch (HttpException $exception) {
            self::assertSame(429, $exception->status);
        }

        // Une autre adresse IP n'est pas concernée
        $this->contact->send($this->data(), '198.51.100.20');
        self::assertCount(ContactService::MAX_MESSAGES_PER_HOUR + 1, $this->mailer->sent);
    }

    public function testNothingIsStoredWhenTheMailCannotBeSent(): void
    {
        $this->mailer->fail = true;

        try {
            $this->contact->send($this->data(), self::IP);
            self::fail('Une HttpException 503 était attendue.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->status);
        }

        self::assertSame([], $this->storedMessages());
    }
}
