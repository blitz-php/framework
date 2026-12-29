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
use InvalidArgumentException;
use JsonException;

/**
 * Formateur de données JSON conforme et strict.
 */
class JsonFormatter implements FormatterInterface
{
    public const DEFAULT_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * @param int<1, max> $depth Profondeur maximale d'encodage/décodage.
     */
    public function __construct(
        private int $flags = self::DEFAULT_FLAGS,
        private int $depth = 512,
    ) {
        if ($this->depth < 1) {
            throw new InvalidArgumentException('The JSON depth must be at least 1.');
        }
    }

    /**
     * {@inheritDoc}
     */
    public function format(mixed $data): string
    {
        try {
            return json_encode($data, $this->flags | JSON_THROW_ON_ERROR, $this->depth);
        } catch (JsonException $e) {
            throw FormatException::invalidJSON($e->getMessage());
        }
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $data): array
    {
        $trimmed = trim($data);

        if ($trimmed === '') {
            return [];
        }

        try {
            $decoded = json_decode($trimmed, true, $this->depth, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw FormatException::invalidJSON($e->getMessage());
        }

        if (is_array($decoded)) {
            return $decoded;
        }

        return $decoded === null ? [] : [$decoded];
    }

    /**
     * {@inheritDoc}
     */
    public function getMimeType(): string
    {
        return 'application/json';
    }

    /**
     * Retourne une nouvelle instance avec les options json_encode/json_decode spécifiées.
     */
    public function withFlags(int $flags): static
    {
        $clone        = clone $this;
        $clone->flags = $flags;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec l'indentation activée ou désactivée.
     */
    public function withPrettyPrint(bool $pretty = true): static
    {
        $flags = $pretty
            ? ($this->flags | JSON_PRETTY_PRINT)
            : ($this->flags & ~JSON_PRETTY_PRINT);

        return $this->withFlags($flags);
    }

    /**
     * Retourne une nouvelle instance avec la profondeur maximale spécifiée.
     *
     * @param int<1, max> $depth
     */
    public function withDepth(int $depth): static
    {
        if ($depth < 1) {
            throw new InvalidArgumentException('The JSON depth must be at least 1.');
        }

        $clone        = clone $this;
        $clone->depth = $depth;

        return $clone;
    }

    /**
     * Retourne les options JSON actives.
     */
    public function getFlags(): int
    {
        return $this->flags;
    }

    /**
     * Retourne la profondeur maximale active.
     *
     * @return int<1, max>
     */
    public function getDepth(): int
    {
        return $this->depth;
    }
}
