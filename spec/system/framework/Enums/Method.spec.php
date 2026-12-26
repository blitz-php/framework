<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Enums\Method;

use function Kahlan\expect;

describe('Enums / Method', function (): void {
    it('Retourne la constante correspondante via fromName()', function (): void {
        expect(Method::fromName('get'))->toBe(Method::GET);
        expect(Method::fromName('POST'))->toBe(Method::POST);
        expect(Method::fromName('Put'))->toBe(Method::PUT);
        expect(Method::fromName('delete'))->toBe(Method::DELETE);
        expect(Method::fromName('patch'))->toBe(Method::PATCH);
        expect(Method::fromName('head'))->toBe(Method::HEAD);
        expect(Method::fromName('options'))->toBe(Method::OPTIONS);
        expect(Method::fromName('connect'))->toBe(Method::CONNECT);
        expect(Method::fromName('query'))->toBe(Method::QUERY);
        expect(Method::fromName('trace'))->toBe(Method::TRACE);
    });

    it('Lève une exception pour une méthode inconnue', function (): void {
        expect(static fn () => Method::fromName('INVALID'))
            ->toThrow(new InvalidArgumentException('Nom de methode inconnu'));
    });

    it('Retourne toutes les méthodes HTTP via all()', function (): void {
        expect(Method::all())->toBe([
            Method::CONNECT,
            Method::DELETE,
            Method::GET,
            Method::HEAD,
            Method::OPTIONS,
            Method::PATCH,
            Method::POST,
            Method::PUT,
            Method::QUERY,
            Method::TRACE,
        ]);
    });
});
