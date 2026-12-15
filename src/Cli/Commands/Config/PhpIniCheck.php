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
use BlitzPHP\Security\CheckPhpIni;

/**
 * Vérifie les valeurs de php.ini.
 */
final class PhpIniCheck extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'phpini:check';
    protected string $description = 'Vérifiez les valeurs de votre php.ini dans l\'environnement de production.';
    protected string $service     = 'Service de configuration';
    protected array $arguments    = [
        'section' => ['La section à vérifier en détail. Seul "opcache" est supporté.'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $section = (string) ($this->argument('section', $this->parameter(0, '')));

        if ($section !== '' && $section !== 'opcache') {
            $this->fail('Vous devez indiquer un argument correct.')->eol();
            $this->fail('  Exemple : phpini:check opcache')->eol();

            return EXIT_ERROR;
        }

        /** @var array $data */
        $data = CheckPhpIni::run(argument: $section !== '' ? $section : null);

        $this->table($data);

        return EXIT_SUCCESS;
    }
}
