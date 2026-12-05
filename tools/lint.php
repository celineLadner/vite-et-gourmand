<?php
declare(strict_types=1);

/*
 * Vérifie la syntaxe de tous les fichiers PHP du projet (php -l).
 * Code de sortie 1 si au moins un fichier est invalide (bloque l'intégration continue).
 */

$root = dirname(__DIR__);
$errors = 0;
$checked = 0;

foreach (['src', 'public', 'tests', 'tools'] as $directory) {
    if (!is_dir("$root/$directory")) {
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $checked++;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            $errors++;
            echo implode(PHP_EOL, $output), PHP_EOL;
        }
        $output = [];
    }
}

echo "$checked fichier(s) PHP vérifié(s), $errors erreur(s)." . PHP_EOL;
exit($errors > 0 ? 1 : 0);
