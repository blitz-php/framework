<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Container;

use BlitzPHP\Cli\Commands\Config\Optimize;
use BlitzPHP\Cli\Commands\Config\OptimizeClear;
use ReflectionClass;

/**
 * Classe abstraite pour les fournisseurs de services.
 *
 * Les providers définissent les bindings et peuvent avoir un boot post-resolution.
 */
abstract class AbstractProvider
{
    /**
     * Constructeur.
     *
     * @param Container $container Le conteneur d'injection.
     */
    public function __construct(protected Container $container)
    {
    }

    /**
     * Retourne les définitions de bindings.
     *
     * Format : ['abstract' => $concrete|Closure]
     *
     * @return array<string, mixed>
     */
    public static function definitions(): array
    {
        // a implementer par les classes filles

        return [];
    }

    /**
     * Enregistre les bindings dans le conteneur.
     */
    public function register(): void
    {
        // à implementer par les classes filles
    }

    /**
     * Liste les services fournis (pour introspection).
     *
     * @return list<string>
     */
    public function provides(): array
    {
        return array_keys(static::definitions());
    }

    /**
     * Enregistre des tâches d'optimisation et/ou de nettoyage personnalisées
     * exécutées par `klinge optimize` et `klinge optimize:clear`.
     *
     * @param (callable():mixed)|string|null $optimize Nom de commande klinge ou callable d'optimisation.
     * @param (callable():mixed)|string|null $clear    Nom de commande klinge ou callable de nettoyage.
     * @param string|null                    $key      Identifiant unique de la tâche (dérivé du nom du provider par défaut).
     */
    protected function optimizes(callable|string|null $optimize = null, callable|string|null $clear = null, ?string $key = null): void
    {
        if ($key === null || $key === '') {
            $shortName = (new ReflectionClass($this))->getShortName();
            $key       = strtolower((string) preg_replace('/Provider$/', '', $shortName));
        }

        if ($optimize !== null) {
            Optimize::registerTask($key, $optimize);
        }

        if ($clear !== null) {
            OptimizeClear::registerTask($key, $clear);
        }
    }
}
