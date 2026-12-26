<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Context\Context;
use BlitzPHP\Event\EventManager;

use function Kahlan\expect;

describe('Context / Context', function (): void {
    beforeEach(function (): void {
        $this->events  = new EventManager();
        $this->ctx     = new Context($this->events);
    });

    afterEach(function (): void {
        $this->ctx->handleUnserializeExceptionsUsing(null);
        $this->ctx->flush();
        service('context')->flush();
    });

    describe('Lecture, écriture et helpers conditionnels', function (): void {
        it('Gère set/add/get/has/missing/forget sur les données publiques et cachées', function (): void {
            expect($this->ctx->isEmpty())->toBe(true);
            expect($this->ctx->missing('user'))->toBe(true);
            expect($this->ctx->missingHidden('token'))->toBe(true);

            $this->ctx->add('user.name', 'Alice')
                ->set(['role' => 'admin', 'nullable' => null])
                ->addHidden('secret.token', 'xyz')
                ->setHidden(['pin' => 1234]);

            expect($this->ctx->isEmpty())->toBe(false);
            expect($this->ctx->has('user.name'))->toBe(true);
            expect($this->ctx->has('nullable'))->toBe(true);
            expect($this->ctx->hasHidden('secret.token'))->toBe(true);
            expect($this->ctx->get('user.name'))->toBe('Alice');
            expect($this->ctx->get('absent', fn (): string => 'fallback'))->toBe('fallback');
            expect($this->ctx->getHidden('secret.token'))->toBe('xyz');
            expect($this->ctx->getHidden('absent', 'none'))->toBe('none');

            $this->ctx->addIf('role', 'guest');
            $this->ctx->addIf('lang', 'fr');
            $this->ctx->addHiddenIf('pin', 9999);
            $this->ctx->addHiddenIf('api_key', 'k1');

            expect($this->ctx->get('role'))->toBe('admin');
            expect($this->ctx->get('lang'))->toBe('fr');
            expect($this->ctx->getHidden('pin'))->toBe(1234);
            expect($this->ctx->getHidden('api_key'))->toBe('k1');

            expect($this->ctx->pull('lang'))->toBe('fr');
            expect($this->ctx->missing('lang'))->toBe(true);
            expect($this->ctx->pullHidden('api_key'))->toBe('k1');
            expect($this->ctx->missingHidden('api_key'))->toBe(true);

            $this->ctx->remove('user.name');
            $this->ctx->removeHidden('secret.token');
            expect($this->ctx->missing('user.name'))->toBe(true);
            expect($this->ctx->missingHidden('secret.token'))->toBe(true);
        });

        it('Gère remember/rememberHidden, increment/decrement et scope', function (): void {
            $calls = 0;
            $val   = $this->ctx->remember('computed', function () use (&$calls): int {
                $calls++;

                return 42;
            });
            expect($val)->toBe(42);
            expect($this->ctx->remember('computed', 99))->toBe(42);
            expect($calls)->toBe(1);

            expect($this->ctx->rememberHidden('h', fn (): string => 'sec'))->toBe('sec');
            expect($this->ctx->rememberHidden('h', 'other'))->toBe('sec');

            $this->ctx->increment('hits')->increment('hits', 4)->decrement('hits', 2);
            expect($this->ctx->get('hits'))->toBe(3);

            $this->ctx->add('outer', 'yes')->addHidden('h_outer', '1');
            $returned = $this->ctx->scope(function (): string {
                expect($this->ctx->get('outer'))->toBe('yes');
                expect($this->ctx->get('inner'))->toBe('temp');
                expect($this->ctx->getHidden('h_inner'))->toBe('secret');

                return 'scoped';
            }, ['inner' => 'temp'], ['h_inner' => 'secret']);

            expect($returned)->toBe('scoped');
            expect($this->ctx->missing('inner'))->toBe(true);
            expect($this->ctx->missingHidden('h_inner'))->toBe(true);
        });

        it('Gère only/except/all et leurs alias', function (): void {
            $this->ctx->add(['a' => 1, 'b' => ['c' => 2, 'd' => 3], 'e' => 4]);
            $this->ctx->addHidden(['x' => 10, 'y' => ['z' => 20]]);

            expect($this->ctx->getOnly(['a', 'b.c', 'missing']))->toBe(['a' => 1, 'b' => ['c' => 2]]);
            expect($this->ctx->getExcept(['e', 'b.d']))->toBe(['a' => 1, 'b' => ['c' => 2]]);
            expect($this->ctx->getAll())->toBe(['a' => 1, 'b' => ['c' => 2, 'd' => 3], 'e' => 4]);

            expect($this->ctx->getOnlyHidden(['x', 'y.z', 'nope']))->toBe(['x' => 10, 'y' => ['z' => 20]]);
            expect($this->ctx->getExceptHidden('x'))->toBe(['y' => ['z' => 20]]);
            expect($this->ctx->getAllHidden())->toBe(['x' => 10, 'y' => ['z' => 20]]);

            $this->ctx->clear();
            expect($this->ctx->all())->toBe([]);
            expect($this->ctx->allHidden())->not->toBe([]);

            $this->ctx->clearHidden();
            expect($this->ctx->isEmpty())->toBe(true);

            $this->ctx->add('k', 'v')->clearAll();
            expect($this->ctx->isEmpty())->toBe(true);
        });
    });

    describe('Piles (stacks)', function (): void {
        it('Gère push/pop/stackContains sur données publiques et cachées', function (): void {
            $this->ctx->push('tags', 'a', 'b');
            expect($this->ctx->stackContains('tags', 'a'))->toBe(true);
            expect($this->ctx->stackContains('tags', 'z'))->toBe(false);
            expect($this->ctx->stackContains('tags', static fn (string $v, int $i): bool => $i === 1 && $v === 'b'))->toBe(true);
            expect($this->ctx->stackContains('tags', static fn (): bool => false))->toBe(false);
            expect($this->ctx->stackContains('absent', 'a'))->toBe(false);
            expect($this->ctx->pop('tags'))->toBe('b');
            expect($this->ctx->pop('tags'))->toBe('a');

            $this->ctx->pushHidden('crumbs', 'one', 'two');
            expect($this->ctx->hiddenStackContains('crumbs', 'one', true))->toBe(true);
            expect($this->ctx->popHidden('crumbs'))->toBe('two');
            expect($this->ctx->popHidden('crumbs'))->toBe('one');
        });

        it('Lève des exceptions sur pile invalide ou vide', function (): void {
            $this->ctx->add('scalar', 'hello');
            $this->ctx->addHidden('h_scalar', ['assoc' => 1]);

            expect(fn () => $this->ctx->push('scalar', 'x'))->toThrow(new RuntimeException());
            expect(fn () => $this->ctx->pop('scalar'))->toThrow(new RuntimeException());
            expect(fn () => $this->ctx->pop('missing'))->toThrow(new RuntimeException());
            expect(fn () => $this->ctx->stackContains('scalar', 'x'))->toThrow(new RuntimeException());

            expect(fn () => $this->ctx->pushHidden('h_scalar', 'x'))->toThrow(new RuntimeException());
            expect(fn () => $this->ctx->popHidden('h_scalar'))->toThrow(new RuntimeException());
            expect(fn () => $this->ctx->popHidden('missing'))->toThrow(new RuntimeException());

            $this->ctx->push('empty_stack', 'x');
            $this->ctx->pop('empty_stack');
            expect(fn () => $this->ctx->pop('empty_stack'))->toThrow(new RuntimeException());

            $this->ctx->pushHidden('h_empty', 'x');
            $this->ctx->popHidden('h_empty');
            expect(fn () => $this->ctx->popHidden('h_empty'))->toThrow(new RuntimeException());
        });
    });

    describe('Déshydratation, hydratation, clonage et sérialisation', function (): void {
        it('Déshydrate et hydrate avec les hooks dehydrating/hydrated', function (): void {
            $dehydratedFlag = false;
            $hydratedFlag   = false;

            $this->ctx->dehydrating(static function (Context $ctx) use (&$dehydratedFlag): void {
                $dehydratedFlag = true;
                $ctx->add('hook', 'ran');
            });
            $this->ctx->hydrated(static function (Context $ctx) use (&$hydratedFlag): void {
                $hydratedFlag = true;
                $ctx->add('after_hydrate', 'yes');
            });

            $this->ctx->add('req_id', 'abc')->addHidden('tok', 'secret');
            $payload = $this->ctx->dehydrate();

            expect($dehydratedFlag)->toBe(true);
            expect($this->ctx->missing('hook'))->toBe(true); // copie uniquement
            expect($payload)->toBeA('array');

            $target = new Context($this->events);
            $target->hydrate($payload);

            expect($hydratedFlag)->toBe(true);
            expect($target->get('req_id'))->toBe('abc');
            expect($target->get('hook'))->toBe('ran');
            expect($target->get('after_hydrate'))->toBe('yes');
            expect($target->getHidden('tok'))->toBe('secret');
        });

        it('Retourne null lors de la déshydratation d\'un contexte vide', function (): void {
            expect($this->ctx->dehydrate())->toBeNull();
        });

        it('Gère les erreurs de désérialisation avec et sans gestionnaire personnalisé', function (): void {
            $incomplete = serialize(unserialize('O:17:"NonExistentClass1":0:{}'));

            expect(fn () => $this->ctx->hydrate(['data' => ['bad' => $incomplete]]))
                ->toThrow(new RuntimeException());

            $this->ctx->handleUnserializeExceptionsUsing(
                static fn (Throwable $e, string $key, string $value, bool $hidden): string => "recovered:{$key}:" . ($hidden ? '1' : '0'),
            );

            $this->ctx->hydrate([
                'data'   => ['bad' => $incomplete],
                'hidden' => ['hbad' => $incomplete],
            ]);

            expect($this->ctx->get('bad'))->toBe('recovered:bad:0');
            expect($this->ctx->getHidden('hbad'))->toBe('recovered:hbad:1');
        });

        it('Masque les données cachées dans __debugInfo, __clone et __serialize', function (): void {
            $this->ctx->add('pub', 'visible')->addHidden('priv', 'secret');

            $debug = $this->ctx->__debugInfo();
            expect($debug['data'])->toBe(['pub' => 'visible']);
            expect($debug['hiddenData'])->toBeAnInstanceOf(SensitiveParameterValue::class);

            $cloned = clone $this->ctx;
            expect($cloned->get('pub'))->toBe('visible');
            expect($cloned->missingHidden('priv'))->toBe(true);

            $restored = unserialize(serialize($this->ctx));
            expect($restored->get('pub'))->toBe('visible');
            expect($restored->missingHidden('priv'))->toBe(true);
        });
    });

    describe('Service context', function (): void {
        it('Accède, lit et écrit via service(\'context\')', function (): void {
            $ctx = service('context');
            expect($ctx)->toBeAnInstanceOf(Context::class);
            $ctx->add(['trace' => 't1']);
            expect($ctx->get('trace'))->toBe('t1');
            expect($ctx->get('unknown', 'def'))->toBe('def');
        });
    });
});
