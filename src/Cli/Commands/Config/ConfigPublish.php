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
use Symfony\Component\Finder\Finder;

class ConfigPublish extends Command
{
    protected string $group       = 'Configuration';
    protected string $service     = 'Service de configuration';
    protected string $name        = 'config:publish';
    protected string $description = 'Publie des fichiers de configuration dans votre application.';
    protected array $arguments    = [
        'name' => ['Le nom du fichier de configuration à publier.'],
    ];
    protected array $options = [
        '--all'             => ['Publie tous les fichiers de configuration.'],
        '-c|--config'       => ['Clés de premier niveau à publier, séparées par des virgules (ex: handlers,context).'],
        '--skip-on-missing' => ['Ignore les fichiers ou clés de configuration non reconnus.'],
        '--force'           => ['Ecrase les fichiers de configuration existants.'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $config       = $this->getBaseConfigurationFiles();
        $name         = $this->argument('name');
        $skip         = (bool) $this->option('skip-on-missing');
        $selectedKeys = $this->parseSelectedKeys($this->option('config'));
        $names        = [];

        if ($name === null) {
            if ($this->option('all')) {
                $names = array_keys($config);
            } else {
                $names = $this->choices('Quel fichier de configuration souhaitez-vous publier ?', array_keys($config));
            }
        } elseif (is_string($name)) {
            $names = array_values(array_filter(array_map('trim', explode(',', $name)), static fn (string $v): bool => $v !== ''));
        }

        if ($names === []) {
            $this->badge()->info('Aucune configuration à publier');

            return EXIT_SUCCESS;
        }

        if ($selectedKeys !== [] && ($this->option('all') || count($names) > 1)) {
            $this->badge()->errorFull("L'option --config ne peut être utilisée qu'avec un seul fichier de configuration à la fois.");

            return EXIT_ERROR;
        }

        $published = 0;

        foreach ($names as $name) {
            if (! isset($config[$name])) {
                $this->badge()->errorFull("Fichier de configuration '{$name}' non reconnu.");

                if (! $skip) {
                    return EXIT_ERROR;
                }

                continue;
            }

            $result = $this->eol()->publish($name, $config[$name], config_path($name), $selectedKeys);

            if ($result === false) {
                return EXIT_ERROR;
            }

            if ($result === true) {
                $published++;
            }
        }

        $this->eol()->success(sprintf('%d fichier%s publié%s avec succès', $published, $published > 1 ? 's' : '', $published > 1 ? 's' : ''));

        return EXIT_SUCCESS;
    }

    /**
     * Publie le fichier donné (complet ou filtré selon `$selectedKeys`) vers la destination donnée.
     *
     * @param list<string> $selectedKeys
     *
     * @return bool|null `true` si publié, `null` si ignoré sans erreur, `false` en cas d'erreur
     */
    protected function publish(string $name, string $file, string $destination, array $selectedKeys = []): ?bool
    {
        if (file_exists($destination) && ! $this->option('force')) {
            $this->badge()->warningFull("Le fichier de configuration '{$name}' existe déjà.");

            return null;
        }

        if ($selectedKeys === []) {
            copy($file, $destination);
            $this->badge()->successFull("Fichier de configuration '{$name}' publié.");

            return true;
        }

        $parsed = $this->extractTopLevelConfig((string) file_get_contents($file));

        if ($parsed === null || $parsed['entries'] === []) {
            $this->badge()->errorFull("Impossible d'extraire les clés de premier niveau depuis '{$name}'.");

            return false;
        }

        $availableKeys = array_keys($parsed['entries']);
        $unknownKeys   = array_values(array_diff($selectedKeys, $availableKeys));
        $validKeys     = array_values(array_intersect($selectedKeys, $availableKeys));

        if ($unknownKeys !== []) {
            $message = sprintf(
                "Clé(s) introuvable(s) dans '%s' : %s. Clés disponibles : %s.",
                $name,
                implode(', ', $unknownKeys),
                implode(', ', $availableKeys),
            );

            if (! $this->option('skip-on-missing')) {
                $this->badge()->errorFull($message);

                return false;
            }

            $this->badge()->warningFull($message);

            if ($validKeys === []) {
                return null;
            }
        }

        $dir = dirname($destination);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($destination, $this->buildReducedConfig($parsed, $validKeys));

        $this->badge()->successFull(sprintf(
            "Fichier de configuration '%s' publié (clés : %s).",
            $name,
            implode(', ', $validKeys),
        ));

        return true;
    }

    /**
     * Analyse la liste de clés passée à l'option `--config`.
     *
     * @return list<string>
     */
    protected function parseSelectedKeys(mixed $option): array
    {
        return (new ConfigFileManipulator())->parseKeyList($option);
    }

    /**
     * Extrait les en-têtes (`declare`, `use`, commentaires) et les blocs de premier niveau d'un fichier de configuration.
     *
     * @return array{declares: list<string>, uses: list<array{statement: string, symbols: list<string>}>, headerComment: string, entries: array<string, string>}|null
     */
    protected function extractTopLevelConfig(string $source): ?array
    {
        return (new ConfigFileManipulator())->parse($source);
    }

    /**
     * Reconstruit un fichier PHP de configuration ne contenant que les clés sélectionnées.
     *
     * @param array{declares: list<string>, uses: list<array{statement: string, symbols: list<string>}>, headerComment: string, entries: array<string, string>} $parsed
     * @param list<string>                                                                                                                                      $keys
     */
    protected function buildReducedConfig(array $parsed, array $keys): string
    {
        return (new ConfigFileManipulator())->buildReducedConfig($parsed, $keys);
    }

    /**
     * Extrait les identifiants finaux exposés par une instruction `use ...;`.
     *
     * @return list<string>
     */
    protected function extractUseSymbols(string $statement): array
    {
        return (new ConfigFileManipulator())->extractUseSymbols($statement);
    }

    /**
     * Récupère un tableau contenant les fichiers de configuration de base.
     */
    protected function getBaseConfigurationFiles(): array
    {
        $config = [];

        foreach (Finder::create()->files()->name('*.php')->in(SYST_PATH . 'Config/stubs') as $file) {
            $name          = basename($path = $file->getRealPath(), '.php');
            $config[$name] = $path;
        }

        $registrars = config()->registrar('config');

        foreach ($registrars as $key => $value) {
            $path = dirname($key);

            foreach ($value as $name) {
                $config[$name] = $path . DIRECTORY_SEPARATOR . $name . '.php';
            }
        }

        return collect($config)->sortKeys()->all();
    }
}
