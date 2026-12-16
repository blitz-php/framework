<?php

declare(strict_types=1);

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Lock\Handlers;

/**
 * Gestionnaire de verrous sur système de fichiers utilisant `flock()`.
 *
 * Chaque opération acquiert brièvement un verrou système exclusif sur le fichier
 * pour lire/mettre à jour de façon atomique l'état JSON (`owner` et `expires_at`),
 * puis relâche immédiatement le descripteur. Cela permet le support du TTL réel,
 * la restauration inter-processus (`restoreLock()`) et un nettoyage fiable sous Windows.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Lock\Engine\FileLockEngine</a>
 */
class FileHandler extends BaseHandler
{
    /**
     * Configuration par défaut.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'path'   => '',
        'prefix' => 'lock_',
        'ttl'    => 300,
        'mode'   => 0640,
    ];

    /**
     * {@inheritDoc}
     */
    public function init(array $config = []): bool
    {
        parent::init($config);

        $path = (string) $this->getConfig('path', '');

        if ($path === '') {
            $path = defined('FRAMEWORK_STORAGE_PATH')
                ? rtrim((string) FRAMEWORK_STORAGE_PATH, '/\\') . DIRECTORY_SEPARATOR . 'locks'
                : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz_locks';

            $this->setConfig('path', $path);
        }

        if (! is_dir($path)) {
            @mkdir($path, 0777, true);
        }

        return is_dir($path) && is_writable($path);
    }

    /**
     * {@inheritDoc}
     */
    public function acquire(string $resource, int $ttl = 0, ?string $owner = null): bool
    {
        $file = $this->getLockFile($resource);
        $dir  = dirname($file);

        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $handle = @fopen($file, 'c+b');

        if ($handle === false) {
            return false;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return false;
            }

            $existing = $this->readMetadata($handle);

            if ($existing !== null && ! $this->isExpired($existing)) {
                return false;
            }

            $owner ??= $this->generateToken();
            $this->writeMetadata($handle, [
                'owner'      => $owner,
                'expires_at' => $ttl > 0 ? microtime(true) + $ttl : null,
            ]);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $resource, string $owner): bool
    {
        $file = $this->getLockFile($resource);

        if (! is_file($file)) {
            return false;
        }

        $handle = @fopen($file, 'r+b');

        if ($handle === false) {
            return false;
        }

        $deleted = false;

        try {
            if (! flock($handle, LOCK_EX)) {
                return false;
            }

            $existing = $this->readMetadata($handle);

            if ($existing === null || $this->isExpired($existing) || ($existing['owner'] ?? null) !== $owner) {
                return false;
            }

            ftruncate($handle, 0);
            rewind($handle);
            fflush($handle);
            $deleted = true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        if ($deleted) {
            @unlink($file);
        }

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function forceRelease(string $resource): bool
    {
        $file = $this->getLockFile($resource);

        if (! is_file($file)) {
            return true;
        }

        $handle = @fopen($file, 'r+b');

        if ($handle !== false) {
            try {
                if (flock($handle, LOCK_EX)) {
                    ftruncate($handle, 0);
                    rewind($handle);
                    fflush($handle);
                }
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }

        return ! is_file($file) || @unlink($file);
    }

    /**
     * {@inheritDoc}
     */
    public function refresh(string $resource, string $owner, ?int $ttl = null): bool
    {
        $file = $this->getLockFile($resource);

        if (! is_file($file)) {
            return false;
        }

        $handle = @fopen($file, 'r+b');

        if ($handle === false) {
            return false;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return false;
            }

            $existing = $this->readMetadata($handle);

            if ($existing === null || $this->isExpired($existing) || ($existing['owner'] ?? null) !== $owner) {
                return false;
            }

            $effectiveTtl = $this->resolveTtl($ttl);

            $this->writeMetadata($handle, [
                'owner'      => $owner,
                'expires_at' => $effectiveTtl > 0 ? microtime(true) + $effectiveTtl : null,
            ]);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function isLocked(string $resource): bool
    {
        return $this->getOwner($resource) !== null;
    }

    /**
     * {@inheritDoc}
     */
    public function getOwner(string $resource): ?string
    {
        $file = $this->getLockFile($resource);

        if (! is_file($file)) {
            return null;
        }

        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                return null;
            }

            $existing = $this->readMetadata($handle);

            if ($existing === null || $this->isExpired($existing)) {
                return null;
            }

            return isset($existing['owner']) && is_string($existing['owner']) ? $existing['owner'] : null;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Retourne le chemin complet du fichier de verrou correspondant à une ressource.
     */
    protected function getLockFile(string $resource): string
    {
        $key     = $this->key($resource);
        $safeKey = (string) preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
        $hash    = substr(hash('sha256', $key), 0, 12);
        $path    = rtrim((string) $this->getConfig('path', ''), '/\\');

        return $path . DIRECTORY_SEPARATOR . $safeKey . '_' . $hash . '.lock';
    }

    /**
     * Lit et décode les métadonnées JSON contenues dans le fichier.
     *
     * @param resource $handle
     *
     * @return array{owner?: string, expires_at?: float|int|null}|null
     */
    private function readMetadata($handle): ?array
    {
        rewind($handle);
        $content = stream_get_contents($handle);

        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $data = json_decode($content, true);

        return is_array($data) ? $data : null;
    }

    /**
     * Écrit les métadonnées JSON dans le fichier de verrou.
     *
     * @param resource                                     $handle
     * @param array{owner: string, expires_at: float|null} $metadata
     */
    private function writeMetadata($handle, array $metadata): void
    {
        $encoded = json_encode($metadata);

        if ($encoded === false) {
            return;
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $encoded);
        fflush($handle);
    }

    /**
     * Indique si les métadonnées d'un verrou sont expirées.
     *
     * @param array{owner?: string, expires_at?: float|int|null} $metadata
     */
    private function isExpired(array $metadata): bool
    {
        $expiresAt = $metadata['expires_at'] ?? null;

        return $expiresAt !== null && microtime(true) >= (float) $expiresAt;
    }
}
