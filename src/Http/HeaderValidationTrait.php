<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Http;

use InvalidArgumentException;

/**
 * Validation partagée pour les mutations d'en-têtes des messages PSR-7.
 *
 * @credit CakePHP 6 <a href="https://cakephp.org">Cake\Http\HeaderValidationTrait</a>
 */
trait HeaderValidationTrait
{
    /**
     * Valide un nom d'en-tête HTTP (token RFC 7230).
     *
     * @phpstan-assert non-empty-string $name
     *
     * @throws InvalidArgumentException Lorsque le nom n'est pas un token RFC 7230 valide.
     */
    protected function assertHeaderName(string $name): void
    {
        if (! preg_match('/^[a-zA-Z0-9\'`#$%&*+.^_|~!-]+$/D', $name)) {
            throw new InvalidArgumentException(sprintf('`%s` n\'est pas un nom d\'en-tête valide.', $name));
        }
    }

    /**
     * Valide et normalise les valeurs d'en-tête HTTP.
     *
     * @param mixed $values Une valeur d'en-tête ou une liste de valeurs.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException Lorsqu'une valeur est invalide.
     */
    protected function filterHeaderValue(mixed $values): array
    {
        if (! is_array($values)) {
            $values = [$values];
        }
        if ($values === []) {
            throw new InvalidArgumentException(
                'Valeur d\'en-tête invalide : doit être une chaîne ou un tableau de chaînes ; ne peut pas être un tableau vide.',
            );
        }

        $result = [];

        foreach ($values as $value) {
            if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                throw new InvalidArgumentException(sprintf(
                    'Type de valeur d\'en-tête invalide ; doit être une chaîne ou un nombre ; `%s` reçu.',
                    get_debug_type($value),
                ));
            }
            $value = (string) $value;

            // Rejette les injections CRLF et caractères non visibles (seul le folding CRLF + espace/tab RFC 7230 est accepté).
            if (
                preg_match("#(?:(?<!\r)\n|\r(?!\n)|\r\n(?![ \t]))#", $value)
                || preg_match('/[^\x09\x0a\x0d\x20-\x7E\x80-\xFF]/', $value)
            ) {
                throw new InvalidArgumentException(sprintf('`%s` n\'est pas une valeur d\'en-tête valide.', $value));
            }

            // Normalise le line folding en espace simple et supprime les espaces optionnels en bordure.
            $result[] = trim(str_replace(["\r\n\t", "\r\n "], ' ', $value), "\t ");
        }

        return $result;
    }
}
