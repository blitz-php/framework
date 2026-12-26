<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use function Kahlan\expect;

describe('Helpers / path, url, assets, number, inflector, filesystem', function (): void {
    beforeAll(function (): void {
        helper(['path', 'url', 'assets', 'number', 'inflector', 'filesystem']);
    });

    it('Couvre les fonctions de path.php', function (): void {
        expect(css_path('app'))->toContain('app.css');
        expect(js_path('app'))->toContain('app.js');
        expect(lib_path('jquery'))->toContain('jquery');
        expect(less_path('theme'))->toContain('theme.less');
        expect(img_path('logo.png'))->toContain('logo.png');
        expect(docs_path('guide.pdf'))->toContain('guide.pdf');
        expect(video_path('intro.mp4'))->toContain('intro.mp4');
        expect(public_path('robots.txt'))->toContain('robots.txt');
        expect(root_path('composer.json'))->toContain('composer.json');
        expect(base_path('index.php'))->toContain('index.php');
        expect(resource_path('lang'))->toContain('lang');
        expect(config_path('app'))->toContain('app.php');
        expect(controller_path('home'))->toContain('HomeController.php');
        expect(helper_path('my', false))->toContain('my.php');
        expect(helper_path('my', true))->toContain('my.php');
        expect(middleware_path('auth', false))->toContain('AuthMiddleware.php');
        expect(middleware_path('auth', true))->toContain('AuthMiddleware.php');
        expect(lang_path('fr', false))->toContain('fr');
        expect(lang_path('fr', true))->toContain('fr');
        expect(view_path('simple.php'))->toContain('simple.php');
        expect(layout_path('default.php'))->toContain('default.php');
        expect(partial_path('nav.php'))->toContain('nav.php');
        expect(app_path('Config'))->toContain('Config');
        expect(cache_path('item'))->toContain('item');
        expect(storage_path('logs'))->toContain('logs');

        expect(css_exist('missing.css'))->toBe(false);
        expect(js_exist('missing.js'))->toBe(false);
        expect(lib_exist('missing'))->toBe(false);
        expect(less_exist('missing.less'))->toBe(false);
        expect(img_exist('missing.png'))->toBe(false);
        expect(doc_exist('missing.pdf'))->toBe(false);
        expect(videos_exist('missing.mp4'))->toBe(false);
        expect(public_exist('missing.txt'))->toBe(false);
        expect(config_exist('app'))->toBe(true);
        expect(controller_exist('missing'))->toBe(false);
        expect(helper_exist('missing'))->toBe(false);
        expect(middleware_exist('missing'))->toBe(false);
        expect(resource_exist('missing'))->toBe(false);
        expect(lang_exist('missing'))->toBe(false);
        expect(layout_exist('missing.php'))->toBe(false);
        expect(partial_exist('missing.php'))->toBe(false);
        expect(app_exist('Config'))->toBe(true);
        expect(cache_exist('missing'))->toBe(false);
        expect(storage_exist('logs'))->toBeA('bool');
    });

    it('Couvre les fonctions de url.php', function (): void {
        expect(base_url('assets/a.js'))->toContain('assets/a.js');
        expect(site_url('users/1'))->toContain('users/1');
        expect(current_url())->toBeA('string');
        expect(uri_string())->toBeA('string');
        expect(prep_url('example.com'))->toBe('http://example.com');
        expect(prep_url('https://example.com'))->toBe('https://example.com');
        expect(url_title('Hello World! Test', '-', true))->toBe('hello-world-test');
        expect(mb_url_title('Café & Thé', '-', true))->toContain('caf');
        expect(parse_subdomain('localhost'))->toBe('');
        expect(parse_subdomain('127.0.0.1'))->toBe('');
        expect(parse_subdomain('example.com'))->toBe('');
        expect(parse_subdomain('api.example.com'))->toBe('api');
        expect(parse_subdomain('example.co.uk'))->toBe('');
        expect(parse_subdomain('api.example.co.uk'))->toBe('api');
        expect(link_active(''))->toBeA('string');
        expect(link_active(['foo', 'bar'], 'is-active', true))->toBe('');
        expect(current_url(true))->toBeAnInstanceOf(\BlitzPHP\Http\Uri::class);
        expect(previous_url())->toBeA('string');
        expect(previous_url(true))->toBeAnInstanceOf(\BlitzPHP\Http\Uri::class);
        expect(uri_string(true))->toBeA('string');
        expect(url())->toBeAnInstanceOf(\BlitzPHP\Http\UrlGenerator::class);
        expect(url('users/profile'))->toContain('users/profile');
        expect(prep_url(''))->toBe('');
        expect(prep_url('http://'))->toBe('');
        expect(prep_url('example.com', true))->toBe('https://example.com');
        expect(safe_mailto('user@example.com', 'Écrire ici', ['class' => 'mail']))->toContain('<script');
        expect(safe_mailto('user@example.com', '', 'class="mail"'))->toContain('<script');
        expect(auto_link('Voir https://example.com et www.blitz.test et test@example.com', 'both', true))->toContain('target="_blank"');
        expect(auto_link('Mail test@example.com', 'email'))->toContain('<script');
        expect(auto_link('Url https://example.com', 'url'))->toContain('<a href="https://example.com"');
        expect(url_is('anything*'))->toBeA('bool');
        expect(clean_url('https://example.com//a/../b'))->toBeA('string');
        expect(is_absolute_link('https://example.com/a'))->toBe(true);
        expect(is_absolute_link('/a/b'))->toBeA('bool');
        expect(route('unknown_route_xyz'))->toBe(false);
        expect(fn () => url_to('App\\Controllers\\Missing::index'))->toThrow(new \BlitzPHP\Exceptions\RouterException());
        expect(fn () => url_to('missing_named_route'))->toThrow(new \BlitzPHP\Exceptions\RouterException());
    });

    it('Couvre les fonctions de assets.php', function (): void {
        expect(css_url('app'))->toContain('app.css');
        expect(css_url('https://cdn.example.com/app.css'))->toBe('https://cdn.example.com/app.css');
        expect(js_url('app'))->toContain('app.js');
        expect(js_url('https://cdn.example.com/app.js'))->toBe('https://cdn.example.com/app.js');
        expect(lib_css_url('bootstrap'))->toContain('bootstrap.css');
        expect(lib_css_url('https://cdn.example.com/lib.css'))->toBe('https://cdn.example.com/lib.css');
        expect(lib_js_url('jquery'))->toContain('jquery.js');
        expect(lib_js_url('https://cdn.example.com/lib.js'))->toBe('https://cdn.example.com/lib.js');
        expect(less_url('theme'))->toContain('theme.less');
        expect(less_url('https://cdn.example.com/theme'))->toBe('https://cdn.example.com/theme.less');
        expect(img_url(null))->toBe('');
        expect(img_url('logo.png'))->toContain('logo.png');
        expect(img_url('https://cdn.example.com/logo.png'))->toBe('https://cdn.example.com/logo.png');
        expect(docs_url(null))->toBe('');
        expect(docs_url('guide.pdf'))->toContain('guide.pdf');
        expect(docs_url('https://cdn.example.com/a.pdf'))->toBe('https://cdn.example.com/a.pdf');
        expect(videos_url(null))->toBe('');
        expect(videos_url('intro.mp4'))->toContain('intro.mp4');
        expect(videos_url('https://cdn.example.com/intro.mp4'))->toBe('https://cdn.example.com/intro.mp4');
        expect(img('logo.png', 'Logo', ['class' => 'img', 'print' => false]))->toContain('class="img"');

        ob_start();
        img('logo.png', 'Logo', ['class' => 'img']);
        styles(['app', 'https://cdn.example.com/ext.css']);
        scripts(['app', 'https://cdn.example.com/ext.js']);
        lib_styles(['bootstrap', 'https://cdn.example.com/ext.css']);
        lib_scripts(['jquery', 'https://cdn.example.com/ext.js']);
        less_styles(['theme', 'https://cdn.example.com/ext.less']);
        $html = ob_get_clean();
        expect($html)->toContain('<img');
        expect($html)->toContain('<link');
        expect($html)->toContain('<script');

        $mixDir     = 'mix_test_' . uniqid('', true);
        $absMix     = rtrim(WEBROOT, '/\\') . DS . $mixDir;
        $tmpMixFile = sys_get_temp_dir() . DS . 'blitz_mix_cfg_' . uniqid('', true) . '.php';
        mkdir($absMix, 0o777, true);
        file_put_contents($tmpMixFile, "<?php return ['url' => '', 'hot_proxy_url' => ''];");
        config()->load('mix', $tmpMixFile);

        try {
            expect(fn () => mix('/app.js', $mixDir))->toThrow(new Exception());

            file_put_contents($absMix . DS . 'mix-manifest.json', json_encode(['/app.js' => '/app.js?id=123']));
            expect(mix('app.js', $mixDir))->toContain('/app.js?id=123');

            file_put_contents($absMix . DS . 'hot', 'http://localhost:8080');
            expect(mix('/app.js', $mixDir))->toContain('/app.js');
            @unlink($absMix . DS . 'hot');

            file_put_contents($absMix . DS . 'hot', 'localhost:8080');
            expect(mix('/app.js', $mixDir))->toContain('/app.js');
        } finally {
            @unlink($tmpMixFile);
            @unlink($absMix . DS . 'hot');
            @unlink($absMix . DS . 'mix-manifest.json');
            @rmdir($absMix);
        }
    });

    it('Couvre les fonctions de number.php et inflector.php', function (): void {
        expect(number_to_size(1024))->toBeA('string');
        expect(number_to_size(1048576))->toBeA('string');
        expect(number_to_amount(1500))->toBeA('string');
        expect(number_to_currency(123.45, 'USD', 'en_US'))->toBeA('string');
        expect(number_to_roman(42))->toBe('XLII');
        expect(format_number(1234.5, 2, 'en_US'))->toBeA('string');

        expect(singular('users'))->toBe('user');
        expect(plural('user'))->toBe('users');
        expect(camelize('hello_world'))->toBe('helloWorld');
        expect(pascalize('hello_world'))->toBe('HelloWorld');
        expect(underscore('helloWorld'))->toBe('hello_world');
        expect(dasherize('hello_world'))->toBe('hello-world');
        expect(humanize('hello_world'))->toBe('Hello World');
        expect(ordinalize(1))->toBe('1st');
        expect(ordinalize(2))->toBe('2nd');
        expect(ordinalize(3))->toBe('3rd');
        expect(ordinalize(4))->toBe('4th');
    });

    it('Couvre les fonctions de filesystem.php sur un répertoire temporaire', function (): void {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_fs_helper_' . uniqid();
        mkdir($dir . DIRECTORY_SEPARATOR . 'sub', 0777, true);

        try {
            expect(write_file($dir . DIRECTORY_SEPARATOR . 'a.txt', 'hello'))->toBe(true);
            expect(write_file($dir . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'b.txt', 'world'))->toBe(true);

            $map = directory_map($dir);
            expect($map)->toContain('a.txt');
            expect(get_filenames($dir))->toContain('a.txt');
            expect(get_file_info($dir . DIRECTORY_SEPARATOR . 'a.txt')['name'])->toBe('a.txt');
            expect(octal_permissions(0644))->toBe('644');
            expect(symbolic_permissions(0644))->toBeA('string');
            expect(same_file($dir . DIRECTORY_SEPARATOR . 'a.txt', $dir . DIRECTORY_SEPARATOR . 'a.txt'))->toBe(true);
            expect(delete_files($dir, true))->toBe(true);
        } finally {
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
    });
});
