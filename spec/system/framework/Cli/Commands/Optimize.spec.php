<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Autoloader\Locator;
use BlitzPHP\Autoloader\LocatorCached;
use BlitzPHP\Cache\Handlers\FileVarExportHandler;
use BlitzPHP\Cli\Commands\Config\Optimize;
use BlitzPHP\Cli\Commands\Config\OptimizeClear;
use BlitzPHP\Config\Config;
use BlitzPHP\Container\Container;
use BlitzPHP\Container\Services;
use BlitzPHP\Spec\CliOutputHelper as COH;

use function Kahlan\expect;

describe('Commandes / Optimize', static function (): void {
    $cleanupOptimizationArtifacts = static function (): void {
        Config::clearCache();
        Config::resetState();
        Container::clearCache();
        Container::disableCompilation(false);
        Services::disableLocatorCache(false);
        Services::clearLocatorCache();
        Services::resetSingle('config', 'locator');
        Optimize::flushCustomTasks();
        OptimizeClear::flushCustomTasks();

        foreach ([
            storage_path('framework/cache/views'),
            VIEW_CACHE_PATH . 'blade',
            VIEW_CACHE_PATH . 'twig',
            VIEW_CACHE_PATH . 'smarty' . DS . 'cache',
            VIEW_CACHE_PATH . 'smarty' . DS . 'compile',
            TEMP_PATH . 'views',
        ] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            /** @var SplFileInfo $item */
            foreach ($iterator as $item) {
                $path = $item->getPathname();
                if ($item->isDir()) {
                    @rmdir($path);
                } elseif (! in_array(strtolower($item->getFilename()), ['.gitignore', '.htaccess', 'index.html'], true)) {
                    @unlink($path);
                }
            }
        }
    };

    beforeAll(static function (): void {
        COH::setUpBeforeClass();
    });

    afterAll(static function (): void {
        COH::tearDownAfterClass();
    });

    beforeEach(static function () use ($cleanupOptimizationArtifacts): void {
        $cleanupOptimizationArtifacts();
        COH::setUp();
    });

    afterEach(static function () use ($cleanupOptimizationArtifacts): void {
        COH::tearDown();
        $cleanupOptimizationArtifacts();
    });

    it('Compile et supprime le conteneur PHP-DI', static function (): void {
        expect(Container::isCompiled())->toBeFalsy();

        $path = Container::compile();

        expect($path)->toBe(Container::compiledPath());
        expect(is_file($path))->toBeTruthy();
        expect(Container::isCompiled())->toBeTruthy();

        expect(Container::clearCache())->toBeTruthy();
        expect(Container::isCompiled())->toBeFalsy();
        expect(Container::clearCache())->toBeFalsy();
    });

    it('Exécute container:cache et container:clear', static function (): void {
        command('container:cache');

        expect(Container::isCompiled())->toBeTruthy();
        expect(COH::buffer())->toMatch(
            static fn ($actual): bool => str_contains($actual, 'Conteneur compilé avec succès'),
        );

        COH::tearDown();
        COH::setUp();
        command('container:clear');

        expect(Container::isCompiled())->toBeFalsy();
        expect(COH::buffer())->toMatch(
            static fn ($actual): bool => str_contains($actual, 'Le cache du conteneur a été supprimé'),
        );
    });

    it('Supprime les vues compilées via view:clear en préservant les fichiers protégés', static function (): void {
        $viewsDir = storage_path('framework/cache/views');
        $bladeDir = VIEW_CACHE_PATH . 'blade';

        foreach ([$viewsDir, $bladeDir . DS . 'sub'] as $dir) {
            if (! is_dir($dir)) {
                mkdir($dir, 0o777, true);
            }
        }

        file_put_contents($viewsDir . DS . 'home.php', '<?php return 1;');
        file_put_contents($viewsDir . DS . '.gitignore', "*\n");
        file_put_contents($viewsDir . DS . '.htaccess', "Deny from all\n");
        file_put_contents($viewsDir . DS . 'index.html', '');
        file_put_contents($bladeDir . DS . 'sub' . DS . 'compiled.php', '<?php return 2;');

        command('view:clear');

        expect(is_file($viewsDir . DS . 'home.php'))->toBeFalsy();
        expect(is_file($bladeDir . DS . 'sub' . DS . 'compiled.php'))->toBeFalsy();
        expect(is_file($viewsDir . DS . '.gitignore'))->toBeTruthy();
        expect(is_file($viewsDir . DS . '.htaccess'))->toBeTruthy();
        expect(is_file($viewsDir . DS . 'index.html'))->toBeTruthy();
    });

    it('Supprime FileLocatorCache de manière inconditionnelle et empêche sa réécriture par __destruct()', static function (): void {
        $cachePath = Services::locatorCachePath();
        $handler   = new FileVarExportHandler(FRAMEWORK_STORAGE_PATH . 'cache');

        // Cas 1 : locator_cache_enabled = false, mais un vieux fichier existe sur disque
        config()->set('optimize.locator_cache_enabled', false);
        $handler->set('FileLocatorCache', ['search' => ['foo' => ['bar.php']]], 3600);
        expect(Services::isLocatorCached())->toBeTruthy();

        expect(Services::clearLocatorCache())->toBeTruthy();
        expect(is_file($cachePath))->toBeFalsy();

        // Cas 2 : un LocatorCached actif est remplacé pour bloquer __destruct()
        config()->set('optimize.locator_cache_enabled', true);
        Services::resetSingle('locator');
        $shared = Services::locator();
        expect($shared)->toBeAnInstanceOf(LocatorCached::class);
        $shared->listFiles('Commands/');

        expect(Services::clearLocatorCache())->toBeTruthy();
        unset($shared);
        expect(Services::locator())->toBeAnInstanceOf(Locator::class);
        expect(is_file($cachePath))->toBeFalsy();
    });

    it('optimize génère config et container sans modifier app/Config/optimize.php', static function (): void {
        $optimizeConfig = APP_PATH . 'Config/optimize.php';
        $beforeContent  = is_file($optimizeConfig) ? file_get_contents($optimizeConfig) : null;

        config()->set('optimize.locator_cache_enabled', false);
        command('optimize');

        expect(Config::isCached())->toBeTruthy();
        expect(Container::isCompiled())->toBeTruthy();
        expect(Services::isLocatorCached())->toBeFalsy();
        expect(COH::buffer())->toMatch(
            static fn ($actual): bool => str_contains($actual, 'IGNORE'),
        );

        if ($beforeContent !== null) {
            expect(file_get_contents($optimizeConfig))->toBe($beforeContent);
        }
    });

    it('optimize pré-chauffe FileLocatorCache lorsque locator_cache_enabled est actif', static function (): void {
        $optimizeConfig  = APP_PATH . 'Config/optimize.php';
        $originalContent = (string) file_get_contents($optimizeConfig);

        try {
            file_put_contents($optimizeConfig, str_replace("'locator_cache_enabled' => false", "'locator_cache_enabled' => true", $originalContent));
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($optimizeConfig, true);
            }
            Config::resetState();
            Services::resetSingle('config');

            command('optimize');

            expect(Config::isCached())->toBeTruthy();
            expect(Container::isCompiled())->toBeTruthy();
            expect(Services::isLocatorCached())->toBeTruthy();
        } finally {
            file_put_contents($optimizeConfig, $originalContent);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($optimizeConfig, true);
            }
        }
    });

    it('optimize respecte l\'option --except', static function (): void {
        config()->set('optimize.locator_cache_enabled', true);

        command('optimize --except=container,locator');

        expect(Config::isCached())->toBeTruthy();
        expect(Container::isCompiled())->toBeFalsy();
        expect(Services::isLocatorCached())->toBeFalsy();
    });

    it('optimize:clear supprime tous les caches d\'optimisation et le cache applicatif', static function (): void {
        $optimizeConfig  = APP_PATH . 'Config/optimize.php';
        $originalContent = (string) file_get_contents($optimizeConfig);
        $viewsDir        = storage_path('framework/cache/views');
        if (! is_dir($viewsDir)) {
            mkdir($viewsDir, 0o777, true);
        }

        try {
            file_put_contents($optimizeConfig, str_replace("'locator_cache_enabled' => false", "'locator_cache_enabled' => true", $originalContent));
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($optimizeConfig, true);
            }
            Config::resetState();
            Services::resetSingle('config');

            file_put_contents($viewsDir . DS . 'compiled.php', '<?php return 1;');
            file_put_contents(FRAMEWORK_STORAGE_PATH . 'cache' . DS . 'FactoriesCache_config', '<?php return [];');
            cache()->write('opt_key', 'opt_val');

            command('optimize');
            expect(Config::isCached())->toBeTruthy();
            expect(Container::isCompiled())->toBeTruthy();
            expect(Services::isLocatorCached())->toBeTruthy();

            COH::tearDown();
            COH::setUp();
            command('optimize:clear');

            expect(Config::isCached())->toBeFalsy();
            expect(is_file(FRAMEWORK_STORAGE_PATH . 'cache' . DS . 'FactoriesCache_config'))->toBeFalsy();
            expect(Container::isCompiled())->toBeFalsy();
            expect(Services::isLocatorCached())->toBeFalsy();
            expect(is_file($viewsDir . DS . 'compiled.php'))->toBeFalsy();
            expect(cache('opt_key'))->toBeNull();
        } finally {
            file_put_contents($optimizeConfig, $originalContent);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($optimizeConfig, true);
            }
        }
    });

    it('optimize:clear respecte l\'option --except', static function (): void {
        cache()->write('keep_key', 'keep_val');
        Container::compile();
        command('config:cache');

        command('optimize:clear --except=cache,container');

        expect(Config::isCached())->toBeFalsy();
        expect(Container::isCompiled())->toBeTruthy();
        expect(cache('keep_key'))->toBe('keep_val');
    });

    it('Exécute les tâches personnalisées enregistrées sur optimize et optimize:clear', static function (): void {
        $events = [];

        Optimize::registerTask('custom', static function () use (&$events): bool {
            $events[] = 'optimize';

            return true;
        });

        OptimizeClear::registerTask('custom', static function () use (&$events): bool {
            $events[] = 'clear';

            return true;
        });

        command('optimize --except=config,container,locator');
        command('optimize:clear --except=config,container,views,cache,locator');

        expect($events)->toBe(['optimize', 'clear']);
    });

    it('about --only=cache --json expose config, conteneur, localisateur et vues', static function (): void {
        Container::compile();

        command('about --only=cache --json');

        $decoded = json_decode(COH::buffer(), true);
        expect($decoded)->toBeAn('array');
        expect($decoded['cache'] ?? null)->toBeAn('array');
        expect(array_key_exists('config', $decoded['cache']))->toBeTruthy();
        expect($decoded['cache']['conteneur'])->toBeTruthy();
        expect(array_key_exists('localisateur', $decoded['cache']))->toBeTruthy();
        expect(array_key_exists('vues', $decoded['cache']))->toBeTruthy();
    });
});
