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

use BlitzPHP\Exceptions\BadRequestException;
use BlitzPHP\Exceptions\PageNotFoundException;
use BlitzPHP\Exceptions\RedirectException;
use BlitzPHP\Http\MiddlewareQueue;
use BlitzPHP\Router\Router;
use Closure;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Trouve des middlewares.
 */
final class MiddlewareFinder
{
    private readonly Router $router;

    public function __construct(private readonly MiddlewareQueue $middlewareQueue, ?Router $router = null)
    {
        $this->router = $router ?? service('router');
    }

    /**
     * @param string $uri Chemin URI pour trouver des middlewares
     *
     * @return list<string> Tableau d'alias de middleware ou de nom de classe
     */
    public function find(string $uri): array
    {
        try {
            $routeMiddlewares = $this->getRouteMiddlewares($uri);
        } catch (RedirectException) {
            return [];
        } catch (BadRequestException|PageNotFoundException) {
            return ['<unknown>'];
        }

        return array_values(array_map(
            $this->formatMiddlewareName(...),
            $this->middlewareQueue->expandNames($routeMiddlewares),
        ));
    }

    /**
     * @param string $uri Chemin URI pour trouver des classes de middlewares
     *
     * @return list<string> Tableau de noms de classes (avec arguments éventuels)
     */
    public function findClasses(string $uri): array
    {
        try {
            $routeMiddlewares = $this->getRouteMiddlewares($uri);
        } catch (RedirectException) {
            return [];
        } catch (BadRequestException|PageNotFoundException) {
            return ['<unknown>'];
        }

        return array_values(array_map(
            $this->middlewareQueue->resolveToClassName(...),
            $this->middlewareQueue->expandNames($routeMiddlewares),
        ));
    }

    /**
     * Retourne les middlewares globaux.
     *
     * @return list<string>
     */
    public function getGlobalMiddlewares(): array
    {
        return array_values(array_map(
            $this->formatMiddlewareName(...),
            $this->middlewareQueue->expandNames($this->middlewareQueue->getQueue()),
        ));
    }

    /**
     * Retourne les classes des middlewares globaux.
     *
     * @return list<string>
     */
    public function getGlobalMiddlewaresClasses(): array
    {
        return array_values(array_map(
            $this->middlewareQueue->resolveToClassName(...),
            $this->middlewareQueue->expandNames($this->middlewareQueue->getQueue()),
        ));
    }

    private function formatMiddlewareName(Closure|MiddlewareInterface|string $middleware): string
    {
        if (is_string($middleware)) {
            return $middleware;
        }

        if ($middleware instanceof Closure) {
            return 'Closure';
        }

        return $middleware::class;
    }

    /**
     * @return list<string>
     */
    private function getRouteMiddlewares(string $uri): array
    {
        $this->router->handle($uri);

        return $this->router->getMiddlewares();
    }
}
