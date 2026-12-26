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

use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Container\Services;

/**
 * Supprime tous les fichiers de cache d'optimisation du framework.
 */
final class OptimizeClear extends Command
{
    use InteractsWithOptimization;

    protected string $group       = 'BlitzPHP';
    protected string $name        = 'optimize:clear';
    protected string $description = 'Supprime tous les fichiers de cache d\'optimisation du framework.';
    protected string $service     = 'Service de configuration';
    protected array $options      = [
        '--except' => ['Les tâches de nettoyage à ignorer (séparées par des virgules, ex: config,container,views,cache,locator).'],
    ];

    /**
     * Tâches de nettoyage personnalisées enregistrées par les providers.
     *
     * @var array<string, callable|string>
     */
    private static array $customTasks = [];

    /**
     * Enregistre une tâche de nettoyage personnalisée.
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
        $tasks = [
            'config'    => 'config:clear',
            'container' => 'container:clear',
            'views'     => 'view:clear',
            'cache'     => 'cache:clear',
        ];

        foreach (self::$customTasks as $key => $task) {
            $tasks[$key] = $task;
        }

        // Exécuté en dernier pour garantir qu'aucune sous-commande n'a recréé FileLocatorCache
        $tasks['locator'] = static function (): bool {
            Services::clearLocatorCache();

            return true;
        };

        return $this->runOptimizationTasks('Suppression des fichiers de cache d\'optimisation.', $tasks);
    }
}
