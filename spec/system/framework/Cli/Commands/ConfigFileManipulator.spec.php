<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cli\Commands\Config\ConfigFileManipulator;

use function Kahlan\expect;

describe('Commandes / ConfigFileManipulator', function (): void {
    beforeEach(function (): void {
        $this->manipulator = new ConfigFileManipulator();
    });

    describe('parse()', function (): void {
        it('Extrait les declares, uses, commentaires et clés de premier niveau', function (): void {
            $source = <<<'PHP'
                <?php

                declare(strict_types=1);

                use Foo\Bar\Baz;

                /**
                 * Header comment
                 */
                return [
                    // Commentaire first
                    'first' => 'one',

                    /** Docblock second */
                    'second' => Baz::class,
                ];
                PHP;

            $parsed = $this->manipulator->parse($source);

            expect($parsed)->not->toBeNull();
            expect($parsed['declares'])->toBe(['declare(strict_types=1);']);
            expect(count($parsed['uses']))->toBe(1);
            expect($parsed['uses'][0]['symbols'])->toBe(['Baz']);
            expect(array_keys($parsed['entries']))->toBe(['first', 'second']);
            expect($parsed['lastSigTextInArray'])->toBe(',');
        });

        it('Gère l\'interpolation ${var} sans casser la profondeur de tableau', function (): void {
            $source = <<<'PHP'
                <?php

                $prefix = 'app';

                return [
                    'interpolated' => "value_${prefix}",
                    'after' => 'still-parsed',
                ];
                PHP;

            $parsed = $this->manipulator->parse($source);

            expect($parsed)->not->toBeNull();
            expect(array_keys($parsed['entries']))->toBe(['interpolated', 'after']);
        });

        it('Gère la syntaxe return array(...)', function (): void {
            $source = <<<'PHP'
                <?php

                return array(
                    'a' => 1,
                    'b' => 2
                );
                PHP;

            $parsed = $this->manipulator->parse($source);

            expect($parsed)->not->toBeNull();
            expect(array_keys($parsed['entries']))->toBe(['a', 'b']);
            expect($parsed['lastSigTextInArray'])->toBe('2');
        });

        it('Retourne null si le fichier ne retourne pas un tableau littéral', function (): void {
            $source = <<<'PHP'
                <?php

                $data = ['a' => 1];

                return $data;
                PHP;

            expect($this->manipulator->parse($source))->toBeNull();
        });
    });

    describe('findMissingKeys()', function (): void {
        it('Retourne les clés présentes dans la source mais absentes de la destination', function (): void {
            $source = <<<'PHP'
                <?php

                return [
                    'a' => 1,
                    'b' => 2,
                    'c' => 3,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                return [
                    'a' => 99,
                    'custom' => true,
                ];
                PHP;

            expect($this->manipulator->findMissingKeys($source, $dest))->toBe(['b', 'c']);
        });

        it('Retourne null si la destination est non analysable', function (): void {
            $source = "<?php\nreturn ['a' => 1];\n";
            $dest   = "<?php\n\$x = [];\nreturn \$x;\n";

            expect($this->manipulator->findMissingKeys($source, $dest))->toBeNull();
        });
    });

    describe('appendKeys()', function (): void {
        it('Ajoute les clés manquantes avec leurs commentaires tout en préservant l\'existant et les expressions env()', function (): void {
            $source = <<<'PHP'
                <?php

                return [
                    'driver' => env('my.driver', 'default'),

                    /**
                     * Nouvelle option timeout
                     */
                    'timeout' => 30,

                    // Option retries
                    'retries' => 3,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                return [
                    // Valeur personnalisée
                    'driver' => env('my.driver', 'custom'),
                ];
                PHP;

            $updated = $this->manipulator->appendKeys($source, $dest, ['timeout', 'retries']);

            expect($updated)->not->toBeNull();
            expect($updated)->toContain("// Valeur personnalisée");
            expect($updated)->toContain("env('my.driver', 'custom')");
            expect($updated)->toContain("Nouvelle option timeout");
            expect($updated)->toContain("'timeout' => 30,");
            expect($updated)->toContain("// Option retries");
            expect($updated)->toContain("'retries' => 3,");

            $result = eval(substr($updated, 5));
            expect($result)->toBe([
                'driver'  => 'custom',
                'timeout' => 30,
                'retries' => 3,
            ]);
        });

        it('Ajoute une virgule manquante après la dernière entrée existante', function (): void {
            $source = <<<'PHP'
                <?php

                return [
                    'a' => 1,
                    'b' => 2,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                return [
                    'a' => 10
                ];
                PHP;

            $updated = $this->manipulator->appendKeys($source, $dest, ['b']);

            expect($updated)->not->toBeNull();
            $result = eval(substr($updated, 5));
            expect($result)->toBe(['a' => 10, 'b' => 2]);
        });

        it('Gère un tableau destination vide', function (): void {
            $source = <<<'PHP'
                <?php

                return [
                    'a' => 1,
                    'b' => 2,
                ];
                PHP;

            $dest = "<?php\n\nreturn [];\n";

            $updated = $this->manipulator->appendKeys($source, $dest, ['a', 'b']);

            expect($updated)->not->toBeNull();
            $result = eval(substr($updated, 5));
            expect($result)->toBe(['a' => 1, 'b' => 2]);
        });

        it('Gère la syntaxe return array(...) dans la destination', function (): void {
            $source = <<<'PHP'
                <?php

                return [
                    'a' => 1,
                    'b' => 2,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                return array(
                    'a' => 5
                );
                PHP;

            $updated = $this->manipulator->appendKeys($source, $dest, ['b']);

            expect($updated)->not->toBeNull();
            $result = eval(substr($updated, 5));
            expect($result)->toBe(['a' => 5, 'b' => 2]);
        });

        it('Importe les instructions use manquantes sans dupliquer celles déjà présentes', function (): void {
            $source = <<<'PHP'
                <?php

                use App\ExistingHandler;
                use App\NewHandler;
                use App\UnusedHandler;

                return [
                    'existing' => ExistingHandler::class,
                    'new'      => NewHandler::class,
                    'unused'   => UnusedHandler::class,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                use App\ExistingHandler;

                return [
                    'existing' => ExistingHandler::class,
                ];
                PHP;

            $updated = $this->manipulator->appendKeys($source, $dest, ['new']);

            expect($updated)->not->toBeNull();
            expect(substr_count($updated, 'use App\ExistingHandler;'))->toBe(1);
            expect($updated)->toContain('use App\NewHandler;');
            expect($updated)->not->toContain('UnusedHandler');

            $result = eval(substr($updated, 5));
            expect($result)->toBe([
                'existing' => 'App\ExistingHandler',
                'new'      => 'App\NewHandler',
            ]);
        });

        it('Insère les use manquants avant return lorsque la destination n\'a pas encore de use', function (): void {
            $source = <<<'PHP'
                <?php

                use App\SomeClass;

                return [
                    'item' => SomeClass::class,
                ];
                PHP;

            $dest = <<<'PHP'
                <?php

                return [];
                PHP;

            $updated = $this->manipulator->appendKeys($source, $dest, ['item']);

            expect($updated)->not->toBeNull();
            expect(strpos($updated, 'use App\SomeClass;'))->toBeLessThan(strpos($updated, 'return ['));
            $result = eval(substr($updated, 5));
            expect($result)->toBe(['item' => 'App\SomeClass']);
        });
    });

    describe('buildReducedConfig()', function (): void {
        it('Génère une configuration réduite avec uniquement les clés et imports requis', function (): void {
            $source = <<<'PHP'
                <?php

                use App\Alpha;
                use App\Beta;

                return [
                    'alpha' => Alpha::class,
                    'beta'  => Beta::class,
                ];
                PHP;

            $parsed  = $this->manipulator->parse($source);
            $reduced = $this->manipulator->buildReducedConfig($parsed, ['beta']);

            expect($reduced)->toContain('use App\Beta;');
            expect($reduced)->not->toContain('use App\Alpha;');
            expect($reduced)->toContain("'beta'");
            expect($reduced)->not->toContain("'alpha'");

            $result = eval(substr($reduced, 5));
            expect($result)->toBe(['beta' => 'App\Beta']);
        });
    });
});
