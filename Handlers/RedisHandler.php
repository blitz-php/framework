<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cache\Handlers;

use DateInterval;
use Generator;
use Redis;
use RedisCluster;
use RedisClusterException;
use RedisException;
use RuntimeException;

/**
 * Moteur de stockage Redis pour le cache.
 * 
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Cache\Engine\RedisEngine</a>
 */
class RedisHandler extends BaseHandler
{
    /**
     * Wrapper Redis.
     */
    protected Redis|RedisCluster $Redis;

    /**
     * La configuration par défaut utilisée sauf si elle est remplacée par la configuration d'exécution
     *
     * - `clusterName` Redis cluster name
     * - `database` Numéro de base de données à utiliser pour la connexion.
     * - `duration` Spécifiez combien de temps durent les éléments de cette configuration de cache.
     * - `groups` Liste des groupes ou 'tags' associés à chaque clé stockée dans cette configuration.
     * pratique pour supprimer un groupe complet du cache.
     * - `password` Mot de passe du serveur Redis.
     * - `persistent` Connectez-vous au serveur Redis avec une connexion persistante
     * - `port` numéro de port vers le serveur Redis.
     * - `tls` connect to the Redis server using TLS.
     * - `prefix` Préfixe ajouté à toutes les entrées. Bon pour quand vous avez besoin de partager un keyspace
     * avec une autre configuration de cache ou une autre application.
     * - `scanCount` Number of keys to ask for each scan (default: 10)
     * - `server` URL ou IP vers l'hôte du serveur Redis.
     * - `timeout` Délai d'expiration en secondes (flottant).
     * - `unix_socket` Chemin vers le fichier socket unix (par défaut : false)
     * - `readTimeout` Read timeout in seconds (float).
     * - `nodes` When using redis-cluster, the URL or IP addresses of the
     *   Redis cluster nodes.
     *   Format: an array of strings in the form `<ip>:<port>`, like:
     *   [
     *       '<ip>:<port>',
     *       '<ip>:<port>',
     *       '<ip>:<port>',
     *   ]
     * - `failover` Failover mode (distribute,distribute_slaves,error,none). Cluster mode only.
     * - `clearUsesFlushDb` Enable clear() and clearBlocking() to use FLUSHDB. This will be
     *   faster than standard clear()/clearBlocking() but will ignore prefixes and will
     *   cause dataloss if other applications are sharing a redis database.
     * - `allowedClasses` Controls the `allowed_classes` option passed to `unserialize()`
     *   when reading values back. Set to `false` to disallow all object unserialization
     *   (safest when the cache only stores scalar/array values), or provide an array of
     *   fully qualified class names to allow only those classes. Useful for hardening
     *   against PHP object injection when a cache backend is shared across applications.
     *   Defaults to `true` (allow all) for backwards compatibility.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'clusterName'      => null,
        'database'         => 0,
        'duration'         => 3600,
        'groups'           => [],
        'password'         => false,
        'persistent'       => true,
        'port'             => 6379,
        'tls'              => false,
        'prefix'           => 'blitz_',
        'host'             => null,
        'server'           => '127.0.0.1',
        'timeout'          => 0,
        'unix_socket'      => false,
        'scanCount'        => 10,
        'readTimeout'      => 0,
        'nodes'            => [],
        'failover'         => null,
        'clearUsesFlushDb' => false,
        'allowedClasses'   => true,
    ];

    /**
     * {@inheritDoc}
     */
    public function init(array $config = []): bool
    {
        if (! extension_loaded('redis')) {
            throw new RuntimeException('L\'extension `redis` doit être activée pour utiliser RedisHandler.');
        }

        if (! empty($config['host'])) {
            $config['server'] = $config['host'];
        }

        parent::init($config);

        return $this->connect();
    }

    /**
     * Connection au serveur Redis
     *
     * @return bool Vrai si le serveur Redis était connecté
     */
    protected function connect(): bool
    {
        if (!empty($this->_config['nodes']) || !empty($this->_config['clusterName'])) {
            return $this->connectRedisCluster();
        }

        return $this->connectRedis();
    }

    /**
     * Connects to a Redis cluster server
     *
     * @return bool True if Redis server was connected
     */
    protected function connectRedisCluster(): bool
    {
        $connected = false;

        if (empty($this->_config['nodes'])) {
            // @codeCoverageIgnoreStart
            if (function_exists('logger')) {
                logger()->error('RedisHandler requires one or more nodes in cluster mode');
            }
            // @codeCoverageIgnoreEnd

            return false;
        }

        // @codeCoverageIgnoreStart
        $ssl = [];
        if ($this->_config['tls']) {
            $map = [
                'ssl_ca'            => 'cafile',
                'ssl_key'           => 'local_pk',
                'ssl_cert'          => 'local_cert',
                'verify_peer'       => 'verify_peer',
                'verify_peer_name'  => 'verify_peer_name',
                'allow_self_signed' => 'allow_self_signed',
            ];

            foreach ($map as $configKey => $sslOption) {
                if (array_key_exists($configKey, $this->_config)) {
                    $ssl[$sslOption] = $this->_config[$configKey];
                }
            }
        }
        // @codeCoverageIgnoreEnd

        try {
            $this->Redis = new RedisCluster(
                $this->_config['clusterName'],
                $this->_config['nodes'],
                (float) $this->_config['timeout'],
                (float) $this->_config['readTimeout'],
                $this->_config['persistent'],
                $this->_config['password'],
                $this->_config['tls'] ? ['ssl' => $ssl] : null, // @codeCoverageIgnore
            );

            $connected = true;
        } catch (RedisClusterException $e) {
            $connected = false;

            // @codeCoverageIgnoreStart
            if (function_exists('logger')) {
                logger()->error('RedisHandler could not connect to the redis cluster. Got error: ' . $e->getMessage());
            }
            // @codeCoverageIgnoreEnd
        }

        $failover = match ($this->_config['failover']) {
            RedisCluster::FAILOVER_DISTRIBUTE, 'distribute' => RedisCluster::FAILOVER_DISTRIBUTE,
            RedisCluster::FAILOVER_DISTRIBUTE_SLAVES, 'distribute_slaves' => RedisCluster::FAILOVER_DISTRIBUTE_SLAVES,
            RedisCluster::FAILOVER_ERROR, 'error' => RedisCluster::FAILOVER_ERROR,
            RedisCluster::FAILOVER_NONE, 'none' => RedisCluster::FAILOVER_NONE,
            default => null,
        };

        if ($connected && $failover !== null) {
            $this->Redis->setOption(RedisCluster::OPT_SLAVE_FAILOVER, $failover);
        }

        return $connected;
    }

    /**
     * Connects to a Redis server
     *
     * @return bool True if Redis server was connected
     */
    protected function connectRedis(): bool
    {
        $tls = $this->_config['tls'] === true ? 'tls://' : '';

        $map = [
            'ssl_ca'            => 'cafile',
            'ssl_key'           => 'local_pk',
            'ssl_cert'          => 'local_cert',
            'verify_peer'       => 'verify_peer',
            'verify_peer_name'  => 'verify_peer_name',
            'allow_self_signed' => 'allow_self_signed',
        ];

        $ssl = [];
        if ($tls !== '') {
            foreach ($map as $key => $context) {
                if (!array_key_exists($key, $this->_config)) {
                    continue;
                }

                $value = $this->_config[$key];
                if ($value === null || $value === '') {
                    continue;
                }

                $ssl[$context] = $this->_config[$key];
            }
        }

        try {
            $this->Redis = $this->createRedisInstance();
            if (!empty($this->_config['unix_socket'])) {
                $return = $this->Redis->connect($this->_config['unix_socket']);
            } elseif (empty($this->_config['persistent'])) {
                $return = $this->connectTransient($tls . $this->_config['server'], $ssl);
            } else {
                $return = $this->connectPersistent($tls . $this->_config['server'], $ssl);
            }
        } catch (RedisException $e) {
            if (function_exists('logger')) {
                logger()->error('RedisHandler could not connect. Got error: ' . $e->getMessage());
            }

            return false;
        }

        if ($return && $this->_config['password']) {
            $return = $this->Redis->auth($this->_config['password']);
        }
        if ($return) {
            return $this->Redis->select((int) $this->_config['database']);
        }

        return $return;
    }

    /**
     * Se connecte au serveur Redis en utilisant une nouvelle connexion.
     *
     * @throws RedisException
     */
    protected function connectTransient(string $server, array $ssl): bool
    {
        if ($ssl === []) {
            return $this->Redis->connect(
                $server,
                (int) $this->_config['port'],
                (int) $this->_config['timeout'],
            );
        }

        return $this->Redis->connect(
            $server,
            (int) $this->_config['port'],
            (int) $this->_config['timeout'],
            null,
            0,
            0.0,
            ['stream' => $ssl],
        );
    }

    /**
     * Se connecte au serveur Redis en utilisant une connexion persistente.
     *
     * @throws RedisException
     */
    protected function connectPersistent(string $server, array $ssl): bool
    {
        $persistentId = $this->_config['port'] . $this->_config['timeout'] . $this->_config['database'];

        if ($ssl === []) {
            return $this->Redis->pconnect(
                $server,
                (int) $this->_config['port'],
                (int) $this->_config['timeout'],
                $persistentId,
            );
        }

        return $this->Redis->pconnect(
            $server,
            (int) $this->_config['port'],
            (int) $this->_config['timeout'],
            $persistentId,
            0,
            0.0,
            ['stream' => $ssl],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $key   = $this->key($key);
        $value = $this->serialize($value);

        $duration = $this->duration($ttl);
        if ($duration === 0) {
            return $this->Redis->set($key, $value);
        }

        return $this->Redis->setEx($key, $duration, $value);
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->Redis->get($this->key($key));
        if ($value === false) {
            return $default;
        }

        return $this->unserialize($value);
    }

    /**
     * @inheritDoc
     */
    public function has(string $key): bool
    {
        $res = $this->Redis->exists($this->key($key));

        return is_int($res) ? $res > 0 : $res === true;
    }

    /**
     * {@inheritDoc}
     */
    public function increment(string $key, int $offset = 1): int|false
    {
        $duration = $this->_config['duration'];
        $key      = $this->key($key);

        $value = $this->Redis->incrBy($key, $offset);
        if ($duration > 0) {
            $this->Redis->expire($key, $duration);
        }

        return $value;
    }

    /**
     * {@inheritDoc}
     */
    public function decrement(string $key, int $offset = 1): int|false
    {
        $duration = $this->_config['duration'];
        $key      = $this->key($key);

        $value = $this->Redis->decrBy($key, $offset);
        if ($duration > 0) {
            $this->Redis->expire($key, $duration);
        }

        return $value;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $key): bool
    {
        $key = $this->key($key);

        return (int) $this->Redis->del($key) > 0;
    }

    /**
     * Supprime une clé du cache de manière asynchrone
     *
     * Supprime juste une clé du cahce. Le retrait actuel se fera plutard de manière asynchrone.
     */
    public function deleteAsync(string $key): bool
    {
        $key    = $this->key($key);
        $result = $this->Redis->unlink($key);

        return is_int($result) && $result > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function clear(): bool
    {
        if ($this->getConfig('clearUsesFlushDb')) {
            $this->flushDB(true);

            return true;
        }

        $isAllDeleted = true;
        $pattern      = $this->_config['prefix'] . '*';

        foreach ($this->scanKeys($pattern) as $key) {
            $result       = $this->Redis->unlink($key);
            $isDeleted    = is_int($result) && $result > 0;
            $isAllDeleted = $isAllDeleted && $isDeleted;
        }

        return $isAllDeleted;
    }

    /**
     * Supprime toutes les clés du cache du cache en bloquant l'opération.
     */
    public function clearBlocking(): bool
    {
        if ($this->getConfig('clearUsesFlushDb')) {
            $this->flushDB(false);

            return true;
        }

        $isAllDeleted = true;
        $pattern      = $this->_config['prefix'] . '*';

        foreach ($this->scanKeys($pattern) as $key) {
            // Blocking delete
            $isDeleted = ((int)$this->Redis->del($key) > 0);
            $isAllDeleted = $isAllDeleted && $isDeleted;
        }

        return $isAllDeleted;
    }

    /**
     * {@inheritDoc}
     *
     * @see https://github.com/phpredis/phpredis#set
     */
    public function add(string $key, mixed $value): bool
    {
        $duration = $this->_config['duration'];
        $key      = $this->key($key);
        $value    = $this->serialize($value);

        return (bool) ($this->Redis->set($key, $value, ['nx', 'ex' => $duration]));
    }

    /**
     * {@inheritDoc}
     */
    public function info()
    {
        return $this->Redis->info();
    }

    /**
     * {@inheritDoc}
     */
    public function groups(): array
    {
        $result = [];

        foreach ($this->_config['groups'] as $group) {
            $value = $this->Redis->get($this->_config['prefix'] . $group);
            if (! $value) {
                $value = $this->serialize(1);
                $this->Redis->set($this->_config['prefix'] . $group, $value);
            }
            $result[] = $group . $value;
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function clearGroup(string $group): bool
    {
        return (bool) $this->Redis->incr($this->_config['prefix'] . $group);
    }

    /**
     * Sérialisez la valeur pour l'enregistrer dans Redis.
     *
     * Ceci est nécessaire au lieu d'utiliser la fonction de sérialisation intégrée de Redis
     * car cela crée des problèmes d'incrémentation/décrémentation de la valeur entière initialement définie.
     *
     * @see https://github.com/phpredis/phpredis/issues/81
     */
    protected function serialize(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return serialize($value);
    }

    /**
     * Désérialiser la valeur de chaîne extraite de Redis.
     */
    protected function unserialize(string $value): mixed
    {
        if (preg_match('/^[-]?\d+$/', $value)) {
            return (int) $value;
        }

        $allowedClasses = $this->getConfig('allowedClasses');
        if ($allowedClasses !== true) {
            return unserialize($value, ['allowed_classes' => $allowedClasses]);
        }

        return unserialize($value);
    }

    /**
     * Cree une instance Redis.
     */
    protected function createRedisInstance(): Redis
    {
        return new Redis();
    }

    /**
     * Unifie les appels scan() pour Redis et RedisCluster et simplifie leur utilisation.
     *
     * @param string $pattern Motif de recherche
     *
     * @return Generator<string>
     */
    private function scanKeys(string $pattern): Generator
    {
        $this->Redis->setOption(Redis::OPT_SCAN, (string) Redis::SCAN_RETRY);

        if ($this->Redis instanceof RedisCluster) {
            foreach ($this->Redis->_masters() as $node) {
                $iterator = null;
                while (true) {
                    $keys = $this->Redis->scan($iterator, $node, $pattern, (int) $this->_config['scanCount']);
                    if ($keys === false) {
                        break;
                    }

                    if (is_array($keys)) {
                        foreach ($keys as $key) {
                            yield $key;
                        }
                    }
                }
            }
        } else {
            $iterator = null;
            while (true) {
                $keys = $this->Redis->scan($iterator, $pattern, (int) $this->_config['scanCount']);
                if ($keys === false) {
                    break;
                }

                foreach ($keys as $key) {
                    yield $key;
                }
            }
        }
    }

    /**
     * Vide la base de données Redis.
     *
     * @param bool $async Utiliser le mode asynchrone
     */
    private function flushDB(bool $async): void
    {
        if ($this->Redis instanceof RedisCluster) {
            foreach ($this->Redis->_masters() as $node) {
                $this->Redis->flushDB($node, $async);
            }
        } else {
            $this->Redis->flushDB($async);
        }
    }

    /**
     * Retourne un tableau décrivant l'état interne de cet objet.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $secrets = [
            'password' => '*****',
        ];
        $config = array_intersect_key($secrets, $this->_config) + $this->_config;

        return [
            'config' => $config,
            'redis'  => $this->Redis ?? null,
        ];
    }

    /**
     * Vérifie que la connexion Redis répond toujours.
     */
    public function ping(): bool
    {
        if (! isset($this->Redis)) {
            return false;
        }

        try {
            if ($this->Redis instanceof RedisCluster) {
                $masters = $this->Redis->_masters();

                return $masters !== [] && $this->Redis->ping($masters[0]) !== false;
            }

            return $this->Redis->ping() !== false;
        } catch (RedisException|RedisClusterException) {
            return false;
        }
    }

    /**
     * Rétablit la connexion Redis.
     */
    public function reconnect(): bool
    {
        return $this->init($this->_config);
    }

    /**
     * Se déconnecte du serveur redis
     */
    public function __destruct()
    {
        if (isset($this->Redis) && !($this->_config['persistent'] ?? true)) {
            $this->Redis->close();
        }
    }
}
