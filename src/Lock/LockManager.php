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
use BlitzPHP\Contracts\Lock\LockProviderInterface;
use BlitzPHP\Contracts\Lock\LockTimeoutException;
use BlitzPHP\Exceptions\LockException;
use BlitzPHP\Lock\Handlers\ArrayHandler;
use BlitzPHP\Lock\Handlers\FileHandler;
use BlitzPHP\Lock\Handlers\MemcachedHandler;
use BlitzPHP\Lock\Handlers\NullHandler;
use BlitzPHP\Lock\Handlers\RedisHandler;
use BlitzPHP\Traits\Macroable;
use Closure;
use RuntimeException;

/**
 * Gestionnaire central des verrous atomiques et de la limitation de concurrence.
 *
 * Résout les gestionnaires configurés (file, redis, memcached, array, null),
 * gère le gestionnaire de secours et expose l'API développeur unifiée.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\Lock</a>
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Cache\Repository</a>
 */
class LockManager implements LockProviderInterface
{
    use Macroable;

    /**
     * Correspondance par défaut entre noms de pilotes et classes de gestionnaires de verrous.
     *
     * @var array<string, class-string<LockHandlerInterface>>
     */
    protected static array $validHandlers = [
        'array'     => ArrayHandler::class,
        'file'      => FileHandler::class,
        'memcached' => MemcachedHandler::class,
        'null'      => NullHandler::class,
        'redis'     => RedisHandler::class,
    ];

    /**
     * Nom du gestionnaire actif.
     */
    protected string $activeHandler;

    /**
     * Gestionnaires déjà instanciés et initialisés, indexés par nom.
     *
     * @var array<string, LockHandlerInterface>
     */
    protected array $handlers = [];

    /**
     * @param array<string, mixed>      $config  Configuration du gestionnaire de verrous.
     * @param LockHandlerInterface|null $handler Gestionnaire explicite à utiliser pour le pilote actif.
     */
    public function __construct(protected array $config = [], ?LockHandlerInterface $handler = null)
    {
        $this->activeHandler = (string) ($this->config['handler'] ?? 'file');

        if ($handler !== null) {
            $this->handlers[$this->activeHandler] = $handler;
        }
    }

    /**
     * Retourne une vue du gestionnaire ciblant un pilote de verrous spécifique.
     *
     * Les instances déjà initialisées sont partagées afin de conserver
     * un état cohérent (notamment avec `array`).
     */
    public function store(string $name): self
    {
        $this->handler($name);

        $clone                = clone $this;
        $clone->activeHandler = $name;

        return $clone;
    }

    /**
     * Définit manuellement l'instance de gestionnaire à utiliser pour un nom donné.
     */
    public function setHandler(LockHandlerInterface $handler, ?string $name = null): self
    {
        $target = $name ?? $this->activeHandler;

        $this->handlers[$target] = $handler;

        return $this;
    }

    /**
     * Retourne le gestionnaire de verrous correspondant au nom donné (ou au pilote actif).
     *
     * @throws LockException Si le gestionnaire demandé ou son gestionnaire de secours est invalide.
     */
    public function handler(?string $name = null): LockHandlerInterface
    {
        $name ??= $this->activeHandler;

        if (isset($this->handlers[$name])) {
            return $this->handlers[$name];
        }

        return $this->handlers[$name] = $this->resolveHandler($name);
    }

    /**
     * {@inheritDoc}
     */
    public function lock(string $name, int $seconds = 0, ?string $owner = null): LockInterface
    {
        return new Lock($this->handler(), $name, $seconds, $owner);
    }

    /**
     * {@inheritDoc}
     */
    public function restoreLock(string $name, string $owner, int $seconds = 0): LockInterface
    {
        return $this->lock($name, $seconds, $owner);
    }

    /**
     * Exécute un callback en garantissant qu'une seule instance s'exécute à la fois pour cette clé.
     *
     * @throws LockTimeoutException Si le verrou n'a pas pu être acquis dans `$waitFor` secondes.
     */
    public function withoutOverlapping(string $key, callable $callback, int $lockFor = 0, int $waitFor = 10, ?string $owner = null): mixed
    {
        return $this->lock($key, $lockFor, $owner)->block($waitFor, $callback);
    }

    /**
     * Retourne un constructeur fluide pour limiter le nombre d'exécutions simultanées.
     */
    public function funnel(string $name): ConcurrencyLimiterBuilder
    {
        return new ConcurrencyLimiterBuilder($this, $name);
    }

    /**
     * Exécute un callback sous verrou bloquant, et retourne `null` en cas de dépassement de délai.
     *
     * @template T
     *
     * @param Closure(): T $callback
     *
     * @return T|null
     */
    public function synchronized(string $name, Closure $callback, int $ttl = 0, int $timeout = 10): mixed
    {
        try {
            return $this->lock($name, $ttl)->block($timeout, $callback);
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /**
     * Vérifie si la ressource donnée est actuellement verrouillée.
     */
    public function isLocked(string $name): bool
    {
        return $this->handler()->isLocked($name);
    }

    /**
     * Libère de force un verrou sans vérifier son propriétaire actuel.
     */
    public function forceRelease(string $name): bool
    {
        return $this->handler()->forceRelease($name);
    }

    /**
     * Instancie et initialise le gestionnaire demandé, avec bascule éventuelle sur `fallback_handler`.
     *
     * @throws LockException Si le gestionnaire configuré n'est pas valide ou échoue à s'initialiser sans secours.
     */
    protected function resolveHandler(string $name): LockHandlerInterface
    {
        $validHandlers = $this->config['valid_handlers'] ?? self::$validHandlers;

        if (! is_array($validHandlers) || ! array_key_exists($name, $validHandlers)) {
            throw LockException::forUnsupportedHandler($name);
        }

        $handlerConfig = $this->buildHandlerConfig($name);
        $class         = $validHandlers[$name];
        $handler       = new $class();

        if (! $handler instanceof LockHandlerInterface) {
            throw LockException::forUnsupportedHandler($name);
        }

        $initialized = false;

        try {
            $initialized = $handler->init($handlerConfig);
        } catch (RuntimeException) {
            $initialized = false;
        }

        if ($initialized) {
            return $handler;
        }

        $fallback = $this->config['fallback_handler'] ?? null;

        if (! is_string($fallback) || $fallback === '' || $fallback === $name) {
            throw LockException::forUnsupportedHandler($name);
        }

        if (! array_key_exists($fallback, $validHandlers)) {
            throw LockException::forUnsupportedHandler($fallback);
        }

        $fallbackClass   = $validHandlers[$fallback];
        $fallbackHandler = new $fallbackClass();

        if (! $fallbackHandler instanceof LockHandlerInterface || ! $fallbackHandler->init($this->buildHandlerConfig($fallback))) {
            throw LockException::forUnsupportedHandler($fallback);
        }

        return $fallbackHandler;
    }

    /**
     * Assemble la configuration spécifique destinée à un gestionnaire donné.
     *
     * @return array<string, mixed>
     */
    protected function buildHandlerConfig(string $name): array
    {
        $base = [];

        foreach (['prefix', 'ttl'] as $sharedKey) {
            if (array_key_exists($sharedKey, $this->config)) {
                $base[$sharedKey] = $this->config[$sharedKey];
            }
        }

        $specific = isset($this->config[$name]) && is_array($this->config[$name])
            ? $this->config[$name]
            : [];

        return array_merge($base, $specific);
    }
}
