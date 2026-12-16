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
use BlitzPHP\Config\Config;
use BlitzPHP\Container\Services;

/**
 * Supprime le fichier de cache compilé de la configuration.
 */
class ConfigClear extends Command
{
    protected string $group       = 'Configuration';
    protected string $service     = 'Service de configuration';
    protected string $name        = 'config:clear';
    protected string $description = 'Supprime le fichier de cache de la configuration.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $cleared = Config::clearCache();

        Config::resetState();
        Services::resetSingle('config');

        if ($cleared) {
            $this->eol()->badge()->successFull('Le cache de configuration a été supprimé avec succès.');
        } else {
            $this->eol()->badge()->infoFull('Aucun cache de configuration à supprimer.');
        }

        return EXIT_SUCCESS;
    }
}
