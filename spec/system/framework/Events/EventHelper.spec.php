<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Event\Event;
use BlitzPHP\Event\EventManager;

use function Kahlan\expect;

describe('Helpers / event()', function (): void {
    afterEach(function (): void {
        service('event')->clearListeners();
    });

    it('Retourne l\'instance partagée EventManager sans argument', function (): void {
        $manager = event();

        expect($manager)->toBeAnInstanceOf(EventManager::class);
        expect($manager)->toBe(service('event'));
    });

    it('Déclenche un événement par nom et retourne le résultat de l\'écouteur', function (): void {
        event()->on('test.simple', static fn (Event $e): string => 'ok:' . $e->getName());

        $result = event('test.simple');

        expect($result)->toBe('ok:test.simple');
    });

    it('Transmet la cible et les paramètres tableau', function (): void {
        $target   = new stdClass();
        $received = null;

        event()->on('test.params', static function (Event $e) use (&$received): int {
            $received = [
                'target' => $e->getTarget(),
                'params' => $e->getParams(),
            ];

            return 42;
        });

        $result = event('test.params', $target, ['k' => 'v']);

        expect($result)->toBe(42);
        expect($received)->toBe([
            'target' => $target,
            'params' => ['k' => 'v'],
        ]);
    });

    it('Supporte un objet comme $args', function (): void {
        $args      = (object) ['foo' => 'bar', 'num' => 7];
        $extracted = null;

        event()->on('test.object', static function (Event $e) use (&$extracted): void {
            $extracted = $e->getParams();
        });

        event('test.object', null, $args);

        expect($extracted)->toBe(['foo' => 'bar', 'num' => 7]);
    });

    it('Émet une instance EventInterface et fusionne cible et paramètres optionnels', function (): void {
        $customEvent = new Event('test.instance', 'initial', ['a' => 1]);
        $newTarget   = (object) ['id' => 99];
        $captured    = null;

        event()->on('test.instance', static function (Event $e) use (&$captured): string {
            $captured = $e;

            return 'done';
        });

        $result = event($customEvent, $newTarget, ['b' => 2]);

        expect($result)->toBe('done');
        expect($captured)->toBe($customEvent);
        expect($captured->getTarget())->toBe($newTarget);
        expect($captured->getParams())->toBe(['a' => 1, 'b' => 2]);
    });
});
