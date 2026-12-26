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

describe('Commandes / ConfigPublish', function (): void {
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

    it('Refuse un fichier de configuration inconnu sans --skip-on-missing', function (): void {
        command('config:publish fichier_inexistant_xyz');
        expect(COH::buffer())->toContain('non reconnu');
    });

    it('Ignore un fichier inconnu avec --skip-on-missing', function (): void {
        command('config:publish fichier_inexistant_xyz --skip-on-missing');
        expect(COH::buffer())->toContain('0 fichier publié');
    });

    it('Refuse --config avec plusieurs fichiers ou --all', function (): void {
        command('config:publish app,cache --config=foo');
        expect(COH::buffer())->toContain('--config');

        COH::tearDown();
        COH::setUp();
        command('config:publish --all --config=foo');
        expect(COH::buffer())->toContain('--config');
    });

    it('Avertit quand le fichier existe déjà sans --force', function (): void {
        command('config:publish session');
        expect(COH::buffer())->toContain('existe déjà');
    });

    it('Publie un fichier temporaire filtré par clés et le nettoie ensuite', function (): void {
        $target = config_path('cache');
        $backup = is_file($target) ? file_get_contents($target) : null;

        try {
            @unlink($target);
            command('config:publish cache --config=cle_inexistante');
            expect(COH::buffer())->toContain('introuvable');

            COH::tearDown();
            COH::setUp();
            command('config:publish cache --config=cle_inexistante --skip-on-missing');
            expect(COH::buffer())->toContain('introuvable');

            COH::tearDown();
            COH::setUp();
            command('config:publish cache --config=handler');
            expect(is_file($target))->toBe(true);
            $content = (string) file_get_contents($target);
            expect($content)->toContain("'handler'");
            expect(COH::buffer())->toContain('publié');

            COH::tearDown();
            COH::setUp();
            command('config:publish cache --force');
            expect(COH::buffer())->toContain('publié');
        } finally {
            if ($backup !== null) {
                file_put_contents($target, $backup);
            } else {
                @unlink($target);
            }
        }
    });
});
