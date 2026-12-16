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
use Redis;
use RedisCluster;
use RedisClusterException;
use RedisException;

/**
 * Gestionnaire de verrous distribué basé sur Redis (`ext-redis`).
 *
 * Utilise `SET NX EX` pour une acquisition atomique et des scripts Lua
 * pour vérifier le propriétaire lors de la libération ou de la prolongation.
 * Prend en charge un serveur unique (`Redis`) ainsi que `RedisCluster`.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\Engine\RedisLockEngine</a>
 */
class RedisHandler extends BaseHandler
{
    /**
     * Connexion Redis active.
     */
    protected Redis|RedisCluster $redis;

    /**
     * Configuration par défaut.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'host'        => '127.0.0.1',
        'port'        => 6379,
        'password'    => false,
        'database'    => 0,
        'timeout'     => 0,
        'readTimeout' => 0,
        'persistent'  => true,
        'prefix'      => 'lock_',
        'ttl'         => 300,
        'nodes'       => [],
        'clusterName' => null,
        'failover'    => null,
        'tls'         => false,
    ];

    /**
     * {@inheritDoc}
     *
     * @throws LockException Si l'extension PHP `redis` n'est pas chargée.
     */
    public function init(array $config = []): bool
    {
        if (! extension_loaded('redis')) {
            throw LockException::forMissingExtension('redis', self::class);
        }

        parent::init($config);

        return $this->connect();
    }

    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $key = $this->key($resource);
        $owner ??= $this->generateToken();

        try {
            $options = $ttl > 0 ? ['NX', 'EX' => $ttl] : ['NX'];

            return $this->redis->set($key, $owner, $options) === true;
        } catch (RedisClusterException|RedisException) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        $key = $this->key($resource);

        $script = <<<'LUA'
            if redis.call("GET", KEYS[1]) == ARGV[1] then
                return redis.call("DEL", KEYS[1])
            else
                return 0
            end
            LUA;

        try {
            return $this->redis->eval($script, [$key, $owner], 1) === 1;
        } catch (RedisClusterException|RedisException) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        $key = $this->key($resource);

        try {
            return $this->redis->del($key) >= 0;
        } catch (RedisClusterException|RedisException) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        $key          = $this->key($resource);
        $effectiveTtl = $this->resolveTtl($ttl);

        $script = <<<'LUA'
            if redis.call("GET", KEYS[1]) == ARGV[1] then
                if tonumber(ARGV[2]) > 0 then
                    return redis.call("EXPIRE", KEYS[1], ARGV[2])
                end

                return redis.call("PERSIST", KEYS[1])
            else
                return 0
            end
            LUA;

        try {
            return $this->redis->eval($script, [$key, $owner, $effectiveTtl], 1) === 1;
        } catch (RedisClusterException|RedisException) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function isLocked(string $resource): bool
    {
        $key = $this->key($resource);

        try {
            return $this->redis->exists($key) === 1;
        } catch (RedisClusterException|RedisException) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getOwner(string $resource): ?string
    {
        $key = $this->key($resource);

        try {
            $value = $this->redis->get($key);

            return is_string($value) ? $value : null;
        } catch (RedisClusterException|RedisException) {
            return null;
        }
    }

    /**
     * Établit la connexion au serveur Redis ou au cluster Redis.
     */
    protected function connect(): bool
    {
        $nodes       = $this->getConfig('nodes', []);
        $clusterName = $this->getConfig('clusterName');

        if (! empty($nodes) || ! empty($clusterName)) {
            return $this->connectRedisCluster();
        }

        return $this->connectRedis();
    }

    /**
     * Connexion à une instance Redis unique.
     */
    protected function connectRedis(): bool
    {
        $this->redis = new Redis();

        $host       = (string) $this->getConfig('host', '127.0.0.1');
        $port       = (int) $this->getConfig('port', 6379);
        $timeout    = (float) $this->getConfig('timeout', 0);
        $database   = (int) $this->getConfig('database', 0);
        $password   = $this->getConfig('password', false);
        $persistent = (bool) $this->getConfig('persistent', true);

        try {
            $connected = $persistent
                ? $this->redis->pconnect($host, $port, $timeout, 'lock_' . $database)
                : $this->redis->connect($host, $port, $timeout);

            if (! $connected) {
                return false;
            }

            if ($password !== false && $password !== '' && ! $this->redis->auth($password)) {
                return false;
            }

            if ($database !== 0) {
                $this->redis->select($database);
            }

            return true;
        } catch (RedisException) {
            return false;
        }
    }

    /**
     * Connexion à un cluster Redis.
     */
    protected function connectRedisCluster(): bool
    {
        $nodes       = (array) $this->getConfig('nodes', []);
        $clusterName = $this->getConfig('clusterName');

        if ($nodes === [] && empty($clusterName)) {
            logger()->error('RedisHandler nécessite `nodes` ou `clusterName` en mode cluster.');

            return false;
        }

        $ssl = [];

        if ($this->getConfig('tls')) {
            $map = [
                'ssl_ca'            => 'cafile',
                'ssl_key'           => 'local_pk',
                'ssl_cert'          => 'local_cert',
                'verify_peer'       => 'verify_peer',
                'verify_peer_name'  => 'verify_peer_name',
                'allow_self_signed' => 'allow_self_signed',
            ];

            foreach ($map as $configKey => $sslOption) {
                $val = $this->getConfig($configKey);
                if ($val !== null) {
                    $ssl[$sslOption] = $val;
                }
            }
        }

        try {
            $this->redis = new RedisCluster(
                $clusterName,
                $nodes !== [] ? $nodes : null,
                (float) $this->getConfig('timeout', 0),
                (float) $this->getConfig('readTimeout', 0),
                (bool) $this->getConfig('persistent', true),
                $this->getConfig('password', false),
                $this->getConfig('tls') ? ['ssl' => $ssl] : null,
            );
        } catch (RedisClusterException $e) {
            logger()->error('Impossible de se connecter au cluster Redis pour les verrous : ' . $e->getMessage());

            return false;
        }

        $failover = match ($this->getConfig('failover')) {
            RedisCluster::FAILOVER_DISTRIBUTE, 'distribute'               => RedisCluster::FAILOVER_DISTRIBUTE,
            RedisCluster::FAILOVER_DISTRIBUTE_SLAVES, 'distribute_slaves' => RedisCluster::FAILOVER_DISTRIBUTE_SLAVES,
            RedisCluster::FAILOVER_ERROR, 'error'                         => RedisCluster::FAILOVER_ERROR,
            RedisCluster::FAILOVER_NONE, 'none'                           => RedisCluster::FAILOVER_NONE,
            default                                                       => null,
        };

        if ($failover !== null) {
            $this->redis->setOption(RedisCluster::OPT_SLAVE_FAILOVER, $failover);
        }

        return true;
    }
}
