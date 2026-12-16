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

use BlitzPHP\Enums\Method;
use BlitzPHP\Http\MiddlewareQueue;
use BlitzPHP\Http\Request;
use BlitzPHP\Router\Router;

/**
 * Collecte les middlewares pour une route
 */
final class MiddlewareCollector
{
    /**
     * @param bool $resetRoutes Indique s'il faut réinitialiser les routes définies. S'il est défini sur true, les middlewares de routage sont introuvables.
     */
    public function __construct(private readonly bool $resetRoutes = false)
    {
    }

    /**
     * @param string $method Methode HTTP
     * @param string $uri    Chemin URI pour trouver des middlewares
     *
     * @return array|list<string> tableau d'alias de middleware ou de nom de classe
     */
    public function get(string $method, string $uri): array
    {
        if ($method === 'CLI') {
            return [];
        }

        return $this->middlewareFinder($method)->find($uri);
    }

    /**
     * Retourne les classes de middlewares pour l'URI selon la méthode HTTP.
     * La méthode HTTP est comparée en tenant compte de la casse.
     *
     * @param string $method Verbe HTTP tel que `GET`, `POST` ou `CLI`.
     * @param string $uri    Chemin URI pour lequel rechercher les middlewares
     *
     * @return list<string> tableau de `classname:args`
     */
    public function getClasses(string $method, string $uri): array
    {
        if ($method === 'CLI') {
            return [];
        }

        return $this->middlewareFinder($method)->findClasses($uri);
    }

    /**
     * Retourne les middlewares globaux
     *
     * @return list<string> tableau d'alias
     */
    public function getGlobalMiddlewares(): array
    {
        return $this->middlewareFinder(Method::GET)->getGlobalMiddlewares();
    }

    /**
     * Retourne la liste des classes de middlewares globaux
     *
     * @return list<string> tableau de noms de classes
     */
    public function getGlobalMiddlewaresClasses(): array
    {
        return $this->middlewareFinder(Method::GET)->getGlobalMiddlewaresClasses();
    }

    private function middlewareFinder(string $method): MiddlewareFinder
    {
        $request = single_service('request')->withMethod($method);

        return new MiddlewareFinder(
            $this->createMiddlewareQueue($request),
            $this->createRouter($request),
        );
    }

    private function createRouter(Request $request): Router
    {
        $routes = service('routes');

        if ($this->resetRoutes) {
            $routes->resetRoutes();
        }

        return new Router($routes, $request);
    }

    private function createMiddlewareQueue(Request $request): MiddlewareQueue
    {
        $middlwareQueue = new MiddlewareQueue(
            container: service('container'),
            queue    : [],
            request  : $request,
            response : service('response'),
        );

        $middlwareQueue->register(/** @scrutinizer ignore-type */ config('middlewares'));

        return $middlwareQueue;
    }
}
