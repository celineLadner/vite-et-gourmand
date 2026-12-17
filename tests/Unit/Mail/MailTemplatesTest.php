<?php
declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Mail\MailTemplates;
use PHPUnit\Framework\TestCase;

final class MailTemplatesTest extends TestCase
{
    private const USER = ['email' => 'marie@exemple.test', 'firstName' => 'Marie', 'lastName' => 'Dupont'];

    public function testWelcomeMessageIsAddressedToTheNewUser(): void
    {
        $message = (new MailTemplates('http://localhost:8080/'))->welcome(self::USER);

        self::assertSame('marie@exemple.test', $message->toAddress);
        self::assertSame('Marie Dupont', $message->toName);
        self::assertStringContainsString('Bonjour Marie', $message->text);
        self::assertStringContainsString('http://localhost:8080/#/menus', $message->html);
    }

    public function testPasswordResetContainsTheLinkWithTheToken(): void
    {
        $token = str_repeat('ab', 32);
        $message = (new MailTemplates('https://vite-gourmand.example'))->passwordReset(self::USER, $token, 60);

        self::assertStringContainsString("https://vite-gourmand.example/#/reinitialiser-mot-de-passe/$token", $message->text);
        self::assertStringContainsString('60 minutes', $message->text);
    }

    public function testUserDataIsEscapedInHtml(): void
    {
        $message = (new MailTemplates('http://localhost'))->welcome(['firstName' => '<b>Marie</b>'] + self::USER);

        self::assertStringNotContainsString('<b>Marie</b>', $message->html);
        self::assertStringContainsString('&lt;b&gt;Marie&lt;/b&gt;', $message->html);
    }

    public function testEveryEmailStatesThatTheSiteIsADemonstration(): void
    {
        $templates = new MailTemplates('http://localhost');

        foreach ([$templates->welcome(self::USER), $templates->passwordReset(self::USER, str_repeat('ab', 32), 60)] as $message) {
            self::assertStringContainsString('Site de démonstration', $message->text);
            self::assertStringContainsString('Site de démonstration', $message->html);
        }
    }
}
