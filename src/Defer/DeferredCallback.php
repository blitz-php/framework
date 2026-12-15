<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Defer;

/**
 * Représente un callback dont l'exécution est différée après l'envoi de la réponse.
 */
class DeferredCallback
{
    /**
     * Nom unique du callback (utilisé pour la déduplication et l'annulation).
     */
    public string $name;

    /**
     * Indique si le callback doit être exécuté même en cas d'erreur (4xx / 5xx ou échec CLI).
     */
    public bool $always;

    /**
     * Fonction de rappel à exécuter.
     *
     * @var callable
     */
    public mixed $callback;

    /**
     * Crée une nouvelle instance de callback différé.
     */
    public function __construct(callable $callback, ?string $name = null, bool $always = false)
    {
        $this->callback = $callback;
        $this->name     = ($name !== null && $name !== '') ? $name : spl_object_hash($this);
        $this->always   = $always;
    }

    /**
     * Définit le nom du callback pour permettre son remplacement ou son annulation via `forget()`.
     */
    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Indique que ce callback doit toujours être exécuté, même en cas de réponse en erreur.
     */
    public function always(bool $always = true): static
    {
        $this->always = $always;

        return $this;
    }

    /**
     * Exécute le callback différé.
     */
    public function __invoke(): mixed
    {
        return ($this->callback)();
    }
}
