<?php

use BlitzPHP\Debug\ExceptionManager;
use BlitzPHP\Router\Dispatcher;

/**
 * --------------------------------------------------------------------------
 * Configuration du mode Worker (FrankenPHP)
 * --------------------------------------------------------------------------
 *
 * Cette configuration contrôle le comportement de BlitzPHP lorsqu'il
 * s'exécute en mode worker persistant avec FrankenPHP.
 */
return [
    /**
     * --------------------------------------------------------------------------
     * Services persistants
     * --------------------------------------------------------------------------
     *
     * Liste des noms de services qui doivent persister entre les requêtes.
     * Ces services ne sont PAS réinitialisés entre deux requêtes HTTP.
     *
     * Les services absents de cette liste sont détruits à la fin de chaque
     * requête afin d'éviter toute fuite d'état d'un utilisateur à un autre.
     *
     * Services persistants recommandés :
     * - `autoloader`             : configuration d'autoloading PSR-4
     * - `locator`                : localisateur de fichiers du framework
     * - `container`              : conteneur d'injection de dépendances
     * - `config`                 : gestionnaire de configuration (réinitialisé via `reset()`)
     * - `event`                  : gestionnaire d'événements
     * - `cache`                  : service de cache (maintient la connexion Redis/Memcached)
     * - `lock`                   : gestionnaire de verrous atomiques
     * - `Dispatcher::class`      : instance principale du répartiteur (réinitialisée par `resetForWorkerMode()`)
     * - `ExceptionManager::class`: gestionnaire d'exceptions (réinitialisé par `resetForWorkerMode()`)
     *
     * @var list<string>
     */
    'persistent_services' => [
        'autoloader',
        'locator',
        'container',
        'config',
        'event',
        'cache',
        'lock',
        Dispatcher::class,
        ExceptionManager::class,
    ],

    /**
     * --------------------------------------------------------------------------
     * Écouteurs d'événements à réinitialiser
     * --------------------------------------------------------------------------
     *
     * Liste des noms d'événements dont les écouteurs doivent être supprimés
     * entre les requêtes. À utiliser uniquement si vous enregistrez des
     * écouteurs dynamiquement à l'intérieur d'un autre callback d'événement
     * plutôt qu'au chargement initial de l'application (`app/Listeners/`).
     *
     * @var list<string>
     */
    'reset_event_listeners' => [],

    /**
     * --------------------------------------------------------------------------
     * Forcer le ramasse-miettes (Garbage Collector)
     * --------------------------------------------------------------------------
     *
     * Indique s'il faut forcer l'exécution de `gc_collect_cycles()` après
     * chaque requête afin de limiter les fuites mémoire sur les références
     * circulaires, au prix d'un très léger coût CPU.
     *
     * @var bool
     */
    'force_garbage_collection' => true,
];
