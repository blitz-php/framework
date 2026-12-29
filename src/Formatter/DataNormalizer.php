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

use BackedEnum;
use BlitzPHP\Exceptions\FormatException;
use DateTimeInterface;
use InvalidArgumentException;
use JsonSerializable;
use SplObjectStorage;
use Stringable;
use Traversable;
use UnitEnum;

/**
 * Normalise récursivement des structures PHP arbitraires en tableaux/scalaires
 * sûrs pour la sérialisation (JSON, XML, CSV, NDJSON, etc.).
 */
final class DataNormalizer
{
    public function __construct(
        private readonly string $dateFormat = DateTimeInterface::ATOM,
        private readonly int $maxDepth = 512,
    ) {
        if ($this->maxDepth < 1) {
            throw new InvalidArgumentException('The maxDepth must be at least 1.');
        }
    }

    /**
     * Normalise une valeur quelconque en scalaires/tableaux.
     *
     * @throws FormatException
     */
    public function normalize(mixed $data): mixed
    {
        return $this->normalizeValue($data, new SplObjectStorage(), 0);
    }

    /**
     * Raccourci statique pour normaliser une valeur quelconque.
     *
     * @throws FormatException
     */
    public static function value(mixed $data, string $dateFormat = DateTimeInterface::ATOM, int $maxDepth = 512): mixed
    {
        return (new self($dateFormat, $maxDepth))->normalize($data);
    }

    /**
     * Raccourci statique pour normaliser une valeur en tableau.
     *
     * @return array<int|string, mixed>
     *
     * @throws FormatException
     */
    public static function toArray(mixed $data, string $dateFormat = DateTimeInterface::ATOM, int $maxDepth = 512): array
    {
        $normalized = (new self($dateFormat, $maxDepth))->normalize($data);

        if ($normalized === null) {
            return [];
        }

        return is_array($normalized) ? $normalized : [$normalized];
    }

    /**
     * Normalise récursivement une valeur avec détection des cycles et limite de profondeur.
     *
     * @param SplObjectStorage<object, null> $seen
     *
     * @throws FormatException
     */
    private function normalizeValue(mixed $data, SplObjectStorage $seen, int $depth): mixed
    {
        if ($depth > $this->maxDepth) {
            throw FormatException::maxDepthExceeded($this->maxDepth);
        }

        if ($data === null || is_scalar($data)) {
            return $data;
        }

        if (is_resource($data)) {
            throw FormatException::unsupportedType('resource');
        }

        if (is_array($data)) {
            $result = [];

            foreach ($data as $key => $value) {
                $result[$key] = $this->normalizeValue($value, $seen, $depth + 1);
            }

            return $result;
        }

        if (is_object($data)) {
            return $this->normalizeObject($data, $seen, $depth);
        }

        throw FormatException::unsupportedType(get_debug_type($data));
    }

    /**
     * Normalise un objet selon les contrats standards PHP.
     *
     * @param SplObjectStorage<object, null> $seen
     *
     * @throws FormatException
     */
    private function normalizeObject(object $object, SplObjectStorage $seen, int $depth): mixed
    {
        if ($object instanceof BackedEnum) {
            return $object->value;
        }

        if ($object instanceof UnitEnum) {
            return $object->name;
        }

        if ($object instanceof DateTimeInterface) {
            return $object->format($this->dateFormat);
        }

        if ($seen->offsetExists($object)) {
            throw FormatException::circularReference($object::class);
        }

        $seen->offsetSet($object);

        try {
            if (method_exists($object, 'toArray')) {
                return $this->normalizeValue($object->toArray(), $seen, $depth + 1);
            }

            if ($object instanceof JsonSerializable) {
                return $this->normalizeValue($object->jsonSerialize(), $seen, $depth + 1);
            }

            if ($object instanceof Traversable) {
                $result = [];

                foreach ($object as $key => $value) {
                    $result[$key] = $this->normalizeValue($value, $seen, $depth + 1);
                }

                return $result;
            }

            $vars = get_object_vars($object);

            if ($vars !== []) {
                $result = [];

                foreach ($vars as $key => $value) {
                    $result[$key] = $this->normalizeValue($value, $seen, $depth + 1);
                }

                return $result;
            }

            if ($object instanceof Stringable) {
                return (string) $object;
            }

            return [];
        } finally {
            $seen->offsetUnset($object);
        }
    }
}
