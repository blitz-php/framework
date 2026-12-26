<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cli\Commands\Routes\ControllerMethodReader;

use function Kahlan\expect;

describe('Commandes / ControllerMethodReader', function (): void {
    beforeEach(function (): void {
        $this->origRouting = config('routing');
        config()->set('routing.translate_uri_dashes', false);
        config()->set('routing.translate_uri_to_camel_case', false);
    });

    afterEach(function (): void {
        config()->set('routing', $this->origRouting);
    });

    it('Ignore les classes abstraites', function (): void {
        $reader = new ControllerMethodReader('BlitzPHP\\Controllers', ['GET']);
        expect($reader->read(\BlitzPHP\Controllers\BaseController::class))->toBe([]);
    });

    it('Lit les méthodes HTTP d un contrôleur standard et du contrôleur par défaut', function (): void {
        $home = new class () {
            public function getIndex(): void {}
            public function getList(int $id, string $slug = ''): void {}
            public function postCreate(): void {}
        };
        $reader = new ControllerMethodReader('', ['GET', 'POST']);

        $routes = $reader->read($home::class, (new ReflectionClass($home))->getShortName(), 'index');
        expect(count($routes))->toBe(3);

        $routesAsNonDefault = $reader->read($home::class, 'OtherDefault', 'index');
        expect(count($routesAsNonDefault))->toBe(3);
    });

    it('Traduit camelCase et underscores en tirets selon la configuration', function (): void {
        $ctrl = new class () {
            public function getUserProfile(string $name): void {}
            public function getSome_action(): void {}
        };

        config()->set('routing.translate_uri_to_camel_case', true);
        $readerCamel = new ControllerMethodReader('', ['GET']);
        $routesCamel = $readerCamel->read($ctrl::class, 'OtherDefault', 'index');
        expect($routesCamel[0]['route'])->toContain('user-profile');

        config()->set('routing.translate_uri_to_camel_case', false);
        config()->set('routing.translate_uri_dashes', true);
        $readerDash = new ControllerMethodReader('', ['GET']);
        $routesDash = $readerDash->read($ctrl::class, 'OtherDefault', 'index');
        expect($routesDash[1]['route'])->toContain('some-action');
    });
});
