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
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Http\Uri;
use BlitzPHP\Maintenance\Handlers\CacheHandler;
use BlitzPHP\Maintenance\Handlers\FileHandler;
use BlitzPHP\Maintenance\MaintenanceManager;
use BlitzPHP\Maintenance\MaintenanceModeBypassCookie;
use BlitzPHP\Middlewares\PreventRequestsDuringMaintenance;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function Kahlan\expect;

describe('Maintenance / Mode maintenance', function (): void {
    describe('FileHandler', function (): void {
        beforeEach(function (): void {
            $this->dir     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_maint_spec_' . uniqid();
            $this->path    = $this->dir . DIRECTORY_SEPARATOR . 'down';
            $this->handler = new FileHandler($this->path);
        });

        afterEach(function (): void {
            $this->handler->deactivate();
            if (is_dir($this->dir)) {
                @rmdir($this->dir);
            }
        });

        it('Active, lit les données, compile le template et désactive', function (): void {
            expect($this->handler->active())->toBe(false);
            expect($this->handler->data())->toBe([]);
            expect($this->handler->getPath())->toBe($this->path);

            $this->handler->activate([
                'status'   => 503,
                'message'  => 'Maintenance test',
                'template' => '<h1>Down</h1>',
            ]);

            expect($this->handler->active())->toBe(true);
            expect($this->handler->data()['message'])->toBe('Maintenance test');
            expect(is_file($this->handler->templatePath()))->toBe(true);
            expect(require $this->handler->templatePath())->toBe('<h1>Down</h1>');

            $this->handler->deactivate();
            expect($this->handler->active())->toBe(false);
            expect(is_file($this->handler->templatePath()))->toBe(false);
        });
    });

    describe('CacheHandler', function (): void {
        it('Active, lit et désactive via le cache', function (): void {
            $cache   = Services::cache(['handler' => 'array'], false);
            $handler = new CacheHandler($cache, 'spec_maint_key');

            expect($handler->active())->toBe(false);
            expect($handler->data())->toBe([]);

            $handler->activate(['message' => 'Cache down', 'status' => 503]);
            expect($handler->active())->toBe(true);
            expect($handler->data())->toBe(['message' => 'Cache down', 'status' => 503]);

            $handler->deactivate();
            expect($handler->active())->toBe(false);
        });
    });

    describe('MaintenanceModeBypassCookie', function (): void {
        it('Crée et valide un cookie signé HMAC', function (): void {
            $cookie = MaintenanceModeBypassCookie::create('my-secret', 600);
            expect($cookie->getName())->toBe(MaintenanceModeBypassCookie::COOKIE_NAME);

            expect(MaintenanceModeBypassCookie::isValid($cookie->getValue(), 'my-secret'))->toBe(true);
            expect(MaintenanceModeBypassCookie::isValid($cookie->getValue(), 'wrong-secret'))->toBe(false);
            expect(MaintenanceModeBypassCookie::isValid('', 'my-secret'))->toBe(false);
            expect(MaintenanceModeBypassCookie::isValid('not-base64!!!', 'my-secret'))->toBe(false);
            expect(MaintenanceModeBypassCookie::isValid(base64_encode('{}'), 'my-secret'))->toBe(false);

            $expired = base64_encode(json_encode([
                'expires_at' => time() - 10,
                'mac'        => hash_hmac('sha256', (string) (time() - 10), 'my-secret'),
            ]));
            expect(MaintenanceModeBypassCookie::isValid($expired, 'my-secret'))->toBe(false);
        });
    });

    describe('MaintenanceManager & PreventRequestsDuringMaintenance', function (): void {
        beforeEach(function (): void {
            $this->dir     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_mgr_maint_' . uniqid();
            $this->manager = new MaintenanceManager([
                'handler' => 'file',
                'path'    => $this->dir . DIRECTORY_SEPARATOR . 'down',
                'except'  => ['/up'],
            ]);
            Services::override('maintenance', $this->manager);

            $this->next = new class() implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return (new Response())->withStatus(200)->withStringBody('OK');
                }
            };
            $this->middleware = new PreventRequestsDuringMaintenance();
        });

        afterEach(function (): void {
            $this->manager->deactivate();
            if (is_dir($this->dir)) {
                @rmdir($this->dir);
            }
            Services::resetSingle('maintenance');
        });

        it('Gère activation, désactivation, except(), driver() et is_down_for_maintenance()', function (): void {
            expect(is_down_for_maintenance())->toBe(false);
            expect($this->manager->isDown())->toBe(false);

            $this->manager->except('/health')->except(['/status', '/up']);
            expect($this->manager->getExcludedUris())->toBe(['/up', '/health', '/status']);

            $events = [];
            event()->on('maintenance:enabled', static function () use (&$events): void {
                $events[] = 'enabled';
            });
            event()->on('maintenance:disabled', static function () use (&$events): void {
                $events[] = 'disabled';
            });

            $this->manager->activate(['status' => 503]);
            expect(is_down_for_maintenance())->toBe(true);
            expect($this->manager->isDown())->toBe(true);

            $this->manager->deactivate();
            expect(is_down_for_maintenance())->toBe(false);
            expect($events)->toBe(['enabled', 'disabled']);

            event()->clearListeners('maintenance:enabled');
            event()->clearListeners('maintenance:disabled');

            expect($this->manager->driver('cache'))->toBeAnInstanceOf(CacheHandler::class);
            expect(fn () => $this->manager->driver('nope'))->toThrow(new InvalidArgumentException());
        });

        it('Laisse passer les requêtes quand non actif, exclues ou avec cookie de contournement', function (): void {
            $req = (new Request())->withUri(new Uri('http://example.com/home'));
            expect($this->middleware->process($req, $this->next)->getStatusCode())->toBe(200);

            $this->manager->activate([
                'status'  => 503,
                'secret'  => 'bypass-token',
                'message' => 'Travaux',
                'retry'   => 60,
                'refresh' => 15,
            ]);

            // URI exclue
            $upReq = (new Request())->withUri(new Uri('http://example.com/up'));
            expect($this->middleware->process($upReq, $this->next)->getStatusCode())->toBe(200);

            // Route secrète => redirection + cookie
            $secretReq = (new Request())->withUri(new Uri('http://example.com/bypass-token'));
            $secretRes = $this->middleware->process($secretReq, $this->next);
            expect($secretRes->getStatusCode())->toBe(302);
            expect($secretRes->getHeaderLine('Location'))->toBe('/');

            // Cookie valide => accès autorisé
            $cookie    = MaintenanceModeBypassCookie::create('bypass-token');
            $cookieReq = (new Request())
                ->withUri(new Uri('http://example.com/home'))
                ->withCookieParams([MaintenanceModeBypassCookie::COOKIE_NAME => $cookie->getValue()]);
            expect($this->middleware->process($cookieReq, $this->next)->getStatusCode())->toBe(200);

            // Requête JSON => 503 JSON
            $jsonReq = (new Request())
                ->withUri(new Uri('http://example.com/api/users'))
                ->withHeader('Accept', 'application/json');
            $jsonRes = $this->middleware->process($jsonReq, $this->next);
            expect($jsonRes->getStatusCode())->toBe(503);
            expect($jsonRes->getHeaderLine('Retry-After'))->toBe('60');
            expect($jsonRes->getHeaderLine('Refresh'))->toBe('15');
            expect(json_decode((string) $jsonRes->getBody(), true)['message'])->toBe('Travaux');

            // Requête HTML => 503 HTML
            $htmlRes = $this->middleware->process($req, $this->next);
            expect($htmlRes->getStatusCode())->toBe(503);
            expect($htmlRes->getHeaderLine('Content-Type'))->toContain('text/html');
        });

        it('Gère la redirection et le template pré-rendu', function (): void {
            $this->manager->activate(['redirect' => '/maintenance-page', 'template' => '<h1>Custom</h1>']);
            $req = (new Request())->withUri(new Uri('http://example.com/home'));
            $res = $this->middleware->process($req, $this->next);
            expect($res->getStatusCode())->toBe(302);
            expect($res->getHeaderLine('Location'))->toBe('/maintenance-page');

            $targetReq = (new Request())->withUri(new Uri('http://example.com/maintenance-page'));
            $targetRes = $this->middleware->process($targetReq, $this->next);
            expect($targetRes->getStatusCode())->toBe(503);
            expect((string) $targetRes->getBody())->toBe('<h1>Custom</h1>');
        });
    });
});
