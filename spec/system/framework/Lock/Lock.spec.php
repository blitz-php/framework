<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Contracts\Lock\LimiterTimeoutException;
use BlitzPHP\Contracts\Lock\LockTimeoutException;
use BlitzPHP\Exceptions\LockException;
use BlitzPHP\Lock\ConcurrencyLimiter;
use BlitzPHP\Lock\Handlers\ArrayHandler;
use BlitzPHP\Lock\Handlers\FileHandler;
use BlitzPHP\Lock\Handlers\NullHandler;
use BlitzPHP\Lock\Lock;
use BlitzPHP\Lock\LockManager;

use function Kahlan\expect;

describe('Lock / Verrous atomiques', function (): void {
    describe('ArrayHandler & Lock', function (): void {
        beforeEach(function (): void {
            $this->handler = new ArrayHandler();
            $this->handler->init(['prefix' => 'spec_']);
        });

        it('Acquiert, vérifie le propriétaire, prolonge et libère un verrou', function (): void {
            $lock = new Lock($this->handler, 'job:1', 10, 'owner-a');

            expect($lock->name())->toBe('job:1');
            expect($lock->ttl())->toBe(10);
            expect($lock->owner())->toBe('owner-a');
            expect($lock->isAcquired())->toBe(false);

            expect($lock->acquire())->toBe(true);
            expect($lock->isAcquired())->toBe(true);
            expect($lock->isOwnedByCurrentProcess())->toBe(true);
            expect($lock->isOwnedBy('owner-a'))->toBe(true);
            expect($lock->isOwnedBy('other'))->toBe(false);
            expect($lock->isOwnedBy(null))->toBe(false);
            expect($lock->isOwnedBy(''))->toBe(false);
            expect($this->handler->isLocked('job:1'))->toBe(true);

            // Second owner cannot acquire
            $other = new Lock($this->handler, 'job:1', 10, 'owner-b');
            expect($other->acquire())->toBe(false);
            expect($other->release())->toBe(false);
            expect($other->refresh(20))->toBe(false);

            expect($lock->refresh(20))->toBe(true);
            expect($lock->release())->toBe(true);
            expect($lock->isAcquired())->toBe(false);

            $lock->acquire();
            expect($lock->forceRelease())->toBe(true);
            expect($this->handler->isLocked('job:1'))->toBe(false);

            $lock->acquire();
            $this->handler->flush();
            expect($this->handler->isLocked('job:1'))->toBe(false);
        });

        it('Exécute un callback via get() et block() et lève LockTimeoutException', function (): void {
            $lock = new Lock($this->handler, 'cb:1', 10);
            $val  = $lock->get(static fn (): string => 'ok');
            expect($val)->toBe('ok');
            expect($this->handler->isLocked('cb:1'))->toBe(false);

            $bval = $lock->betweenBlockedAttemptsSleepFor(1)->block(1, static fn (): int => 7);
            expect($bval)->toBe(7);
            expect($lock->block(0))->toBe(true);
            expect($lock->isAcquired())->toBe(true);

            $competitor = (new Lock($this->handler, 'cb:1', 10))->betweenBlockedAttemptsSleepFor(1);
            expect(static fn () => $competitor->block(0))->toThrow(new LockTimeoutException());
        });

        it('Valide les arguments de Lock', function (): void {
            expect(fn () => new Lock($this->handler, ''))->toThrow(new LockException());
            expect(fn () => new Lock($this->handler, 'ok', -1))->toThrow(new LockException());
            expect(fn () => new Lock($this->handler, 'ok', 0, ''))->toThrow(new LockException());

            $lock = new Lock($this->handler, 'ok', 10);
            expect(fn () => $lock->refresh(-5))->toThrow(new LockException());
        });
    });

    describe('FileHandler', function (): void {
        beforeEach(function (): void {
            $this->dir     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_lock_spec_' . uniqid();
            $this->handler = new FileHandler();
            $this->handler->init(['path' => $this->dir, 'prefix' => 'f_', 'ttl' => 30]);
        });

        afterEach(function (): void {
            if (is_dir($this->dir)) {
                foreach (glob($this->dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($this->dir);
            }
        });

        it('Acquiert, prolonge, lit le propriétaire et libère sur disque', function (): void {
            expect($this->handler->isLocked('res'))->toBe(false);
            expect($this->handler->release('res', 'x'))->toBe(false);
            expect($this->handler->refresh('res', 'x'))->toBe(false);
            expect($this->handler->forceRelease('res'))->toBe(true);

            expect($this->handler->acquire('res', 10, 'p1'))->toBe(true);
            expect($this->handler->acquire('res', 10, 'p2'))->toBe(false);
            expect($this->handler->getOwner('res'))->toBe('p1');
            expect($this->handler->isLocked('res'))->toBe(true);
            expect($this->handler->refresh('res', 'wrong', 20))->toBe(false);
            expect($this->handler->refresh('res', 'p1', 20))->toBe(true);
            expect($this->handler->release('res', 'wrong'))->toBe(false);
            expect($this->handler->release('res', 'p1'))->toBe(true);
            expect($this->handler->isLocked('res'))->toBe(false);

            $this->handler->acquire('res2', 10, 'p3');
            expect($this->handler->forceRelease('res2'))->toBe(true);
            expect($this->handler->isLocked('res2'))->toBe(false);
        });
    });

    describe('NullHandler', function (): void {
        it('Retourne toujours les valeurs neutres', function (): void {
            $handler = new NullHandler();
            $handler->init();

            expect($handler->acquire('r', 10, 'o'))->toBe(true);
            expect($handler->refresh('r', 'o', 10))->toBe(true);
            expect($handler->isLocked('r'))->toBe(false);
            expect($handler->getOwner('r'))->toBeNull();
            expect($handler->release('r', 'o'))->toBe(true);
            expect($handler->forceRelease('r'))->toBe(true);
        });
    });

    describe('LockManager, ConcurrencyLimiter & helper lock()', function (): void {
        beforeEach(function (): void {
            $this->manager = new LockManager(['handler' => 'array', 'prefix' => 'mgr_']);
        });

        it('Gère store(), setHandler(), restoreLock(), withoutOverlapping(), synchronized() et forceRelease()', function (): void {
            $lock = $this->manager->lock('pay:1', 10, 'own1');
            expect($lock->acquire())->toBe(true);
            expect($this->manager->isLocked('pay:1'))->toBe(true);

            $restored = $this->manager->restoreLock('pay:1', 'own1', 10);
            expect($restored->isOwnedByCurrentProcess())->toBe(true);
            expect($this->manager->forceRelease('pay:1'))->toBe(true);

            $res = $this->manager->withoutOverlapping('ov:1', static fn (): string => 'done', 10, 1);
            expect($res)->toBe('done');

            expect($this->manager->synchronized('sync:1', static fn (): int => 99, 10, 1))->toBe(99);

            $held = $this->manager->lock('sync:2', 10);
            $held->acquire();
            expect($this->manager->synchronized('sync:2', static fn (): int => 99, 10, 0))->toBeNull();

            $store = $this->manager->store('null');
            expect($store->lock('any')->acquire())->toBe(true);

            $custom = new NullHandler();
            $this->manager->setHandler($custom, 'custom');
            expect($this->manager->handler('custom'))->toBe($custom);
        });

        it('Gère les erreurs de résolution de gestionnaire', function (): void {
            $bad = new LockManager(['handler' => 'unknown']);
            expect(fn () => $bad->handler())->toThrow(new LockException());

            $badClass = new LockManager([
                'handler'        => 'invalid',
                'valid_handlers' => ['invalid' => stdClass::class],
            ]);
            expect(fn () => $badClass->handler())->toThrow(new LockException());
        });

        it('Gère funnel() et ConcurrencyLimiter', function (): void {
            $out = $this->manager->funnel('api')
                ->limit(2)
                ->releaseAfter(10)
                ->block(1)
                ->sleep(1)
                ->then(static fn (): string => 'allowed');
            expect($out)->toBe('allowed');

            // Occupe le seul emplacement
            $slot = $this->manager->lock('api-full:slot:1', 10);
            $slot->acquire();

            $fallback = $this->manager->funnel('api-full')
                ->limit(1)
                ->block(0)
                ->sleep(1)
                ->then(
                    static fn (): string => 'never',
                    static fn (LimiterTimeoutException $e): string => 'busy',
                );
            expect($fallback)->toBe('busy');

            expect(fn () => $this->manager->funnel('api-full')->limit(1)->block(0)->then(static fn () => true))
                ->toThrow(new LimiterTimeoutException());

            expect(fn () => new ConcurrencyLimiter($this->manager, 'x', 0, 10))->toThrow(new LockException());
            expect(fn () => new ConcurrencyLimiter($this->manager, 'x', 1, 0))->toThrow(new LockException());
        });

        it('Fonctionne via le helper lock()', function (): void {
            expect(lock())->toBeAnInstanceOf(LockManager::class);
            expect(lock('helper:1', 5))->toBeAnInstanceOf(Lock::class);
        });
    });
});
