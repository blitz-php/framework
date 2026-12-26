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
use BlitzPHP\Maintenance\MaintenanceManager;
use BlitzPHP\Spec\CliOutputHelper as COH;

use function Kahlan\expect;

describe('Commandes / Utilitaires (env, inspiring, namespaces, route:list, down, up, sessions:clear)', function (): void {
    beforeAll(function (): void {
        COH::setUpBeforeClass();
    });

    afterAll(function (): void {
        COH::tearDownAfterClass();
    });

    beforeEach(function (): void {
        COH::setUp();
    });

    afterEach(function (): void {
        COH::tearDown();
    });

    $stripAnsi = static fn (string $output): string => (string) preg_replace('/\033\[[0-9;]*m/u', '', $output);

    it('Exécute env, inspiring, namespaces et route:list', function () use ($stripAnsi): void {
        command('env');
        expect($stripAnsi(COH::buffer()))->toContain('testing');

        COH::tearDown();
        COH::setUp();
        command('inspire');
        expect(trim($stripAnsi(COH::buffer())))->not->toBeEmpty();

        COH::tearDown();
        COH::setUp();
        command('namespaces');
        expect($stripAnsi(COH::buffer()))->toContain('BlitzPHP');

        COH::tearDown();
        COH::setUp();
        command('route:list');
        expect($stripAnsi(COH::buffer()))->toContain('GET');
    });

    it('Exécute down et up sur un MaintenanceManager temporaire', function () use ($stripAnsi): void {
        $dir     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_cli_maint_' . uniqid();
        $manager = new MaintenanceManager(['handler' => 'file', 'path' => $dir . DIRECTORY_SEPARATOR . 'down']);
        Services::override('maintenance', $manager);

        try {
            command('down --generate-secret --retry=60 --refresh=10 --message="Maintenance"');
            expect($manager->active())->toBe(true);
            expect($stripAnsi(COH::buffer()))->toContain('maintenance');

            COH::tearDown();
            COH::setUp();
            command('up');
            expect($manager->active())->toBe(false);
        } finally {
            $manager->deactivate();
            if (is_dir($dir)) {
                @rmdir($dir);
            }
            Services::resetSingle('maintenance');
        }
    });

    it('Exécute sessions:clear', function () use ($stripAnsi): void {
        command('sessions:clear');
        expect($stripAnsi(COH::buffer()))->not->toBeEmpty();
    });
});
