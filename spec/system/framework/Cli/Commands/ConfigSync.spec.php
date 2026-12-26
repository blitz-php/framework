<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Spec\CliOutputHelper as COH;

use function Kahlan\expect;

describe('Commandes / ConfigSync', function (): void {
    beforeAll(function (): void {
        COH::setUpBeforeClass();
        $this->lockPath   = config_path('lock');
        $this->workerPath = config_path('worker');
    });

    afterAll(function (): void {
        if (is_file($this->lockPath)) {
            @unlink($this->lockPath);
        }
        if (is_file($this->workerPath)) {
            @unlink($this->workerPath);
        }
        COH::tearDownAfterClass();
    });

    beforeEach(function (): void {
        COH::setUp();

        $partialLockConfig = <<<'PHP'
            <?php

            return [
                'handler' => 'custom-file',
                'prefix'  => 'my_custom_prefix_',
            ];
            PHP;

        file_put_contents($this->lockPath, $partialLockConfig);
    });

    afterEach(function (): void {
        if (is_file($this->lockPath)) {
            @unlink($this->lockPath);
        }
        if (is_file($this->workerPath)) {
            @unlink($this->workerPath);
        }

        COH::tearDown();
    });

    $stripAnsi = static fn (string $output): string => (string) preg_replace('/\033\[[0-9;]*m/u', '', $output);

    it('Liste les configurations publiées et leurs nouvelles clés avec --list', function () use ($stripAnsi): void {
        command('config:sync --list');

        $output = $stripAnsi(COH::buffer());

        expect($output)->toContain('lock');
        expect($output)->toContain('fallback_handler');
        expect($output)->toContain('valid_handlers');
    });

    it('Prévisualise sans modifier le fichier avec --dry-run', function () use ($stripAnsi): void {
        $before = file_get_contents($this->lockPath);

        command('config:sync lock --dry-run');

        $output = $stripAnsi(COH::buffer());
        $after  = file_get_contents($this->lockPath);

        expect($output)->toContain('[dry-run]');
        expect($output)->toContain('fallback_handler');
        expect($after)->toBe($before);
    });

    it('Synchronise uniquement la clé spécifiée avec -k', function () use ($stripAnsi): void {
        command('config:sync lock -k fallback_handler');

        $output = $stripAnsi(COH::buffer());
        $data   = require $this->lockPath;

        expect($output)->toContain('fallback_handler');
        expect($data['handler'])->toBe('custom-file');
        expect($data['prefix'])->toBe('my_custom_prefix_');
        expect($data)->toContainKey('fallback_handler');
        expect($data)->not->toContainKey('valid_handlers');
        expect($data)->not->toContainKey('ttl');
    });

    it('Synchronise toutes les clés manquantes et génère un fichier PHP valide', function () use ($stripAnsi): void {
        command('config:sync lock');

        $output   = $stripAnsi(COH::buffer());
        $stubData = require SYST_PATH . 'Config/stubs/lock.php';
        $data     = require $this->lockPath;

        expect($output)->toContain("Configuration 'lock' synchronisée");
        expect($data['handler'])->toBe('custom-file');
        expect($data['prefix'])->toBe('my_custom_prefix_');
        expect(array_keys($data))->toContain(...array_keys($stubData));
    });

    it('Indique que la configuration est déjà à jour lorsque aucune clé ne manque', function () use ($stripAnsi): void {
        command('config:sync lock');
        COH::tearDown();
        COH::setUp();

        command('config:sync lock');

        $output = $stripAnsi(COH::buffer());

        expect($output)->toContain("est déjà à jour");
    });

    it('Refuse de synchroniser une configuration non publiée et suggère config:publish', function () use ($stripAnsi): void {
        expect(is_file($this->workerPath))->toBe(false);

        command('config:sync worker');

        $output = $stripAnsi(COH::buffer());

        expect($output)->toContain('config:publish worker');
        expect(is_file($this->workerPath))->toBe(false);
    });

    it('Retourne une erreur pour une configuration inconnue', function () use ($stripAnsi): void {
        command('config:sync unknown_config_xyz');

        $output = $stripAnsi(COH::buffer());

        expect($output)->toContain("Fichier de configuration 'unknown_config_xyz' non reconnu.");
    });

    it('Supporte --all --dry-run et --all', function () use ($stripAnsi): void {
        $configFiles = glob(config_path('') . '*.php') ?: [];
        $backups     = [];
        foreach ($configFiles as $file) {
            $backups[$file] = (string) file_get_contents($file);
        }

        try {
            $before = file_get_contents($this->lockPath);

            command('config:sync --all --dry-run');
            $dryOutput = $stripAnsi(COH::buffer());

            expect($dryOutput)->toContain('[dry-run]');
            expect($dryOutput)->toContain('lock');
            expect(file_get_contents($this->lockPath))->toBe($before);

            COH::tearDown();
            COH::setUp();

            command('config:sync --all');
            $syncOutput = $stripAnsi(COH::buffer());
            $data       = require $this->lockPath;

            expect($syncOutput)->toContain('lock');
            expect($data['handler'])->toBe('custom-file');
            expect($data)->toContainKey('valid_handlers');
        } finally {
            foreach ($backups as $file => $content) {
                file_put_contents($file, $content);
            }
        }
    });
});
