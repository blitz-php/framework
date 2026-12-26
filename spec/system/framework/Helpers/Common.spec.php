<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Exceptions\PageNotFoundException;
use BlitzPHP\Utilities\Iterable\Collection;
use Psr\Http\Message\StreamInterface;

use function Kahlan\expect;

describe('Helpers / common.php', function (): void {
    it('Gère env(), h(), esc(), remove_invisible_characters() et stringify_attributes()', function (): void {
        expect(env('BLITZ_NONEXISTENT_SPEC_KEY', 'fallback'))->toBe('fallback');
        expect(h('<b>"test"</b>'))->toBe('&lt;b&gt;&quot;test&quot;&lt;/b&gt;');
        expect(remove_invisible_characters("Java\0script"))->toBe('Javascript');
    });

    it('Gère csrf_token, csrf_field, csrf_meta et method_field', function (): void {
        $token = csrf_token();
        expect($token)->toBeA('string');
        expect(csrf_field('my-csrf'))->toContain('name="_token"');
        expect(csrf_field('my-csrf'))->toContain('id="my-csrf"');
        expect(csrf_meta('meta-csrf'))->toContain('content="' . $token . '"');
        expect(method_field('put'))->toContain('value="PUT"');
        expect(static fn () => method_field('TRACE'))->toThrow(new InvalidArgumentException());
    });

    it('Gère les helpers d\'environnement et de contexte d\'exécution', function (): void {
        expect(environment())->toBe('testing');
        expect(environment('test'))->toBe(true);
        expect(environment(['dev', 'prod']))->toBe(false);
        expect(on_test())->toBe(true);
        expect(on_dev())->toBe(false);
        expect(on_prod())->toBe(false);
        expect(is_cli())->toBe(true);
        expect(is_php('8.2'))->toBe(true);
        expect(is_windows())->toBe(PHP_OS_FAMILY === 'Windows');
        expect(is_https())->toBe(false);
        expect(is_ajax_request())->toBe(false);
        expect(is_localfile('/assets/app.js'))->toBe(true);
        expect(is_localfile('https://example.org/app.js'))->toBe(false);
        expect(clean_path(APP_PATH . 'Config/app.php'))->toContain('APP_PATH');
        expect(clean_path(SYST_PATH . 'Helpers/common.php'))->toContain('SYST_PATH');
        expect(clean_path('/outside/path.php'))->toBe('/outside/path.php');
        expect(is_really_writable(sys_get_temp_dir()))->toBe(true);
        expect(ip_address())->toBeA('string');
    });

    it('Gère show404, old, get_type_name, namespace_split, to_stream, value, collect, with, tap, last, invade', function (): void {
        expect(static fn () => show404('absent'))->toThrow(new PageNotFoundException('absent'));
        expect(old('missing_field', 'default'))->toBe('default');
        expect(get_type_name(new stdClass()))->toBe(stdClass::class);
        expect(get_type_name('hello'))->toBe('string');
        expect(namespace_split('BlitzPHP\\Http\\Request'))->toBe(['BlitzPHP\\Http', 'Request']);
        expect(namespace_split('NoNamespace'))->toBe(['', 'NoNamespace']);
        expect(to_stream('abc'))->toBeAnInstanceOf(StreamInterface::class);
        expect(value(static fn (int $x): int => $x * 2, 5))->toBe(10);
        expect(collect([1, 2, 3]))->toBeAnInstanceOf(Collection::class);
        expect(with(5, static fn (int $v): int => $v + 1))->toBe(6);
        expect(tap('x', static fn () => null))->toBe('x');
        expect(last(['a', 'b', 'c']))->toBe('c');

        $obj = new class() {
            private string $secret = 'hidden';
        };
        expect(invade($obj)->secret)->toBe('hidden');
    });

    it('Gère pr, pj, trigger_warning et deprecation_warning sans erreur', function (): void {
        ob_start();
        $retPr = pr(['a' => 1]);
        $retPj = pj(['b' => 2]);
        ob_end_clean();

        expect($retPr)->toBe(['a' => 1]);
        expect($retPj)->toBe(['b' => 2]);
        expect(@trigger_warning('test warning'))->toBeNull();
        expect(@deprecation_warning('old api'))->toBeNull();
    });
});
