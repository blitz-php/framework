<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Config;

use BlitzPHP\Autoloader\Locator;
use BlitzPHP\Autoloader\LocatorCached;
use BlitzPHP\Cache\Handlers\FileVarExportHandler;
use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Container\Services;

/**
 * Met en cache les éléments du framework pour des performances optimales en production.
 */
final class Optimize extends Command
{
    use InteractsWithOptimization;

    protected string $group       = 'BlitzPHP';
    protected string $name        = 'optimize';
    protected string $description = 'Met en cache les éléments du framework pour optimiser la production.';
    protected string $service     = 'Service de configuration';
    protected array $options      = [
        '--except' => ['Les tâches d\'optimisation à ignorer (séparées par des virgules, ex: config,container,locator).'],
    ];

    /**
     * Tâches d'optimisation personnalisées enregistrées par les providers.
     *
     * @var array<string, callable|string>
     */
    private static array $customTasks = [];

    /**
     * Enregistre une tâche d'optimisation personnalisée.
     */
    public static function registerTask(string $key, callable|string $task): void
    {
        self::$customTasks[$key] = $task;
    }

    /**
     * Réinitialise les tâches personnalisées enregistrées (utile pour les tests).
     */
    public static function flushCustomTasks(): void
    {
        self::$customTasks = [];
    }

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $excluded = $this->parseExcludedTasks();
        if (! $this->isTaskExcluded('locator', 'locator', $excluded)) {
            Services::clearLocatorCache();
        }

        $tasks = [
            'config'    => 'config:cache',
            'container' => 'container:cache',
            'locator'   => fn (): bool|string => $this->warmLocatorCache(),
        ];

        foreach (self::$customTasks as $key => $task) {
            $tasks[$key] = $task;
        }

        return $this->runOptimizationTasks('Mise en cache des éléments du framework.', $tasks);
    }

    /**
     * Nettoie puis pré-chauffe le cache du localisateur si `optimize.locator_cache_enabled` est actif.
     */
    private function warmLocatorCache(): bool|string
    {
        Services::clearLocatorCache();

        if (true !== config('optimize.locator_cache_enabled', false)) {
            return 'skipped';
        }

        $cachedLocator = new LocatorCached(
            new Locator(service('autoloader')),
            new FileVarExportHandler(FRAMEWORK_STORAGE_PATH . 'cache'),
        );

        $cachedLocator->search('Config/Providers');
        $cachedLocator->listFiles('Providers/');
        $cachedLocator->listFiles('Listeners');
        $cachedLocator->listFiles('Events');
        $cachedLocator->listFiles('Commands/');
        $cachedLocator->listFiles('Cli/Commands/');

        // Déclenche __destruct() immédiatement pour persister FileLocatorCache
        unset($cachedLocator);

        return true;
    }
}
