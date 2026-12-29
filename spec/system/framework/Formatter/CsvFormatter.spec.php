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

use function Kahlan\expect;

describe('CsvFormatter', function (): void {
    beforeEach(function (): void {
        $this->formatter = new CsvFormatter();
    });

    it('expose le type MIME text/csv', function (): void {
        expect($this->formatter->getMimeType())->toBe('text/csv');
    });

    describe('->format()', function (): void {
        it('formate un tableau simple et multidimensionnel en UTF-8 par défaut', function (): void {
            expect($this->formatter->format(['nom' => 'Jean', 'age' => 30]))
                ->toBe("nom,age\nJean,30\n");

            $data = [
                ['nom' => 'Jean', 'age' => 30],
                ['nom' => 'Marie', 'age' => 25],
            ];
            expect($this->formatter->format($data))
                ->toBe("nom,age\nJean,30\nMarie,25\n");
        });

        it('gère les tableaux vides, null et les clés non indexées à 0', function (): void {
            expect($this->formatter->format([]))->toBe('');
            expect($this->formatter->format(null))->toBe('');

            $filtered = [
                2 => ['nom' => 'Jean', 'age' => 30],
                5 => ['nom' => 'Marie', 'ville' => 'Paris'],
            ];

            expect($this->formatter->format($filtered))
                ->toBe("nom,age,ville\nJean,30,\nMarie,,Paris\n");
        });

        it('normalise booléens, null, tableaux et objets', function (): void {
            $data = [
                [
                    'nom'   => 'Éloïse',
                    'actif' => true,
                    'notes' => null,
                    'tags'  => ['a', 'b'],
                ],
            ];

            $csv = $this->formatter->format($data);
            expect($csv)->toContain('Éloïse,true,,');
            expect($csv)->toContain('"[""a"",""b""]"');
        });

        it('gère le BOM UTF-8 et la conversion UTF-16LE en opt-in', function (): void {
            $withBom = $this->formatter->withBom();
            $csvUtf8 = $withBom->format(['nom' => 'Éloïse']);
            expect(str_starts_with($csvUtf8, "\xEF\xBB\xBF"))->toBe(true);
            expect($this->formatter->parse($csvUtf8))->toBe([['nom' => 'Éloïse']]);

            $utf16   = $this->formatter->withEncoding('UTF-16LE')->withBom(true);
            $csv16   = $utf16->format([['nom' => 'Éloïse']]);
            expect(str_starts_with($csv16, "\xFF\xFE"))->toBe(true);
            expect($this->formatter->parse($csv16))->toBe([['nom' => 'Éloïse']]);
        });

        it('protège contre l\'injection de formules CSV en opt-in', function (): void {
            $safe = $this->formatter->withFormulaSanitization(true);
            $csv  = $safe->format([
                ['a' => '=SUM(A1:A2)', 'b' => '+cmd', 'c' => '-42.5', 'd' => '@eval'],
            ]);

            expect($csv)->toBe("a,b,c,d\n'=SUM(A1:A2),'+cmd,-42.5,'@eval\n");
        });

        it('supporte withHeaders(false)', function (): void {
            $noHeaders = $this->formatter->withHeaders(false);
            $csv       = $noHeaders->format([['Jean', 30], ['Marie', 25]]);

            expect($csv)->toBe("Jean,30\nMarie,25\n");
            expect($noHeaders->parse($csv))->toBe([['Jean', '30'], ['Marie', '25']]);
        });
    });

    describe('->parse()', function (): void {
        it('analyse une chaîne CSV en tableau (incluant multilignes et CRLF)', function (): void {
            $csv = "nom,bio\r\nJean,\"Ligne 1\nLigne 2\"\r\nMarie,Simple\r\n";

            expect($this->formatter->parse($csv))->toBe([
                ['nom' => 'Jean', 'bio' => "Ligne 1\nLigne 2"],
                ['nom' => 'Marie', 'bio' => 'Simple'],
            ]);
        });

        it('retourne un tableau vide pour une chaîne vide et l\'en-tête s\'il n\'y a qu\'une ligne', function (): void {
            expect($this->formatter->parse(''))->toBe([]);
            expect($this->formatter->parse("   \n  "))->toBe([]);
            expect($this->formatter->parse('nom,age,sexe'))->toBe(['nom', 'age', 'sexe']);
        });

        it('aligne les colonnes inégales en mode tolérant et lève FormatException en mode strict', function (): void {
            $csv = "nom,age\nJean\nMarie,25,extra";

            expect($this->formatter->parse($csv))->toBe([
                ['nom' => 'Jean', 'age' => ''],
                ['nom' => 'Marie', 'age' => '25'],
            ]);

            expect(fn () => $this->formatter->withStrict(true)->parse($csv))
                ->toThrow(new FormatException());
        });

        it('est symétrique en round-trip', function (): void {
            $data = [
                ['nom' => 'Jean', 'age' => '30', 'bio' => "Salut, \"monde\"\nSuite"],
                ['nom' => 'Éloïse', 'age' => '25', 'bio' => 'Simple'],
            ];

            expect($this->formatter->parse($this->formatter->format($data)))->toBe($data);
        });
    });

    describe('délimiteur et encadrement', function (): void {
        it('gère setDelimiter/getDelimiter et withDelimiter immutable', function (): void {
            $this->formatter->setDelimiter(';');
            expect($this->formatter->getDelimiter())->toBe(';');

            $this->formatter->setDelimiter('abc');
            expect($this->formatter->getDelimiter())->toBe('a');

            $this->formatter->setDelimiter('');
            expect($this->formatter->getDelimiter())->toBe(',');

            $clone = $this->formatter->withDelimiter(';');
            expect($clone)->not->toBe($this->formatter);
            expect($clone->getDelimiter())->toBe(';');
            expect($this->formatter->getDelimiter())->toBe(',');
        });

        it('gère setEnclosure/getEnclosure et withEnclosure immutable', function (): void {
            $this->formatter->setEnclosure("'");
            expect($this->formatter->getEnclosure())->toBe("'");

            $this->formatter->setEnclosure('abc');
            expect($this->formatter->getEnclosure())->toBe('a');

            $this->formatter->setEnclosure('');
            expect($this->formatter->getEnclosure())->toBe('"');

            $clone = $this->formatter->withEnclosure("'");
            expect($clone)->not->toBe($this->formatter);
            expect($clone->getEnclosure())->toBe("'");
            expect($this->formatter->getEnclosure())->toBe('"');
        });
    });
});
