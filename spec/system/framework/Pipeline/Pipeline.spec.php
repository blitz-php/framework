<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Container\Container;
use BlitzPHP\Pipeline\Pipeline;

use function Kahlan\expect;

class SpecPipelinePipeWithHandle
{
    public function handle(mixed $passable, Closure $next, string $suffix = ''): mixed
    {
        return $next($passable . '-handled' . $suffix);
    }
}

class SpecPipelineInvokablePipe
{
    public function __invoke(mixed $passable, Closure $next): mixed
    {
        return $next($passable . '-invoked');
    }
}

class SpecPipelineCustomMethodPipe
{
    public function process(mixed $passable, Closure $next): mixed
    {
        return $next($passable . '-processed');
    }
}

class SpecPipelineInvalidPipe
{
}

describe('Pipeline / Pipeline', function (): void {
    it('Traverse des closures dans l\'ordre', function (): void {
        $result = (new Pipeline())
            ->send('start')
            ->through([
                static fn (string $v, Closure $next): mixed => $next($v . '-1'),
                static fn (string $v, Closure $next): mixed => $next($v . '-2'),
            ])
            ->thenReturn();

        expect($result)->toBe('start-1-2');
    });

    it('Ajoute des étapes avec pipe() et accepte des arguments variadiques', function (): void {
        $result = (new Pipeline())
            ->send(1)
            ->through(static fn (int $v, Closure $next): mixed => $next($v + 1))
            ->pipe(
                static fn (int $v, Closure $next): mixed => $next($v * 3),
                static fn (int $v, Closure $next): mixed => $next($v + 4),
            )
            ->then(static fn (int $v): int => $v * 2);

        expect($result)->toBe(20);
    });

    it('Supporte les noms de classe, paramètres, objets invocables, méthodes personnalisées et tableaux', function (): void {
        $pipeline = (new Pipeline(service('container')))
            ->send('x')
            ->through([
                SpecPipelinePipeWithHandle::class . ':!',
                SpecPipelineInvokablePipe::class,
                new SpecPipelineInvokablePipe(),
                new SpecPipelinePipeWithHandle(),
                [SpecPipelineCustomMethodPipe::class, 'process'],
                [new SpecPipelineCustomMethodPipe(), 'process'],
            ]);

        expect($pipeline->thenReturn())->toBe('x-handled!-invoked-invoked-handled-processed-processed');
    });

    it('Permet de changer la méthode via via()', function (): void {
        $result = (new Pipeline())
            ->setContainer(service('container'))
            ->send('ok')
            ->via('process')
            ->through([SpecPipelineCustomMethodPipe::class])
            ->thenReturn();

        expect($result)->toBe('ok-processed');
    });

    it('Exécute toujours finally() même en cas d\'exception', function (): void {
        $finalValue = null;

        expect(function () use (&$finalValue): void {
            (new Pipeline())
                ->send('payload')
                ->through([
                    static function (): never {
                        throw new RuntimeException('boom');
                    },
                ])
                ->finally(static function (mixed $passable) use (&$finalValue): void {
                    $finalValue = $passable;
                })
                ->thenReturn();
        })->toThrow(new RuntimeException('boom'));

        expect($finalValue)->toBe('payload');
    });

    it('Résout le conteneur par défaut lorsque non fourni', function (): void {
        $result = (new Pipeline())
            ->send('auto')
            ->through([SpecPipelinePipeWithHandle::class])
            ->thenReturn();

        expect($result)->toBe('auto-handled');
    });

    it('Lève une exception pour une classe introuvable, sans méthode valide ou un type invalide', function (): void {
        expect(static fn () => (new Pipeline())->send('a')->through(['MissingPipeClassXYZ'])->thenReturn())
            ->toThrow(new InvalidArgumentException());

        expect(static fn () => (new Pipeline())->send('a')->through([SpecPipelineInvalidPipe::class])->thenReturn())
            ->toThrow(new InvalidArgumentException());

        expect(static fn () => (new Pipeline())->send('a')->through([123])->thenReturn())
            ->toThrow(new InvalidArgumentException());
    });

    it('Fonctionne via le helper pipeline()', function (): void {
        $result = pipeline('hello')
            ->through([static fn (string $v, Closure $next): mixed => $next(strtoupper($v))])
            ->thenReturn();

        expect($result)->toBe('HELLO');
        expect(pipeline())->toBeAnInstanceOf(Pipeline::class);
    });
});
