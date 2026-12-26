<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Defer\DeferredCallback;
use BlitzPHP\Defer\DeferredCallbackCollection;

use function Kahlan\expect;

describe('Defer / DeferredCallback & Collection', function (): void {
    beforeEach(function (): void {
        $this->collection = new DeferredCallbackCollection();
        defer()->clear()->withDefer();
    });

    afterEach(function (): void {
        defer()->clear()->withDefer();
    });

    describe('DeferredCallback', function (): void {
        it('Génère un nom par défaut et exécute le callback', function (): void {
            $ran = false;
            $cb  = new DeferredCallback(static function () use (&$ran): string {
                $ran = true;

                return 'ok';
            });

            expect($cb->name)->not->toBeEmpty();
            expect($cb->always)->toBe(false);
            expect($cb())->toBe('ok');
            expect($ran)->toBe(true);
        });

        it('Permet de définir le nom et always de manière fluide', function (): void {
            $cb = (new DeferredCallback(static fn (): bool => true))
                ->name('metrics')
                ->always();

            expect($cb->name)->toBe('metrics');
            expect($cb->always)->toBe(true);

            $cb->always(false);
            expect($cb->always)->toBe(false);
        });
    });

    describe('DeferredCallbackCollection', function (): void {
        it('Enregistre, compte, accède et oublie des callbacks', function (): void {
            $cb1 = $this->collection->add(static fn (): int => 1, 'first');
            $cb2 = $this->collection->add(new DeferredCallback(static fn (): int => 2), 'second', true);

            expect(count($this->collection))->toBe(2);
            expect($this->collection->first())->toBe($cb1);
            expect($cb2->name)->toBe('second');
            expect($cb2->always)->toBe(true);
            expect(isset($this->collection[0]))->toBe(true);
            expect($this->collection[0])->toBe($cb1);
            expect($this->collection[99])->toBeNull();

            $this->collection->forget('first');
            expect(count($this->collection))->toBe(1);
            expect($this->collection->first())->toBe($cb2);

            unset($this->collection[0]);
            expect(count($this->collection))->toBe(0);
        });

        it('Déduplique par nom et garde le dernier callback enregistré', function (): void {
            $results = [];
            $this->collection->add(static function () use (&$results): void {
                $results[] = 'old';
            }, 'dup');
            $this->collection->add(static function () use (&$results): void {
                $results[] = 'new';
            }, 'dup');

            $this->collection->invoke();

            expect($results)->toBe(['new']);
            expect(count($this->collection))->toBe(0);
        });

        it('Filtre les callbacks selon le code de statut HTTP', function (): void {
            $log = [];
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'normal';
            }, 'normal');
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'always';
            }, 'always', true);

            $this->collection->invokeForStatus(500);
            expect($log)->toBe(['always']);

            $log = [];
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'normal';
            });
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'always';
            }, null, true);

            $this->collection->invokeForStatus(200);
            expect($log)->toBe(['normal', 'always']);
        });

        it('Gère lastStatusCode et invokeForLastStatus', function (): void {
            $log = [];
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'normal';
            });
            $this->collection->add(static function () use (&$log): void {
                $log[] = 'always';
            }, null, true);

            $this->collection->setLastStatusCode(404);
            expect($this->collection->getLastStatusCode())->toBe(404);

            $this->collection->invokeForLastStatus();
            expect($log)->toBe(['always']);
            expect($this->collection->getLastStatusCode())->toBeNull();
        });

        it('Capture et journalise les exceptions des callbacks sans interrompre les suivants', function (): void {
            $secondRan = false;
            $this->collection->add(static function (): void {
                throw new RuntimeException('boom');
            });
            $this->collection->add(static function () use (&$secondRan): void {
                $secondRan = true;
            });

            expect(fn () => $this->collection->invoke())->not->toThrow();
            expect($secondRan)->toBe(true);
        });

        it('Ne fait rien si invoke est appelé sur une collection vide', function (): void {
            expect(fn () => $this->collection->invoke())->not->toThrow();
        });

        it('Exécute immédiatement en mode withoutDefer()', function (): void {
            $ran = false;
            $this->collection->withoutDefer();
            expect($this->collection->isImmediate())->toBe(true);

            $this->collection->add(static function () use (&$ran): void {
                $ran = true;
            });
            expect($ran)->toBe(true);
            expect(count($this->collection))->toBe(0);

            $ran2 = false;
            $this->collection[] = static function () use (&$ran2): void {
                $ran2 = true;
            };
            expect($ran2)->toBe(true);

            $this->collection->withDefer();
            expect($this->collection->isImmediate())->toBe(false);
        });

        it('Supporte ArrayAccess pour ajouter, remplacer et rejeter les valeurs invalides', function (): void {
            $cb = new DeferredCallback(static fn (): bool => true);
            $this->collection[] = $cb;
            $this->collection['custom'] = static fn (): bool => true;

            expect(count($this->collection))->toBe(2);
            expect($this->collection[0])->toBe($cb);
            expect($this->collection['custom'])->toBeAnInstanceOf(DeferredCallback::class);

            expect(function (): void {
                $this->collection[] = 'not-callable-value-xyz';
            })->toThrow(new InvalidArgumentException());
        });

        it('clear() vide les callbacks et réinitialise le statut mémorisé', function (): void {
            $this->collection->add(static fn (): bool => true);
            $this->collection->setLastStatusCode(503);

            $this->collection->clear();

            expect(count($this->collection))->toBe(0);
            expect($this->collection->getLastStatusCode())->toBeNull();
        });
    });

    describe('Helper defer()', function (): void {
        it('Retourne la collection sans argument et ajoute un callback sinon', function (): void {
            expect(defer())->toBeAnInstanceOf(DeferredCallbackCollection::class);

            $ran = false;
            $cb  = defer(static function () use (&$ran): void {
                $ran = true;
            }, 'helper-job');

            expect($cb)->toBeAnInstanceOf(DeferredCallback::class);
            expect($cb->name)->toBe('helper-job');
            expect($ran)->toBe(false);

            defer()->invoke();
            expect($ran)->toBe(true);
        });
    });
});
