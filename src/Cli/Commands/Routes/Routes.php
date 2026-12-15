<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Routes;

use Ahc\Cli\Output\Color;
use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Container\Services;
use BlitzPHP\Http\Request;
use BlitzPHP\Router\DefinedRouteCollector;
use BlitzPHP\Router\RouteCollection;
use BlitzPHP\Router\Router;
use BlitzPHP\Utilities\Helpers;
use BlitzPHP\Utilities\Iterable\Arr;
use BlitzPHP\Utilities\Iterable\Collection;
use BlitzPHP\Utilities\String\Text;
use Closure;
use ReflectionClass;
use ReflectionFunction;

/**
 * Répertorie toutes les routes.
 * Cela inclura tous les fichiers Routes qui peuvent être découverts, et inclura les routes qui ne sont pas définies
 * dans les fichiers de routes, mais sont plutôt découverts via le routage automatique.
 */
class Routes extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'route:list';
    protected string $description = 'Affiche toutes les routes.';
    protected string $service     = 'Service de routing';
    protected array $options      = [
        '--host'          => ['Spécifiez nom d\'hôte dans la demande URI.'],
        '--domain'        => ['Filtrer les routes par le domaine'],
        '--handler'       => ['Filtrer les routes par le gestionnaire'],
        '--method'        => ['Filtrer les routes par la méthode'],
        '--name'          => ['Filtrer les routes par le nom'],
        '--json'          => ['Produire la liste des routes au format JSON'],
        '--show-stats'    => ['Afficher les statistiques de collecte de routes'],
        '-r|--reverse'    => ["Inverser l'ordre des routes"],
        '--sort'          => ['La colonne (domain, method, uri, name, handler, middleware, definition) à trier', 'uri'],
        '--path'          => ['Afficher uniquement les routes correspondant au modèle de chemin donné'],
        '--except-path'   => ['Ne pas afficher les routes correspondant au modèle de chemin donné'],
        '--except-vendor' => ['Ne pas afficher les routes définis par les paquets des fournisseurs'],
        '--only-vendor'   => ['Afficher uniquement les routes définis par les paquets des fournisseurs'],
    ];

    /**
     * Les en-têtes du tableau pour la commande.
     *
     * @var list<string>
     */
    protected array $headers = ['Domain', 'Method', 'Route', 'Name', 'Handler', 'Middleware'];

    /**
     * @var array<string,int>
     */
    protected array $verbColors = [
        'GET'     => Color::BLUE,
        'HEAD'    => Color::CYAN,
        'OPTIONS' => Color::CYAN,
        'POST'    => Color::YELLOW,
        'PUT'     => Color::YELLOW,
        'PATCH'   => Color::YELLOW,
        'QUERY'   => Color::CYAN,
        'DELETE'  => Color::RED,
    ];

    private MiddlewareCollector $middlewareCollector;
    private SampleURIGenerator $uriGenerator;

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        if (null !== $host = $this->option('host')) {
            Services::override(Request::class, service('request')->withHeader('HTTP_HOST', $host));
        }

        $collection                = service('routes')->loadRoutes();
        $this->middlewareCollector = new MiddlewareCollector();
        $this->uriGenerator        = new SampleURIGenerator();

        if ([] === $routes = $this->collectRoutes($collection)) {
            $this->error("Votre application n'a pas de routes.");

            return EXIT_SUCCESS;
        }

        $total = count($routes);

        if ([] === $routes = $this->getRoutes($routes)) {
            $this->error("Votre application n'a pas de routes correspondant aux critères donnés.");

            return EXIT_SUCCESS;
        }

        $this->displayRoutes($routes, $total);

        return EXIT_SUCCESS;
    }

    /**
     * Collecte les routes et les routes découvertes automatiquement.
     *
     * @return list<array<int|string, mixed>>
     */
    protected function collectRoutes(RouteCollection $collection): array
    {
        $routes = [];

        foreach ((new DefinedRouteCollector($collection))->collect() as $route) {
            $sampleUri   = $this->uriGenerator->get($route['route']);
            $middlwares  = $this->middlewareCollector->get($route['method'], $sampleUri);

            $routes[] = [
                'method'     => strtoupper($route['method']),
                'route'      => $route['route'],
                'uri'        => $sampleUri,
                'name'       => $route['route'] === $route['name'] ? '»' : $route['name'],
                'handler'    => $route['handler'],
                'middleware' => $this->basenames($middlwares),
            ];
        }

        if ($collection->shouldAutoRoute()) {
            $routes = [...$routes, ...$this->collectAutoRoutes($collection)];
        }

        return $routes;
    }

    /**
     * @return list<list<string>>
     */
    private function collectAutoRoutes(RouteCollection $collection): array
    {
        $methods       = $this->option('method') ? [$this->option('method')] : Router::HTTP_METHODS;
        $module_routes = array_merge([$collection->getDefaultNamespace()], config('routing.module_routes', []));
        $autoRoutes    = [];

        foreach ($module_routes as $uri => $namespace) {
            $autoRouteCollector = new AutoRouteCollector(
                $namespace,
                $collection->getDefaultController(),
                $collection->getDefaultMethod(),
                $methods,
                $collection->getRegisteredControllers('*'),
                is_int($uri) ? '' : $uri,
            );

            $autoRoutes = [...$autoRoutes, ...$autoRouteCollector->get()];
        }
        
        return $autoRoutes;
    }

    /**
     * Compiler les routes dans un format affichable.
     */
    protected function getRoutes(array $routes): array
    {
        $routes = collect($routes)
            ->map(fn ($route): ?array => $this->getRouteInformation($route))
            ->filter()
            ->all();

        if (($sort = $this->option('sort')) !== null) {
            $routes = $this->sortRoutes($sort, $routes);
        } else {
            $routes = $this->sortRoutes('route', $routes);
        }

        if ($this->option('reverse')) {
            $routes = array_reverse($routes);
        }

        return $this->pluckColumns($routes);
    }

    /**
     * Obtenir les informations relatives à une route donnée.
     */
    protected function getRouteInformation(array $route): ?array
    {
        if (! array_key_exists('route', $route)) {
            $route = [
                'method'     => $route[0] ?? '',
                'route'      => $route[1] ?? '',
                'name'       => $route[2] ?? '',
                'handler'    => $route[3] ?? '',
                'middleware' => $route[4] ?? '',
            ];
        }

        $sampleUri = $route['uri'] ?? $this->uriGenerator->get($route['route']);

        if (! isset($route['middleware'])) {
            $middlewares         = $this->middlewareCollector->get((string) strtok((string) $route['method'], '('), $sampleUri);
            $route['middleware'] = $this->basenames($middlewares);
        }

        return $this->filterRoute([
            'domain'     => $route['domain'] ?? '',
            'method'     => $route['method'],
            'route'      => $route['route'],
            'uri'        => $sampleUri,
            'name'       => $route['name'],
            'handler'    => is_string($route['handler']) ? ltrim($route['handler'], '\\') : $route['handler'],
            'middleware' => $route['middleware'],
            'vendor'     => $this->isVendorRoute($route),
        ]);
    }

    /**
     * Déterminer si la route a été définie en dehors de l'application.
     */
    protected function isVendorRoute(array $route): bool
    {
        if ($route['handler'] instanceof Closure) {
            $path = (new ReflectionFunction($route['handler']))->getFileName();
        } elseif (is_string($route['handler']) && (! str_contains($route['handler'], '(View) ') && ! str_contains($route['handler'], '(Closure) '))) {
            if (! class_exists($classname = explode('::', $route['handler'])[0])) {
                return false;
            }
            $path = (new ReflectionClass($classname))->getFileName();
        } else {
            return false;
        }

        return str_starts_with($path, base_path('vendor'));
    }

    /**
     * Filtrer la route par URI et/ou nom.
     */
    protected function filterRoute(array $route): ?array
    {
        if (($this->option('name') && ! Text::contains((string) $route['name'], $this->option('name')))
            || ($this->option('handler') && isset($route['handler']) && is_string($route['handler']) && ! Text::contains($route['handler'], $this->option('handler')))
            || ($this->option('path') && ! Text::contains($route['uri'], $this->option('path')))
            || ($this->option('method') && ! Text::contains($route['method'], strtoupper($this->option('method'))))
            || ($this->option('domain') && ! Text::contains((string) $route['domain'], $this->option('domain')))
            || ($this->option('except-vendor') && $route['vendor'])
            || ($this->option('only-vendor') && ! $route['vendor'])) {
            return null;
        }

        if ($this->option('except-path')) {
            foreach (explode(',', $this->option('except-path')) as $path) {
                if (str_contains($route['uri'], $path)) {
                    return null;
                }
            }
        }

        return $route;
    }

    /**
     * Trier les routes en fonction d'un élément donné.
     */
    protected function sortRoutes(string $sort, array $routes): array
    {
        if ($sort === 'definition') {
            return $routes;
        }

        if (Text::contains($sort, ',')) {
            $sort = explode(',', $sort);
        }

        return collect($routes)->sortBy($sort)->toArray();
    }

    /**
     * Supprimer les colonnes inutiles des routes.
     */
    protected function pluckColumns(array $routes): array
    {
        return array_map(fn ($route): array => Arr::only($route, $this->getColumns()), $routes);
    }

    /**
     * Obtenir les en-têtes de tableau pour les colonnes visibles.
     */
    protected function getHeaders(): array
    {
        return Arr::only($this->headers, array_keys($this->getColumns()));
    }

    /**
     * Obtenir les noms de colonnes à afficher (en-têtes de tableaux en minuscules).
     */
    protected function getColumns(): array
    {
        return array_map(strtolower(...), $this->headers);
    }

    /**
     * Affiche les informations relatives à la route sur la console.
     *
     * @param int $total Nombre de route total collecté, indépendement des filtres appliqués
     */
    protected function displayRoutes(array $routes, int $total): void
    {
        $routes = collect($routes)->map(static fn ($route): array => array_merge($route, [
            'middleware' => empty($route['middleware']) ? [] : explode(' ', $route['middleware']),
            'name'       => $route['route'] === $route['name'] ? null : $route['name'],
            'route'      => $route['domain'] ? ($route['domain'] . '/' . ltrim($route['route'], '/')) : $route['route'],
        ]))->values();

        if ($this->option('json')) {
            $this->json($routes);

            return;
        }

        $maxMethodLength = $routes->map(static fn ($route): int => strlen($route['method']) + 3)->max();
        $verbose         = $this->option('verbosity');

        foreach ($routes->toArray() as $route) {
            $methodColor = $this->verbColors[(string) strtok((string) $route['method'], '(')] ?? Color::WHITE;
            $left        = implode('', [
                $this->color->line(str_pad($route['method'], $maxMethodLength), ['fg' => $methodColor]),
                ' ',
                $route['route'],
            ]);
            $right = implode(' › ', array_filter([$route['name'], $route['handler']]));

            $this->justify($left, $right, [
                'second' => ['fg' => Color::fg256(6), 'bold' => 1],
            ]);
            if ($verbose) {
                foreach ($route['middleware'] as $middleware) {
                    $this->write(
                        $this->color->line(
                            sprintf('%s⇂ %s', str_repeat(' ', $maxMethodLength), $middleware),
                            ['fg' => Color::fg256(60)],
                        ),
                    )->eol();
                }
            }
        }

        if ($this->option('show-stats')) {
            $this->displayStats($routes, $total);
        }
    }

    /**
     * Affichage des stats de collecte des routes
     */
    protected function displayStats(Collection $routes, int $total): void
    {
        $this->eol()->border(char: '*');

        $options = ['sep' => '-', 'second' => ['fg' => Color::GREEN]];
        $this->justify('Nombre total de routes définies', (string) $total, $options);
        $this->justify('Nombre de routes affichées', (string) $routes->count(), $options);
        if (! $this->option('method')) {
            $this->border(char: '.');
            $methods = $routes->map(static fn ($route): mixed => $route['method'])->unique()->sort()->all();

            foreach ($methods as $method) {
                $this->justify(
                    $method,
                    (string) $routes->where('method', $method)->count(),
                    $options,
                );
            }
        }
        $this->border(char: '*');
    }

    /**
     * @param list<string> $middlewares
     */
    private function basenames(array $middlewares): string
    {
        return implode(' ', array_map(Helpers::classBasename(...), $middlewares));
    }
}
