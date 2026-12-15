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

namespace BlitzPHP\Lock\Handlers;

/**
 * Gestionnaire de verrous en mémoire (tableau PHP).
 *
 * Idéal pour les tests unitaires et les exécutions mono-processus.
 */
class ArrayHandler extends BaseHandler
{
    /**
     * Verrous stockés en mémoire.
     *
     * @var array<string, array{owner: string, expires_at: float|null}>
     */
    protected array $locks = [];

    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $key = $this->key($resource);
        $this->purgeIfExpired($key);

        if (isset($this->locks[$key])) {
            return false;
        }

        $owner ??= $this->generateToken();

        $this->locks[$key] = [
            'owner'      => $owner,
            'expires_at' => $ttl > 0 ? microtime(true) + $ttl : null,
        ];

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        $key = $this->key($resource);
        $this->purgeIfExpired($key);

        if (! isset($this->locks[$key]) || $this->locks[$key]['owner'] !== $owner) {
            return false;
        }

        unset($this->locks[$key]);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        $key = $this->key($resource);
        unset($this->locks[$key]);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        $key = $this->key($resource);
        $this->purgeIfExpired($key);

        if (! isset($this->locks[$key]) || $this->locks[$key]['owner'] !== $owner) {
            return false;
        }

        $effectiveTtl = $this->resolveTtl($ttl);

        $this->locks[$key]['expires_at'] = $effectiveTtl > 0 ? microtime(true) + $effectiveTtl : null;

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function isLocked(string $resource): bool
    {
        return $this->getOwner($resource) !== null;
    }

    /**
     * {@inheritDoc}
     */
    public function getOwner(string $resource): ?string
    {
        $key = $this->key($resource);
        $this->purgeIfExpired($key);

        return $this->locks[$key]['owner'] ?? null;
    }

    /**
     * Supprime tous les verrous stockés en mémoire.
     */
    public function flush(): void
    {
        $this->locks = [];
    }

    /**
     * Supprime une entrée si sa durée d'expiration est dépassée.
     */
    private function purgeIfExpired(string $key): void
    {
        if (! isset($this->locks[$key])) {
            return;
        }

        $expiresAt = $this->locks[$key]['expires_at'];

        if ($expiresAt !== null && microtime(true) >= $expiresAt) {
            unset($this->locks[$key]);
        }
    }
}
