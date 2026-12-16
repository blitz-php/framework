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
use BlitzPHP\Session\Handlers\ArrayHandler;
use BlitzPHP\Session\Handlers\File;
use BlitzPHP\Session\Handlers\Memcached;
use BlitzPHP\Session\Handlers\Redis;
use DirectoryIterator;
use Throwable;

/**
 * Nettoie les fichiers ou entrées de sessions expirées (ou toutes les sessions avec --all).
 */
class ClearSessions extends Command
{
    protected string $group       = 'Housekeeping';
    protected string $service     = 'Service de session';
    protected string $name        = 'sessions:clear';
    protected string $description = 'Supprime les sessions expirées (ou toutes les sessions avec --all).';
    protected array $options      = [
        '-a|--all'   => ['Supprime toutes les sessions, y compris celles encore actives.'],
        '-d|--days'  => ["Supprime les sessions inactives depuis plus de N jours (remplace la durée d'expiration)."],
        '-f|--force' => ['Force la suppression sans demander de confirmation (utile avec --all).'],
    ];

    /**
     * Fichiers système à préserver dans le dossier des sessions.
     */
    private const PROTECTED_FILES = [
        '.gitignore',
        '.htaccess',
        'index.html',
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $all   = (bool) $this->option('all');
        $days  = $this->option('days');
        $force = (bool) $this->option('force');

        if ($days !== null && $days !== '' && (! is_numeric($days) || (int) $days < 0)) {
            $this->eol()->badge()->errorFull("L'option --days doit être un entier positif ou nul.");

            return EXIT_ERROR;
        }

        if ($all && ! $force && ! $this->confirm('Êtes-vous sûr de vouloir supprimer TOUTES les sessions (actives incluses) ?')) {
            $this->fail('Suppression des sessions interrompue.')->eol();

            return EXIT_ERROR;
        }

        $maxLifetime = match (true) {
            $all                             => 0,
            $days !== null && $days !== ''   => (int) $days * 86400,
            default                          => ((int) config('session.expiration', 7200)) ?: 1440,
        };

        $handler = (string) config('session.handler', File::class);

        if (in_array(strtolower($handler), ['redis', strtolower(Redis::class), 'memcached', strtolower(Memcached::class)], true)) {
            $this->eol()->badge()->infoFull("Le pilote '{$handler}' gère automatiquement l'expiration des sessions via TTL.");

            return EXIT_SUCCESS;
        }

        if (in_array(strtolower($handler), ['array', strtolower(ArrayHandler::class)], true)) {
            $this->eol()->badge()->infoFull('Le pilote en mémoire ne persiste aucune session sur disque.');

            return EXIT_SUCCESS;
        }

        try {
            if (in_array(strtolower($handler), ['file', strtolower(File::class)], true)) {
                return $this->clearFileSessions($maxLifetime, $all);
            }

            $deleted = service('session')->gc($maxLifetime);

            if ($deleted === false) {
                $this->eol()->badge()->errorFull('Échec du nettoyage des sessions via le gestionnaire configuré.');

                return EXIT_ERROR;
            }

            $this->eol()->badge()->successFull(sprintf(
                'Nettoyage des sessions terminé (%d entrée%s traitée%s).',
                $deleted,
                $deleted > 1 ? 's' : '',
                $deleted > 1 ? 's' : ''
            ));

            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            $this->eol()->badge()->errorFull('Erreur lors du nettoyage des sessions : ' . $e->getMessage());

            return EXIT_ERROR;
        }
    }

    /**
     * Supprime les fichiers de session du répertoire configuré.
     */
    protected function clearFileSessions(int $maxLifetime, bool $all): int
    {
        $savePath = rtrim((string) config('session.save_path', FRAMEWORK_STORAGE_PATH . 'session'), '/\\');

        if ($savePath === '' || ! is_dir($savePath)) {
            $this->eol()->badge()->infoFull(sprintf('Aucun répertoire de sessions trouvé à "%s".', clean_path($savePath)));

            return EXIT_SUCCESS;
        }

        $cutoff  = time() - max(0, $maxLifetime);
        $deleted = 0;

        foreach (new DirectoryIterator($savePath) as $item) {
            if ($item->isDot() || ! $item->isFile()) {
                continue;
            }

            if (in_array(strtolower($item->getFilename()), self::PROTECTED_FILES, true)) {
                continue;
            }

            $mtime = $item->getMTime();
            if (! $all && $maxLifetime > 0 && ($mtime === false || $mtime > $cutoff)) {
                continue;
            }

            if (@unlink($item->getPathname())) {
                $deleted++;
            }
        }

        $this->eol()->badge()->successFull(sprintf(
            '%d fichier%s de session supprimé%s dans "%s".',
            $deleted,
            $deleted > 1 ? 's' : '',
            $deleted > 1 ? 's' : '',
            clean_path($savePath)
        ));

        return EXIT_SUCCESS;
    }
}
