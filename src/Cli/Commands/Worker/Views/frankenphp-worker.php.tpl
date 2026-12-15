<?php

/**
 * BlitzPHP - Point d'entrée du mode Worker FrankenPHP
 *
 * Ce fichier implémente le modèle worker FrankenPHP pour BlitzPHP.
 * Le framework démarre une seule fois puis traite de multiples requêtes HTTP
 * dans le même processus, réduisant fortement le temps d'initialisation.
 *
 * @see https://frankenphp.dev/docs/worker/
 */

use BlitzPHP\Container\Services;
use BlitzPHP\Debug\ExceptionManager;
use BlitzPHP\Initializer\Boot;

/*
 *---------------------------------------------------------------
 * VÉRIFICATION DE LA VERSION PHP
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.2';
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    http_response_code(503);
    exit("PHP {$minPhpVersion}+ requis. Version actuelle : " . PHP_VERSION);
}

/*
 *---------------------------------------------------------------
 * DÉFINITION DU RÉPERTOIRE COURANT
 *---------------------------------------------------------------
 */

if (! defined('WEBROOT')) {
    define('WEBROOT', __DIR__ . DIRECTORY_SEPARATOR);
}

if (getcwd() . DIRECTORY_SEPARATOR !== WEBROOT) {
    chdir(WEBROOT);
}

/*
 *---------------------------------------------------------------
 * DÉMARRAGE UNIQUE DE L'APPLICATION
 *---------------------------------------------------------------
 */

// Modifiez cette ligne si vous déplacez le dossier de votre application.
$paths_config_file = realpath(WEBROOT . '../app/Config/paths.php');
$paths             = require_once $paths_config_file;

$composer_dir  = strtr(rtrim($paths['composer'] ?? '', '/\\'), '/\\', DIRECTORY_SEPARATOR . DIRECTORY_SEPARATOR);
$autoload_file = $composer_dir . DIRECTORY_SEPARATOR . 'autoload.php';
if (! is_file($autoload_file)) {
    $autoload_file = dirname(WEBROOT) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
}

if (! is_file($autoload_file)) {
    http_response_code(503);
    echo 'Votre fichier autoload de Composer ne semble pas être défini correctement. ';
    echo 'Veuillez ouvrir le fichier "' . $paths_config_file . '" et corriger la clé "composer".';
    exit(3); // EXIT_CONFIG
}

define('VENDOR_PATH', realpath(pathinfo($autoload_file, PATHINFO_DIRNAME)) . DIRECTORY_SEPARATOR);
define('SYST_PATH', realpath(VENDOR_PATH . 'blitz-php/framework/src') . DIRECTORY_SEPARATOR);
define('BASE_URL', trim(dirname($_SERVER['SCRIPT_NAME'] ?? '', 2), '\\'));

require_once $autoload_file;
require_once SYST_PATH . 'Initializer' . DIRECTORY_SEPARATOR . 'Boot.php';

// Démarrage unique : charge l'autoloader, l'environnement, les helpers et le Dispatcher.
$app = Boot::worker($paths, $paths_config_file);

// Empêche l'arrêt du worker si le client ferme prématurément la connexion.
ignore_user_abort(true);

/** @var object{persistent_services: list<string>, reset_event_listeners: list<string>, force_garbage_collection: bool} $workerConfig */
$workerConfig = (object) config('worker');

/*
 *---------------------------------------------------------------
 * GESTIONNAIRE DE REQUÊTE
 *---------------------------------------------------------------
 */

$handler = static function () use ($app, $workerConfig): void {
    // Rétablit les connexions base de données si elles ont expiré.
    if (class_exists(\BlitzPHP\Database\Config\Services::class)) {
        \BlitzPHP\Database\Config\Services::reconnectForWorkerMode();
    }

    // Rétablit la connexion au cache si nécessaire.
    Services::reconnectCacheForWorkerMode();

    // Réinitialise l'état spécifique à la requête précédente.
    $app->resetForWorkerMode();

    try {
        $app->run();
    } catch (Throwable $e) {
        if (Services::has('defer')) {
            $status = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            Services::defer()->setLastStatusCode($status);
        }

        Services::singleton(ExceptionManager::class)->handleException($e);
    }

    if ($workerConfig->force_garbage_collection) {
        gc_collect_cycles();
    }
};

/*
 *---------------------------------------------------------------
 * BOUCLE DU WORKER
 *---------------------------------------------------------------
 */

while (frankenphp_handle_request($handler)) {
    // Exécute les callbacks différés (defer()) maintenant que la réponse a été envoyée au client.
    if (Services::has('defer')) {
        Services::defer()->invokeForLastStatus();
    }

    // Ferme la session si elle a été ouverte durant la requête.
    if (Services::has('session')) {
        Services::session()->close();
    }

    // Annule toute transaction base de données non validée.
    if (class_exists(\BlitzPHP\Database\Config\Services::class)) {
        \BlitzPHP\Database\Config\Services::cleanupForWorkerMode();
    }

    // Restaure les configurations éventuellement modifiées à la volée.
    if (Services::has('config')) {
        Services::config()->reset();
    }

    // Réinitialise tous les services non persistants (request, response, routes, context, session...).
    Services::resetForWorkerMode($workerConfig);

    // Nettoie les écouteurs d'événements dynamiques éventuels et les logs de performance.
    if (Services::has('event')) {
        Services::event()->cleanupForWorkerMode($workerConfig->reset_event_listeners ?? []);
    }

    // Réinitialise la barre de débogage si elle est active.
    if (defined('BLITZ_DEBUG') && BLITZ_DEBUG && Services::has('toolbar')) {
        Services::toolbar()->reset();
    }
}
