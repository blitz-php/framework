<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cli\Commands\Testing\Test;
use BlitzPHP\Spec\ReflectionHelper;

use function Kahlan\expect;

describe('Commandes / Test', function (): void {
    it('résout le binaire blitz-php/spec dans vendor', function (): void {
        $command = new Test();
        $invoker = ReflectionHelper::getPrivateMethodInvoker($command, 'resolveSpecBinary');
        $binary  = $invoker();

        expect($binary)->toBeA('string');
        expect(is_file((string) $binary))->toBeTruthy();
    });

    it('construit la ligne de commande avec les options et l\'échappement', function (): void {
        $command = new Test();
        $invoker = ReflectionHelper::getPrivateMethodInvoker($command, 'buildTestCommand');
        $cmdLine = $invoker('/path/to/bin/spec', [
            'path'            => 'spec/Unit/Sample.spec.php',
            'filter'          => 'Sample',
            'coverage'        => '3',
            'clover'          => 'clover.xml',
            'stop-on-failure' => true,
            'reporter'        => 'verbose',
            'no-colors'       => true,
            'no-header'       => true,
        ]);

        expect($cmdLine)->toContain('--spec=spec/Unit/Sample.spec.php');
        expect($cmdLine)->toContain('--grep=Sample');
        expect($cmdLine)->toContain('--coverage=3');
        expect($cmdLine)->toContain('--clover=clover.xml');
        expect($cmdLine)->toContain('--ff=1');
        expect($cmdLine)->toContain('--reporter=verbose');
        expect($cmdLine)->toContain('--no-colors');
        expect($cmdLine)->toContain('--no-header');
    });

    it('cible un répertoire de suite avec --testsuite', function (): void {
        $command = new Test();
        $invoker = ReflectionHelper::getPrivateMethodInvoker($command, 'buildTestCommand');
        $cmdLine = $invoker('/path/to/bin/spec', [
            'path'      => null,
            'testsuite' => 'Feature',
        ]);

        expect($cmdLine)->toContain('Feature');
        expect($cmdLine)->toContain('--spec=');
    });
});
