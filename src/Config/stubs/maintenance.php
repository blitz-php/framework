<?php

use BlitzPHP\Contracts\Maintenance\MaintenanceModeInterface;
use BlitzPHP\Maintenance\Handlers\CacheHandler;
use BlitzPHP\Maintenance\Handlers\FileHandler;

/**
 * --------------------------------------------------------------------------
 * Configuration du mode maintenance
 * --------------------------------------------------------------------------
 *
 * Contrôle la manière dont BlitzPHP détermine si l'application est en
 * maintenance et comment les requêtes entrantes sont gérées.
 */
return [
    /**
     * --------------------------------------------------------------------------
     * Gestionnaire actif
     * --------------------------------------------------------------------------
     *
     * Pilotes pris en charge :
     * - `file`  : stocke l'état localement dans `storage/framework/down`.
     * - `cache` : stocke l'état dans le cache partagé (idéal multi-serveurs).
     *
     * @var string
     */
    'handler' => env('maintenance.handler', 'file'),

    /**
     * --------------------------------------------------------------------------
     * Chemin du fichier témoin (pilote `file`)
     * --------------------------------------------------------------------------
     *
     * @var string
     */
    'path' => FRAMEWORK_STORAGE_PATH . 'down',

    /**
     * --------------------------------------------------------------------------
     * Clé de cache (pilote `cache`)
     * --------------------------------------------------------------------------
     *
     * @var string
     */
    'cache_key' => 'blitz_framework_maintenance_mode',

    /**
     * --------------------------------------------------------------------------
     * URIs exclues du mode maintenance
     * --------------------------------------------------------------------------
     *
     * Les requêtes correspondant à ces motifs restent accessibles même lorsque
     * l'application est en maintenance (ex: `['/up', 'webhooks/*']`).
     *
     * @var list<string>
     */
    'except' => [],

    /**
     * --------------------------------------------------------------------------
     * Gestionnaires disponibles
     * --------------------------------------------------------------------------
     *
     * @var array<string, class-string<MaintenanceModeInterface>>
     */
    'valid_handlers' => [
        'file'  => FileHandler::class,
        'cache' => CacheHandler::class,
    ],
];
