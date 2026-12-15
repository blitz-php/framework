<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Debug\Toolbar\Collectors;

use BlitzPHP\Router\DefinedRouteCollector;
use BlitzPHP\Router\RouteCollection;
use BlitzPHP\Router\Router;
use ReflectionException;
use ReflectionFunction;
use ReflectionMethod;

/**
 * Collecteur de routes pour la barre d'outils de débogage
 *
 * @credit	<a href="https://codeigniter.com">CodeIgniter 4.2 - CodeIgniter\Debug\Toolbar\Collectors\Routes</a>
 */
class RoutesCollector extends BaseCollector
{
    /**
     * {@inheritDoc}
     */
    protected bool $hasTimeline = false;

    /**
     * {@inheritDoc}
     */
    protected bool $hasTabContent = true;

    /**
     * {@inheritDoc}
     */
    protected string $title = 'Routes';

    public function __construct(
        private ?RouteCollection $routes = null,
        private ?Router $router = null,
        private ?DefinedRouteCollector $definedRouteCollector = null,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @return array{
     *      matchedRoute: list<array{
     *          directory: string,
     *          controller: string,
     *          method: string,
     *          paramCount: int,
     *          truePCount: int,
     *          params: list<array{
     *              name: string,
     *              value: mixed
     *          }>
     *      }>,
     *      routes: list<array{
     *          method: string,
     *          route: string,
     *          name: string,
     *          handler: string
     *      }>,
     *      autoRoute: string,
     * }
     *
     * @throws ReflectionException
     */
    public function display(): array
    {
        $rawRoutes             = $this->routes ?? service('routes');
        $router                = $this->router ?? service('router', $rawRoutes, null);
        $definedRouteCollector = $this->definedRouteCollector ?? new DefinedRouteCollector($rawRoutes);
        $isAutoRoute           = $rawRoutes->shouldAutoRoute();

        // Récupère nos paramètres
        // Route sous forme de callback
        if (is_callable($router->controllerName())) {
            $method = new ReflectionFunction($router->controllerName());
        } else {
            try {
                $method = new ReflectionMethod($router->controllerName(), $router->methodName());
            } catch (ReflectionException) {
                try {
                    // Si nous sommes ici, la méthode n'existe pas
                    // et est probablement calculé dans _remap.
                    $method = new ReflectionMethod($router->controllerName(), '_remap');
                } catch (ReflectionException) {
                    // Si nous sommes ici, c'est la page mise en cache qui a été renvoyée. Le router n'est pas executé.
                    return [
                        'matchedRoute' => [],
                        'routes'       => [],
                        'autoRoute'    => $isAutoRoute ? 'Activé' : 'Désactivé',
                    ];
                }
            }
        }

        $rawParams = $method->getParameters();

        $params = [];

        foreach ($rawParams as $key => $param) {
            $params[] = [
                'name'  => '$' . $param->getName() . ' = ',
                'value' => $router->params()[$key] ??
                    ' <empty> | default: '
                    . var_export(
                        $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
                        true,
                    ),
            ];
        }

        $matchedRoute = [
            [
                'directory'  => $router->directory(),
                'controller' => is_string($controller = $router->controllerName()) ? $controller : 'Non défini',
                'method'     => is_string($controller) ? $router->methodName() : 'Non définie',
                'paramCount' => count($router->params()),
                'truePCount' => count($params),
                'params'     => $params,
            ],
        ];

        // Routes définies
        $routes = [];

        foreach ($definedRouteCollector->collect(false) as $route) {
            // filtre pour les chaînes, car les rappels ne sont pas affichable
            if ($route['handler'] !== '(Closure)') {
                $routes[] = [
                    'method'  => strtoupper($route['method']),
                    'route'   => $route['route'],
                    'name'    => $route['name'],
                    'handler' => $route['handler'],
                ];
            }
        }

        return [
            'matchedRoute' => $matchedRoute,
            'routes'       => $routes,
            'autoRoute'    => $isAutoRoute ? 'Activé' : 'Désactivé',
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getBadgeValue(): int
    {
        $rawRoutes             = $this->routes ?? service('routes');
        $definedRouteCollector = $this->definedRouteCollector ?? new DefinedRouteCollector($rawRoutes);
        $count                 = 0;

        foreach ($definedRouteCollector->collect(false) as $route) {
            if ($route['handler'] !== '(Closure)') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * {@inheritDoc}
     *
     * Icon from https://icons8.com - 1em package
     */
    public function icon(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYCAYAAADgdz34AAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAJcEhZcwAADsMAAA7DAcdvqGQAAAFDSURBVEhL7ZRNSsNQFIUjVXSiOFEcuQIHDpzpxC0IGYeE/BEInbWlCHEDLsSiuANdhKDjgm6ggtSJ+l25ldrmmTwIgtgDh/t37r1J+16cX0dRFMtpmu5pWAkrvYjjOB7AETzStBFW+inxu3KUJMmhludQpoflS1zXban4LYqiO224h6VLTHr8Z+z8EpIHFF9gG78nDVmW7UgTHKjsCyY98QP+pcq+g8Ku2s8G8X3f3/I8b038WZTp+bO38zxfFd+I6YY6sNUvFlSDk9CRhiAI1jX1I9Cfw7GG1UB8LAuwbU0ZwQnbRDeEN5qqBxZMLtE1ti9LtbREnMIuOXnyIf5rGIb7Wq8HmlZgwYBH7ORTcKH5E4mpjeGt9fBZcHE2GCQ3Vt7oTNPNg+FXLHnSsHkw/FR+Gg2bB8Ptzrst/v6C/wrH+QB+duli6MYJdQAAAABJRU5ErkJggg==';
    }
}
