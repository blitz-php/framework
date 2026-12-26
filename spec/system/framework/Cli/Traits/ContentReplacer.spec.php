<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Cli\Traits\ContentReplacer;
use BlitzPHP\Spec\CliOutputHelper as COH;
use Dimtrovich\Console\Console as BaseConsole;

use function Kahlan\expect;

describe('Cli / Traits / ContentReplacer', function (): void {
    beforeAll(function (): void {
        COH::setUpBeforeClass();
    });

    afterAll(function (): void {
        COH::tearDownAfterClass();
    });

    beforeEach(function (): void {
        COH::setUp();
        $this->srcDir  = sys_get_temp_dir() . DS . 'blitz_cr_src_' . uniqid('', true);
        $this->distDir = sys_get_temp_dir() . DS . 'blitz_cr_dst_' . uniqid('', true);
        mkdir($this->srcDir, 0o777, true);
        mkdir($this->distDir, 0o777, true);

        $src  = $this->srcDir;
        $dist = $this->distDir;
        $this->cmd = new class ($src, $dist) extends Command {
            use ContentReplacer;

            protected string $name = 'test:replacer';

            public function __construct(string $src, string $dist)
            {
                $this->sourcePath = $src;
                $this->distPath   = $dist;
            }

            public function handle()
            {
                return EXIT_SUCCESS;
            }

            public function testSource(string $file): string { return $this->sourcePath($file); }
            public function testDist(string $file): string { return $this->distPath($file); }
            public function testCopyAndReplace(string $file, array $replaces): void { $this->copyAndReplace($file, $replaces); }
            public function testReplace(string $file, array $replaces): bool { return $this->replace($file, $replaces); }
            public function testAddContent(string $file, string $code, string $pattern, string $replace): void { $this->addContent($file, $code, $pattern, $replace); }
        };
        $app = new BaseConsole('BlitzPHP', '1.0');
        $this->cmd->initialize($app);
    });

    afterEach(function (): void {
        COH::tearDown();
        foreach ([$this->srcDir, $this->distDir] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($dir);
        }
    });

    it('Résout les chemins sourcePath et distPath', function (): void {
        $abs = $this->srcDir . DS . 'sample.txt';
        file_put_contents($abs, 'hello {NAME}');

        expect($this->cmd->testSource($abs))->toBe($abs);
        expect($this->cmd->testSource('sample.txt'))->toBe($abs);
        expect($this->cmd->testDist($abs))->toBe($abs);
        expect($this->cmd->testDist('sub/out.txt'))->toBe($this->distDir . DS . 'sub' . DS . 'out.txt');
    });

    it('Copie, remplace et ajoute du contenu dans un fichier', function (): void {
        file_put_contents($this->srcDir . DS . 'sample.txt', 'hello {NAME}');

        $this->cmd->testCopyAndReplace('sample.txt', ['{NAME}' => 'Blitz']);
        $target = $this->distDir . DS . 'sample.txt';
        expect(file_get_contents($target))->toBe('hello Blitz');

        expect($this->cmd->testReplace('sample.txt', ['{MISSING}' => 'X']))->toBe(false);
        expect($this->cmd->testReplace('sample.txt', ['Blitz' => 'World']))->toBe(true);
        expect(file_get_contents($target))->toBe('hello World');

        $this->cmd->testAddContent('sample.txt', '!', '/World/', 'World!');
        expect(file_get_contents($target))->toBe('hello World!');

        $this->cmd->testAddContent('sample.txt', '!', '/World/', 'World!!');
        expect(COH::buffer())->toContain('ignoré');
    });

    it('Crée les sous-répertoires manquants lors de copyAndReplace', function (): void {
        mkdir($this->srcDir . DS . 'nested', 0o777, true);
        file_put_contents($this->srcDir . DS . 'nested' . DS . 'file.txt', 'val={V}');

        $this->cmd->testCopyAndReplace('nested/file.txt', ['{V}' => '42']);
        expect(file_get_contents($this->distDir . DS . 'nested' . DS . 'file.txt'))->toBe('val=42');
    });
});
