<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Filesystem\Exceptions\FileNotFoundException;
use BlitzPHP\Filesystem\FilesystemManager;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Http\Uri;
use BlitzPHP\Middlewares\FileViewer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function Kahlan\expect;

describe('Middlewares / FileViewer', function (): void {
    beforeEach(function (): void {
        $this->origConfig = config('filesystems');
        $this->tmpDir     = sys_get_temp_dir() . DS . 'blitz_fv_' . uniqid('', true);
        mkdir($this->tmpDir, 0o777, true);
        file_put_contents($this->tmpDir . DS . 'hello.txt', 'hello world');
        file_put_contents($this->tmpDir . DS . 'page.html', '<!DOCTYPE html><html><head><title>x</title></head><body><h1>xss</h1></body></html>');

        config()->set('filesystems.viewable', ['public_test']);
        config()->set('filesystems.disks.public_test', [
            'driver' => 'local',
            'root'   => $this->tmpDir,
            'url'    => 'http://example.com/media',
        ]);
        config()->set('filesystems.disks.nested_test', [
            'driver' => 'local',
            'root'   => $this->tmpDir,
            'url'    => 'http://example.com/media/uploads',
        ]);

        $this->handler = new class () implements RequestHandlerInterface {
            public bool $called = false;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->called = true;

                return (new Response())->withStatus(200)->withStringBody('next');
            }
        };

        $this->middleware = new FileViewer(new FilesystemManager(config('filesystems')), new Response());
    });

    afterEach(function (): void {
        config()->set('filesystems', $this->origConfig);
        @unlink($this->tmpDir . DS . 'hello.txt');
        @unlink($this->tmpDir . DS . 'page.html');
        @rmdir($this->tmpDir);
    });

    it('Délègue au handler suivant si viewable est vide', function (): void {
        config()->set('filesystems.viewable', []);

        $request  = (new Request())->withUri(new Uri('http://example.com/media/hello.txt'));
        $response = $this->middleware->process($request, $this->handler);

        expect($this->handler->called)->toBe(true);
        expect((string) $response->getBody())->toBe('next');
    });

    it('Délègue au handler suivant pour les chemins dangereux ou sans fichier', function (): void {
        $paths = [
            '/',
            '/media',
            '/media/hello%00.txt',
            '/unknown/hello.txt',
        ];

        foreach ($paths as $path) {
            $this->handler->called = false;
            $request               = (new Request())->withUri(new Uri('http://example.com' . $path));
            $this->middleware->process($request, $this->handler);
            expect($this->handler->called)->toBe(true);
        }

        $ref = new ReflectionMethod($this->middleware, 'isSafePath');
        $ref->setAccessible(true);
        expect($ref->invoke($this->middleware, ''))->toBe(false);
        expect($ref->invoke($this->middleware, 'media/../secret.txt'))->toBe(false);
        expect($ref->invoke($this->middleware, 'media/./hello.txt'))->toBe(false);
        expect($ref->invoke($this->middleware, 'media//hello.txt'))->toBe(false);
        expect($ref->invoke($this->middleware, "media/hello\x00.txt"))->toBe(false);
        expect($ref->invoke($this->middleware, 'media/hello.txt'))->toBe(true);
    });

    it('Sert un fichier existant avec les en-têtes de sécurité et de cache', function (): void {
        $request  = (new Request())->withUri(new Uri('http://example.com/media/hello.txt'));
        $response = $this->middleware->process($request, $this->handler);

        expect($this->handler->called)->toBe(false);
        expect($response->getHeaderLine('X-Content-Type-Options'))->toBe('nosniff');
        expect($response->getHeaderLine('Cache-Control'))->toContain('max-age=');
        expect($response->getHeaderLine('Content-Type'))->toContain('text/plain');
    });

    it('Force application/octet-stream pour les types MIME dangereux', function (): void {
        $request  = (new Request())->withUri(new Uri('http://example.com/media/page.html'));
        $response = $this->middleware->process($request, $this->handler);

        expect($response->getHeaderLine('Content-Type'))->toBe('application/octet-stream');
    });

    it('Gère le paramètre download', function (): void {
        $request  = (new Request())->withUri(new Uri('http://example.com/media/hello.txt?download=1'))->withQueryParams(['download' => '1']);
        $response = $this->middleware->process($request, $this->handler);

        expect($response->getHeaderLine('Content-Disposition'))->toContain('attachment');
    });

    it('Lève FileNotFoundException si le fichier est absent ou si l extension est refusée', function (): void {
        $request = (new Request())->withUri(new Uri('http://example.com/media/missing.txt'));
        expect(fn () => $this->middleware->process($request, $this->handler))
            ->toThrow(FileNotFoundException::fileNotFound('missing.txt'));

        $restricted = new class (new FilesystemManager(config('filesystems')), new Response()) extends FileViewer {
            protected array $allowedExtensions = ['png'];
        };
        $txtRequest = (new Request())->withUri(new Uri('http://example.com/media/hello.txt'));
        expect(fn () => $restricted->process($txtRequest, $this->handler))
            ->toThrow(FileNotFoundException::fileNotFound('hello.txt'));
    });

    it('Lève LogicException si buildResponse est appelé sans disque résolu', function (): void {
        $mw = new class (new FilesystemManager(config('filesystems')), new Response()) extends FileViewer {
            public function callBuild(Request $request): ResponseInterface
            {
                return $this->buildResponse($request);
            }
        };

        expect(fn () => $mw->callBuild(new Request()))->toThrow(new LogicException());
    });
});
