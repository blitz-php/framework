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

use BlitzPHP\Cache\InvalidArgumentException;
use Closure;
use DateInterval;
use RuntimeException;
use Throwable;

/**
 * Gestionnaire de cache avec bascule automatique (Failover).
 *
 * Tente chaque opération sur les gestionnaires configurés dans l'ordre et bascule
 * automatiquement vers le suivant en cas d'indisponibilité ou d'exception.
 */
class FailoverHandler extends BaseHandler
{
    /**
     * {@inheritDoc}
     */
    protected array $_defaultConfig = [
        'duration'            => 3600,
        'groups'              => [],
        'prefix'              => 'blitz_',
        'warnOnWriteFailures' => true,
        'handlers'            => [],
    ];

    /**
     * Liste par défaut des alias de gestionnaires reconnus.
     *
     * @var array<string, class-string<BaseHandler>>
     */
    protected array $defaultValidHandlers = [
        'apcu'      => Apcu::class,
        'array'     => ArrayHandler::class,
        'dummy'     => Dummy::class,
        'file'      => File::class,
        'memcached' => Memcached::class,
        'redis'     => RedisHandler::class,
        'wincache'  => Wincache::class,
    ];

    /**
     * Configuration brute complète reçue lors de l'initialisation.
     *
     * @var array<string, mixed>
     */
    protected array $rawConfig = [];

    /**
     * Liste ordonnée des gestionnaires configurés (alias ou instances).
     *
     * @var list<BaseHandler|string>
     */
    protected array $handlers = [];

    /**
     * Instances déjà initialisées, indexées par position dans `$handlers`.
     *
     * @var array<int, BaseHandler>
     */
    protected array $resolvedHandlers = [];

    /**
     * Listeners appelés lorsqu'un gestionnaire échoue et déclenche une bascule.
     *
     * @var list<Closure(string, Throwable): void>
     */
    protected array $failoverCallbacks = [];

    /**
     * Nom ou classe du dernier gestionnaire ayant répondu avec succès.
     */
    protected ?string $lastUsedHandler = null;

    /**
     * {@inheritDoc}
     *
     * @throws InvalidArgumentException Si `'failover'` est référencé dans la liste des gestionnaires.
     */
    public function init(array $config = []): bool
    {
        $this->rawConfig        = $config;
        $this->resolvedHandlers = [];
        $this->lastUsedHandler  = null;

        parent::init($config);

        $handlers = $config['handlers'] ?? $config['failover']['handlers'] ?? [];

        if (! is_array($handlers) || $handlers === []) {
            return false;
        }

        $normalized = [];
        foreach ($handlers as $entry) {
            if ($entry === 'failover' || $entry instanceof self) {
                throw new InvalidArgumentException("Le gestionnaire 'failover' ne peut pas s'inclure lui-même dans sa chaîne de bascule.");
            }

            if (! is_string($entry) && ! $entry instanceof BaseHandler) {
                throw new InvalidArgumentException('Chaque entrée de la configuration failover doit être un nom de gestionnaire ou une instance de BaseHandler.');
            }

            $normalized[] = $entry;
        }

        $this->handlers = $normalized;

        return true;
    }

    /**
     * Enregistre un callback exécuté lorsqu'un gestionnaire échoue pendant une opération.
     *
     * @param Closure(string, Throwable): void $callback
     */
    public function onFailover(Closure $callback): static
    {
        $this->failoverCallbacks[] = $callback;

        return $this;
    }

    /**
     * Retourne le nom du dernier gestionnaire ayant réussi une opération.
     */
    public function getLastUsedHandler(): ?string
    {
        return $this->lastUsedHandler;
    }

    /**
     * Retourne la liste configurée des gestionnaires de la chaîne de bascule.
     *
     * @return list<BaseHandler|string>
     */
    public function getHandlers(): array
    {
        return $this->handlers;
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->execute(static fn (BaseHandler $handler): mixed => $handler->get($key, $default));
    }

    /**
     * {@inheritDoc}
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->set($key, $value, $ttl));
    }

    /**
     * {@inheritDoc}
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys);

        return $this->execute(static fn (BaseHandler $handler): iterable => $handler->getMultiple($keyList, $default));
    }

    /**
     * {@inheritDoc}
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $valueMap = is_array($values) ? $values : iterator_to_array($values);

        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->setMultiple($valueMap, $ttl));
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $key): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->delete($key));
    }

    /**
     * {@inheritDoc}
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys);

        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->deleteMultiple($keyList));
    }

    /**
     * {@inheritDoc}
     */
    public function has(string $key): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->has($key));
    }

    /**
     * {@inheritDoc}
     */
    public function add(string $key, mixed $value): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->add($key, $value));
    }

    /**
     * {@inheritDoc}
     */
    public function increment(string $key, int $offset = 1): int|false
    {
        return $this->execute(static fn (BaseHandler $handler): int|false => $handler->increment($key, $offset));
    }

    /**
     * {@inheritDoc}
     */
    public function decrement(string $key, int $offset = 1): int|false
    {
        return $this->execute(static fn (BaseHandler $handler): int|false => $handler->decrement($key, $offset));
    }

    /**
     * {@inheritDoc}
     */
    public function clear(): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->clear());
    }

    /**
     * {@inheritDoc}
     */
    public function clearGroup(string $group): bool
    {
        return (bool) $this->execute(static fn (BaseHandler $handler): bool => $handler->clearGroup($group));
    }

    /**
     * {@inheritDoc}
     */
    public function info()
    {
        return $this->execute(static fn (BaseHandler $handler): mixed => $handler->info());
    }

    /**
     * Vérifie qu'au moins un gestionnaire de la chaîne répond favorablement.
     */
    public function ping(): bool
    {
        foreach ($this->handlers as $index => $entry) {
            try {
                if ($this->resolveHandler($index, $entry)->ping()) {
                    return true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return false;
    }

    /**
     * Tente de rétablir la connexion sur les gestionnaires de la chaîne.
     */
    public function reconnect(): bool
    {
        $reconnected = false;

        foreach ($this->handlers as $index => $entry) {
            try {
                if ($this->resolveHandler($index, $entry)->reconnect()) {
                    $reconnected = true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $reconnected;
    }

    /**
     * Exécute une opération sur les gestionnaires configurés avec bascule automatique en cas d'erreur.
     *
     * @template TReturn
     *
     * @param Closure(BaseHandler): TReturn $operation
     *
     * @return TReturn
     *
     * @throws Throwable Si tous les gestionnaires configurés échouent.
     */
    protected function execute(Closure $operation): mixed
    {
        if ($this->handlers === []) {
            throw new RuntimeException('Aucun gestionnaire de cache n\'est configuré pour le mode failover.');
        }

        $lastException = null;

        foreach ($this->handlers as $index => $entry) {
            $name = is_string($entry) ? $entry : $entry::class;

            try {
                $handler = $this->resolveHandler($index, $entry);
                $result  = $operation($handler);

                $this->lastUsedHandler = $name;

                return $result;
            } catch (Throwable $e) {
                $lastException = $e;
                $this->notifyFailover($name, $e);
            }
        }

        throw $lastException;
    }

    /**
     * Résout et initialise paresseusement un gestionnaire de la chaîne.
     */
    protected function resolveHandler(int $index, BaseHandler|string $entry): BaseHandler
    {
        if (isset($this->resolvedHandlers[$index])) {
            return $this->resolvedHandlers[$index];
        }

        $handlerConfig = $this->rawConfig;

        if ($entry instanceof BaseHandler) {
            return $this->resolvedHandlers[$index] = $entry;
        }

        $validHandlers = $this->rawConfig['valid_handlers'] ?? $this->defaultValidHandlers;

        if (! isset($validHandlers[$entry])) {
            throw new InvalidArgumentException(sprintf("Le gestionnaire de cache '%s' configuré pour le failover est inconnu.", $entry));
        }

        $class   = $validHandlers[$entry];
        $handler = new $class();

        if (! $handler instanceof BaseHandler) {
            throw new InvalidArgumentException(sprintf("Le gestionnaire de cache '%s' doit étendre %s.", $entry, BaseHandler::class));
        }

        if (isset($this->rawConfig[$entry]) && is_array($this->rawConfig[$entry])) {
            $handlerConfig = array_merge($handlerConfig, $this->rawConfig[$entry]);
        }

        if (! $handler->init($handlerConfig)) {
            throw new RuntimeException(sprintf("Impossible d'initialiser le gestionnaire de cache '%s'.", $entry));
        }

        return $this->resolvedHandlers[$index] = $handler;
    }

    /**
     * Notifie les écouteurs et journaux qu'une bascule failover vient de se produire.
     */
    protected function notifyFailover(string $handlerName, Throwable $exception): void
    {
        foreach ($this->failoverCallbacks as $callback) {
            try {
                $callback($handlerName, $exception);
            } catch (Throwable) {
            }
        }

        if (function_exists('service') && class_exists(\BlitzPHP\Container\Services::class)) {
            if (\BlitzPHP\Container\Services::has('event')) {
                service('event')->emit('cache:failed_over', $this, [
                    'handler'   => $handlerName,
                    'exception' => $exception,
                ]);
            }

            if (\BlitzPHP\Container\Services::has('logger')) {
                service('logger')->warning(sprintf(
                    'Bascule du cache failover suite à l\'échec du gestionnaire [%s] : %s',
                    $handlerName,
                    $exception->getMessage()
                ));
            }
        }
    }
}
