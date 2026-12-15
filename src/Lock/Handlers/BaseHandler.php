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

use BlitzPHP\Contracts\Lock\LockHandlerInterface;
use BlitzPHP\Exceptions\LockException;
use BlitzPHP\Traits\InstanceConfigTrait;

/**
 * Classe de base abstraite pour les gestionnaires de verrous.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\LockEngine</a>
 */
abstract class BaseHandler implements LockHandlerInterface
{
    use InstanceConfigTrait;

    /**
     * Configuration par défaut du gestionnaire.
     *
     * - `prefix` : préfixe ajouté à toutes les clés de verrou.
     * - `ttl`    : durée de vie par défaut en secondes.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'prefix' => 'lock_',
        'ttl'    => 300,
    ];

    /**
     * {@inheritDoc}
     */
    public function init(array $config = []): bool
    {
        $this->setConfig($config);

        return true;
    }

    /**
     * Génère un jeton propriétaire aléatoire et unique.
     */
    protected function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Valide que l'identifiant de ressource n'est pas vide.
     *
     * @throws LockException Si la ressource est vide.
     */
    protected function ensureValidResource(string $resource): void
    {
        if ($resource === '') {
            throw LockException::forInvalidResource();
        }
    }

    /**
     * Génère la clé complète et préfixée correspondant à une ressource.
     *
     * @throws LockException Si la ressource est invalide.
     */
    protected function key(string $resource): string
    {
        $this->ensureValidResource($resource);

        $normalized = (string) preg_replace('/[\s]+/', '_', $resource);

        return (string) $this->getConfig('prefix', 'lock_') . $normalized;
    }

    /**
     * Résout le TTL effectif en priorisant une valeur explicite ou la configuration par défaut.
     */
    protected function resolveTtl(?int $ttl): int
    {
        return $ttl ?? (int) $this->getConfig('ttl', 300);
    }
}
