<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Config\Config;
use BlitzPHP\Spec\CliOutputHelper as COH;

use function Kahlan\expect;

describe('Commandes / Configuration (about, config:list, config:check, config:publish, config:cache, config:clear)', function (): void {
    beforeAll(function (): void {
        COH::setUpBeforeClass();
        $this->honeypotPath = config_path('honeypot');
    });

    afterAll(function (): void {
        if (is_file($this->honeypotPath)) {
            @unlink($this->honeypotPath);
        }
        Config::clearCache();
        COH::tearDownAfterClass();
    });

    beforeEach(function (): void {
        COH::setUp();
    });

    afterEach(function (): void {
        if (is_file($this->honeypotPath)) {
            @unlink($this->honeypotPath);
        }
        Config::clearCache();
        COH::tearDown();
    });

    $stripAnsi = static fn (string $output): string => (string) preg_replace('/\033\[[0-9;]*m/u', '', $output);

    it('Exécute about et about --json', function () use ($stripAnsi): void {
        command('about');
        expect($stripAnsi(COH::buffer()))->toContain('BlitzPHP');

        COH::tearDown();
        COH::setUp();
        command('about --json');
        $json = json_decode($stripAnsi(COH::buffer()), true);
        expect($json)->toBeA('array');
    });

    it('Exécute config:list avec filtres', function () use ($stripAnsi): void {
        command('config:list');
        expect($stripAnsi(COH::buffer()))->toContain('cache');

        COH::tearDown();
        COH::setUp();
        command('config:list --only-available');
        expect($stripAnsi(COH::buffer()))->toContain('Non publiées');

        COH::tearDown();
        COH::setUp();
        command('config:list --only-published');
        expect($stripAnsi(COH::buffer()))->toContain('Publiées');
    });

    it('Exécute config:check sur config valide, manquante et invalide', function () use ($stripAnsi): void {
        command('config:check app');
        expect($stripAnsi(COH::buffer()))->toContain('app');

        COH::tearDown();
        COH::setUp();
        command('config:check');
        expect($stripAnsi(COH::buffer()))->toContain('config:check app');

        COH::tearDown();
        COH::setUp();
        command('config:check nonexistent_cfg_xyz');
        expect($stripAnsi(COH::buffer()))->toContain('nonexistent_cfg_xyz');
    });

    it('Exécute config:publish (complet, --force, -c, inconnu, skip-on-missing)', function () use ($stripAnsi): void {
        command('config:publish honeypot');
        expect(is_file($this->honeypotPath))->toBe(true);
        expect($stripAnsi(COH::buffer()))->toContain('honeypot');

        COH::tearDown();
        COH::setUp();
        command('config:publish honeypot');
        expect($stripAnsi(COH::buffer()))->toContain('existe déjà');

        COH::tearDown();
        COH::setUp();
        command('config:publish honeypot --force');
        expect($stripAnsi(COH::buffer()))->toContain('publié');

        @unlink($this->honeypotPath);
        COH::tearDown();
        COH::setUp();
        command('config:publish unknown_xyz --skip-on-missing');
        expect($stripAnsi(COH::buffer()))->toContain('non reconnu');
    });

    it('Exécute config:cache et config:clear', function () use ($stripAnsi): void {
        command('config:cache');
        $cacheOut = $stripAnsi(COH::buffer());
        expect($cacheOut)->not->toBeEmpty();

        COH::tearDown();
        COH::setUp();
        command('config:clear');
        expect($stripAnsi(COH::buffer()))->not->toBeEmpty();
        expect(is_file(Config::cachePath()))->toBe(false);
    });
});
