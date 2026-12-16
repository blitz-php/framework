<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Maintenance;

use BlitzPHP\Container\Services;
use BlitzPHP\Contracts\Maintenance\MaintenanceModeInterface;
use BlitzPHP\Maintenance\Handlers\CacheHandler;
use BlitzPHP\Maintenance\Handlers\FileHandler;
use InvalidArgumentException;

/**
 * Gestionnaire principal du mode maintenance de BlitzPHP.
 */
class MaintenanceManager implements MaintenanceModeInterface
{
    /**
     * Gestionnaires de maintenance résolus, indexés par nom.
     *
     * @var array<string, MaintenanceModeInterface>
     */
    protected array $handlers = [];

    /**
     * Liste d'URIs exclues ajoutées dynamiquement en plus de la configuration.
     *
     * @var list<string>
     */
    protected array $excludedUris = [];

    /**
     * Initialise le gestionnaire de maintenance.
     *
     * @param array<string, mixed> $config
     */
    public function __construct(
        protected array $config = [],
        ?MaintenanceModeInterface $handler = null,
    ) {
        if ($handler !== null) {
            $defaultName                  = $this->getDefaultHandlerName();
            $this->handlers[$defaultName] = $handler;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function activate(array $payload): void
    {
        $this->driver()->activate($payload);

        if (Services::has('event')) {
            Services::event()->emit('maintenance:enabled', $this, ['payload' => $payload]);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deactivate(): void
    {
        $this->driver()->deactivate();

        if (Services::has('event')) {
            Services::event()->emit('maintenance:disabled', $this);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function active(): bool
    {
        return $this->driver()->active();
    }

    /**
     * Alias explicite de `active()`.
     */
    public function isDown(): bool
    {
        return $this->active();
    }

    /**
     * {@inheritDoc}
     */
    public function data(): array
    {
        return $this->driver()->data();
    }

    /**
     * Retourne une instance de gestionnaire de maintenance par son nom (ou celui par défaut).
     */
    public function driver(?string $name = null): MaintenanceModeInterface
    {
        $name = $name ?: $this->getDefaultHandlerName();

        return $this->handlers[$name] ??= $this->resolveHandler($name);
    }

    /**
     * Ajoute une ou plusieurs URIs à exclure du mode maintenance.
     *
     * @param list<string>|string $uris
     */
    public function except(array|string $uris): static
    {
        $uris = is_array($uris) ? $uris : [$uris];

        foreach ($uris as $uri) {
            if (is_string($uri) && $uri !== '' && ! in_array($uri, $this->excludedUris, true)) {
                $this->excludedUris[] = $uri;
            }
        }

        return $this;
    }

    /**
     * Retourne la liste complète des URIs exclues (configuration + ajouts dynamiques).
     *
     * @return list<string>
     */
    public function getExcludedUris(): array
    {
        $configured = (array) ($this->config['except'] ?? []);

        return array_values(array_unique(array_merge($configured, $this->excludedUris)));
    }

    /**
     * Retourne le nom du gestionnaire configuré par défaut.
     */
    public function getDefaultHandlerName(): string
    {
        return (string) ($this->config['handler'] ?? 'file');
    }

    /**
     * Instancie le gestionnaire demandé.
     */
    protected function resolveHandler(string $name): MaintenanceModeInterface
    {
        $validHandlers = $this->config['valid_handlers'] ?? [
            'file'  => FileHandler::class,
            'cache' => CacheHandler::class,
        ];

        if ($name === 'file' && ! isset($validHandlers['file'])) {
            $validHandlers['file'] = FileHandler::class;
        }
        if ($name === 'cache' && ! isset($validHandlers['cache'])) {
            $validHandlers['cache'] = CacheHandler::class;
        }

        if (! isset($validHandlers[$name])) {
            throw new InvalidArgumentException(sprintf("Le gestionnaire de mode maintenance '%s' est inconnu.", $name));
        }

        $class = $validHandlers[$name];

        if ($class === FileHandler::class) {
            return new FileHandler($this->config['path'] ?? null);
        }

        if ($class === CacheHandler::class) {
            return new CacheHandler(
                Services::cache(),
                (string) ($this->config['cache_key'] ?? 'blitz_framework_maintenance_mode'),
            );
        }

        $instance = Services::container()->make($class, ['config' => $this->config]);

        if (! $instance instanceof MaintenanceModeInterface) {
            throw new InvalidArgumentException(sprintf(
                "Le gestionnaire '%s' doit implémenter %s.",
                $class,
                MaintenanceModeInterface::class,
            ));
        }

        return $instance;
    }
}
