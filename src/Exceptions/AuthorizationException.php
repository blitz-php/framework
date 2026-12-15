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

use BlitzPHP\Contracts\Http\StatusCode;
use Throwable;

/**
 * Exception levée lorsqu'une action ou une requête n'est pas autorisée (HTTP 403).
 */
class AuthorizationException extends HttpException
{
    /**
     * Constructeur.
     *
     * @param string         $message  Message d'erreur d'autorisation
     * @param int            $code     Code HTTP associé (403 par défaut)
     * @param Throwable|null $previous Exception précédente pour le chaînage
     */
    public function __construct(
        string $message = "Cette action n'est pas autorisée.",
        int $code = StatusCode::FORBIDDEN,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Crée une nouvelle exception de refus d'autorisation.
     */
    public static function deny(?string $message = null, int $code = StatusCode::FORBIDDEN): static
    {
        return new static($message ?? "Cette action n'est pas autorisée.", $code);
    }
}
