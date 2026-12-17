<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Contracts\Pipeline;

use Closure;

/**
 * Contrat d'un pipeline permettant de faire transiter une valeur à travers une séquence d'étapes.
 *
 * @credit <a href="https://laravel.com">Laravel - Illuminate\Contracts\Pipeline\Pipeline</a>
 */
interface PipelineInterface
{
    /**
     * Définit l'objet ou la donnée à faire transiter dans le pipeline.
     */
    public function send(mixed $passable): static;

    /**
     * Définit la liste des étapes (pipes) à traverser.
     */
    public function through(mixed $pipes): static;

    /**
     * Ajoute une ou plusieurs étapes supplémentaires à la fin du pipeline.
     */
    public function pipe(mixed $pipes): static;

    /**
     * Définit le nom de la méthode à appeler sur les étapes objets/classes.
     */
    public function via(string $method): static;

    /**
     * Exécute le pipeline puis transmet le résultat final au callback de destination.
     */
    public function then(Closure $destination): mixed;

    /**
     * Exécute le pipeline et retourne directement le résultat final.
     */
    public function thenReturn(): mixed;
}
