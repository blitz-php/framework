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

use BlitzPHP\Cli\Commands\Routes\MiddlewareCollector;
use BlitzPHP\Cli\Console\Command;

/**
 * verifie les middleware d'une route.
 */
class MiddlewareCheck extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'middleware:check';
    protected string $description = 'Vérifiez les middleware d\'une route.';
    protected string $service     = 'Service de configuration';
    protected array $arguments    = [
        'method' => ['La methode HTTP. get, post, put, etc.'],
        'route'  => ['La route (chemin d\'URI) pour vérifier les middlewares.'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $method = strtolower($this->argument('method', $this->parameter(0, '')));
        $route  = $this->argument('route', $this->parameter(1, ''));

        if (empty($route) || $method === '') {
            $this->fail('Vous devez spécifier un verbe HTTP et une route.')->eol();
            $this->write('Exemple: middleware:check GET /')->eol();
            $this->write('         middleware:check PUT products/1');

            return EXIT_ERROR;
        }

        // Chargement des routes
        service('routes')->loadRoutes();

        $middlewareCollector = new MiddlewareCollector();

        $middlewares = $middlewareCollector->get($method, $route);

        // PageNotFoundException
        if ($middlewares === ['<unknown>']) {
            $this->ierror('Impossible de trouver une route: ');
            $this->colorize(sprintf('"%s %s"', strtoupper($method), $route), 'black');

            return EXIT_ERROR;
        }

        $this->showTable($middlewareCollector, $middlewares, $method, $route);
        $this->showFilterClasses($middlewareCollector, $method, $route);

        return EXIT_SUCCESS;
    }

    /**
     * @param list<string> $middlewares
     */
    private function showTable(
        MiddlewareCollector $middlewareCollector,
        array $middlewares,
        string $method,
        string $route,
    ): void {
        $merged = $this->mergeFilters($middlewareCollector->getGlobalMiddlewares(), $middlewares);

        $thead = ['Méthode', 'Route', 'Middlewares'];
        $tbody = [
            [
                strtoupper($method),
                $route,
                implode(' ', $merged),
            ],
        ];

        $this->table($thead, $tbody);
    }

    private function showFilterClasses(MiddlewareCollector $middlewareCollector, string $method, string $route): void
    {
        $merged = $this->mergeFilters(
            $middlewareCollector->getGlobalMiddlewaresClasses(),
            $middlewareCollector->getClasses($method, $route),
        );

        $this->cyan('Classes des middlewares:');
        $this->write(implode(' → ', $merged));
        $this->newLine();
    }

    /**
     * Fusionne les middlewares globaux (mis en évidence) avec ceux de la route.
     *
     * @param list<string> $global
     * @param list<string> $middlewares
     *
     * @return list<string>
     */
    private function mergeFilters(array $global, array $middlewares): array
    {
        return array_merge($this->highlight($global), $middlewares);
    }

    /**
     * Applique une couleur de mise en évidence aux noms de middlewares fournis.
     *
     * @param list<string> $items
     *
     * @return list<string>
     */
    private function highlight(array $items): array
    {
        return array_map(fn (string $item): string => $this->color->warn($item), $items);
    }
}
