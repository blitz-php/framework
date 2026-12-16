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

use BlitzPHP\Autoloader\LocatorCached;
use BlitzPHP\Cache\Handlers\FileVarExportHandler;
use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Config\Config;
use BlitzPHP\Publisher\Publisher;
use RuntimeException;

/**
 * Optimisation pour la production.
 */
final class Optimize extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'optimize';
    protected string $description = 'Optimise l\'application pour la production.';
    protected string $service     = 'Service de configuration';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        try {
            $this->enableCaching();
            $this->clearCache();
            $this->call('config:cache');
            $this->removeDevPackages();

            return EXIT_SUCCESS;
        } catch (RuntimeException) {
            $this->fail('La commande "klinge optimize" a échouée.')->eol();

            return EXIT_ERROR;
        }
    }

    private function clearCache(): void
    {
        $locator = service('locator');

        if (! $locator instanceof LocatorCached) {
            $locator = new LocatorCached($locator, new FileVarExportHandler(FRAMEWORK_STORAGE_PATH . 'cache'));
        }

        $locator->deleteCache();

        $this->ok('Suppression de FileLocatorCache.')->eol();

        Config::clearCache();
        $this->removeFile(FRAMEWORK_STORAGE_PATH . 'cache/FactoriesCache_config');
    }

    private function removeFile(string $cache): void
    {
        if (! is_file($cache)) {
            return;
        }

        if (unlink($cache)) {
            $this->ok(sprintf('"%s" supprimé.', clean_path($cache)))->eol();

            return;
        }

        $this->fail(sprintf('Erreur lors de la suppression du fichier "%s"', clean_path($cache)));

        throw new RuntimeException(__METHOD__);
    }

    private function enableCaching(): void
    {
        $publisher = new Publisher(APP_PATH, APP_PATH);

        $config = APP_PATH . 'Config/optimize.php';

        $result = $publisher->replace(
            $config,
            [
                "'config_cache_enabled' => false,"  => "'config_cache_enabled' => true,",
                "'locator_cache_enabled' => false," => "'locator_cache_enabled' => true,",
            ],
        );

        if ($result) {
            $this->ok(
                'Les options Config Caching et FileLocator Caching sont activées dans "app/Config/optimize.php".',
            )->eol();

            return;
        }

        $this->fail('Erreur dans la mise à jour du fichier: ' . clean_path($config))->eol();

        throw new RuntimeException(__METHOD__);
    }

    private function removeDevPackages(): void
    {
        if (! defined('VENDOR_PATH')) {
            return;
        }

        chdir(ROOTPATH);
        passthru('composer install --no-dev', $status);

        if ($status === 0) {
            $this->ok('Suppression des paquets de développement Composer.')->eol();

            return;
        }

        $this->fail('Erreur lors de la suppression des paquets de développement Composer.')->eol();

        throw new RuntimeException(__METHOD__);
    }
}
