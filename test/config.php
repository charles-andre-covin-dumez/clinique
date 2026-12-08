<?php
date_default_timezone_set('Europe/Paris');

if (!is_file(__DIR__ . '/config.local.php')) {
    exit('config.local.php manquant : copier config.local.example.php et le remplir.');
}
require __DIR__ . '/config.local.php';

defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3307);
defined('DB_NAME') || define('DB_NAME', 'clinique');

defined('MODE_TEST') || define('MODE_TEST', true);

defined('APERCU_SANS_CONNEXION') || define('APERCU_SANS_CONNEXION', false);
defined('APERCU_COMPTE') || define('APERCU_COMPTE', 'j.martin');

