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

namespace BlitzPHP\Exceptions;

/**
 * Exceptions liées au système de verrous atomiques.
 */
class LockException extends FrameworkException
{
    /**
     * Gestionnaire de verrous inconnu ou non pris en charge.
     */
    public static function unsupportedHandler(string $name): self
    {
        return new self(sprintf('Le gestionnaire de verrous "%s" n\'est pas pris en charge ou est invalide.', $name));
    }

    /**
     * Extension PHP requise manquante pour le gestionnaire demandé.
     */
    public static function forMissingExtension(string $extension, string $handler): self
    {
        return new self(sprintf('L\'extension PHP "%s" doit être activée pour utiliser le gestionnaire "%s".', $extension, $handler));
    }

    /**
     * Identifiant de ressource vide ou invalide.
     */
    public static function invalidResource(): self
    {
        return new self('L\'identifiant de la ressource à verrouiller doit être une chaîne non vide.');
    }

    /**
     * Durée de vie (TTL) négative.
     */
    public static function invalidTtl(): self
    {
        return new self('La durée de vie (TTL) du verrou doit être un entier positif ou nul.');
    }

    /**
     * Jeton propriétaire vide.
     */
    public static function invalidOwner(): self
    {
        return new self('Le jeton propriétaire du verrou ne peut pas être vide.');
    }
}
