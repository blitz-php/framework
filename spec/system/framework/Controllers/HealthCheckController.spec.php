<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Controllers\HealthCheckController;
use BlitzPHP\Event\Event;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Http\Uri;

use function Kahlan\expect;

describe('Controllers / HealthCheckController', function (): void {
    beforeEach(function (): void {
        $this->origDebug = config('app.debug');
        config()->set('app.debug', true);
        HealthCheckController::flushChecks();
        service('event')->clearListeners('health:diagnosing');
    });

    afterEach(function (): void {
        config()->set('app.debug', $this->origDebug);
        HealthCheckController::flushChecks();
        service('event')->clearListeners('health:diagnosing');
    });

    $makeController = function (Request $request): HealthCheckController {
        $controller = new HealthCheckController();
        $controller->initialize($request, new Response(), service('logger'));

        return $controller;
    };

    it('Enregistre, retourne et vide les sondes personnalisées', function (): void {
        expect(HealthCheckController::getChecks())->toBe([]);

        HealthCheckController::check('db', static fn (): bool => true);
        HealthCheckController::check('cache', static fn (): bool => true);

        expect(array_keys(HealthCheckController::getChecks()))->toBe(['db', 'cache']);

        HealthCheckController::flushChecks();
        expect(HealthCheckController::getChecks())->toBe([]);
    });

    it('Retourne 200 HTML quand toutes les sondes passent sans détails à échapper', function () use ($makeController): void {
        $request    = (new Request())->withUri(new Uri('http://example.com/up'))->withMethod('GET');
        $controller = $makeController($request);

        $response = $controller->index();

        expect($response->getStatusCode())->toBe(200);
        expect($response->getHeaderLine('Cache-Control'))->toContain('no-store');
        expect($response->getHeaderLine('Content-Type'))->toContain('text/html');
        expect((string) $response->getBody())->toContain('Application opérationnelle');
    });

    it('Retourne un corps vide pour une requête HEAD', function () use ($makeController): void {
        $request    = (new Request())->withUri(new Uri('http://example.com/up'))->withMethod('HEAD');
        $controller = $makeController($request);

        $response = $controller->index();

        expect($response->getStatusCode())->toBe(200);
        expect((string) $response->getBody())->toBe('');
    });

    it('Retourne 200 JSON avec le détail des sondes réussies', function () use ($makeController): void {
        HealthCheckController::check('db', static fn (): bool => true);
        HealthCheckController::check('queue', static fn (): string => 'ok');

        $request = (new Request())
            ->withUri(new Uri('http://example.com/up'))
            ->withHeader('Accept', 'application/json');

        $response = $makeController($request)->index();
        $payload  = json_decode((string) $response->getBody(), true);

        expect($response->getStatusCode())->toBe(200);
        expect($response->getHeaderLine('Content-Type'))->toContain('application/json');
        expect($payload['status'])->toBe('up');
        expect($payload['checks'])->toBe(['db' => 'ok', 'queue' => 'ok']);
        expect($payload)->toContainKey('duration_ms');
    });

    it('Retourne 503 JSON quand une sonde retourne false ou lève une exception', function () use ($makeController): void {
        HealthCheckController::check('db', static fn (): bool => false);
        HealthCheckController::check('redis', static function (): void {
            throw new RuntimeException('Redis down');
        });

        $request = (new Request())
            ->withUri(new Uri('http://example.com/up'))
            ->withHeader('Accept', 'application/json');

        $response = $makeController($request)->index();
        $payload  = json_decode((string) $response->getBody(), true);

        expect($response->getStatusCode())->toBe(503);
        expect($payload['status'])->toBe('down');
        expect($payload['checks'])->toBe(['db' => 'fail', 'redis' => 'fail']);
        expect($payload['message'])->toContain('db');
    });

    it('Gère l événement health:diagnosing (refus, exception et propagation stoppée)', function () use ($makeController): void {
        $request = (new Request())
            ->withUri(new Uri('http://example.com/up'))
            ->withHeader('Accept', 'application/json');

        service('event')->on('health:diagnosing', static fn (): bool => false);
        $response = $makeController($request)->index();
        expect($response->getStatusCode())->toBe(503);
        expect((string) $response->getBody())->toContain('refusé');

        service('event')->clearListeners('health:diagnosing');
        service('event')->on('health:diagnosing', static function (): void {
            throw new RuntimeException('Diagnostic failed');
        });
        $response = $makeController($request)->index();
        expect($response->getStatusCode())->toBe(503);
        expect((string) $response->getBody())->toContain('Diagnostic failed');

        service('event')->clearListeners('health:diagnosing');
        $calledSecond = false;
        service('event')->on('health:diagnosing', static function (Event $event): bool {
            $event->stopPropagation();

            return true;
        }, 100);
        service('event')->on('health:diagnosing', static function () use (&$calledSecond): bool {
            $calledSecond = true;

            return false;
        }, 10);

        $response = $makeController($request)->index();
        expect($response->getStatusCode())->toBe(200);
        expect($calledSecond)->toBe(false);
    });
});
