<?php
declare(strict_types=1);

namespace Tests\Integration\Admin;

use App\Admin\EmployeeAccounts;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\MailTemplates;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\RecordingMailer;

final class EmployeeAccountsTest extends DatabaseTestCase
{
    private const PASSWORD = 'Cuisine!Bordeaux33';

    private RecordingMailer $mailer;
    private EmployeeAccounts $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer();
        $this->accounts = new EmployeeAccounts($this->pdo, $this->mailer, new MailTemplates('http://localhost:8080'));
    }

    private function data(array $overrides = []): array
    {
        return $overrides + ['firstName' => 'Léa', 'lastName' => 'Moreau', 'email' => ' Lea.Moreau@Vite-Gourmand.test ', 'password' => self::PASSWORD];
    }

    public function testListContainsOnlyEmployeesActiveFirst(): void
    {
        $employees = $this->accounts->list();

        self::assertSame(['julie@vite-gourmand.test', 'paul@vite-gourmand.test'], array_column($employees, 'email'));
        self::assertSame([true, false], array_column($employees, 'isActive'));
    }

    public function testEmployeeAccountIsCreatedWithTheEmployeeRoleOnly(): void
    {
        $id = $this->accounts->create($this->data(['role' => 'admin']));

        $user = $this->pdo->query("SELECT u.email, u.is_active, u.password_hash, r.code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = $id")->fetch();
        self::assertSame('lea.moreau@vite-gourmand.test', $user['email']);
        self::assertSame('employee', $user['code'], 'Impossible de créer un administrateur depuis l\'application.');
        self::assertSame(1, (int) $user['is_active']);
        self::assertTrue(password_verify(self::PASSWORD, $user['password_hash']));
    }

    public function testWelcomeEmailNeverContainsThePassword(): void
    {
        $this->accounts->create($this->data());

        self::assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        self::assertSame('lea.moreau@vite-gourmand.test', $mail->toAddress);
        self::assertStringContainsString('rapprochez-vous de l\'administrateur', $mail->text);
        self::assertStringNotContainsString(self::PASSWORD, $mail->text);
        self::assertStringNotContainsString(self::PASSWORD, $mail->html);
    }

    public function testInvalidAccountIsRefused(): void
    {
        try {
            $this->accounts->create(['firstName' => '', 'lastName' => 'M0reau', 'email' => 'julie@vite-gourmand.test', 'password' => 'faible']);
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['firstName', 'lastName', 'email', 'password'], array_keys($exception->errors));
            self::assertStringContainsString('déjà utilisée', $exception->errors['email']);
        }
        self::assertSame([], $this->mailer->sent);
    }

    public function testEmployeeCanBeDisabledAndEnabledAgain(): void
    {
        $this->pdo->exec("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (2, REPEAT('a', 64), NOW() + INTERVAL 1 HOUR)");

        $this->accounts->setActive(2, false);

        self::assertSame(0, (int) $this->pdo->query('SELECT is_active FROM users WHERE id = 2')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM password_resets WHERE user_id = 2')->fetchColumn());

        $this->accounts->setActive(2, true);
        self::assertSame(1, (int) $this->pdo->query('SELECT is_active FROM users WHERE id = 2')->fetchColumn());
    }

    public function testAdministratorAndCustomerAccountsCannotBeDisabledHere(): void
    {
        foreach ([1, 3, 999] as $id) {
            try {
                $this->accounts->setActive($id, false);
                self::fail("HttpException 404 attendue pour le compte $id.");
            } catch (HttpException $exception) {
                self::assertSame(404, $exception->status);
            }
        }
        self::assertSame(1, (int) $this->pdo->query('SELECT is_active FROM users WHERE id = 1')->fetchColumn());
    }
}
