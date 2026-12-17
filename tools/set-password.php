<?php
declare(strict_types=1);

/*
 * Change le mot de passe d'un compte, en ligne de commande uniquement (SSH sur le serveur).
 * Sert à remplacer, en production, les mots de passe de démonstration publiés dans le README.
 *
 *   php tools/set-password.php jose@vite-gourmand.test
 *
 * Le mot de passe est saisi deux fois, sans s'afficher : il n'apparaît ni dans
 * l'historique du terminal, ni dans le dépôt Git. Il doit respecter la politique du site.
 */

use App\Auth\PasswordPolicy;
use App\Core\Database;
use App\Validation\Rules;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

/** Saisie sans écho à l'écran (terminal Linux ou macOS). */
function askHidden(string $prompt): string
{
    echo $prompt;
    $hasTerminal = stream_isatty(STDIN);
    if ($hasTerminal) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($hasTerminal) {
        shell_exec('stty echo');
    }
    echo PHP_EOL;

    return $value;
}

$email = Rules::normalizeEmail($argv[1] ?? '');
if (!Rules::isValidEmail($email)) {
    fwrite(STDERR, "Usage : php tools/set-password.php <adresse e-mail du compte>\n");
    exit(1);
}

$pdo = Database::connection();
$statement = $pdo->prepare('SELECT u.id, u.first_name, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = :email');
$statement->execute(['email' => $email]);
$user = $statement->fetch();
if ($user === false) {
    fwrite(STDERR, "Aucun compte n'utilise l'adresse $email.\n");
    exit(1);
}

echo sprintf("Compte : %s (%s)\n", $user['first_name'], $user['role']);
$password = askHidden('Nouveau mot de passe : ');
$error = PasswordPolicy::check($password);
if ($error !== null) {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}
if (askHidden('Confirmation : ') !== $password) {
    fwrite(STDERR, "Les deux saisies sont différentes : rien n'a été modifié.\n");
    exit(1);
}

$pdo->beginTransaction();
$pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
    ->execute(['hash' => PasswordPolicy::hash($password), 'id' => $user['id']]);
// Les liens de réinitialisation déjà envoyés ne doivent plus fonctionner
$pdo->prepare('DELETE FROM password_resets WHERE user_id = :id')->execute(['id' => $user['id']]);
$pdo->commit();

echo "Mot de passe modifié.\n";
