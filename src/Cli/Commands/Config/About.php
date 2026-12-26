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
use BlitzPHP\Config\Config as ConfigManager;
use BlitzPHP\Container\Container;
use BlitzPHP\Container\Services as ContainerServices;
use BlitzPHP\Database\Config\Services;
use BlitzPHP\Debug\Toolbar\Collectors\Config;
use BlitzPHP\Initializer\Boot;
use BlitzPHP\Utilities\Iterable\Collection;
use BlitzPHP\Utilities\String\Text;
use Closure;
use Throwable;

/**
 * Affiche les informations de base sur l'application.
 */
class About extends Command
{
    /**
     * @var string Groupe
     */
    protected string $group = 'BlitzPHP';

    protected string $service = 'Service de configuration';

    /**
     * @var string Nom
     */
    protected string $name = 'about';

    /**
     * @var string Description
     */
    protected string $description = 'Affiche les informations de base sur l\'application.';

    /**
     * Options de la commande
     *
     * @var array<string, mixed>
     */
    protected array $options = [
        '--only' => ['La section à afficher.'],
        '--json' => ['Afficher les informations au format json.'],
    ];

    /**
     * Données à afficher.
     */
    protected static array $data = [];

    /**
     * Les callables enregistrés qui ajoutent des données personnalisées à la sortie de la commande.
     */
    protected static array $customDataResolvers = [];

    /**
     * Éléments déjà affichés.
     */
    protected static array $displayed = [];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $this->gatherApplicationInformation();

        if (! (bool) $this->option('json')) {
            $this->alert()->info('Informations générales sur votre application');
        }

        $container = service('container');

        collect(static::$data)
            ->map(
                static fn ($items): Collection => collect($items)
                    ->map(static function ($value) use ($container) {
                        if (is_array($value)) {
                            return [$value];
                        }

                        if (is_string($value)) {
                            $value = $container->make($value);
                        }

                        return collect($container->call($value))
                            ->map(static fn ($value, $key): array => [$key, $value])
                            ->values()
                            ->all();
                    })->flatten(1),
            )
            ->sortBy(static function ($data, $key): int {
                $index = array_search($key, ['Environnement', 'Cache', 'Gestionnaires', 'Mode Worker'], true);

                return $index === false ? 99 : $index;
            })
            ->filter(fn ($data, $key): bool => ((bool) $this->option('only')) ? in_array($this->toSearchKeyword($key), $this->sections(), true) : true)
            ->pipe(fn ($data) => $this->display($data));

        return EXIT_SUCCESS;
    }

    /**
     * Affiche les informations sur l'application.
     */
    protected function display(Collection $data): void
    {
        ((bool) $this->option('json')) ? $this->displayJson($data) : $this->displayDetail($data);
    }

    /**
     * Affiche les informations sur l'application sous forme de vue détaillée.
     */
    protected function displayDetail(Collection $data): void
    {
        $data->each(function ($data, $section): void {
            $this->newLine();

            $this->justify($section, '', ['first' => ['fg' => Color::GREEN]]);

            $data->pipe(static fn ($data) => $section !== 'Environnement' ? $data->sort() : $data)->each(function ($detail): void {
                [$label, $value] = $detail;
                if (! in_array($label, static::$displayed, true)) {
                    $this->justify($label, value($value, false));
                    static::$displayed[] = $label;
                }
            });
        });
    }

    /**
     * Affiche les informations sur l'application sous forme de json.
     */
    protected function displayJson(Collection $data): void
    {
        $output = $data->flatMap(fn ($data, $section): array => [
            $this->toSearchKeyword($section) => $data->mapWithKeys(fn ($item, $key): array => [
                $this->toSearchKeyword($item[0]) => value($item[1], true),
            ]),
        ]);

        $this->writer->raw(
            json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL,
        );
    }

    /**
     * Rassemble des informations sur l’application.
     */
    protected function gatherApplicationInformation(): void
    {
        self::$data      = [];
        self::$displayed = [];

        $formatEnabledStatus = fn ($value): string => $value ? $this->color->ok('ACTIVE') : $this->color->warn('DESACTIVE');
        $formatDebugStatus   = fn ($value): string => $value ? $this->color->warn('ACTIVE') : $this->color->ok('DESACTIVE');
        $formatCachedStatus  = fn ($value): string => $value ? $this->color->ok('MISE EN CACHE') : $this->color->warn('NON MISE EN CACHE');

        $config      = (object) Config::display();
        $healthRoute = config('routing.health_route', '/up');

        static::addToSection('Environnement', static fn (): array => [
            'Nom de l\'application' => $config->appName,
            'Version de BlitzPHP'   => $config->blitzVersion,
            'Version de PHP'        => PHP_VERSION,
            'Environnement'         => $config->environment,
            'Mode debug'            => static::format((bool) config('app.debug'), console: $formatDebugStatus),
            'Mode maintenance'      => static::format(is_down_for_maintenance(), console: $formatDebugStatus),
            'URL'                   => (string) Text::of($config->baseURL)->replace(['http://', 'https://'], ''),
            'Fuseau horaire'        => $config->timezone,
            'Locale'                => $config->locale,
            'Route Health Check'    => static::format(
                is_string($healthRoute) && $healthRoute !== '' ? $healthRoute : false,
                console: static fn ($val): string => is_string($val) ? $val : $formatEnabledStatus(false),
            ),
        ]);

        static::addToSection('Cache', fn (): array => [
            'Config'       => static::format(ConfigManager::isCached(), console: $formatCachedStatus),
            'Conteneur'    => static::format(Container::isCompiled(), console: $formatCachedStatus),
            'Localisateur' => static::format(ContainerServices::isLocatorCached(), console: $formatCachedStatus),
            'Vues'         => static::format($this->hasCachedViews(), console: $formatCachedStatus),
            'OPcache'      => static::format($this->isOpcacheEnabled(), console: $formatEnabledStatus),
        ]);

        static::addToSection('Gestionnaires', function (): array {
            $cacheHandler = (string) config('cache.handler', '');
            if ($cacheHandler === 'failover') {
                $failoverHandlers = config('cache.failover.handlers', []);
                if (is_array($failoverHandlers) && $failoverHandlers !== []) {
                    $cacheHandler .= ' (' . implode(', ', $failoverHandlers) . ')';
                }
            }

            $logHandlers = [];

            foreach ((array) config('log.handlers', []) as $k => $v) {
                $logHandlers[] = $k;
            }

            return array_filter([
                'Cache'           => $cacheHandler,
                'Verrous (Lock)'  => config('lock.handler'),
                'Logs'            => implode(', ', $logHandlers),
                'Mail'            => config('mail.handler'),
                'Session'         => config('session.handler'),
                'Base de données' => $this->resolveDatabaseSummary(),
            ], static fn ($value): bool => $value !== null && $value !== '');
        });

        static::addToSection('Mode Worker', function () use ($formatEnabledStatus): array {
            $workerStatus = $this->resolveWorkerStatus();
            $persistent   = (array) config('worker.persistent_services', []);
            $forceGc      = (bool) config('worker.force_garbage_collection', true);

            return [
                'État FrankenPHP' => static::format(
                    $workerStatus,
                    console: fn (string $status): string => match ($status) {
                        'actif'    => $this->color->ok('ACTIF'),
                        'installe' => $this->color->info('INSTALLE'),
                        default    => $this->color->warn('NON INSTALLE'),
                    },
                ),
                'Services persistants'  => count($persistent),
                'Ramasse-miettes forcé' => static::format($forceGc, console: $formatEnabledStatus),
            ];
        });

        collect(static::$customDataResolvers)->each->__invoke();
    }

    /**
     * Détermine si le répertoire donné contient des fichiers PHP.
     */
    protected function hasPhpFiles(string $path): bool
    {
        if (! is_dir($path)) {
            return false;
        }

        $files = glob($path . '/*.php');

        return is_array($files) && $files !== [];
    }

    /**
     * Détermine si des vues compilées existent dans les répertoires de cache standards.
     */
    protected function hasCachedViews(): bool
    {
        $directories = [
            storage_path('framework/cache/views'),
            VIEW_CACHE_PATH . 'blade',
            VIEW_CACHE_PATH . 'twig',
            VIEW_CACHE_PATH . 'smarty' . DS . 'compile',
            TEMP_PATH . 'views',
        ];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            $files = glob(rtrim($directory, '/\\') . '/*');
            if (! is_array($files)) {
                continue;
            }

            foreach ($files as $file) {
                $name = strtolower(basename($file));
                if (in_array($name, ['.gitignore', '.htaccess', 'index.html'], true)) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si l'extension OPcache est active pour le SAPI courant.
     */
    protected function isOpcacheEnabled(): bool
    {
        if (! function_exists('opcache_get_status')) {
            return false;
        }

        $status = @opcache_get_status(false);

        return is_array($status) && (bool) ($status['opcache_enabled'] ?? false);
    }

    /**
     * Détermine l'état courant du mode Worker FrankenPHP.
     */
    protected function resolveWorkerStatus(): string
    {
        if (Boot::isWorkerMode()) {
            return 'actif';
        }

        $root = defined('ROOTPATH') ? rtrim(ROOTPATH, '/\\') . DIRECTORY_SEPARATOR : '';

        if ($root !== '' && is_file($root . 'Caddyfile') && is_file($root . 'public' . DIRECTORY_SEPARATOR . 'frankenphp-worker.php')) {
            return 'installe';
        }

        return 'non installe';
    }

    /**
     * Retourne un résumé court du groupe et du pilote base de données actifs.
     */
    protected function resolveDatabaseSummary(): ?string
    {
        if (! class_exists(Services::class)) {
            return null;
        }

        try {
            $dbConfig = (array) config('database');
        } catch (Throwable) {
            return null;
        }

        if ($dbConfig === []) {
            return null;
        }

        $group = (string) ($dbConfig['connection'] ?? 'default');
        if ($group === 'auto') {
            $env   = environment();
            $group = isset($dbConfig[$env]) && is_array($dbConfig[$env]) ? $env : 'default';
        }

        $driver = is_array($dbConfig[$group] ?? null) ? ($dbConfig[$group]['driver'] ?? null) : null;

        return $driver ? sprintf('%s (%s)', $group, $driver) : $group;
    }

    /**
     * Ajoute des données supplémentaires à la sortie de la commande "about".
     *
     * @param array|callable|string $data
     */
    public static function add(string $section, $data, ?string $value = null): void
    {
        static::$customDataResolvers[] = static fn () => static::addToSection($section, $data, $value);
    }

    /**
     * Ajoute des données supplémentaires à la sortie de la commande "about".
     *
     * @param array|callable|string $data
     */
    protected static function addToSection(string $section, $data, ?string $value = null): void
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                self::$data[$section][] = [$key, $value];
            }
        } elseif (is_callable($data) || ($value === null && class_exists($data))) {
            self::$data[$section][] = $data;
        } else {
            self::$data[$section][] = [$data, $value];
        }
    }

    /**
     * Récupère les sections fournies à la commande.
     */
    protected function sections(): array
    {
        return collect(explode(',', $this->option('only') ?? ''))
            ->filter()
            ->map(fn ($only): string => $this->toSearchKeyword($only))
            ->all();
    }

    /**
     * Matérialise une fonction qui formate une valeur donnée pour la sortie CLI ou JSON.
     *
     * @param (Closure(mixed):(mixed))|null $console
     * @param (Closure(mixed):(mixed))|null $json
     *
     * @return Closure(bool):mixed
     */
    public static function format(mixed $value, ?Closure $console = null, ?Closure $json = null)
    {
        return static function ($isJson) use ($value, $console, $json) {
            if ($isJson === true && $json instanceof Closure) {
                return value($json, $value);
            }
            if ($isJson === false && $console instanceof Closure) {
                return value($console, $value);
            }

            return value($value);
        };
    }

    /**
     * Formate la chaîne donnée pour la recherche et les clés JSON.
     */
    protected function toSearchKeyword(string $value): string
    {
        return (string) Text::of($value)->slug('_', 'fr');
    }

    /**
     * Vide les données enregistrées.
     */
    public static function flushState(): void
    {
        static::$data                = [];
        static::$displayed           = [];
        static::$customDataResolvers = [];
    }
}
