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
use Throwable;

/**
 * Compile et met en cache le conteneur d'injection de dépendances PHP-DI.
 */
final class ContainerCache extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $service     = 'Service de conteneur';
    protected string $name        = 'container:cache';
    protected string $description = 'Compile et met en cache le conteneur d\'injection de dépendances.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        try {
            $path = Container::compile();

            $this->eol()->badge()->successFull(sprintf(
                'Conteneur compilé avec succès dans "%s".',
                clean_path($path),
            ));

            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            $this->eol()->badge()->errorFull('Échec de la compilation du conteneur : ' . $e->getMessage());

            return EXIT_ERROR;
        }
    }
}
