<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Exceptions\FormatException;
use BlitzPHP\Formatter\DataNormalizer;

use function Kahlan\expect;

describe('DataNormalizer', function (): void {
    beforeEach(function (): void {
        $this->normalizer = new DataNormalizer();
    });

    it('conserve les scalaires et null', function (): void {
        expect($this->normalizer->normalize(null))->toBeNull();
        expect($this->normalizer->normalize(true))->toBe(true);
        expect($this->normalizer->normalize(42))->toBe(42);
        expect($this->normalizer->normalize(3.14))->toBe(3.14);
        expect($this->normalizer->normalize('bonjour'))->toBe('bonjour');
    });

    it('normalise les tableaux et objets imbriqués sans clés avec octets nuls', function (): void {
        $object = new class {
            public string $public      = 'visible';
            protected string $hidden   = 'secret';
            private string $veryHidden = 'top-secret';
        };

        $result = $this->normalizer->normalize(['item' => $object]);

        expect($result)->toBe(['item' => ['public' => 'visible']]);
    });

    it('privilégie toArray() avant JsonSerializable', function (): void {
        $object = new class implements JsonSerializable {
            public function toArray(): array
            {
                return ['source' => 'toArray'];
            }

            public function jsonSerialize(): array
            {
                return ['source' => 'jsonSerialize'];
            }
        };

        expect($this->normalizer->normalize($object))->toBe(['source' => 'toArray']);
    });

    it('supporte JsonSerializable, Traversable et Stringable', function (): void {
        $jsonObject = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['ok' => true];
            }
        };

        $traversable = new ArrayIterator(['a' => 1, 'b' => 2]);

        $stringable = new class implements Stringable {
            public function __toString(): string
            {
                return 'texte';
            }
        };

        expect($this->normalizer->normalize($jsonObject))->toBe(['ok' => true]);
        expect($this->normalizer->normalize($traversable))->toBe(['a' => 1, 'b' => 2]);
        expect($this->normalizer->normalize($stringable))->toBe('texte');
        expect($this->normalizer->normalize(new stdClass()))->toBe([]);
    });

    it('supporte DateTimeInterface et les enums', function (): void {
        enum SampleUnitEnum
        {
            case Pending;
        }

        enum SampleBackedEnum: string
        {
            case Active = 'active';
        }

        $date       = new DateTimeImmutable('2026-01-15T10:30:00+00:00');
        $normalizer = new DataNormalizer('Y-m-d');

        expect($normalizer->normalize($date))->toBe('2026-01-15');
        expect($this->normalizer->normalize(SampleUnitEnum::Pending))->toBe('Pending');
        expect($this->normalizer->normalize(SampleBackedEnum::Active))->toBe('active');
    });

    it('autorise les références partagées non circulaires (DAG)', function (): void {
        $shared = (object) ['id' => 1];

        $result = $this->normalizer->normalize(['first' => $shared, 'second' => $shared]);

        expect($result)->toBe([
            'first'  => ['id' => 1],
            'second' => ['id' => 1],
        ]);
    });

    it('lève FormatException sur référence circulaire', function (): void {
        $a       = new stdClass();
        $b       = new stdClass();
        $a->next = $b;
        $b->next = $a;

        expect(fn () => $this->normalizer->normalize($a))
            ->toThrow(FormatException::circularReference(stdClass::class));
    });

    it('lève FormatException lorsque la profondeur maximale est dépassée', function (): void {
        $normalizer = new DataNormalizer(DateTimeInterface::ATOM, 2);
        $deep       = ['a' => ['b' => ['c' => 'trop profond']]];

        expect(fn () => $normalizer->normalize($deep))
            ->toThrow(FormatException::maxDepthExceeded(2));
    });

    it('lève FormatException pour une ressource', function (): void {
        $resource = fopen('php://memory', 'r+b');

        try {
            expect(fn () => $this->normalizer->normalize($resource))
                ->toThrow(FormatException::unsupportedType('resource'));
        } finally {
            fclose($resource);
        }
    });

    it('valide maxDepth >= 1 et fournit les raccourcis statiques', function (): void {
        expect(fn () => new DataNormalizer(DateTimeInterface::ATOM, 0))
            ->toThrow(new InvalidArgumentException('The maxDepth must be at least 1.'));

        expect(DataNormalizer::value((object) ['a' => 1]))->toBe(['a' => 1]);
        expect(DataNormalizer::toArray(null))->toBe([]);
        expect(DataNormalizer::toArray('valeur'))->toBe(['valeur']);
        expect(DataNormalizer::toArray(['a' => 1]))->toBe(['a' => 1]);
    });
});
