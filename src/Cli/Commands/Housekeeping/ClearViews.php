<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Housekeeping;

use BlitzPHP\Cli\Console\Command;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Supprime tous les fichiers de vues compilées des moteurs de templates.
 */
class ClearViews extends Command
{
    /**
     * Fichiers système à préserver dans les dossiers de cache de vues.
     */
    private const PROTECTED_FILES = [
        '.gitignore',
        '.htaccess',
        'index.html',
    ];

    protected string $group       = 'Housekeeping';
    protected string $service     = 'Service de vues';
    protected string $name        = 'view:clear';
    protected string $alias       = 'views:clear';
    protected string $description = 'Supprime tous les fichiers de vues compilées.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $directories = $this->resolveViewCacheDirectories();
        $deleted     = 0;

        foreach ($directories as $directory) {
            $deleted += $this->clearDirectory($directory);
        }

        if ($deleted > 0) {
            $this->eol()->badge()->successFull(sprintf(
                '%d fichier%s de vue compilée supprimé%s.',
                $deleted,
                $deleted > 1 ? 's' : '',
                $deleted > 1 ? 's' : '',
            ));
        } else {
            $this->eol()->badge()->infoFull('Aucune vue compilée à supprimer.');
        }

        return EXIT_SUCCESS;
    }

    /**
     * Retourne la liste dédupliquée des répertoires de vues compilées à nettoyer.
     *
     * @return list<string>
     */
    protected function resolveViewCacheDirectories(): array
    {
        $candidates = [
            storage_path('framework/cache/views'),
            VIEW_CACHE_PATH . 'blade',
            VIEW_CACHE_PATH . 'twig',
            VIEW_CACHE_PATH . 'smarty' . DS . 'cache',
            VIEW_CACHE_PATH . 'smarty' . DS . 'compile',
            TEMP_PATH . 'views',
        ];

        $configKeys = [
            'view.blade.cache_path',
            'view.twig.cache_dir',
            'view.smarty.cache_dir',
            'view.smarty.compile_dir',
            'view.latte.temp_path',
        ];

        foreach ($configKeys as $key) {
            $value = config($key, null);
            if (is_string($value) && trim($value) !== '') {
                $candidates[] = $value;
            }
        }

        $unique = [];

        foreach ($candidates as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $normalized = $this->normalizePath($dir);
            if ($normalized === '' || $this->isProtectedRoot($normalized)) {
                continue;
            }

            $unique[$normalized] = rtrim($dir, '/\\');
        }

        return array_values($unique);
    }

    /**
     * Supprime récursivement les fichiers compilés (et sous-dossiers vides) d'un répertoire donné.
     */
    protected function clearDirectory(string $directory): int
    {
        $deleted  = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isDir()) {
                @rmdir($path);

                continue;
            }

            if (! $item->isFile()) {
                continue;
            }

            if (in_array(strtolower($item->getFilename()), self::PROTECTED_FILES, true)) {
                continue;
            }

            if (strtolower($item->getExtension()) === 'php' && function_exists('opcache_invalidate')) {
                @opcache_invalidate($path, true);
            }

            if (@unlink($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Empêche la suppression accidentelle d'un répertoire racine mal configuré.
     */
    private function isProtectedRoot(string $normalizedPath): bool
    {
        $protectedRoots = [
            FRAMEWORK_STORAGE_PATH . 'cache',
            FRAMEWORK_STORAGE_PATH,
            TEMP_PATH,
            ROOTPATH,
            APP_PATH,
            STORAGE_PATH,
        ];

        foreach ($protectedRoots as $root) {
            $normalizedRoot = $this->normalizePath($root);
            if ($normalizedRoot !== '' && $normalizedPath === $normalizedRoot) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalise un chemin pour comparaison fiable sous Windows et Unix.
     */
    private function normalizePath(string $path): string
    {
        $real = realpath($path);
        $base = $real !== false ? $real : $path;

        return strtolower(rtrim(str_replace('\\', '/', $base), '/'));
    }
}
