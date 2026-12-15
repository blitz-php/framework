<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Maintenance\Handlers;

use BlitzPHP\Contracts\Cache\CacheInterface;
use BlitzPHP\Contracts\Maintenance\MaintenanceModeInterface;

/**
 * Gestionnaire du mode maintenance reposant sur le cache partagé (multi-serveurs).
 */
class CacheHandler implements MaintenanceModeInterface
{
    /**
     * Initialise le gestionnaire basé sur le cache.
     */
    public function __construct(
        protected CacheInterface $cache,
        protected string $key = 'blitz_framework_maintenance_mode',
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function activate(array $payload): void
    {
        $this->cache->set($this->key, $payload, 315_360_000);
    }

    /**
     * {@inheritDoc}
     */
    public function deactivate(): void
    {
        $this->cache->delete($this->key);
    }

    /**
     * {@inheritDoc}
     */
    public function active(): bool
    {
        return $this->cache->has($this->key);
    }

    /**
     * {@inheritDoc}
     */
    public function data(): array
    {
        $data = $this->cache->get($this->key);

        return is_array($data) ? $data : [];
    }
}
