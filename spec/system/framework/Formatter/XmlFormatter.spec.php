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
use BlitzPHP\Formatter\XmlFormatter;

use function Kahlan\expect;

describe('XmlFormatter', function (): void {
    beforeEach(function (): void {
        $this->formatter = new XmlFormatter();
    });

    it('expose le type MIME application/xml', function (): void {
        expect($this->formatter->getMimeType())->toBe('application/xml');
    });

    describe('->format()', function (): void {
        it('formate un tableau simple et des tableaux imbriqués', function (): void {
            expect($this->formatter->format(['name' => 'John', 'age' => 30]))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><name>John</name><age>30</age></xml>\n");

            expect($this->formatter->format(['person' => ['name' => 'John', 'age' => 30]]))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><person><name>John</name><age>30</age></person></xml>\n");
        });

        it('normalise les objets imbriqués', function (): void {
            $data = (object) ['person' => (object) ['name' => 'John', 'age' => 30]];

            expect($this->formatter->format($data))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><person><name>John</name><age>30</age></person></xml>\n");
        });

        it('convertit les booléens en 1/0 et gère null', function (): void {
            $data = ['active' => true, 'inactive' => false, 'empty' => null];

            expect($this->formatter->format($data))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><active>1</active><inactive>0</inactive><empty></empty></xml>\n");
        });

        it('gère les clés numériques et assainit les noms de balises invalides', function (): void {
            expect($this->formatter->format(['items' => [1, 2, 3]]))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><items><item>1</item><item>2</item><item>3</item></items></xml>\n");

            expect($this->formatter->format(['123bad' => 'a', 'a b' => 'b', '!!!' => 'c']))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><_123bad>a</_123bad><ab>b</ab><item>c</item></xml>\n");
        });

        it('gère @attributes, _attributes (rétrocompatibilité) et @value', function (): void {
            $dataNew = ['element' => ['@attributes' => ['id' => '1', 'class' => 'test'], '@value' => 'content']];
            expect($this->formatter->format($dataNew))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><element id=\"1\" class=\"test\">content</element></xml>\n");

            $dataLegacy = ['element' => ['_attributes' => ['id' => '1', 'class' => 'test'], 'value' => 'content']];
            expect($this->formatter->format($dataLegacy))
                ->toBe("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<xml><element id=\"1\" class=\"test\"><value>content</value></element></xml>\n");
        });

        it('échappe correctement les caractères spéciaux XML', function (): void {
            $data = ['text' => 'AT&T <tag> "quoted"'];
            $xml  = $this->formatter->format($data);

            expect($xml)->toContain('AT&amp;T &lt;tag&gt; "quoted"');
            expect($this->formatter->parse($xml))->toBe($data);
        });

        it('supporte les modificateurs immutables', function (): void {
            $custom = $this->formatter
                ->withRootNode('response')
                ->withEncoding('UTF-8')
                ->withPrettyPrint(true)
                ->withAttributesKey('attr')
                ->withValueKey('text')
                ->withDefaultItemNode('entry');

            $xml = $custom->format(['node' => ['attr' => ['id' => '7'], 'text' => 'ok'], 0 => 'first']);

            expect($xml)->toContain('encoding="UTF-8"');
            expect($xml)->toContain("<response>\n");
            expect($xml)->toContain('<node id="7">ok</node>');
            expect($xml)->toContain('<entry>first</entry>');
        });
    });

    describe('->parse()', function (): void {
        it('analyse du XML simple, imbriqué et des éléments répétés', function (): void {
            $xml = '<?xml version="1.0" encoding="utf-8"?><response><name>John</name><age>30</age></response>';
            expect($this->formatter->parse($xml))->toBe(['name' => 'John', 'age' => '30']);

            $nested = '<?xml version="1.0" encoding="utf-8"?><xml><person><name>John</name><age>30</age></person></xml>';
            expect($this->formatter->parse($nested))->toBe(['person' => ['name' => 'John', 'age' => '30']]);

            $repeated = '<?xml version="1.0" encoding="utf-8"?><xml><item>a</item><item>b</item></xml>';
            expect($this->formatter->parse($repeated))->toBe(['item' => ['a', 'b']]);
        });

        it('gère les attributs, la valeur texte et CDATA', function (): void {
            $xml = '<?xml version="1.0" encoding="utf-8"?><xml><element id="1" class="test">content</element><raw><![CDATA[<ok>&]]></raw></xml>';

            expect($this->formatter->parse($xml))->toBe([
                'element' => ['@attributes' => ['id' => '1', 'class' => 'test'], '@value' => 'content'],
                'raw'     => '<ok>&',
            ]);
        });

        it('retourne un tableau vide pour une chaîne vide et encapsule un nœud racine scalaire', function (): void {
            expect($this->formatter->parse(''))->toBe([]);
            expect($this->formatter->parse('   '))->toBe([]);
            expect($this->formatter->parse('<xml>hello</xml>'))->toBe(['hello']);
        });

        it('lève FormatException pour un XML malformé', function (): void {
            expect(fn () => $this->formatter->parse('This is not valid XML'))
                ->toThrow(new FormatException());
        });

        it('est symétrique en round-trip', function (): void {
            $data = [
                'person' => [
                    '@attributes' => ['id' => '42'],
                    'name'        => 'Jean & Marie',
                    'note'        => ['@attributes' => ['lang' => 'fr'], '@value' => 'Bonjour'],
                ],
            ];

            expect($this->formatter->parse($this->formatter->format($data)))->toBe($data);
        });
    });
});
