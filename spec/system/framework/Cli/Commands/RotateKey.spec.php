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

describe('Commandes / RotateKey', function (): void {
    beforeAll(function (): void {
        COH::setUpBeforeClass();
    });

    afterAll(function (): void {
        COH::tearDownAfterClass();
    });

    beforeEach(function (): void {
        COH::setUp();

        $this->envPath       = ROOTPATH . '.env';
        $this->backupEnvPath = ROOTPATH . '.env.backup';

        if (is_file($this->envPath)) {
            rename($this->envPath, $this->backupEnvPath);
        }

        $this->origEnvDir = config('paths.env_directory');
        putenv('encryption.key');
        putenv('encryption.previousKeys');
        unset($_ENV['encryption.key'], $_SERVER['encryption.key'], $_ENV['encryption.previousKeys'], $_SERVER['encryption.previousKeys']);
    });

    afterEach(function (): void {
        COH::tearDown();

        if (is_file($this->envPath)) {
            @unlink($this->envPath);
        }

        if (is_file($this->backupEnvPath)) {
            rename($this->backupEnvPath, $this->envPath);
        }

        config()->set('paths.env_directory', $this->origEnvDir);
        putenv('encryption.key');
        putenv('encryption.previousKeys');
        unset($_ENV['encryption.key'], $_SERVER['encryption.key'], $_ENV['encryption.previousKeys'], $_SERVER['encryption.previousKeys']);
    });

    it('Échoue si aucune clé encryption.key n existe', function (): void {
        command('key:rotate --force');
        expect(COH::buffer())->toContain('Aucune clé');
    });

    it('Échoue si --keep ou --length est invalide', function (): void {
        putenv('encryption.key=hex2bin:oldkey1');
        $_ENV['encryption.key'] = 'hex2bin:oldkey1';
        file_put_contents($this->envPath, "encryption.key=\"hex2bin:oldkey1\"\n");

        command('key:rotate --force --keep=-1');
        expect(COH::buffer())->toContain('--keep');

        COH::tearDown();
        COH::setUp();
        command('key:rotate --force --length=0');
        expect(COH::buffer())->toContain('--length');
    });

    it('Échoue si le fichier .env est introuvable', function (): void {
        putenv('encryption.key=hex2bin:oldkey1');
        $_ENV['encryption.key'] = 'hex2bin:oldkey1';

        $missingDir = sys_get_temp_dir() . DS . 'blitz_no_env_' . uniqid('', true);
        config()->set('paths.env_directory', $missingDir);

        command('key:rotate --force');
        expect(COH::buffer())->toContain('introuvable');
    });

    it('Effectue la rotation, déduplique et applique --keep', function (): void {
        putenv('encryption.key=hex2bin:key1');
        putenv('encryption.previousKeys=hex2bin:key1,hex2bin:key2,hex2bin:key3');
        $_ENV['encryption.key']          = 'hex2bin:key1';
        $_ENV['encryption.previousKeys'] = 'hex2bin:key1,hex2bin:key2,hex2bin:key3';
        file_put_contents($this->envPath, "encryption.key=\"hex2bin:key1\"\nencryption.previousKeys=\"hex2bin:key1,hex2bin:key2,hex2bin:key3\"\n");

        command('key:rotate --force --prefix=base64 --keep=2');
        $content = file_get_contents($this->envPath);

        expect(COH::buffer())->toContain('renouvelée');
        expect($content)->toContain('encryption.previousKeys=');
        expect($content)->toContain('hex2bin:key1,hex2bin:key2');
        expect($content)->not->toContain('hex2bin:key3');
        expect($content)->toContain('base64:');
    });
});
