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

use BlitzPHP\Exceptions\LockException;
use Memcached;

/**
 * Gestionnaire de verrous distribué basé sur Memcached (`ext-memcached`).
 *
 * Utilise l'opération atomique `Memcached::add()` pour garantir qu'un seul
 * processus puisse acquérir le verrou simultanément.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\Engine\MemcachedLockEngine</a>
 */
class MemcachedHandler extends BaseHandler
{
    /**
     * Connexion Memcached active.
     */
    protected Memcached $memcached;

    /**
     * Configuration par défaut.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'host'       => '127.0.0.1',
        'port'       => 11211,
        'servers'    => [],
        'prefix'     => 'lock_',
        'ttl'        => 300,
        'persistent' => false,
    ];

    /**
     * {@inheritDoc}
     *
     * @throws LockException Si l'extension PHP `memcached` n'est pas chargée.
     */
    public function init(array $config = []): bool
    {
        if (! extension_loaded('memcached')) {
            throw LockException::forMissingExtension('memcached', self::class);
        }

        parent::init($config);

        if (isset($config['servers'])) {
            $this->setConfig('servers', $config['servers'], false);
        }

        return $this->connect();
    }

    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $key   = $this->key($resource);
        $owner ??= $this->generateToken();

        return $this->memcached->add($key, $owner, $ttl) === true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        if ($this->getOwner($resource) !== $owner) {
            return false;
        }

        return $this->memcached->delete($this->key($resource));
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        $key = $this->key($resource);

        if ($this->memcached->delete($key)) {
            return true;
        }

        return $this->memcached->getResultCode() === Memcached::RES_NOTFOUND;
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        if ($this->getOwner($resource) !== $owner) {
            return false;
        }

        return $this->memcached->touch($this->key($resource), $this->resolveTtl($ttl));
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
        $value = $this->memcached->get($this->key($resource));

        if ($this->memcached->getResultCode() === Memcached::RES_NOTFOUND) {
            return null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Établit la connexion aux serveurs Memcached configurés.
     */
    protected function connect(): bool
    {
        $persistent = $this->getConfig('persistent', false);

        $this->memcached = $persistent
            ? new Memcached((string) $persistent)
            : new Memcached();

        if ($this->memcached->getServerList() === []) {
            $configuredServers = (array) $this->getConfig('servers', []);

            if ($configuredServers === []) {
                $configuredServers = [[
                    (string) $this->getConfig('host', '127.0.0.1'),
                    (int) $this->getConfig('port', 11211),
                ]];
            }

            $servers = [];

            foreach ($configuredServers as $server) {
                $servers[] = [$server[0], (int) ($server[1] ?? 11211), 1];
            }

            $this->memcached->addServers($servers);
        }

        $versions = $this->memcached->getVersion();

        return $versions !== false && $versions !== [];
    }
}
