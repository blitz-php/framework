<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Generators;

/**
 * Génère un ensemble complet de fichiers d'échafaudage.
 */
class Scaffold extends GeneratorCommand
{
    protected string $name        = 'make:scaffold';
    protected string $description = 'Génère un ensemble complet de fichiers d\'échafaudage.';
    protected array $arguments    = [
        'name' => ['Le nom de la classe.'],
    ];
    protected array $options = [
        '--bare'      => 'Ajoute l\'option "--bare" au composant du contrôleur.',
        '--restful'   => 'Ajoute l\'option "--restful" au composant du contrôleur.',
        '--table'     => 'Ajoute l\'option "--table" au composant du modèle.',
        '--dbgroup'   => 'Ajoute l\'option "--dbgroup" au composant du modèle.',
        '--return'    => 'Ajoute l\'option "--return" au composant du modèle.',
        '--namespace' => ["Définissez l'espace de noms racine. Par défaut\u{a0}: \"APP_NAMESPACE\".", APP_NAMESPACE],
        '--suffix'    => ['Ajoutez le titre du composant au nom de la classe (par exemple, User => UserController).', true],
        '--force'     => 'Forcer l\'écrasement du fichier existant.',
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $options = [];

        if (null !== $namespace = $this->option('namespace')) {
            $options['namespace'] = $namespace;
        }

        if ($this->option('suffix')) {
            $options['suffix'] = true;
        }

        if ($this->option('force')) {
            $options['force'] = true;
        }

        $controllerOpts = [];

        if ($this->option('bare')) {
            $controllerOpts['bare'] = true;
        } elseif (null !== $restful = $this->option('restful')) {
            $controllerOpts['restful'] = $restful;
        }

        $modelOpts = array_filter([
            'table'   => $this->option('table'),
            'dbgroup' => $this->option('dbgroup'),
            'return'  => $this->option('return'),
        ], static fn (mixed $value): bool => $value !== null);

        $className = $this->argument('name');

        if ($className === null || $className === '') {
            $className = $this->prompt(lang('CLI.generator.className.default'));
            $this->eol();
        }

        $name   = ['name' => $className];
        $status = EXIT_SUCCESS;

        $call = function (string $command, array $args, array $opts) use (&$status): void {
            $result = $this->call($command, $args, $opts);

            if ($result !== null && $result !== EXIT_SUCCESS) {
                $status = EXIT_ERROR;
            }
        };

        $call('make:controller', $name, array_merge($controllerOpts, $options));

        if ($this->commandExists('make:model')) {
            $call('make:model', $name, array_merge($modelOpts, $options));
        }
        if ($this->commandExists('make:migration')) {
            $call('make:migration', $name, array_diff_key($options, ['force' => true]));
        }
        if ($this->commandExists('make:seeder')) {
            $call('make:seeder', $name, $options);
        }

        return $status === EXIT_SUCCESS ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
