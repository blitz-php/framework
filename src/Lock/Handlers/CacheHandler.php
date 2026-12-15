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

use BlitzPHP\Contracts\Cache\CacheInterface;

/**
 * Gestionnaire de verrous s'appuyant sur un pilote de cache PSR-16 générique (APCu, WinCache, pilote personnalisé...).
 */
class CacheHandler extends BaseHandler
{
    public function __construct(protected CacheInterface $cache)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $key = $this->key($resource);

        if ($this->cache->has($key)) {
            return false;
        }

        $owner ??= $this->generateToken();

        return $this->cache->set($key, $owner, $ttl > 0 ? $ttl : null);
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        if ($this->getOwner($resource) !== $owner) {
            return false;
        }

        return $this->cache->delete($this->key($resource));
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        return $this->cache->delete($this->key($resource));
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        if ($this->getOwner($resource) !== $owner) {
            return false;
        }

        $effectiveTtl = $this->resolveTtl($ttl);

        return $this->cache->set($this->key($resource), $owner, $effectiveTtl > 0 ? $effectiveTtl : null);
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
        $value = $this->cache->get($this->key($resource));

        return is_string($value) ? $value : null;
    }

    /**
     * {@inheritDoc}
     *
     * Assure la compatibilité PSR-16 de la clé en remplaçant les caractères réservés (`{}()/\@:`).
     */
    protected function key(string $resource): string
    {
        $raw = parent::key($resource);

        return (string) preg_replace('/[^a-zA-Z0-9_.-]/', '_', $raw) . '_' . substr(hash('sha256', $raw), 0, 12);
    }
}
