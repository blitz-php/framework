<?php

declare(strict_types=1);

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Lock;

use BlitzPHP\Contracts\Lock\LockHandlerInterface;
use BlitzPHP\Contracts\Lock\LockInterface;
use BlitzPHP\Contracts\Lock\LockTimeoutException;
use BlitzPHP\Exceptions\LockException;

/**
 * Représente un verrou atomique nommé s'appuyant sur un gestionnaire de stockage.
 *
 * Combine l'API fluide de Laravel (`get`, `block`, `owner`, `betweenBlockedAttemptsSleepFor`)
 * avec les garanties de contrôle et de prolongation de CakePHP 6 (`refresh`, `isAcquired`, `forceRelease`).
 *
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Cache\Lock</a>
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\AcquiredLock</a>
 */
final class Lock implements LockInterface
{
    /**
     * Jeton identifiant le propriétaire courant du verrou.
     */
    private string $owner;

    /**
     * Délai d'attente (en millisecondes) entre deux tentatives lors d'un appel bloquant.
     */
    private int $sleepMilliseconds = 250;

    /**
     * @param LockHandlerInterface $handler Gestionnaire de stockage des verrous.
     * @param string               $name    Nom/identifiant de la ressource verrouillée.
     * @param int                  $seconds Durée de vie en secondes (`0` = illimitée jusqu'à libération explicite).
     * @param string|null          $owner   Jeton propriétaire (`null` = généré automatiquement).
     *
     * @throws LockException Si le nom, le TTL ou le propriétaire est invalide.
     */
    public function __construct(
        private readonly LockHandlerInterface $handler,
        private readonly string $name,
        private readonly int $seconds = 0,
        ?string $owner = null,
    ) {
        if ($name === '') {
            throw LockException::invalidResource();
        }

        if ($seconds < 0) {
            throw LockException::invalidTtl();
        }

        if ($owner === '') {
            throw LockException::invalidOwner();
        }

        $this->owner = $owner ?? bin2hex(random_bytes(16));
    }

    /**
     * {@inheritDoc}
     */
    public function acquire(): bool
    {
        return $this->handler->acquire($this->name, $this->seconds, $this->owner);
    }

    /**
     * {@inheritDoc}
     */
    public function get(?callable $callback = null): mixed
    {
        $acquired = $this->acquire();

        if ($acquired && $callback !== null) {
            try {
                return $callback();
            } finally {
                $this->release();
            }
        }

        return $acquired;
    }

    /**
     * {@inheritDoc}
     */
    public function block(int $seconds, ?callable $callback = null): mixed
    {
        $deadline = microtime(true) + max(0, $seconds);

        while (! $this->acquire()) {
            $remaining = $deadline - microtime(true);

            if ($seconds <= 0 || $remaining <= 0.0) {
                throw new LockTimeoutException(
                    sprintf('Impossible d\'acquérir le verrou [%s] dans le délai imparti (%d s).', $this->name, $seconds),
                );
            }

            $sleepUs = min(
                $this->sleepMilliseconds * 1000,
                max(1000, (int) ($remaining * 1_000_000)),
            );

            usleep($sleepUs);
        }

        if ($callback !== null) {
            try {
                return $callback();
            } finally {
                $this->release();
            }
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(): bool
    {
        return $this->handler->release($this->name, $this->owner);
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(): bool
    {
        return $this->handler->forceRelease($this->name);
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(?int $ttl = null): bool
    {
        $ttl ??= $this->seconds;

        if ($ttl < 0) {
            throw LockException::invalidTtl();
        }

        return $this->handler->refresh($this->name, $this->owner, $ttl);
    }

    /**
     * {@inheritDoc}
     */
    public function isAcquired(): bool
    {
        return $this->isOwnedByCurrentProcess();
    }

    /**
     * {@inheritDoc}
     */
    public function isOwnedByCurrentProcess(): bool
    {
        return $this->isOwnedBy($this->owner);
    }

    /**
     * {@inheritDoc}
     */
    public function isOwnedBy(?string $owner): bool
    {
        if ($owner === null || $owner === '') {
            return false;
        }

        return $this->handler->getOwner($this->name) === $owner;
    }

    /**
     * {@inheritDoc}
     */
    public function owner(): string
    {
        return $this->owner;
    }

    /**
     * Retourne le nom de la ressource verrouillée.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Retourne la durée de vie configurée (en secondes).
     */
    public function ttl(): int
    {
        return $this->seconds;
    }

    /**
     * {@inheritDoc}
     */
    public function betweenBlockedAttemptsSleepFor(int $milliseconds): static
    {
        $this->sleepMilliseconds = max(1, $milliseconds);

        return $this;
    }
}
