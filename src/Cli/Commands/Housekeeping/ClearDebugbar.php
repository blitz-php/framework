<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Housekeeping;

use BlitzPHP\Cli\Console\Command;

/**
 * Vide les fichiers de la toolbar
 */
class ClearDebugbar extends Command
{
    protected string $group       = 'Housekeeping';
    protected string $name        = 'debugbar:clear';
    protected string $description = 'Efface tous les fichiers JSON de la debugbar.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        helper('filesystem');

        $path = clean_path(FRAMEWORK_STORAGE_PATH . 'debugbar');

        if (! delete_files(FRAMEWORK_STORAGE_PATH . 'debugbar', htdocs: true)) {
            $this->error(sprintf('Erreur lors de la suppression des fichiers de la debugbar dans "%s".', $path));

            return EXIT_ERROR;
        }

        $this->success(sprintf('Netoyage des fichiers JSON de la debugbar dans "%s".', $path));

        return EXIT_SUCCESS;
    }
}
