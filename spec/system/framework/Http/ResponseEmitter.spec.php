<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Http\Response;
use BlitzPHP\Http\ResponseEmitter;
use BlitzPHP\Session\Cookie\Cookie;
use Psr\Http\Message\StreamInterface;

use function Kahlan\expect;

describe('Http / ResponseEmitter', function (): void {
    $runQuiet = static function (callable $fn): string {
        set_error_handler(static fn (): bool => true);
        $baseLevel = ob_get_level();
        ob_start();
        ob_start();

        try {
            $fn();

            $inner = (string) ob_get_clean();
            $outer = (string) ob_get_clean();

            return $outer . $inner;
        } finally {
            while (ob_get_level() > $baseLevel) {
                ob_end_clean();
            }
            restore_error_handler();
        }
    };

    it('Émet une réponse standard avec corps et en-têtes', function () use ($runQuiet): void {
        $emitter  = new ResponseEmitter(4);
        $response = (new Response())
            ->withStatus(200)
            ->withHeader('X-Test', ['one', 'two'])
            ->withCookie(new Cookie('session_test', 'abc'))
            ->withStringBody('Hello World!');

        $output = $runQuiet(static function () use ($emitter, $response): void {
            expect($emitter->emit($response))->toBe(true);
        });

        expect($output)->toBe('Hello World!');
    });

    it('Émet une réponse avec en-tête Set-Cookie brut', function () use ($runQuiet): void {
        $emitter  = new ResponseEmitter();
        $response = (new Response())
            ->withAddedHeader('Set-Cookie', 'foo=bar; Path=/')
            ->withStringBody('ok');

        $output = $runQuiet(static function () use ($emitter, $response): void {
            expect($emitter->emit($response))->toBe(true);
        });

        expect($output)->toBe('ok');
    });

    it('N émet pas de corps pour les statuts 204 et 304', function () use ($runQuiet): void {
        $emitter = new ResponseEmitter();

        foreach ([204, 304] as $status) {
            $response = (new Response())->withStatus($status)->withStringBody('ignored');
            $output   = $runQuiet(static function () use ($emitter, $response): void {
                expect($emitter->emit($response))->toBe(true);
            });
            expect($output)->toBe('');
        }
    });

    it('Émet une plage Content-Range sur un flux seekable', function () use ($runQuiet): void {
        $emitter  = new ResponseEmitter(3);
        $response = (new Response())
            ->withStatus(206)
            ->withHeader('Content-Range', 'bytes 2-6/10')
            ->withStringBody('0123456789');

        $output = $runQuiet(static function () use ($emitter, $response): void {
            expect($emitter->emit($response))->toBe(true);
        });

        expect($output)->toBe('23456');
    });

    it('Émet le corps complet quand bodyIsRange vaut true', function () use ($runQuiet): void {
        $emitter  = new ResponseEmitter();
        $response = (new Response())
            ->withStatus(206)
            ->withHeader('Content-Range', 'bytes 2-4/10')
            ->withStringBody('234');

        $output = $runQuiet(static function () use ($emitter, $response): void {
            expect($emitter->emit($response, true))->toBe(true);
        });

        expect($output)->toBe('234');
    });

    it('Analyse correctement Content-Range via parseContentRange', function (): void {
        $emitter = new ResponseEmitter();
        $ref     = new ReflectionMethod($emitter, 'parseContentRange');
        $ref->setAccessible(true);

        expect($ref->invoke($emitter, 'bytes 0-99/100'))->toBe(['bytes', 0, 99, 100]);
        expect($ref->invoke($emitter, 'bytes 5-10/*'))->toBe(['bytes', 5, 10, '*']);
        expect($ref->invoke($emitter, 'invalid'))->toBe(false);
    });

    it('Gère les flux non seekables et la plage sur flux non seekable', function () use ($runQuiet): void {
        $makeLiveStream = static fn (string $data): StreamInterface => new class ($data) implements StreamInterface {
            private int $pos = 0;
            public bool $closed = false;

            public function __construct(private string $data)
            {
            }

            public function __toString(): string { return $this->data; }
            public function close(): void { $this->closed = true; }
            public function detach() { return null; }
            public function getSize(): ?int { return null; }
            public function tell(): int { return $this->pos; }
            public function eof(): bool { return $this->pos >= strlen($this->data); }
            public function isSeekable(): bool { return false; }
            public function seek(int $offset, int $whence = SEEK_SET): void {}
            public function rewind(): void {}
            public function isWritable(): bool { return false; }
            public function write(string $string): int { return 0; }
            public function isReadable(): bool { return true; }
            public function read(int $length): string
            {
                $chunk     = substr($this->data, $this->pos, $length);
                $this->pos += strlen($chunk);

                return $chunk;
            }
            public function getContents(): string { return substr($this->data, $this->pos); }
            public function getMetadata(?string $key = null) { return null; }
        };

        $emitter  = new ResponseEmitter(3, false);
        $stream   = $makeLiveStream('abcdef');
        $response = (new Response())->withBody($stream);

        $output = $runQuiet(static function () use ($emitter, $response): void {
            $emitter->emit($response);
        });
        expect($output)->toBe('abcdef');
        expect($stream->closed)->toBe(true);

        $stream2   = $makeLiveStream('0123456789');
        $response2 = (new Response())
            ->withStatus(206)
            ->withHeader('Content-Range', 'bytes 3-5/10')
            ->withBody($stream2);

        $output2 = $runQuiet(static function () use ($emitter, $response2): void {
            $emitter->emit($response2, false);
        });
        expect($output2)->toBe('345');
    });

    it('Émet un corps non lisible via __toString et ferme un 204 non seekable', function () use ($runQuiet): void {
        $unreadable = new class () implements StreamInterface {
            public bool $closed = false;
            public function __toString(): string { return 'strbody'; }
            public function close(): void { $this->closed = true; }
            public function detach() { return null; }
            public function getSize(): ?int { return 7; }
            public function tell(): int { return 0; }
            public function eof(): bool { return true; }
            public function isSeekable(): bool { return false; }
            public function seek(int $offset, int $whence = SEEK_SET): void {}
            public function rewind(): void {}
            public function isWritable(): bool { return false; }
            public function write(string $string): int { return 0; }
            public function isReadable(): bool { return false; }
            public function read(int $length): string { return ''; }
            public function getContents(): string { return ''; }
            public function getMetadata(?string $key = null) { return null; }
        };

        $emitter = new ResponseEmitter();
        $out     = $runQuiet(static function () use ($emitter, $unreadable): void {
            $emitter->emit((new Response())->withBody($unreadable));
        });
        expect($out)->toBe('strbody');

        $runQuiet(static function () use ($emitter, $unreadable): void {
            $emitter->emit((new Response())->withStatus(204)->withBody($unreadable));
        });
        expect($unreadable->closed)->toBe(true);
    });
});
