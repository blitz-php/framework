<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Maintenance;

use BlitzPHP\Cli\Console\Command;
use Throwable;

/**
 * Sort l'application du mode maintenance.
 */
class Up extends Command
{
    /**
     * {@inheritDoc}
     */
    protected string $group = 'BlitzPHP';

    /**
     * {@inheritDoc}
     */
    protected string $service = 'Mode Maintenance';

    /**
     * {@inheritDoc}
     */
    protected string $name = 'up';

    /**
     * {@inheritDoc}
     */
    protected string $description = "Sort l'application du mode maintenance.";

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        try {
            $maintenance = service('maintenance');

            if (! $maintenance->active()) {
                $this->warn("L'application n'est pas en mode maintenance.")->eol();

                return EXIT_SUCCESS;
            }

            $maintenance->deactivate();

            $this->ok("L'application est de nouveau en ligne.")->eol();
        } catch (Throwable $e) {
            $this->error("Impossible de désactiver le mode maintenance : {$e->getMessage()}")->eol();

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
