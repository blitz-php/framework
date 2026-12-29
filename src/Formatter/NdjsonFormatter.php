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
use Traversable;

/**
 * Formateur NDJSON (Newline Delimited JSON / JSON Lines).
 */
class NdjsonFormatter implements FormatterInterface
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
        if ($data === null || $data === []) {
            return '';
        }

        $items = ($data instanceof Traversable || (is_array($data) && array_is_list($data)))
            ? $data
            : [$data];

        $lines = [];

        try {
            foreach ($items as $item) {
                $lines[] = json_encode($item, $this->flags | JSON_THROW_ON_ERROR, $this->depth);
            }
        } catch (JsonException $e) {
            throw FormatException::invalidJSON($e->getMessage());
        }

        return implode("\n", $lines);
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $data): array
    {
        if (trim($data) === '') {
            return [];
        }

        $lines  = preg_split('/\r\n|\n|\r/', $data) ?: [];
        $result = [];

        try {
            foreach ($lines as $line) {
                $trimmed = trim($line);

                if ($trimmed === '') {
                    continue;
                }

                $result[] = json_decode($trimmed, true, $this->depth, JSON_THROW_ON_ERROR);
            }
        } catch (JsonException $e) {
            throw FormatException::invalidJSON($e->getMessage());
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function getMimeType(): string
    {
        return 'application/x-ndjson';
    }

    /**
     * Retourne une nouvelle instance avec les options JSON spécifiées.
     */
    public function withFlags(int $flags): static
    {
        $clone        = clone $this;
        $clone->flags = $flags;

        return $clone;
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
}
