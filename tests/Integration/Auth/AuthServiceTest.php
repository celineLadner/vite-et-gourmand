<?php
declare(strict_types=1);

namespace Tests\Integration\Auth;

use App\Auth\AuthService;
use App\Auth\LoginThrottle;
use App\Auth\Registration;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Mail\MailTemplates;
use App\Repository\UserRepository;
use Tests\Integration\DatabaseTestCase;
use Tests\Support\RecordingMailer;

final class AuthServiceTest extends DatabaseTestCase
{
    private const IP = '203.0.113.10';
    private const MARIE = 'marie.dupont@exemple.test';
    private const MARIE_PASSWORD = 'Client!Gourmand33';

    private RecordingMailer $mailer;
    private AuthService $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer();
        $this->auth = new AuthService($this->pdo, $this->mailer, new MailTemplates('http://localhost:8080'));
    }

    // --- Inscription -------------------------------------------------------

    public function testRegisterCreatesAUserAccountAndSendsAWelcomeEmail(): void
    {
        $userId = $this->auth->register($this->registration('lea.martin@exemple.test'));

        $row = $this->pdo->query("SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = $userId")->fetch();
        self::assertSame('user', $row['role'], 'L\'inscription publique crée toujours un compte « utilisateur ».');
        self::assertSame(1, (int) $row['is_active']);
        self::assertNotSame('Gourmand!2026', $row['password_hash']);
        self::assertTrue(password_verify('Gourmand!2026', $row['password_hash']));

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('lea.martin@exemple.test', $this->mailer->sent[0]->toAddress);
        self::assertSame('Bienvenue chez Vite & Gourmand', $this->mailer->sent[0]->subject);
    }

    public function testRegisterRefusesAnEmailAlreadyInUse(): void
    {
        $this->expectException(ValidationException::class);

        $this->auth->register($this->registration('MARIE.DUPONT@exemple.test'));
    }

    // --- Connexion ---------------------------------------------------------

    public function testLoginWithValidCredentialsReturnsTheUserId(): void
    {
        self::assertSame(3, $this->auth->login(' Marie.Dupont@Exemple.test ', self::MARIE_PASSWORD, self::IP));
    }

    public function testLoginWorksForEveryRole(): void
    {
        self::assertSame(1, $this->auth->login('jose@vite-gourmand.test', 'Admin!Gourmand33', self::IP));
        self::assertSame(2, $this->auth->login('julie@vite-gourmand.test', 'Employe!Gourmand33', self::IP));
    }

    public function testWrongPasswordUnknownEmailAndDisabledAccountGetTheSameError(): void
    {
        $messages = [];
        foreach ([
            [self::MARIE, 'Mauvais!Passe1'],
            ['inconnu@exemple.test', self::MARIE_PASSWORD],
            ['paul@vite-gourmand.test', 'Employe!Gourmand33'],   // compte désactivé
        ] as [$email, $password]) {
            try {
                $this->auth->login($email, $password, self::IP);
                self::fail("La connexion de $email aurait dû échouer.");
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->status);
                $messages[] = $exception->getMessage();
            }
        }

        self::assertCount(1, array_unique($messages), 'Le message ne doit pas révéler si le compte existe.');
    }

    public function testLoginIsBlockedAfterFiveFailures(): void
    {
        for ($i = 0; $i < LoginThrottle::MAX_PER_EMAIL; $i++) {
            try {
                $this->auth->login(self::MARIE, 'Mauvais!Passe1', self::IP);
            } catch (HttpException) {
            }
        }

        try {
            $this->auth->login(self::MARIE, self::MARIE_PASSWORD, self::IP);
            self::fail('La 6e tentative aurait dû être bloquée, même avec le bon mot de passe.');
        } catch (HttpException $exception) {
            self::assertSame(429, $exception->status);
        }
    }

    public function testOldFailuresDoNotBlockTheAccount(): void
    {
        $this->pdo->exec(
            "INSERT INTO login_attempts (email, ip_address, attempted_at)
             SELECT 'marie.dupont@exemple.test', '203.0.113.10', NOW() - INTERVAL 20 MINUTE FROM roles CROSS JOIN roles r2"
        );

        self::assertSame(3, $this->auth->login(self::MARIE, self::MARIE_PASSWORD, self::IP));
    }

    public function testSuccessfulLoginClearsPreviousFailures(): void
    {
        try {
            $this->auth->login(self::MARIE, 'Mauvais!Passe1', self::IP);
        } catch (HttpException) {
        }
        $this->auth->login(self::MARIE, self::MARIE_PASSWORD, self::IP);

        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM login_attempts WHERE email = 'marie.dupont@exemple.test'")->fetchColumn());
    }

    // --- Mot de passe oublié -----------------------------------------------

    public function testPasswordResetRequestStoresOnlyAHashAndEmailsTheLink(): void
    {
        $this->auth->requestPasswordReset(self::MARIE);

        self::assertCount(1, $this->mailer->sent);
        $token = $this->tokenFromLastEmail();
        $stored = $this->pdo->query('SELECT token_hash FROM password_resets WHERE user_id = 3')->fetchColumn();
        self::assertSame(hash('sha256', $token), $stored, 'Seule l\'empreinte du jeton est enregistrée.');
        self::assertTrue($this->auth->isResetTokenValid($token));
    }

    public function testUnknownOrDisabledEmailsReceiveNothing(): void
    {
        $this->auth->requestPasswordReset('inconnu@exemple.test');
        $this->auth->requestPasswordReset('paul@vite-gourmand.test');

        self::assertCount(0, $this->mailer->sent);
    }

    public function testResetRequestsAreLimitedToThreePerHour(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->requestPasswordReset(self::MARIE);
        }

        self::assertCount(3, $this->mailer->sent);
    }

    public function testResetPasswordChangesThePasswordAndInvalidatesTheLink(): void
    {
        $this->auth->requestPasswordReset(self::MARIE);
        $token = $this->tokenFromLastEmail();

        $this->auth->resetPassword($token, 'Nouveau!Passe2026');

        self::assertSame(3, $this->auth->login(self::MARIE, 'Nouveau!Passe2026', self::IP));
        self::assertFalse($this->auth->isResetTokenValid($token), 'Un lien ne sert qu\'une seule fois.');

        $this->expectException(HttpException::class);
        $this->auth->resetPassword($token, 'Encore!Autre2026');
    }

    public function testExpiredLinkIsRefused(): void
    {
        $token = str_repeat('c', 64);
        $statement = $this->pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (3, :hash, NOW() - INTERVAL 1 MINUTE)');
        $statement->execute(['hash' => hash('sha256', $token)]);

        self::assertFalse($this->auth->isResetTokenValid($token));
        $this->expectException(HttpException::class);
        $this->auth->resetPassword($token, 'Nouveau!Passe2026');
    }

    public function testResetPasswordEnforcesThePasswordPolicy(): void
    {
        $this->auth->requestPasswordReset(self::MARIE);

        $this->expectException(ValidationException::class);
        $this->auth->resetPassword($this->tokenFromLastEmail(), 'faible');
    }

    // --- Profil ------------------------------------------------------------

    public function testProfileSentToTheBrowserNeverContainsThePasswordHash(): void
    {
        $users = new UserRepository($this->pdo);

        $profile = $users->findActiveProfile(3);
        self::assertSame('user', $profile['role']);
        self::assertArrayNotHasKey('password_hash', $profile);
        self::assertArrayNotHasKey('passwordHash', $profile);
        self::assertNull($users->findActiveProfile(5), 'Un compte désactivé n\'a plus de session valide.');
    }

    private function registration(string $email): Registration
    {
        return Registration::fromArray([
            'firstName' => 'Léa',
            'lastName' => 'Martin',
            'email' => $email,
            'phone' => '0611223344',
            'address' => '1 cours de l\'Intendance',
            'postalCode' => '33000',
            'city' => 'Bordeaux',
            'password' => 'Gourmand!2026',
        ]);
    }

    private function tokenFromLastEmail(): string
    {
        $message = end($this->mailer->sent);
        self::assertNotFalse($message);
        self::assertSame(1, preg_match('#reinitialiser-mot-de-passe/([a-f0-9]{64})#', $message->text, $matches));

        return $matches[1];
    }
}
