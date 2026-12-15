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
 * Gestionnaire de verrous factice (ne verrouille rien réellement).
 *
 * Utile pour désactiver le verrouillage en développement ou comme gestionnaire de secours.
 * À ne pas utiliser en production lorsque la protection contre les accès concurrents est requise.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\Engine\NullLockEngine</a>
 */
class NullHandler extends BaseHandler
{
    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $this->ensureValidResource($resource);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        $this->ensureValidResource($resource);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        $this->ensureValidResource($resource);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        $this->ensureValidResource($resource);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function isLocked(string $resource): bool
    {
        $this->ensureValidResource($resource);

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function getOwner(string $resource): ?string
    {
        $this->ensureValidResource($resource);

        return null;
    }
}
