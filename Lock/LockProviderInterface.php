<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Contracts\Lock;

/**
 * Contrat des fournisseurs capables de créer et de restaurer des verrous.
 *
 * @credit <a href="http://www.laravel.com">Laravel - Illuminate\Contracts\Cache\LockProvider</a>
 */
interface LockProviderInterface
{
    /**
     * Obtient une instance de verrou pour le nom donné.
     */
    public function lock(string $name, int $seconds = 0, ?string $owner = null): LockInterface;

    /**
     * Restaure une instance de verrou à partir d'un jeton propriétaire existant.
     */
    public function restoreLock(string $name, string $owner, int $seconds = 0): LockInterface;
}
