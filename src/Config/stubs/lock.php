<?php

use BlitzPHP\Lock\Handlers\ArrayHandler;
use BlitzPHP\Lock\Handlers\FileHandler;
use BlitzPHP\Lock\Handlers\MemcachedHandler;
use BlitzPHP\Lock\Handlers\NullHandler;
use BlitzPHP\Lock\Handlers\RedisHandler;

/**
 * --------------------------------------------------------------------------
 * Configuration du gestionnaire de verrous atomiques
 * --------------------------------------------------------------------------
 *
 * Ce fichier permet de définir comment votre application gère les verrous
 * distribués et la limitation de concurrence (`lock()`, `withoutOverlapping()`, `funnel()`).
 */
return [
    /**
     * --------------------------------------------------------------------------
     * Gestionnaire principal
     * --------------------------------------------------------------------------
     *
     * Le nom du gestionnaire de verrous à utiliser par défaut (`file`, `redis`,
     * `memcached`, `array`, `null`). En production multi-serveurs, privilégiez
     * un gestionnaire centralisé comme `redis` ou `memcached`.
     *
     * @var string
     */
    'handler' => env('lock.handler', 'file'),

    /**
     * --------------------------------------------------------------------------
     * Gestionnaire de secours
     * --------------------------------------------------------------------------
     *
     * Le gestionnaire utilisé si le gestionnaire principal ne parvient pas à s'initialiser.
     *
     * @var string
     */
    'fallback_handler' => 'null',

    /**
     * --------------------------------------------------------------------------
     * Préfixe des clés de verrou
     * --------------------------------------------------------------------------
     *
     * Cette chaîne est ajoutée à tous les noms de verrous afin d'éviter les
     * collisions si plusieurs applications partagent le même serveur Redis ou Memcached.
     *
     * @var string
     */
    'prefix' => env('lock.prefix', config('app.name', 'blitz_app') . '_lock_'),

    /**
     * --------------------------------------------------------------------------
     * Durée de vie par défaut (en secondes)
     * --------------------------------------------------------------------------
     *
     * Durée utilisée lors de la prolongation (`refresh()`) si aucun TTL explicite
     * n'est fourni, ou comme valeur de référence pour les gestionnaires de verrous.
     *
     * @var int
     */
    'ttl' => env('lock.ttl', 5 * MINUTE),

    /**
     * --------------------------------------------------------------------------
     * Paramètres du gestionnaire 'file'
     * --------------------------------------------------------------------------
     *
     * Dossier de stockage des fichiers `.lock` (monoserveur uniquement).
     *
     * @var array<string, int|string>
     */
    'file' => [
        'path' => storage_path('framework/locks'),
        'mode' => 0640,
    ],

    /**
     * --------------------------------------------------------------------------
     * Paramètres du gestionnaire 'memcached'
     * --------------------------------------------------------------------------
     *
     * @var array<string, mixed>
     */
    'memcached' => [
        'host'       => env('memcached.host', '127.0.0.1'),
        'port'       => (int) env('memcached.port', 11211),
        'servers'    => [],
        'persistent' => false,
    ],

    /**
     * --------------------------------------------------------------------------
     * Paramètres du gestionnaire 'redis'
     * --------------------------------------------------------------------------
     *
     * @var array<string, mixed>
     */
    'redis' => [
        'host'        => env('redis.host', '127.0.0.1'),
        'password'    => env('redis.password', false),
        'port'        => (int) env('redis.port', 6379),
        'timeout'     => 0,
        'readTimeout' => 0,
        'database'    => (int) env('redis.database', 0),
        'persistent'  => true,
        'nodes'       => [],
        'clusterName' => null,
        'failover'    => null,
        'tls'         => false,
    ],

    /**
     * --------------------------------------------------------------------------
     * Gestionnaires de verrous disponibles
     * --------------------------------------------------------------------------
     *
     * Association entre les noms de pilotes et les classes implémentant
     * `BlitzPHP\Contracts\Lock\LockHandlerInterface`.
     *
     * @var array<string, class-string>
     */
    'valid_handlers' => [
        'array'     => ArrayHandler::class,
        'file'      => FileHandler::class,
        'memcached' => MemcachedHandler::class,
        'null'      => NullHandler::class,
        'redis'     => RedisHandler::class,
    ],
];
