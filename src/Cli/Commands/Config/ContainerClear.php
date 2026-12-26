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
use BlitzPHP\Container\Container;

/**
 * Supprime le fichier compilé et le cache APCu du conteneur PHP-DI.
 */
final class ContainerClear extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $service     = 'Service de conteneur';
    protected string $name        = 'container:clear';
    protected string $description = 'Supprime le cache compilé du conteneur d\'injection de dépendances.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $cleared = Container::clearCache();

        if ($cleared) {
            $this->eol()->badge()->successFull('Le cache du conteneur a été supprimé avec succès.');
        } else {
            $this->eol()->badge()->infoFull('Aucun cache de conteneur à supprimer.');
        }

        return EXIT_SUCCESS;
    }
}
