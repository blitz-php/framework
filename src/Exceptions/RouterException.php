<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Exceptions;

/**
 * RouterException
 */
class RouterException extends FrameworkException
{
    /**
     * Levé lorsque le type de paramètre réel ne correspond pas
     * les types attendus.
     */
    public static function invalidParameterType(): static
    {
        return new static(lang('Router.invalidParameter'));
    }

    /**
     * Levée lorsqu'une route par défaut n'est pas définie.
     */
    public static function missingDefaultRoute(): static
    {
        return new static(lang('Router.missingDefaultRoute'));
    }

    /**
     * Lancer lorsque le contrôleur ou sa méthode est introuvable.
     */
    public static function controllerNotFound(string $controller, string $method): static
    {
        return new static(lang('HTTP.controllerNotFound', [$controller, $method]));
    }

    /**
     * Lancer lorsqu'une action (contrôleur + méthode) n'a pas etee definie dans les routes.
     */
    public static function actionNotDefined(string $action): static
    {
        return new static(lang('Router.actionNotDefined', [$action]));
    }

    /**
     * Lancer lorsque la route n'est pas valide.
     */
    public static function invalidRoute(string $route): static
    {
        return new static(lang('HTTP.invalidRoute', [$route]));
    }

    /**
     * Throw when dynamic controller.
     */
    public static function dynamicController(string $handler): static
    {
        return new static(lang('Router.invalidDynamicController', [$handler]));
    }

    /**
     * Throw when controller name has `/`.
     */
    public static function invalidControllerName(string $handler): static
    {
        return new static(lang('Router.invalidControllerName', [$handler]));
    }
}
