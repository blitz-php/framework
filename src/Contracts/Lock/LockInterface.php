<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Contracts\Lock;

/**
 * Contrat représentant une instance de verrou atomique.
 *
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Contracts\Cache\Lock</a>
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\AcquiredLock</a>
 */
interface LockInterface
{
    /**
     * Tente d'acquérir le verrou (et exécute éventuellement le callback avant de le libérer).
     */
    public function get(?callable $callback = null): mixed;

    /**
     * Tente d'acquérir immédiatement le verrou sans blocage.
     */
    public function acquire(): bool;

    /**
     * Tente d'acquérir le verrou pendant un maximum de `$seconds` secondes.
     *
     * @throws LockTimeoutException Si le verrou n'a pas pu être acquis dans le délai imparti.
     */
    public function block(int $seconds, ?callable $callback = null): mixed;

    /**
     * Libère le verrou uniquement si cette instance en est toujours propriétaire.
     */
    public function release(): bool;

    /**
     * Libère le verrou sans vérifier son propriétaire actuel.
     */
    public function forceRelease(): bool;

    /**
     * Prolonge la durée de vie (TTL) du verrou s'il appartient toujours à cette instance.
     */
    public function refresh(?int $ttl = null): bool;

    /**
     * Vérifie si le verrou est actuellement détenu par cette instance.
     */
    public function isAcquired(): bool;

    /**
     * Détermine si le verrou est détenu par le jeton de l'instance courante.
     */
    public function isOwnedByCurrentProcess(): bool;

    /**
     * Détermine si le verrou est actuellement détenu par l'identifiant donné.
     */
    public function isOwnedBy(?string $owner): bool;

    /**
     * Retourne le jeton propriétaire de cette instance de verrou.
     */
    public function owner(): string;

    /**
     * Définit le délai d'attente en millisecondes entre deux tentatives lors d'un appel bloquant.
     */
    public function betweenBlockedAttemptsSleepFor(int $milliseconds): static;
}
