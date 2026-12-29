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

namespace BlitzPHP\Formatter;

use BlitzPHP\Exceptions\FormatException;

/**
 * Contrat commun pour tous les formateurs de données.
 */
interface FormatterInterface
{
    /**
     * Sérialise les données fournies dans le format cible.
     *
     * @throws FormatException
     */
    public function format(mixed $data): string;

    /**
     * Décode une chaîne formatée en tableau PHP.
     *
     * @return array<int|string, mixed>
     *
     * @throws FormatException
     */
    public function parse(string $data): array;

    /**
     * Retourne le type MIME canonique produit par ce formateur.
     */
    public function getMimeType(): string;
}
