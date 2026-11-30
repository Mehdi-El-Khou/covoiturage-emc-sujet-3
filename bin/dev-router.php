<?php

/*
 * Routeur pour le serveur web intégré de PHP (développement uniquement).
 *
 *   php -S 127.0.0.1:8000 -t public bin/dev-router.php
 *
 * Sans ce routeur, "php -S" cherche les URL finissant par .css ou .js sur le
 * disque et répond 404 : les fichiers d'AssetMapper (/assets/...) sont servis
 * par Symfony en développement et n'existent pas dans public/.
 */

$publicDir = dirname(__DIR__).'/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ('/' !== $path && is_file($publicDir.$path)) {
    return false; // fichier réellement présent dans public/ : servi tel quel
}

$_SERVER['SCRIPT_FILENAME'] = $publicDir.'/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $publicDir.'/index.php';
