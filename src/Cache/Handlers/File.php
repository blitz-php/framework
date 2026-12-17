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

use BlitzPHP\Utilities\Helpers;
use CallbackFilterIterator;
use DateInterval;
use Exception;
use FilesystemIterator;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use SplFileObject;

/**
 * Moteur de stockage fichier pour le cache. C'est le stockage le plus lent en lecture/écriture,
 * mais il convient aux serveurs ne disposant pas d'autre moteur ou pour du contenu peu sensible
 * aux performances.
 *
 * @credit <a href="https://cakephp.org">CakePHP - Cake\Cache\Engine\FileEngine</a>
 */
class File extends BaseHandler
{
    /**
     * Instance de la classe SplFileObject
     *
     * @var SplFileObject|null
     */
    protected $File;

    /**
     * La configuration par défaut utilisée sauf si elle est remplacée par la configuration d'exécution
     *
     * - `duration` Spécifiez combien de temps durent les éléments de cette configuration de cache.
     * - `groups` Liste des groupes ou 'tags' associés à chaque clé stockée dans cette configuration.
     * 			pratique pour supprimer un groupe complet du cache.
     * - `lock` Utilisé par FileCache. Les fichiers doivent-ils être verrouillés avant d'y écrire ?
     * - `mask` Le masque utilisé pour les fichiers créés
     * - `dirMask` Le masque utilisé pour créer le dossier de cache
     * - `path` Chemin d'accès où les fichiers cache doivent être enregistrés. Par défaut, le répertoire temporaire du système.
     * - `prefix` Préfixé à toutes les entrées. Bon pour quand vous avez besoin de partager un keyspace
     * 			avec une autre configuration de cache ou une autre application. cache::gc d'être appelé automatiquement.
     * - `serialize` Les objets du cache doivent-ils être sérialisés en premier.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'duration'  => 3600,
        'groups'    => [],
        'lock'      => true,
        'mask'      => 0o664,
        'dirMask'   => 0o777,
        'path'      => null,
        'prefix'    => 'blitz_',
        'serialize' => true,
    ];

    /**
     * Vrai sauf si File::__active(); échoue
     */
    protected bool $init = true;

    /**
     * {@inheritDoc}
     */
    public function init(array $config = []): bool
    {
        parent::init($config);

        if ($this->_config['path'] === null) {
            $this->_config['path'] = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'blitz-php' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR;
        }
        if (substr($this->_config['path'], -1) !== DIRECTORY_SEPARATOR) {
            $this->_config['path'] .= DIRECTORY_SEPARATOR;
        }
        if ($this->groupPrefix) {
            $this->groupPrefix = str_replace('_', DIRECTORY_SEPARATOR, $this->groupPrefix);
        }

        return $this->active();
    }

    /**
     * {@inheritDoc}
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        if ($value === '' || ! $this->init) {
            return false;
        }

        $key = $this->key($key);

        if ($this->setKey($key, true) === false) {
            return false;
        }

        if (! empty($this->_config['serialize'])) {
            $value = serialize($value);
        }

        $expires  = time() + $this->duration($ttl);
        $contents = implode('', [$expires, PHP_EOL, $value, PHP_EOL]);

        if ($this->_config['lock']) {
            $this->File->flock(LOCK_EX);
        }

        $this->File->rewind();
        $success = $this->File->ftruncate(0)
            && $this->File->fwrite($contents)
            && $this->File->fflush();

        if ($this->_config['lock']) {
            $this->File->flock(LOCK_UN);
        }
        unset($this->File);

        return $success;
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $key = $this->key($key);

        if (! $this->init || $this->setKey($key) === false) {
            return $default;
        }

        if ($this->_config['lock']) {
            $this->File->flock(LOCK_SH);
        }

        $this->File->rewind();
        $time      = time();
        $cachetime = (int) $this->File->current();

        if ($cachetime < $time) {
            if ($this->_config['lock']) {
                $this->File->flock(LOCK_UN);
            }

            return $default;
        }

        $data = '';
        $this->File->next();

        while ($this->File->valid()) {
            $data .= $this->File->current();
            $this->File->next();
        }

        if ($this->_config['lock']) {
            $this->File->flock(LOCK_UN);
        }

        $data = trim($data);

        if ($data !== '' && ! empty($this->_config['serialize'])) {
            $data = unserialize($data);
        }

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $key): bool
    {
        $key = $this->key($key);

        if ($this->setKey($key) === false || ! $this->init) {
            return false;
        }

        $path       = $this->File->getRealPath();
        $this->File = null;

        if ($path === false) {
            return false;
        }

        // phpcs:disable
        return @unlink($path);
        // phpcs:enable
    }

    /**
     * {@inheritDoc}
     */
    public function clear(): bool
    {
        if (! $this->init) {
            return false;
        }
        unset($this->File);

        $this->clearDirectory($this->_config['path']);

        $directory = new RecursiveDirectoryIterator(
            $this->_config['path'],
            FilesystemIterator::SKIP_DOTS
        );
       
        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(
            $directory,
            RecursiveIteratorIterator::SELF_FIRST
        );
        $cleared = [];

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile()) {
                unset($fileInfo);

                continue;
            }

            $realPath = $fileInfo->getRealPath();
            if (! $realPath) {
                unset($fileInfo);

                continue;
            }

            $path = $realPath . DIRECTORY_SEPARATOR;
            if (! in_array($path, $cleared, true)) {
                $this->clearDirectory($path);
                $cleared[] = $path;
            }

            // les itérateurs internes possibles doivent également être désactivés pour que les verrous sur les parents soient libérés
            unset($fileInfo);
        }

        // la désactivation des itérateurs aide à libérer les verrous possibles dans certains environnements,
        // ce qui pourrait sinon faire échouer `rmdir()`
        unset($directory, $iterator);

        return true;
    }

    /**
     * Utilisé pour effacer un répertoire de fichiers correspondants.
     */
    protected function clearDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $dir = dir($path);
        if (! $dir) {
            return;
        }

        $prefixLength = strlen($this->_config['prefix']);

        while (($entry = $dir->read()) !== false) {
            if (substr($entry, 0, $prefixLength) !== $this->_config['prefix']) {
                continue;
            }

            try {
                $file = new SplFileObject($path . $entry, 'r');
            } catch (Exception) {
                continue;
            }

            if ($file->isFile()) {
                $filePath = $file->getRealPath();
                unset($file);

                if ($filePath !== false) {
                    // phpcs:disable
                    @unlink($filePath);
                    // phpcs:enable
                }
            }
        }

        $dir->close();
    }

    /**
     * Pas implementé
     *
     * @throws LogicException
     */
    public function decrement(string $key, int $offset = 1): int|false
    {
        throw new LogicException('Les fichiers ne peuvent pas être décrémentés de manière atomique.');
    }

    /**
     * Pas implementé
     *
     * @throws LogicException
     */
    public function increment(string $key, int $offset = 1): int|false
    {
        throw new LogicException('Les fichiers ne peuvent pas être incrémentés de manière atomique.');
    }

    /**
     * {@inheritDoc}
     */
    public function info()
    {
        return $this->getDirFileInfo($this->_config['path']);
    }

    /**
     * Définit la clé de cache actuelle que cette classe gère et crée un SplFileObject inscriptible
     * pour le fichier cache auquel la clé fait référence.
     *
     * @param bool $createKey Whether the key should be created if it doesn't exists, or not
     *
     * @return bool true if the cache key could be set, false otherwise
     */
    protected function setKey(string $key, bool $createKey = false): bool
    {
        $groups = null;
        if ($this->groupPrefix) {
            $groups = vsprintf($this->groupPrefix, $this->groups());
        }
        $dir = $this->_config['path'] . $groups;

        if (! is_dir($dir)) {
            mkdir($dir, $this->_config['dirMask'] ^ umask(), true);
        }

        $path = new SplFileInfo($dir . $key);

        if (! $createKey && ! $path->isFile()) {
            return false;
        }
        if (
            empty($this->File)
            || $this->File->getBasename() !== $key
            || $this->File->valid() === false
        ) {
            $exists = is_file($path->getPathname());

            try {
                $this->File = $path->openFile('c+');
            } catch (Exception $e) {
                Helpers::triggerWarning($e->getMessage());

                return false;
            }
            unset($path);

            if (! $exists && ! chmod($this->File->getPathname(), (int) $this->_config['mask'])) {
                Helpers::triggerWarning(sprintf(
                    'Impossible d\'appliquer le masque d\'autorisation "%s" sur le fichier cache "%s"',
                    $this->_config['mask'],
                    $this->File->getPathname()
                ));
            }
        }

        return true;
    }

    /**
     * Déterminer si le répertoire de cache est accessible en écriture
     */
    protected function active(): bool
    {
        $dir     = new SplFileInfo($this->_config['path']);
        $path    = $dir->getPathname();
        $success = true;
        if (! is_dir($path)) {
            // phpcs:disable
            $success = @mkdir($path, $this->_config['dirMask'] ^ umask(), true);
            // phpcs:enable
        }

        $isWritableDir = ($dir->isDir() && $dir->isWritable());
        if (! $success || ($this->init && ! $isWritableDir)) {
            $this->init = false;
            Helpers::triggerWarning(sprintf(
                '%s n\'est pas ecrivable',
                $this->_config['path']
            ));
        }

        return $success;
    }

    /**
     * {@inheritDoc}
     */
    protected function key(string $key): string
    {
        $key = parent::key($key);

        return rawurlencode($key);
    }

    /**
     * Supprime récursivement tous les fichiers sous n'importe quel répertoire nommé $group
     */
    public function clearGroup(string $group): bool
    {
        unset($this->File);

        $prefix = (string) $this->_config['prefix'];

        $directoryIterator = new RecursiveDirectoryIterator($this->_config['path']);
        $contents          = new RecursiveIteratorIterator(
            $directoryIterator,
            RecursiveIteratorIterator::CHILD_FIRST
        );
        /** @var iterable<SplFileInfo> $filtered */
        $filtered = new CallbackFilterIterator(
            $contents,
            static function (SplFileInfo $current) use ($group, $prefix) {
                if (! $current->isFile()) {
                    return false;
                }

                $hasPrefix = $prefix === '' || str_starts_with($current->getBasename(), $prefix);
                if ($hasPrefix === false) {
                    return false;
                }

                return str_contains(
                    $current->getPathname(),
                    DIRECTORY_SEPARATOR . $group . DIRECTORY_SEPARATOR,
                );
            }
        );

        foreach ($filtered as $object) {
            $path = $object->getPathname();
            unset($object);
            // phpcs:ignore
            @unlink($path);
        }

        // la désactivation des itérateurs permet de libérer d'éventuels verrous dans certains environnements,
        // qui pourrait autrement faire échouer `rmdir()`
        unset($directoryIterator, $contents, $filtered);

        return true;
    }

    /**
     * Lit le répertoire spécifié et construit un tableau contenant les noms de fichiers,
     * taille de fichier, dates et autorisations
     *
     * Tous les sous-dossiers contenus dans le chemin spécifié sont également lus.
     *
     * @param string $sourceDir    Chemin d'accès à la source
     * @param bool   $topLevelOnly Ne regarder que le répertoire de niveau supérieur spécifié ?
     * @param bool   $_recursion   Variable interne pour déterminer l'état de la récursivité - ne pas utiliser dans les appels
     *
     * @return array|false
     */
    protected function getDirFileInfo(string $sourceDir, bool $topLevelOnly = true, bool $_recursion = false)
    {
        static $_filedata = [];
        $relativePath     = $sourceDir;

        if ($fp = @opendir($sourceDir)) {
            // réinitialise le tableau et s'assure que $source_dir a une barre oblique à la fin de l'appel initial
            if ($_recursion === false) {
                $_filedata = [];
                $sourceDir = rtrim(realpath($sourceDir) ?: $sourceDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            }

            // Utilisé pour être foreach (scandir($source_dir, 1) comme $file), mais scandir() n'est tout simplement pas aussi rapide
            while (false !== ($file = readdir($fp))) {
                if (is_dir($sourceDir . $file) && $file[0] !== '.' && $topLevelOnly === false) {
                    $this->getDirFileInfo($sourceDir . $file . DIRECTORY_SEPARATOR, $topLevelOnly, true);
                } elseif (! is_dir($sourceDir . $file) && $file[0] !== '.') {
                    $_filedata[$file]                  = $this->getFileInfo($sourceDir . $file);
                    $_filedata[$file]['relative_path'] = $relativePath;
                }
            }

            closedir($fp);

            return $_filedata;
        }

        return false;
    }

    /**
     * Étant donné un fichier et un chemin, renvoie le nom, le chemin, la taille, la date de modification
     * Le deuxième paramètre vous permet de déclarer explicitement les informations que vous souhaitez renvoyer
     * Les options sont : nom, chemin_serveur, taille, date, lisible, inscriptible, exécutable, fileperms
     * Renvoie FALSE si le fichier est introuvable.
     *
     * @param array|string $returnedValues Tableau ou chaîne d'informations séparées par des virgules renvoyée
     *
     * @return array|false
     */
    protected function getFileInfo(string $file, $returnedValues = ['name', 'server_path', 'size', 'date'])
    {
        if (! is_file($file)) {
            return false;
        }

        if (is_string($returnedValues)) {
            $returnedValues = explode(',', $returnedValues);
        }

        $fileInfo = [];

        foreach ($returnedValues as $key) {
            switch ($key) {
                case 'name':
                    $fileInfo['name'] = basename($file);
                    break;

                case 'server_path':
                    $fileInfo['server_path'] = $file;
                    break;

                case 'size':
                    $fileInfo['size'] = filesize($file);
                    break;

                case 'date':
                    $fileInfo['date'] = filemtime($file);
                    break;

                case 'readable':
                    $fileInfo['readable'] = is_readable($file);
                    break;

                case 'writable':
                    $fileInfo['writable'] = is_writable($file);
                    break;

                case 'executable':
                    $fileInfo['executable'] = is_executable($file);
                    break;

                case 'fileperms':
                    $fileInfo['fileperms'] = fileperms($file);
                    break;
            }
        }

        return $fileInfo;
    }
}
