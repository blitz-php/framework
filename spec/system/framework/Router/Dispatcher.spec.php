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
use BlitzPHP\Contracts\Support\Arrayable;
use BlitzPHP\Exceptions\AuthorizationException;
use BlitzPHP\Exceptions\PageNotFoundException;
use BlitzPHP\Exceptions\ValidationException;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Http\Uri;
use BlitzPHP\Router\Dispatcher;
use BlitzPHP\Router\RouteCollection;
use Psr\Http\Message\ResponseInterface;

use function Kahlan\expect;

describe('Router / Dispatcher', function (): void {
    beforeEach(function (): void {
        $this->origMethod          = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Services::resetSingle('request', 'response', 'router', 'routes');
        $this->container  = service('container');
        $this->event      = service('event');
        $this->dispatcher = new Dispatcher($this->event, $this->container);
        $this->routes     = new RouteCollection(service('locator'), (object) config('routing'));
        $this->routes->setAutoRoute(false);
    });

    afterEach(function (): void {
        if ($this->origMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->origMethod;
        }
        Services::resetSingle('request', 'response', 'router', 'routes');
    });

    it('Exécute une route Closure et retourne une réponse', function (): void {
        $this->routes->get('hello/(:any)', static fn (string $name): string => 'Bonjour ' . $name);

        $request = (new Request())->withUri(new Uri('http://example.com/hello/Blitz'))->withMethod('GET');
        $this->dispatcher->setRequest($request);

        $response = $this->dispatcher->run($this->routes, true);

        expect($response)->toBeAnInstanceOf(ResponseInterface::class);
        expect($response->getStatusCode())->toBe(200);
        expect((string) $response->getBody())->toBe('Bonjour Blitz');
    });

    it('Convertit les tableaux et objets Arrayable en réponse JSON', function (): void {
        $this->routes->get('arr', static fn (): array => ['ok' => true]);
        $this->routes->get('arrayable', static fn (): Arrayable => new class () implements Arrayable {
            public function toArray(): array
            {
                return ['item' => 42];
            }
        });
        $this->routes->get('stringable', static fn (): object => new class () {
            public function __toString(): string
            {
                return 'from-stringable';
            }
        });
        $this->routes->get('tojson', static fn (): object => new class () {
            public function toJSON(): string
            {
                return '{"json":true}';
            }
        });
        $this->routes->get('plainobj', static function (): object {
            $o    = new stdClass();
            $o->a = 1;

            return $o;
        });

        foreach (['arr' => '{"ok":true}', 'arrayable' => '{"item":42}', 'stringable' => 'from-stringable', 'tojson' => '{"json":true}', 'plainobj' => '{"a":1}'] as $path => $expected) {
            $request = (new Request())->withUri(new Uri('http://example.com/' . $path))->withMethod('GET');
            $this->dispatcher->setRequest($request);
            $response = $this->dispatcher->run($this->routes, true);
            expect((string) $response->getBody())->toBe($expected);
        }
    });

    it('Retourne directement une ResponseInterface renvoyée par la Closure', function (): void {
        $this->routes->get('custom', static fn (): ResponseInterface => (new Response())->withStatus(201)->withStringBody('created'));

        $request = (new Request())->withUri(new Uri('http://example.com/custom'))->withMethod('GET');
        $this->dispatcher->setRequest($request);

        $response = $this->dispatcher->run($this->routes, true);
        expect($response->getStatusCode())->toBe(201);
        expect((string) $response->getBody())->toBe('created');
    });

    it('Capture les sorties echo émises par une Closure', function (): void {
        $this->routes->get('echoed', static function (): void {
            echo 'echoed-output';
        });

        $request = (new Request())->withUri(new Uri('http://example.com/echoed'))->withMethod('GET');
        $this->dispatcher->setRequest($request);

        $response = $this->dispatcher->run($this->routes, true);
        expect((string) $response->getBody())->toBe('echoed-output');
    });

    it('Gère le spoofing de méthode HTTP via _method', function (): void {
        $ref = new ReflectionMethod($this->dispatcher, 'spoofRequestMethod');
        $ref->setAccessible(true);
        $mw = $ref->invoke($this->dispatcher);

        $seenMethod = '';
        $request    = (new Request())
            ->withUri(new Uri('http://example.com/item'))
            ->withMethod('POST')
            ->withParsedBody(['_method' => 'PUT']);

        $mw($request, new Response(), static function ($req, $res) use (&$seenMethod) {
            $seenMethod = $req->getMethod();

            return $res;
        });

        expect($seenMethod)->toBe('PUT');
    });

    it('Gère les erreurs 404 et les 404Override', function (): void {
        $request = (new Request())->withUri(new Uri('http://example.com/does-not-exist'))->withMethod('GET');
        $this->dispatcher->setRequest($request);

        expect(fn () => $this->dispatcher->run($this->routes, true))
            ->toThrow(new PageNotFoundException());

        $this->routes->set404Override(static fn (string $msg): string => 'custom-404:' . $msg);
        $this->dispatcher->setRequest($request);
        $response = $this->dispatcher->run($this->routes, true);
        expect((string) $response->getBody())->toContain('custom-404:');
    });

    it('Gère AuthorizationException et ValidationException en AJAX', function (): void {
        $this->routes->get('forbidden', static function (): void {
            throw new AuthorizationException('Interdit', 403);
        });
        $this->routes->get('invalid', static function (): void {
            $bag = new \Rakit\Validation\ErrorBag(['email' => ['required' => 'Email invalide']]);

            throw (new ValidationException('Invalide'))->setErrors($bag);
        });

        $reqForbidden = (new Request())
            ->withMethod('GET')
            ->withUri(new Uri('http://example.com/forbidden'))
            ->withHeader('Accept', 'application/json');
        $this->dispatcher->setRequest($reqForbidden);
        $respForbidden = $this->dispatcher->run($this->routes, true);
        expect($respForbidden->getStatusCode())->toBe(403);
        expect((string) $respForbidden->getBody())->toContain('Interdit');

        $reqInvalid = (new Request())
            ->withMethod('GET')
            ->withUri(new Uri('http://example.com/invalid'))
            ->withHeader('Accept', 'application/json');
        $this->dispatcher->setRequest($reqInvalid);
        $respInvalid = $this->dispatcher->run($this->routes, true);
        expect($respInvalid->getStatusCode())->toBe(422);
        expect((string) $respInvalid->getBody())->toContain('Email invalide');
    });

    it('Propage AuthorizationException sur une requête non AJAX', function (): void {
        $this->routes->get('forbidden-html', static function (): void {
            throw new AuthorizationException('Non autorisé', 403);
        });

        $req = (new Request())->withMethod('GET')->withUri(new Uri('http://example.com/forbidden-html'));
        $this->dispatcher->setRequest($req);

        expect(fn () => $this->dispatcher->run($this->routes, true))
            ->toThrow(new AuthorizationException('Non autorisé', 403));
    });

    it('Retourne les statistiques de performances, le contrôleur, la méthode et réinitialise le mode worker', function (): void {
        $this->routes->get('stats', static fn (): string => 'ok');
        $request = (new Request())->withUri(new Uri('http://example.com/stats'))->withMethod('GET');
        $this->dispatcher->setRequest($request);
        $this->dispatcher->run($this->routes, true);

        $stats = $this->dispatcher->getPerformanceStats();
        expect($stats)->toContainKeys(['startTime', 'totalTime']);

        expect(Dispatcher::getMethod())->toBeA('string');
        expect(Dispatcher::getController(false))->not->toBeNull();

        $this->dispatcher->resetForWorkerMode();
    });
});
