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

use RuntimeException;

/**
 * FormatException
 */
class FormatException extends RuntimeException implements ExceptionInterface
{
    use DebugTraceableTrait;

    /**
     * Levée lorsque la classe instanciée n'existe pas ou n'implémente pas FormatterInterface.
     */
    public static function invalidFormatter(string $class): static
    {
        return new static(lang('Format.invalidFormatter', [$class]));
    }

    /**
     * Levée lorsque l'encodage ou le décodage JSON échoue.
     */
    public static function invalidJSON(?string $error = null): static
    {
        return new static(lang('Format.invalidJSON', [$error]));
    }

    /**
     * Levée lorsque l'encodage ou le décodage XML échoue.
     */
    public static function invalidXml(?string $error = null): static
    {
        return new static(lang('Format.invalidXml', [$error]));
    }

    /**
     * Levée lorsque l'encodage ou le décodage CSV échoue.
     */
    public static function invalidCsv(?string $error = null): static
    {
        return new static(lang('Format.invalidCsv', [$error]));
    }

    /**
     * Levée lorsque le type MIME fourni n'a aucune classe Formatter définie.
     */
    public static function invalidMime(string $mime): static
    {
        return new static(lang('Format.invalidMime', [$mime]));
    }

    /**
     * Levée lorsqu'une extension PHP requise pour le formatage n'est pas installée.
     *
     * @codeCoverageIgnore
     */
    public static function missingExtension(?string $extension = null): static
    {
        if ($extension === null) {
            return new static(lang('Format.missingExtension'));
        }

        return new static(lang('Format.missingExtensionNamed', [$extension]));
    }

    /**
     * Levée lorsqu'une référence circulaire est détectée lors de la normalisation.
     */
    public static function circularReference(string $class): static
    {
        return new static(lang('Format.circularReference', [$class]));
    }

    /**
     * Levée lorsque la profondeur maximale de récursion est dépassée.
     */
    public static function maxDepthExceeded(int $depth): static
    {
        return new static(lang('Format.maxDepthExceeded', [$depth]));
    }

    /**
     * Levée lorsqu'un type de donnée ne peut pas être normalisé ou formaté.
     */
    public static function unsupportedType(string $type): static
    {
        return new static(lang('Format.unsupportedType', [$type]));
    }

    /**
     * Levée lorsque la sérialisation échoue pour un format donné.
     */
    public static function encodingFailed(string $format, ?string $error = null): static
    {
        return new static(lang('Format.encodingFailed', [$format, $error]));
    }
}
