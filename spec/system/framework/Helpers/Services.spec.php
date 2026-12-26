<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cache\Cache;
use BlitzPHP\Config\Config;
use BlitzPHP\Container\Container;
use BlitzPHP\Context\Context;
use BlitzPHP\Contracts\Session\CookieManagerInterface;
use BlitzPHP\Debug\Logger;
use BlitzPHP\Debug\Timer;
use BlitzPHP\Http\Redirection;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Lock\LockManager;
use BlitzPHP\Session\Store;
use BlitzPHP\View\View;

use function Kahlan\expect;

describe('Helpers / services.php', function (): void {
    it('Accède aux services principaux via leurs helpers', function (): void {
        expect(single_service('timer'))->not->toBe(service('timer'));
        expect(container())->toBeAnInstanceOf(Container::class);
        expect(container(Config::class))->toBeAnInstanceOf(Config::class);
        expect(config())->toBeAnInstanceOf(Config::class);
        expect(config('app.environment'))->toBe('testing');
        expect(config(['spec.temp_key' => 'val']))->toBeNull();
        expect(config('spec.temp_key'))->toBe('val');
        expect(service('context'))->toBeAnInstanceOf(Context::class);
        expect(cache())->toBeAnInstanceOf(Cache::class);
        expect(lock())->toBeAnInstanceOf(LockManager::class);
        expect(logger())->toBeAnInstanceOf(Logger::class);
        expect(cookie())->toBeAnInstanceOf(CookieManagerInterface::class);
        expect(cookie('missing_cookie_xyz'))->toBeNull();
        expect(session())->toBeAnInstanceOf(Store::class);
        expect(session('missing_sess_xyz'))->toBeNull();
        expect(request())->toBeAnInstanceOf(Request::class);
        expect(response())->toBeAnInstanceOf(Response::class);
        expect(redirect())->toBeAnInstanceOf(Redirection::class);
        expect(back())->toBeAnInstanceOf(Redirection::class);
        expect(link_to('NonExistent::method'))->toBe('');
    });

    it('Gère controller(), view(), view_exist(), lang(), __(), timer()', function (): void {
        expect(static fn () => controller(stdClass::class))->toThrow(new InvalidArgumentException());
        expect(view_exist('simple'))->toBe(true);
        expect(view_exist('nonexistent_view_xyz'))->toBe(false);
        expect(view('simple'))->toBeAnInstanceOf(View::class);
        expect(lang('Config.invalidConfig'))->toBeA('string');
        expect(__('welcome'))->toBeA('string');

        expect(timer())->toBeAnInstanceOf(Timer::class);
        $val = timer('spec_cb', static fn (): int => 77);
        expect($val)->toBe(77);
        timer('spec_start');
        expect(timer('spec_start'))->toBeAnInstanceOf(Timer::class);
    });
});
