<?php
declare(strict_types=1);

/*
 * Point d'entrée commun à tous les scripts PHP publics :
 * chargement automatique des classes (Composer) et de la configuration.
 */

use App\Core\Env;

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/vendor/autoload.php';

Env::load(APP_ROOT . '/.env');
date_default_timezone_set('Europe/Paris');

// En production, les erreurs sont écrites dans le journal du serveur, jamais affichées aux visiteurs
if (Env::get('APP_ENV', 'development') === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
}
