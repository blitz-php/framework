<?php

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
 * Encryption exception
 */
class EncryptionException extends RuntimeException
{
    use DebugTraceableTrait;

    /**
     * Lancée lorsqu'aucun pilote n'est présent dans la session de chiffrement active.
     */
    public static function noDriverRequested(): static
    {
        return new static(lang('Encryption.noDriverRequested'));
    }

    /**
     * Lancé lorsque le gestionnaire demandé n'est pas disponible.
     */
    public static function noHandlerAvailable(string $handler): static
    {
        return new static(lang('Encryption.noHandlerAvailable', [$handler]));
    }

    /**
     * Lancé lorsque le gestionnaire demandé est inconnu.
     */
    public static function unKnownHandler(?string $driver = null): static
    {
        return new static(lang('Encryption.unKnownHandler', [$driver]));
    }

    /**
     * Lancée lorsqu'aucune clé de démarrage n'est fournie pour la session de chiffrement en cours.
     */
    public static function needsStarterKey(): static
    {
        return new static(lang('Encryption.starterKeyNeeded'));
    }

    /**
     * Lancée lors du décryptage des données lorsqu'un problème ou une erreur s'est produite.
     */
    public static function authenticationFailed(): static
    {
        return new static(lang('Encryption.authenticationFailed'));
    }

    /**
     * Lancée lors du cryptage des données lorsqu'un problème ou une erreur s'est produite.
     */
    public static function encryptionFailed(): static
    {
        return new static(lang('Encryption.encryptionFailed'));
    }
}
