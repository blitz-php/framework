<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Facades\Fs;
use BlitzPHP\Spec\CliOutputHelper as COH;

use function Kahlan\expect;

describe('Commandes / MakeTest', function (): void {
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

        foreach (['Feature', 'Unit', 'Console', 'Browser'] as $suite) {
            $dir = TEST_PATH . $suite;
            if (is_dir($dir)) {
                Fs::deleteDirectory($dir);
            }
        }
    });

    it('génère un test fonctionnel Feature par défaut', function (): void {
        command('make:test UserController');

        $file = TEST_PATH . 'Feature' . DS . 'UserController.spec.php';
        expect(is_file($file))->toBeTruthy();

        $contents = (string) file_get_contents($file);
        expect($contents)->toContain("describe('Feature / UserController'");
        expect($contents)->toContain('http()');
    });

    it('génère un test unitaire avec --unit et un data provider avec --with-each', function (): void {
        command('make:test Auth/TokenService --unit --with-each');

        $file = TEST_PATH . 'Unit' . DS . 'Auth' . DS . 'TokenService.spec.php';
        expect(is_file($file))->toBeTruthy();

        $contents = (string) file_get_contents($file);
        expect($contents)->toContain("describe('Unit / Auth / TokenService'");
        expect($contents)->toContain('withEach([');
    });

    it('génère un test console avec --console', function (): void {
        command('make:test SyncUsers --console');

        $file = TEST_PATH . 'Console' . DS . 'SyncUsers.spec.php';
        expect(is_file($file))->toBeTruthy();

        $contents = (string) file_get_contents($file);
        expect($contents)->toContain('cli()');
    });

    it('génère un test navigateur avec --browser', function (): void {
        command('make:test Checkout --browser');

        $file = TEST_PATH . 'Browser' . DS . 'Checkout.spec.php';
        expect(is_file($file))->toBeTruthy();

        $contents = (string) file_get_contents($file);
        expect($contents)->toContain('browse(function (Browser $browser)');
    });

    it('génère un test base de données avec --database', function (): void {
        command('make:test OrderRepository --database');

        $file = TEST_PATH . 'Feature' . DS . 'OrderRepository.spec.php';
        expect(is_file($file))->toBeTruthy();

        $contents = (string) file_get_contents($file);
        expect($contents)->toContain('database()->useTransactions()');
    });

    it('n\'écrase pas un test existant sans --force', function (): void {
        command('make:test DuplicateCase');
        $file = TEST_PATH . 'Feature' . DS . 'DuplicateCase.spec.php';
        file_put_contents($file, '<?php // custom');

        command('make:test DuplicateCase');
        expect((string) file_get_contents($file))->toBe('<?php // custom');

        command('make:test DuplicateCase --force');
        expect((string) file_get_contents($file))->toContain("describe('Feature / DuplicateCase'");
    });
});
