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
use Closure;
use LogicException;
use stdClass;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * Compile et met en cache l'ensemble des configurations de l'application et des packages.
 */
class ConfigCache extends Command
{
    /**
     * Fichiers présents dans `app/Config/` ne représentant pas des groupes de configuration clés/valeurs.
     */
    private const EXCLUDED_FILES = [
        'constants',
        'helpers',
        'paths',
        'providers',
        'registrar',
        'routes',
        'services',
    ];

    protected string $group       = 'Configuration';
    protected string $service     = 'Service de configuration';
    protected string $name        = 'config:cache';
    protected string $description = 'Compile et met en cache les fichiers de configuration pour de meilleures performances.';
    protected array $options      = [
        '--strict' => ['Échoue si un fichier de configuration contient une valeur non sérialisable (ex: Closure).'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $strict  = (bool) $this->option('strict');
        $tmpFile = null;

        try {
            Config::clearCache();
            Config::resetState();
            Services::resetSingle('config');

            /** @var Config $freshConfig */
            $freshConfig = service('config');

            $compiled      = [];
            $skippedGroups = [];

            foreach ($this->discoverConfigGroups($freshConfig) as $group) {
                $freshConfig->load($group);

                if (! $freshConfig->exists($group)) {
                    continue;
                }

                $values = $freshConfig->get($group);

                if ($group === 'app' && is_array($values)) {
                    $values = $this->restoreAutoValues($values, $freshConfig->original('app'));
                }

                if (null !== $invalidPath = $this->findNonExportablePath($values, $group)) {
                    if ($strict) {
                        throw new LogicException(sprintf(
                            "La clé de configuration '%s' contient une valeur non sérialisable (ex: Closure) et ne peut pas être mise en cache.",
                            $invalidPath,
                        ));
                    }

                    $skippedGroups[$group] = $invalidPath;

                    continue;
                }

                $compiled[$group] = $values;
            }

            $payload = [
                'config'          => $compiled,
                'registrars'      => $freshConfig->allRegistrars(),
                'registrar_paths' => $freshConfig->allRegistrarPaths(),
            ];

            $cachePath = Config::cachePath();
            $cacheDir  = dirname($cachePath);

            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0777, true);
            }

            $tmpFile = $cacheDir . DIRECTORY_SEPARATOR . 'config_' . uniqid('', true) . '.tmp.php';
            $content = '<?php' . PHP_EOL . PHP_EOL . 'return ' . var_export($payload, true) . ';' . PHP_EOL;

            if (file_put_contents($tmpFile, $content, LOCK_EX) === false) {
                throw new LogicException(sprintf("Impossible d'écrire le fichier temporaire de cache '%s'.", clean_path($tmpFile)));
            }

            // Valide que le fichier compilé s'exécute sans erreur avant le remplacement atomique
            require $tmpFile;

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($tmpFile, true);
            }

            if (! @rename($tmpFile, $cachePath)) {
                throw new LogicException(sprintf("Impossible de déplacer le cache compilé vers '%s'.", clean_path($cachePath)));
            }

            $tmpFile = null;

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($cachePath, true);
            }

            Config::resetState();
            Services::resetSingle('config');

            foreach ($skippedGroups as $group => $path) {
                $this->badge()->warningFull(sprintf(
                    "Groupe '%s' ignoré du cache (%s non sérialisable) : il sera chargé dynamiquement à l'exécution.",
                    $group,
                    $path,
                ));
            }

            $this->eol()->badge()->successFull(sprintf(
                'Configuration mise en cache (%d groupe%s) dans "%s".',
                count($compiled),
                count($compiled) > 1 ? 's' : '',
                clean_path($cachePath),
            ));

            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            if ($tmpFile !== null && is_file($tmpFile)) {
                @unlink($tmpFile);
            }

            $this->eol()->badge()->errorFull('Échec de la mise en cache de la configuration : ' . $e->getMessage());

            return EXIT_ERROR;
        }
    }

    /**
     * Découvre tous les groupes de configuration (application, stubs, schémas et registrars des packages).
     *
     * @return list<string>
     */
    protected function discoverConfigGroups(Config $config): array
    {
        $groups = ['app'];

        $scanDir = static function (string $dir, string $suffix = '.php') use (&$groups): void {
            if (! is_dir($dir)) {
                return;
            }

            foreach (Finder::create()->files()->depth(0)->name('*' . $suffix)->in($dir) as $file) {
                $name = basename($file->getFilename(), $suffix);
                if (! in_array(strtolower($name), self::EXCLUDED_FILES, true)) {
                    $groups[] = $name;
                }
            }
        };

        $scanDir(CONFIG_PATH);
        $scanDir(SYST_PATH . 'Config' . DIRECTORY_SEPARATOR . 'stubs');
        $scanDir(SYST_PATH . 'Config' . DIRECTORY_SEPARATOR . 'schemas', '.config.php');

        foreach ($config->registrar('config') as $names) {
            if (is_array($names)) {
                foreach ($names as $name) {
                    if (is_string($name) && $name !== '') {
                        $groups[] = $name;
                    }
                }
            }
        }

        foreach (array_keys($config->allRegistrars()) as $name) {
            if ($name !== 'config' && ! in_array(strtolower((string) $name), self::EXCLUDED_FILES, true)) {
                $groups[] = (string) $name;
            }
        }

        $groups = array_values(array_unique($groups));
        sort($groups);

        return $groups;
    }

    /**
     * Préserve les valeurs `'auto'` de `app.base_url` et `app.environment` résolues uniquement pour la requête courante.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    protected function restoreAutoValues(array $values, mixed $original): array
    {
        if (! is_array($original)) {
            return $values;
        }

        foreach (['base_url', 'environment'] as $key) {
            if (($original[$key] ?? null) === 'auto') {
                $values[$key] = 'auto';
            }
        }

        return $values;
    }

    /**
     * Vérifie récursivement qu'une structure ne contient aucune valeur non exportable via `var_export()`.
     */
    protected function findNonExportablePath(mixed $value, string $path): ?string
    {
        if ($value instanceof Closure || is_resource($value)) {
            return $path;
        }

        if (is_object($value) && ! ($value instanceof stdClass) && ! method_exists($value, '__set_state')) {
            return $path;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (null !== $found = $this->findNonExportablePath($item, $path . '.' . $key)) {
                    return $found;
                }
            }
        }

        return null;
    }
}
