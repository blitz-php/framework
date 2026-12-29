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
use BlitzPHP\Formatter\NdjsonFormatter;

use function Kahlan\expect;

describe('NdjsonFormatter', function (): void {
    beforeEach(function (): void {
        $this->formatter = new NdjsonFormatter();
    });

    it('expose le type MIME application/x-ndjson', function (): void {
        expect($this->formatter->getMimeType())->toBe('application/x-ndjson');
    });

    it('formate une liste, un Traversable, un objet associatif ou une entrée vide', function (): void {
        expect($this->formatter->format(null))->toBe('');
        expect($this->formatter->format([]))->toBe('');

        expect($this->formatter->format([['id' => 1], ['id' => 2]]))
            ->toBe("{\"id\":1}\n{\"id\":2}");

        $generator = (function (): Generator {
            yield ['name' => 'Éloïse'];
            yield ['url' => 'https://example.test/a'];
        })();

        expect($this->formatter->format($generator))
            ->toBe("{\"name\":\"Éloïse\"}\n{\"url\":\"https://example.test/a\"}");

        expect($this->formatter->format(['single' => true]))
            ->toBe('{"single":true}');
    });

    it('analyse plusieurs lignes en ignorant les lignes vides', function (): void {
        $ndjson = "{\"id\":1}\r\n\n  {\"id\":2}  \r\n";

        expect($this->formatter->parse($ndjson))->toBe([['id' => 1], ['id' => 2]]);
        expect($this->formatter->parse(''))->toBe([]);
        expect($this->formatter->parse("   \n  "))->toBe([]);
    });

    it('lève FormatException sur JSON invalide à l\'encodage ou au décodage', function (): void {
        expect(fn () => $this->formatter->format([['bad' => NAN]]))
            ->toThrow(new FormatException());

        expect(fn () => $this->formatter->parse("{\"ok\":true}\n{invalid}"))
            ->toThrow(new FormatException());
    });

    it('supporte withFlags, withDepth et est symétrique en round-trip', function (): void {
        $data = [['id' => 1, 'label' => 'un'], ['id' => 2, 'label' => 'deux']];

        expect($this->formatter->parse($this->formatter->format($data)))->toBe($data);

        $escaped = $this->formatter->withFlags(0);
        expect($escaped->format(['url' => 'a/b']))->toBe('{"url":"a\/b"}');

        $shallow = $this->formatter->withDepth(2);
        expect(fn () => $shallow->format([['a' => ['b' => ['c' => 1]]]]))
            ->toThrow(new FormatException());

        expect(fn () => new NdjsonFormatter(NdjsonFormatter::DEFAULT_FLAGS, 0))
            ->toThrow(new InvalidArgumentException('The JSON depth must be at least 1.'));
    });
});
