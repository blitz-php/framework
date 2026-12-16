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

use BlitzPHP\Contracts\Lock\LimiterTimeoutException;
use BlitzPHP\Contracts\Lock\LockInterface;
use BlitzPHP\Contracts\Lock\LockProviderInterface;
use BlitzPHP\Exceptions\LockException;

/**
 * Limiteur de concurrence basé sur des emplacements de verrous atomiques.
 *
 * Autorise jusqu'à `$maxLocks` exécutions simultanées pour une ressource donnée,
 * quel que soit le gestionnaire de verrous utilisé (fichier, Redis, Memcached, tableau).
 *
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Redis\Limiters\ConcurrencyLimiter</a>
 */
class ConcurrencyLimiter
{
    /**
     * @param LockProviderInterface $provider     Fournisseur de verrous sous-jacent.
     * @param string                $name         Nom de la ressource limitée.
     * @param int                   $maxLocks     Nombre maximal d'exécutions simultanées.
     * @param int                   $releaseAfter Durée maximale de rétention d'un emplacement en secondes.
     *
     * @throws LockException Si les paramètres numériques sont invalides.
     */
    public function __construct(
        protected LockProviderInterface $provider,
        protected string $name,
        protected int $maxLocks,
        protected int $releaseAfter,
    ) {
        if ($this->maxLocks < 1) {
            throw new LockException('Le nombre maximal d\'exécutions simultanées doit être au moins égal à 1.');
        }

        if ($this->releaseAfter < 1) {
            throw new LockException('La durée de rétention (`releaseAfter`) du limiteur doit être d\'au moins 1 seconde.');
        }
    }

    /**
     * Tente d'obtenir un emplacement libre pendant `$timeout` secondes avant d'exécuter `$callback`.
     *
     * @param int           $timeout  Délai maximal d'attente en secondes.
     * @param callable|null $callback Traitement à exécuter sous emplacement réservé.
     * @param int           $sleep    Pause en millisecondes entre deux tentatives.
     *
     * @throws LimiterTimeoutException Si aucun emplacement n'a pu être obtenu avant expiration du délai.
     */
    public function block(int $timeout, ?callable $callback = null, int $sleep = 250): mixed
    {
        $deadline = microtime(true) + max(0, $timeout);
        $sleepMs  = max(1, $sleep);

        while (null === ($slot = $this->acquireSlot())) {
            $remaining = $deadline - microtime(true);

            if ($timeout <= 0 || $remaining <= 0.0) {
                throw new LimiterTimeoutException(
                    sprintf('Impossible d\'obtenir un emplacement de concurrence pour [%s] dans le délai imparti (%d s).', $this->name, $timeout),
                );
            }

            $sleepUs = min(
                $sleepMs * 1000,
                max(1000, (int) ($remaining * 1_000_000)),
            );

            usleep($sleepUs);
        }

        if ($callback !== null) {
            try {
                return $callback();
            } finally {
                $slot->release();
            }
        }

        return true;
    }

    /**
     * Tente d'acquérir le premier emplacement disponible parmi `1..$maxLocks`.
     */
    protected function acquireSlot(): ?LockInterface
    {
        for ($i = 1; $i <= $this->maxLocks; $i++) {
            $lock = $this->provider->lock("{$this->name}:slot:{$i}", $this->releaseAfter);

            if ($lock->acquire()) {
                return $lock;
            }
        }

        return null;
    }
}
