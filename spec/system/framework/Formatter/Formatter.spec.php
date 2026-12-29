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
use BlitzPHP\Formatter\CsvFormatter;
use BlitzPHP\Formatter\Formatter;
use BlitzPHP\Formatter\FormatterInterface;
use BlitzPHP\Formatter\JsonFormatter;
use BlitzPHP\Formatter\NdjsonFormatter;
use BlitzPHP\Formatter\XmlFormatter;

use function Kahlan\expect;

describe('Formatter', function (): void {
    beforeEach(function (): void {
        Formatter::reset();
        $this->formatter = new Formatter();
    });

    afterEach(function (): void {
        Formatter::reset();
    });

    describe('façade implémentant FormatterInterface', function (): void {
        it('implémente FormatterInterface et délègue par défaut au formateur JSON', function (): void {
            expect($this->formatter)->toBeAnInstanceOf(FormatterInterface::class);
            expect($this->formatter->getMimeType())->toBe('application/json');
            expect($this->formatter->format(['nom' => 'Jean']))->toBe('{"nom":"Jean"}');
            expect($this->formatter->parse('{"nom":"Jean"}'))->toBe(['nom' => 'Jean']);
        });

        it('bascule d\'adaptateur avec using() et se configure avec init()', function (): void {
            $xml = $this->formatter->using('xml')->format(['name' => 'John']);
            expect($this->formatter->getMimeType())->toBe('application/xml');
            expect($xml)->toContain('<xml><name>John</name></xml>');

            $this->formatter->init([
                'default' => 'csv',
                'options' => [
                    'csv' => ['delimiter' => ';'],
                ],
            ]);

            expect($this->formatter->getMimeType())->toBe('text/csv');
            expect($this->formatter->format(['a' => 1, 'b' => 2]))->toBe("a;b\n1;2\n");
        });

        it('proxy __call() gère les méthodes immutables, mutables et inexistantes', function (): void {
            $pretty = $this->formatter->using('json')->withPrettyPrint();
            expect($pretty)->toBeAnInstanceOf(Formatter::class);
            expect($pretty)->not->toBe($this->formatter);
            expect($pretty->format(['a' => 1]))->toContain("\n");
            expect($this->formatter->format(['a' => 1]))->toBe('{"a":1}');

            $csv = $this->formatter->using('csv');
            expect($csv->setDelimiter(';'))->toBe($csv);
            expect($csv->getDelimiter())->toBe(';');

            expect(fn () => $this->formatter->unknownMethod())
                ->toThrow(new BadMethodCallException());
        });
    });

    describe('::type() et ->get()', function (): void {
        it('renvoie le formateur correct pour tous les types MIME et alias par défaut', function (): void {
            expect(Formatter::type('application/json'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('text/json'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('json'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('application/xml'))->toBeAnInstanceOf(XmlFormatter::class);
            expect(Formatter::type('text/xml'))->toBeAnInstanceOf(XmlFormatter::class);
            expect(Formatter::type('xml'))->toBeAnInstanceOf(XmlFormatter::class);
            expect(Formatter::type('text/csv'))->toBeAnInstanceOf(CsvFormatter::class);
            expect(Formatter::type('application/csv'))->toBeAnInstanceOf(CsvFormatter::class);
            expect(Formatter::type('csv'))->toBeAnInstanceOf(CsvFormatter::class);
            expect(Formatter::type('application/x-ndjson'))->toBeAnInstanceOf(NdjsonFormatter::class);
            expect(Formatter::type('application/ndjson'))->toBeAnInstanceOf(NdjsonFormatter::class);
            expect(Formatter::type('ndjson'))->toBeAnInstanceOf(NdjsonFormatter::class);
            expect(Formatter::type('jsonl'))->toBeAnInstanceOf(NdjsonFormatter::class);
        });

        it('normalise la casse, les paramètres charset et les suffixes RFC 6839', function (): void {
            expect(Formatter::type('APPLICATION/JSON; charset=utf-8'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('application/problem+json'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('application/vnd.api+json'))->toBeAnInstanceOf(JsonFormatter::class);
            expect(Formatter::type('application/atom+xml'))->toBeAnInstanceOf(XmlFormatter::class);
        });

        it('transmet les options et fusionne les options par défaut configurées', function (): void {
            $formatter = new Formatter([
                'options' => [
                    'application/json' => ['flags' => JSON_PRETTY_PRINT],
                ],
            ]);

            expect($formatter->get('application/json')->format(['clé' => 'valeur']))->toContain("\n");
            expect(Formatter::type('json', ['flags' => JSON_PRETTY_PRINT])->format(['a' => 1]))->toContain("\n");
        });

        it('lève FormatException si le type MIME est invalide', function (): void {
            expect(fn () => Formatter::type('invalid/mime'))
                ->toThrow(FormatException::invalidMime('invalid/mime'));
        });

        it('lève FormatException pour une classe inexistante ou ne respectant pas FormatterInterface', function (): void {
            $this->formatter->register('test/missing', 'NonExistentFormatter');
            expect(fn () => $this->formatter->get('test/missing'))
                ->toThrow(FormatException::invalidFormatter('NonExistentFormatter'));

            $this->formatter->register('test/invalid', stdClass::class);
            expect(fn () => $this->formatter->get('test/invalid'))
                ->toThrow(FormatException::invalidFormatter(stdClass::class));

            $this->formatter->register('test/bad-callable', fn () => new stdClass());
            expect(fn () => $this->formatter->get('test/bad-callable'))
                ->toThrow(FormatException::invalidFormatter(stdClass::class));
        });
    });

    describe('registre extensible et intégration service()', function (): void {
        it('permet d\'enregistrer une instance, une factory callable et de supprimer une entrée', function (): void {
            $custom = new class implements FormatterInterface {
                public function format(mixed $data): string
                {
                    return 'CUSTOM:' . implode(',', (array) $data);
                }

                public function parse(string $data): array
                {
                    return explode(',', str_replace('CUSTOM:', '', $data));
                }

                public function getMimeType(): string
                {
                    return 'text/x-custom';
                }
            };

            $this->formatter->register('text/x-custom', $custom);
            expect($this->formatter->has('text/x-custom'))->toBe(true);
            expect($this->formatter->get('text/x-custom'))->toBe($custom);
            expect($this->formatter->supported())->toContain('text/x-custom');
            expect($this->formatter->all())->toContainKey('text/x-custom');

            $this->formatter->register('text/x-factory', fn (array $options) => new JsonFormatter($options['flags'] ?? JSON_UNESCAPED_UNICODE));
            expect($this->formatter->get('text/x-factory'))->toBeAnInstanceOf(JsonFormatter::class);

            $this->formatter->unregister('text/x-custom');
            expect($this->formatter->has('text/x-custom'))->toBe(false);
        });

        it('partage la même instance entre service("formatter") et Formatter::type()', function (): void {
            $custom = new class implements FormatterInterface {
                public function format(mixed $data): string
                {
                    return 'SHARED';
                }

                public function parse(string $data): array
                {
                    return ['SHARED'];
                }

                public function getMimeType(): string
                {
                    return 'text/x-shared';
                }
            };

            $shared = service('formatter');
            expect($shared)->toBeAnInstanceOf(Formatter::class);

            $shared->register('text/x-shared', $custom);
            expect(Formatter::type('text/x-shared'))->toBe($custom);
        });
    });

    describe('->negotiate()', function (): void {
        it('sélectionne le meilleur formateur selon l\'en-tête Accept', function (): void {
            $request = service('request')->withHeader('Accept', 'text/csv;q=0.5, application/xml;q=0.9');
            expect($this->formatter->negotiate($request))->toBeAnInstanceOf(XmlFormatter::class);

            $rfcRequest = service('request')->withHeader('Accept', 'application/problem+json');
            expect($this->formatter->negotiate($rfcRequest))->toBeAnInstanceOf(JsonFormatter::class);

            $emptyAccept = service('request')->withoutHeader('Accept');
            expect($this->formatter->negotiate($emptyAccept))->toBeAnInstanceOf(JsonFormatter::class);
            expect($this->formatter->negotiate($emptyAccept, 'xml'))->toBeAnInstanceOf(XmlFormatter::class);

            $excluded = service('request')->withHeader('Accept', 'application/json;q=0, application/xml;q=0.8');
            expect($this->formatter->negotiate($excluded))->toBeAnInstanceOf(XmlFormatter::class);

            $wildcard = service('request')->withHeader('Accept', '*/*');
            expect($this->formatter->negotiate($wildcard, 'csv'))->toBeAnInstanceOf(CsvFormatter::class);
        });
    });
});
