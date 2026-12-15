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
use BlitzPHP\Contracts\Lock\LockProviderInterface;
use BlitzPHP\Traits\Support\InteractsWithTime;
use DateInterval;
use DateTimeInterface;

/**
 * Constructeur fluide pour configurer et exécuter un {@see ConcurrencyLimiter}.
 *
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Redis\Limiters\ConcurrencyLimiterBuilder</a>
 */
class ConcurrencyLimiterBuilder
{
    use InteractsWithTime;

    /**
     * Nombre maximal d'exécutions simultanées autorisées.
     */
    public int $maxLocks = 1;

    /**
     * Durée (en secondes) avant libération automatique d'un emplacement.
     */
    public int $releaseAfter = 60;

    /**
     * Temps d'attente maximal (en secondes) pour obtenir un emplacement.
     */
    public int $timeout = 3;

    /**
     * Pause (en millisecondes) entre deux tentatives d'acquisition.
     */
    public int $sleep = 250;

    public function __construct(
        public LockProviderInterface $provider,
        public string $name,
    ) {
    }

    /**
     * Définit le nombre maximal d'exécutions simultanées.
     */
    public function limit(int $maxLocks): self
    {
        $this->maxLocks = $maxLocks;

        return $this;
    }

    /**
     * Définit la durée de rétention maximale (TTL) d'un emplacement avant libération automatique.
     */
    public function releaseAfter(DateInterval|DateTimeInterface|int $releaseAfter): self
    {
        $this->releaseAfter = max(1, (int) $this->secondsUntil($releaseAfter));

        return $this;
    }

    /**
     * Définit la durée maximale d'attente (en secondes) pour obtenir un emplacement.
     */
    public function block(int $timeout): self
    {
        $this->timeout = $timeout;

        return $this;
    }

    /**
     * Définit le délai d'attente (en millisecondes) entre deux tentatives d'acquisition.
     */
    public function sleep(int $milliseconds): self
    {
        $this->sleep = max(1, $milliseconds);

        return $this;
    }

    /**
     * Exécute `$callback` si un emplacement est acquis, ou `$failure` en cas de délai dépassé.
     *
     * @throws LimiterTimeoutException Si aucun emplacement n'est disponible et que `$failure` n'est pas fourni.
     */
    public function then(callable $callback, ?callable $failure = null): mixed
    {
        try {
            return (new ConcurrencyLimiter(
                $this->provider,
                $this->name,
                $this->maxLocks,
                $this->releaseAfter,
            ))->block($this->timeout, $callback, $this->sleep);
        } catch (LimiterTimeoutException $e) {
            if ($failure !== null) {
                return $failure($e);
            }

            throw $e;
        }
    }
}
