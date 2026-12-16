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

use ArrayAccess;
use Countable;
use InvalidArgumentException;
use Throwable;

/**
 * Collection gérant les callbacks différés jusqu'après l'envoi de la réponse HTTP ou la fin d'une commande.
 *
 * @implements ArrayAccess<int|string, DeferredCallback>
 */
class DeferredCallbackCollection implements ArrayAccess, Countable
{
    /**
     * Liste des callbacks différés enregistrés pour la requête ou l'exécution courante.
     *
     * @var list<DeferredCallback>
     */
    protected array $callbacks = [];

    /**
     * Lorsque vrai (ex. dans les tests), les callbacks sont exécutés immédiatement sans mise en file.
     */
    protected bool $immediate = false;

    /**
     * Dernier code de statut HTTP mémorisé pour exécution différée en mode worker.
     */
    protected ?int $lastStatusCode = null;

    /**
     * Enregistre un nouveau callback différé dans la collection.
     */
    public function add(callable|DeferredCallback $callback, ?string $name = null, bool $always = false): DeferredCallback
    {
        if (! $callback instanceof DeferredCallback) {
            $callback = new DeferredCallback($callback, $name, $always);
        } else {
            if ($name !== null && $name !== '') {
                $callback->name($name);
            }

            if ($always) {
                $callback->always(true);
            }
        }

        if ($this->immediate) {
            $callback();

            return $callback;
        }

        $this->callbacks[] = $callback;

        return $callback;
    }

    /**
     * Retourne le premier callback enregistré dans la collection, s'il existe.
     */
    public function first(): ?DeferredCallback
    {
        return $this->callbacks[0] ?? null;
    }

    /**
     * Supprime tous les callbacks portant le nom donné afin d'annuler leur exécution.
     */
    public function forget(string $name): static
    {
        $this->callbacks = array_values(array_filter(
            $this->callbacks,
            static fn (DeferredCallback $callback): bool => $callback->name !== $name,
        ));

        return $this;
    }

    /**
     * Exécute tous les callbacks enregistrés sans filtre.
     */
    public function invoke(): void
    {
        $this->invokeWhen(null);
    }

    /**
     * Exécute les callbacks enregistrés satisfaisant éventuellement le filtre fourni.
     *
     * Si plusieurs callbacks partagent le même nom, seul le dernier enregistré est exécuté.
     *
     * @param (callable(DeferredCallback): bool)|null $filter
     */
    public function invokeWhen(?callable $filter = null): void
    {
        $pending         = $this->callbacks;
        $this->callbacks = [];

        if ($pending === []) {
            return;
        }

        $unique = [];

        foreach ($pending as $callback) {
            $unique[$callback->name] = $callback;
        }

        foreach ($unique as $callback) {
            if ($filter !== null && ! $filter($callback)) {
                continue;
            }

            try {
                $callback();
            } catch (Throwable $e) {
                service('logger')->error($e);
            }
        }
    }

    /**
     * Exécute les callbacks selon le code de statut HTTP de la réponse.
     *
     * Les codes d'erreur (>= 400) n'exécutent que les callbacks marqués avec `always()`.
     */
    public function invokeForStatus(int $statusCode): void
    {
        if ($statusCode < 400) {
            $this->invoke();

            return;
        }

        $this->invokeWhen(static fn (DeferredCallback $callback): bool => $callback->always);
    }

    /**
     * Mémorise le code de statut HTTP de la dernière réponse pour le mode worker.
     */
    public function setLastStatusCode(?int $statusCode): static
    {
        $this->lastStatusCode = $statusCode;

        return $this;
    }

    /**
     * Retourne le dernier code de statut HTTP mémorisé.
     */
    public function getLastStatusCode(): ?int
    {
        return $this->lastStatusCode;
    }

    /**
     * Exécute les callbacks différés selon le dernier statut mémorisé puis réinitialise celui-ci.
     */
    public function invokeForLastStatus(): void
    {
        $status               = $this->lastStatusCode ?? 200;
        $this->lastStatusCode = null;

        $this->invokeForStatus($status);
    }

    /**
     * Active ou désactive l'exécution immédiate des callbacks (utile pour les tests).
     */
    public function withoutDefer(bool $immediate = true): static
    {
        $this->immediate = $immediate;

        return $this;
    }

    /**
     * Réactive l'exécution différée normale après `withoutDefer()`.
     */
    public function withDefer(): static
    {
        $this->immediate = false;

        return $this;
    }

    /**
     * Indique si l'exécution immédiate (sans report) est activée.
     */
    public function isImmediate(): bool
    {
        return $this->immediate;
    }

    /**
     * Vide les callbacks en attente et réinitialise le statut mémorisé.
     */
    public function clear(): static
    {
        $this->callbacks      = [];
        $this->lastStatusCode = null;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function count(): int
    {
        return count($this->callbacks);
    }

    /**
     * {@inheritDoc}
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->callbacks[$offset]);
    }

    /**
     * {@inheritDoc}
     */
    public function offsetGet(mixed $offset): ?DeferredCallback
    {
        return $this->callbacks[$offset] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (! $value instanceof DeferredCallback && ! is_callable($value)) {
            throw new InvalidArgumentException('La valeur doit être un callable ou une instance de DeferredCallback.');
        }

        $deferred = $value instanceof DeferredCallback ? $value : new DeferredCallback($value);

        if ($this->immediate) {
            $deferred();

            return;
        }

        if ($offset === null) {
            $this->callbacks[] = $deferred;

            return;
        }

        $this->callbacks[$offset] = $deferred;
    }

    /**
     * {@inheritDoc}
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->callbacks[$offset]);
    }
}
