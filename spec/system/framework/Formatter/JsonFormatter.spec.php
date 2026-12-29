<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Container\Services;
use BlitzPHP\Exceptions\FormatException;
use BlitzPHP\Formatter\JsonFormatter;
use BlitzPHP\Http\Request;

use function Kahlan\expect;

describe('JsonFormatter', function (): void {
    beforeEach(function (): void {
        $this->formatter = new JsonFormatter();
    });

    it('expose le type MIME application/json', function (): void {
        expect($this->formatter->getMimeType())->toBe('application/json');
    });

    describe('->format()', function (): void {
        it('formate un tableau simple en JSON', function (): void {
            $data     = ['nom' => 'Jean', 'age' => 30];
            $expected = '{"nom":"Jean","age":30}';
            expect($this->formatter->format($data))->toBe($expected);
        });

        it('gère les caractères Unicode et les barres obliques non échappés', function (): void {
            expect($this->formatter->format(['nom' => 'Éloïse']))->toBe('{"nom":"Éloïse"}');
            expect($this->formatter->format(['url' => 'http://exemple.com/chemin/vers/ressource']))
                ->toBe('{"url":"http://exemple.com/chemin/vers/ressource"}');
        });

        it('ignore totalement le paramètre de requête callback (pas de couplage HTTP)', function (): void {
            $request = service('request');

            Services::override(
                Request::class,
                $request->withQueryParams(['callback' => 'maFonction']),
            );

            try {
                expect($this->formatter->format(['nom' => 'Jean']))->toBe('{"nom":"Jean"}');
            } finally {
                Services::override(Request::class, $request);
            }
        });

        it('supporte les modificateurs immutables withPrettyPrint, withFlags et withDepth', function (): void {
            $pretty = $this->formatter->withPrettyPrint();

            expect($pretty)->not->toBe($this->formatter);
            expect($pretty->format(['a' => 1]))->toContain("\n");
            expect($this->formatter->format(['a' => 1]))->toBe('{"a":1}');

            $compact = $pretty->withPrettyPrint(false);
            expect($compact->format(['a' => 1]))->toBe('{"a":1}');

            $escaped = $this->formatter->withFlags(0);
            expect($escaped->getFlags())->toBe(0);
            expect($escaped->format(['url' => 'a/b']))->toBe('{"url":"a\/b"}');

            $shallow = $this->formatter->withDepth(2);
            expect($shallow->getDepth())->toBe(2);
            expect(fn () => $shallow->format(['a' => ['b' => ['c' => 1]]]))
                ->toThrow(new FormatException());

            expect(fn () => new JsonFormatter(JsonFormatter::DEFAULT_FLAGS, 0))
                ->toThrow(new InvalidArgumentException('The JSON depth must be at least 1.'));
        });

        it('lève FormatException sur données non encodables', function (): void {
            expect(fn () => $this->formatter->format(['bad' => NAN]))
                ->toThrow(new FormatException());

            expect(fn () => $this->formatter->format(['bad' => "\xB1\x31"]))
                ->toThrow(new FormatException());
        });
    });

    describe('->parse()', function (): void {
        it('analyse une chaîne JSON en tableau', function (): void {
            $json     = '{"nom":"Jean","age":30}';
            $expected = ['nom' => 'Jean', 'age' => 30];
            expect($this->formatter->parse($json))->toBe($expected);
        });

        it('retourne un tableau vide pour une chaîne vide, des espaces ou null JSON', function (): void {
            expect($this->formatter->parse(''))->toBe([]);
            expect($this->formatter->parse('   '))->toBe([]);
            expect($this->formatter->parse('null'))->toBe([]);
        });

        it('encapsule un scalaire JSON valide dans un tableau', function (): void {
            expect($this->formatter->parse('"hello"'))->toBe(['hello']);
            expect($this->formatter->parse('42'))->toBe([42]);
        });

        it('lève FormatException sur JSON invalide', function (): void {
            expect(fn () => $this->formatter->parse('{invalid}'))
                ->toThrow(new FormatException());
        });

        it('est symétrique en round-trip', function (): void {
            $data = ['user' => ['nom' => 'Éloïse', 'url' => 'https://example.test/a/b', 'tags' => ['php', 'blitz']]];
            expect($this->formatter->parse($this->formatter->format($data)))->toBe($data);
        });
    });
});
