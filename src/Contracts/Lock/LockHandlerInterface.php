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
 * Contrat des gestionnaires de verrous distribués.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\LockInterface</a>
 */
interface LockHandlerInterface
{
    /**
     * Initialise le gestionnaire de verrous avec la configuration fournie.
     *
     * @param array<string, mixed> $config Options de configuration du gestionnaire.
     */
    public function init(array $config = []): bool;

    /**
     * Tente d'acquérir de façon atomique un verrou pour la ressource donnée.
     *
     * @param string      $resource Identifiant de la ressource à verrouiller.
     * @param int         $ttl      Durée de vie du verrou en secondes (`0` = sans expiration automatique).
     * @param string|null $owner    Jeton identifiant le propriétaire du verrou.
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool;

    /**
     * Libère le verrou uniquement s'il appartient toujours au propriétaire indiqué.
     *
     * @param string $resource Identifiant de la ressource verrouillée.
     * @param string $owner    Jeton du propriétaire attendu.
     */
    public function release(string $resource, string $owner): bool;

    /**
     * Libère le verrou de force, sans vérifier son propriétaire actuel.
     *
     * @param string $resource Identifiant de la ressource verrouillée.
     */
    public function forceRelease(string $resource): bool;

    /**
     * Prolonge la durée de vie d'un verrou détenu par le propriétaire indiqué.
     *
     * @param string   $resource Identifiant de la ressource verrouillée.
     * @param string   $owner    Jeton du propriétaire attendu.
     * @param int|null $ttl      Nouvelle durée de vie en secondes (`null` = durée par défaut du gestionnaire).
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool;

    /**
     * Vérifie si la ressource est actuellement verrouillée.
     *
     * @param string $resource Identifiant de la ressource à vérifier.
     */
    public function isLocked(string $resource): bool;

    /**
     * Retourne le jeton du propriétaire actuel du verrou, ou `null` s'il n'est pas verrouillé.
     *
     * @param string $resource Identifiant de la ressource.
     */
    public function getOwner(string $resource): ?string;
}
