<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cache\Handlers;

use DateInterval;
use LogicException;
use Throwable;

final class FileVarExportHandler extends BaseHandler
{
    /**
     * Dossier de stockage des fichiers mis en cache.
     */
    private string $path;

    /**
     * Constructeur
     */
    public function __construct(?string $path = null)
    {
        if (null === $path) {
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz-php' . DIRECTORY_SEPARATOR . 'cache';
        }

        $this->init(['path' => $path]);
    }

    /**
     * {@inheritDoc}
     */
    public function isSupported(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function init(array $config = []): bool
    {
        parent::init($config);

        if (isset($this->_config['path']) && is_string($this->_config['path']) && $this->_config['path'] !== '') {
            $this->path = rtrim($this->_config['path'], '/\\');
            if (! is_dir($this->path)) {
                mkdir($this->path, 0o777 ^ umask(), true);
            }
        }

        return is_dir($this->path) && is_writable($this->path);
    }

    /**
     * {@inheritDoc}
     *
     * @param array|bool|float|int|object|string|null $value
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $key     = rawurlencode($this->key($key));
        $expires = time() + $this->duration($ttl);
        $payload = var_export(['exp' => $expires, 'val' => $value], true);

        // Écrire d'abord dans le fichier temporaire pour assurer l'atomicité
        $tmp    = $this->path . DIRECTORY_SEPARATOR . $key . '.' . uniqid('', true) . '.tmp';
        $target = $this->path . DIRECTORY_SEPARATOR . $key;

        if (file_put_contents($tmp, '<?php return ' . $payload . ';', LOCK_EX) === false) {
            return false;
        }

        if (! rename($tmp, $target)) {
            @unlink($tmp);

            return false;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($target, true);
        }

        return true;
    }

    /**
     * {@inheritDoc}
     *
     * @return array|bool|float|int|object|string|null
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->path . DIRECTORY_SEPARATOR . rawurlencode($this->key($key));

        if (! is_file($file)) {
            return $default;
        }

        try {
            $data = include $file;
        } catch (Throwable) {
            return $default;
        }

        if (! is_array($data) || ! array_key_exists('exp', $data) || ! array_key_exists('val', $data)) {
            return $default;
        }

        if ($data['exp'] <= time()) {
            @unlink($file);

            return $default;
        }

        return $data['val'];
    }

    /**
     * {@inheritDoc}
     *
     * @throws LogicException
     */
    public function increment(string $key, int $offset = 1): int|false
    {
        throw new LogicException('Les fichiers ne peuvent pas être incrémentés de manière atomique.');
    }

    /**
     * {@inheritDoc}
     *
     * @throws LogicException
     */
    public function decrement(string $key, int $offset = 1): int|false
    {
        throw new LogicException('Les fichiers ne peuvent pas être décrémentés de manière atomique.');
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $key): bool
    {
        $file = $this->path . DIRECTORY_SEPARATOR . rawurlencode($this->key($key));

        if (! is_file($file)) {
            return false;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return @unlink($file);
    }

    /**
     * {@inheritDoc}
     */
    public function clear(): bool
    {
        if (! is_dir($this->path)) {
            return false;
        }

        $prefix = rawurlencode((string) ($this->_config['prefix'] ?? ''));
        $files  = glob($this->path . DIRECTORY_SEPARATOR . '*') ?: [];

        foreach ($files as $file) {
            if (is_file($file) && ($prefix === '' || str_starts_with(basename($file), $prefix))) {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($file, true);
                }
                @unlink($file);
            }
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function clearGroup(string $group): bool
    {
        return false;
    }
}
