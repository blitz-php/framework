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

use Ahc\Cli\Output\Color;
use BlitzPHP\Cli\Console\Command;

class ConfigSync extends Command
{
    protected string $group       = 'Configuration';
    protected string $service     = 'Service de configuration';
    protected string $name        = 'config:sync';
    protected string $description = 'Synchronise les nouvelles clés de configuration des packages et du framework vers votre application.';
    protected array $arguments    = [
        'name' => ['Le nom du ou des fichiers de configuration à synchroniser (séparés par des virgules).'],
    ];
    protected array $options = [
        '--list'      => ['Liste les configurations publiées dans l\'application et leurs nouvelles clés disponibles.'],
        '--all'       => ['Synchronise toutes les configurations publiées ayant de nouvelles clés.'],
        '-k|--keys'   => ['Clés de premier niveau à synchroniser, séparées par des virgules (ex: failover,context).'],
        '--dry-run'   => ['Prévisualise les clés qui seraient ajoutées sans modifier les fichiers.'],
        '--namespace' => ['Filtre par namespace racine lors du listage ou avec --all (ex: --namespace=BlitzPHP\\\\Database).'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $manipulator = new ConfigFileManipulator();
        $baseConfigs = $this->getBaseConfigurations();

        if ((bool) $this->option('list')) {
            return $this->handleList($baseConfigs, $manipulator);
        }

        $nameArg         = $this->argument('name');
        $selectedKeys    = $manipulator->parseKeyList($this->option('keys') ?? $this->option('k'));
        $dryRun          = (bool) $this->option('dry-run');
        $all             = (bool) $this->option('all');
        $namespaceFilter = $this->option('namespace');
        $names           = [];

        if (is_string($nameArg) && trim($nameArg) !== '') {
            $names = array_values(array_filter(
                array_map('trim', explode(',', $nameArg)),
                static fn (string $v): bool => $v !== '',
            ));
        } else {
            $outdatedConfigs = $this->findOutdatedPublishedConfigurations($baseConfigs, $manipulator, $namespaceFilter);

            if ($outdatedConfigs === []) {
                $this->badge()->info('Toutes les configurations publiées sont déjà à jour.');

                return EXIT_SUCCESS;
            }

            if ($all) {
                $names = array_keys($outdatedConfigs);
            } else {
                $names = $this->choices('Quelle configuration souhaitez-vous synchroniser ?', array_keys($outdatedConfigs));
            }
        }

        if ($names === []) {
            $this->badge()->info('Aucune configuration à synchroniser.');

            return EXIT_SUCCESS;
        }

        if ($selectedKeys !== [] && ($all || count($names) > 1)) {
            $this->badge()->errorFull("L'option --keys ne peut être utilisée qu'avec un seul fichier de configuration à la fois.");

            return EXIT_ERROR;
        }

        $syncedFiles     = 0;
        $syncedKeysCount = 0;

        foreach ($names as $name) {
            if (! isset($baseConfigs[$name])) {
                $this->badge()->errorFull("Fichier de configuration '{$name}' non reconnu.");

                return EXIT_ERROR;
            }

            $config = $baseConfigs[$name];

            if (! $config['published']) {
                $this->badge()->errorFull(
                    "Le fichier de configuration '{$name}' n'est pas encore publié dans votre application. "
                    . "Utilisez 'config:publish {$name}' pour le publier.",
                );

                return EXIT_ERROR;
            }

            $sourceContent = (string) file_get_contents($config['path']);
            $destContent   = (string) file_get_contents($config['published_path']);
            $sourceParsed  = $manipulator->parse($sourceContent);
            $missingKeys   = $manipulator->findMissingKeys($sourceContent, $destContent);

            if ($sourceParsed === null || $missingKeys === null) {
                $this->badge()->errorFull("Impossible d'analyser les clés de premier niveau pour '{$name}'.");

                return EXIT_ERROR;
            }

            if ($selectedKeys !== []) {
                $availableKeys = array_keys($sourceParsed['entries']);
                $unknownKeys   = array_values(array_diff($selectedKeys, $availableKeys));

                if ($unknownKeys !== []) {
                    $this->badge()->errorFull(sprintf(
                        "Clé(s) introuvable(s) dans '%s' : %s. Clés disponibles : %s.",
                        $name,
                        implode(', ', $unknownKeys),
                        implode(', ', $availableKeys),
                    ));

                    return EXIT_ERROR;
                }

                $alreadyPresent = array_values(array_diff($selectedKeys, $missingKeys));

                if ($alreadyPresent !== []) {
                    $this->badge()->warningFull(sprintf(
                        "Clé(s) déjà présente(s) dans '%s' : %s.",
                        $name,
                        implode(', ', $alreadyPresent),
                    ));
                }

                $keysToSync = array_values(array_intersect($selectedKeys, $missingKeys));

                if ($keysToSync === []) {
                    continue;
                }
            } else {
                $keysToSync = $missingKeys;

                if ($keysToSync === []) {
                    $this->badge()->info("La configuration '{$name}' est déjà à jour.");

                    continue;
                }
            }

            if ($dryRun) {
                $this->badge()->infoFull(sprintf(
                    "[dry-run] Clé(s) à ajouter dans '%s' : %s.",
                    $name,
                    implode(', ', $keysToSync),
                ));
            } else {
                $updated = $manipulator->appendKeys($sourceContent, $destContent, $keysToSync);

                if ($updated === null) {
                    $this->badge()->errorFull("Impossible de synchroniser les clés pour '{$name}'.");

                    return EXIT_ERROR;
                }

                file_put_contents($config['published_path'], $updated);

                $count = count($keysToSync);
                $this->badge()->successFull(sprintf(
                    "Configuration '%s' synchronisée (%d clé%s ajoutée%s : %s).",
                    $name,
                    $count,
                    $count > 1 ? 's' : '',
                    $count > 1 ? 's' : '',
                    implode(', ', $keysToSync),
                ));
            }

            $syncedFiles++;
            $syncedKeysCount += count($keysToSync);
        }

        if ($syncedFiles > 0) {
            $summary = sprintf(
                '%d fichier%s %s (%d clé%s)',
                $syncedFiles,
                $syncedFiles > 1 ? 's' : '',
                $dryRun ? 'à synchroniser' : ('synchronisé' . ($syncedFiles > 1 ? 's' : '')),
                $syncedKeysCount,
                $syncedKeysCount > 1 ? 's' : '',
            );

            if ($dryRun) {
                $this->eol()->info($summary);
            } else {
                $this->eol()->success($summary);
            }
        }

        return EXIT_SUCCESS;
    }

    /**
     * Affiche la liste des configurations publiées et leurs nouvelles clés disponibles.
     *
     * @param array<string, array{name: string, source: string, namespace: string, path: string, published: bool, published_path: string}> $baseConfigs
     */
    protected function handleList(array $baseConfigs, ConfigFileManipulator $manipulator): int
    {
        $namespaceFilter = $this->option('namespace');
        $published       = $this->filterPublishedConfigurations($baseConfigs, $namespaceFilter);

        if ($published === []) {
            $this->badge()->info('Aucune configuration publiée à vérifier.');

            return EXIT_SUCCESS;
        }

        $rows             = [];
        $upToDateCount    = 0;
        $outdatedCount    = 0;
        $totalMissingKeys = 0;

        foreach ($published as $config) {
            $sourceContent = (string) file_get_contents($config['path']);
            $destContent   = (string) file_get_contents($config['published_path']);
            $missingKeys   = $manipulator->findMissingKeys($sourceContent, $destContent);

            if ($missingKeys === null) {
                $status  = $this->color->error('Non analysable');
                $keyList = '-';
            } elseif ($missingKeys === []) {
                $upToDateCount++;
                $status  = $this->color->ok('À jour');
                $keyList = '-';
            } else {
                $outdatedCount++;
                $count = count($missingKeys);
                $totalMissingKeys += $count;
                $status  = $this->color->warn(sprintf('%d nouvelle%s', $count, $count > 1 ? 's' : ''));
                $keyList = implode(', ', $missingKeys);
            }

            $rows[] = [$config['name'], $config['namespace'], $status, $keyList];
        }

        $this->table(
            ['Configuration', 'Namespace', 'Statut', 'Nouvelles clés'],
            $rows,
            ['head' => 'boldCyan'],
        );

        $this->border();
        $this->justify('Publiées vérifiées', (string) count($published));
        $this->justify('À jour', (string) $upToDateCount, [
            'second' => ['fg' => Color::GREEN, 'bold' => true],
        ]);
        $this->justify('À synchroniser', (string) $outdatedCount, [
            'second' => ['fg' => $outdatedCount > 0 ? Color::YELLOW : Color::GREEN, 'bold' => true],
        ]);
        $this->justify('Nouvelles clés', (string) $totalMissingKeys, [
            'second' => ['fg' => $totalMissingKeys > 0 ? Color::CYAN : Color::GREEN, 'bold' => true],
        ]);

        if ($outdatedCount > 0) {
            $this->eol()->comment("Exécutez 'config:sync <config>' pour synchroniser une configuration ou 'config:sync --all' pour tout synchroniser.");
        }

        return EXIT_SUCCESS;
    }

    /**
     * Retourne les configurations publiées filtrées optionnellement par namespace.
     *
     * @param array<string, array{name: string, source: string, namespace: string, path: string, published: bool, published_path: string}> $baseConfigs
     *
     * @return array<string, array{name: string, source: string, namespace: string, path: string, published: bool, published_path: string}>
     */
    protected function filterPublishedConfigurations(array $baseConfigs, mixed $namespaceFilter = null): array
    {
        $published = array_filter($baseConfigs, static fn (array $c): bool => $c['published']);

        if (is_string($namespaceFilter) && $namespaceFilter !== '') {
            $needle    = strtolower($namespaceFilter);
            $published = array_filter(
                $published,
                static fn (array $c): bool => str_contains(strtolower($c['namespace']), $needle),
            );
        }

        return $published;
    }

    /**
     * Retourne les configurations publiées possédant au moins une nouvelle clé à synchroniser.
     *
     * @param array<string, array{name: string, source: string, namespace: string, path: string, published: bool, published_path: string}> $baseConfigs
     *
     * @return array<string, list<string>>
     */
    protected function findOutdatedPublishedConfigurations(
        array $baseConfigs,
        ConfigFileManipulator $manipulator,
        mixed $namespaceFilter = null,
    ): array {
        $outdated = [];

        foreach ($this->filterPublishedConfigurations($baseConfigs, $namespaceFilter) as $name => $config) {
            $sourceContent = (string) file_get_contents($config['path']);
            $destContent   = (string) file_get_contents($config['published_path']);
            $missingKeys   = $manipulator->findMissingKeys($sourceContent, $destContent);

            if ($missingKeys !== null && $missingKeys !== []) {
                $outdated[$name] = $missingKeys;
            }
        }

        return $outdated;
    }

    /**
     * Récupère l'ensemble des configurations de référence (framework et packages) dont le fichier source existe.
     *
     * @return array<string, array{name: string, source: string, namespace: string, path: string, published: bool, published_path: string}>
     */
    protected function getBaseConfigurations(): array
    {
        $configs   = [];
        $stubsPath = SYST_PATH . 'Config/stubs';

        if (is_dir($stubsPath)) {
            foreach (glob($stubsPath . '/*.php') ?: [] as $file) {
                if (! is_file($file)) {
                    continue;
                }

                $name           = basename($file, '.php');
                $publishedPath  = config_path($name . '.php');
                $configs[$name] = [
                    'name'           => $name,
                    'source'         => 'Framework',
                    'namespace'      => 'BlitzPHP',
                    'path'           => $file,
                    'published'      => is_file($publishedPath),
                    'published_path' => $publishedPath,
                ];
            }
        }

        foreach (config()->registrar('config') as $registrarFile => $configNames) {
            $namespace = $this->extractRootNamespace($registrarFile);

            if ($namespace === null || ! is_array($configNames)) {
                continue;
            }

            $rootPath = dirname($registrarFile);

            foreach ($configNames as $configName) {
                if (! is_string($configName) || $configName === '') {
                    continue;
                }

                $path = $rootPath . DIRECTORY_SEPARATOR . $configName . '.php';

                if (! is_file($path)) {
                    continue;
                }

                $publishedPath        = config_path($configName . '.php');
                $configs[$configName] = [
                    'name'           => $configName,
                    'source'         => 'Package',
                    'namespace'      => $namespace,
                    'path'           => $path,
                    'published'      => is_file($publishedPath),
                    'published_path' => $publishedPath,
                ];
            }
        }

        ksort($configs);

        return $configs;
    }

    /**
     * Extrait le namespace racine à partir du chemin du fichier Registrar.
     */
    protected function extractRootNamespace(string $file): ?string
    {
        $locator   = service('locator');
        $className = $locator->findQualifiedNameFromPath($file);

        if ($className === false) {
            return null;
        }

        $parts = explode('\\', $className);

        if ($parts[0] === 'BlitzPHP') {
            return $parts[0] . '\\' . ($parts[1] ?? '');
        }

        if ($parts[0] === APP_NAMESPACE) {
            return implode('\\', array_slice($parts, 0, -2));
        }

        return $parts[0] . '\\' . ($parts[1] ?? '');
    }
}
