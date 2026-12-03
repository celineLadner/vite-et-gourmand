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
