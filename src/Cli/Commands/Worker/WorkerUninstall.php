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

namespace BlitzPHP\Cli\Commands\Worker;

use BlitzPHP\Cli\Console\Command;

/**
 * Supprime les fichiers créés par la commande `worker:install`.
 *
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Commands\Worker\WorkerUninstall</a>
 */
class WorkerUninstall extends Command
{
    protected string $group       = 'Worker Mode';
    protected string $name        = 'worker:uninstall';
    protected string $description = 'Supprime les fichiers de configuration du mode worker FrankenPHP.';
    protected string $service     = 'Service Worker';
    protected array $options      = [
        '-f|--force' => ['Supprime les fichiers sans demander de confirmation.'],
    ];

    /**
     * Fichiers à supprimer (doit correspondre à {@see WorkerInstall}).
     *
     * @var list<string>
     */
    private array $files = [
        'public/frankenphp-worker.php',
        'Caddyfile',
    ];

    /**
     * Répertoire racine cible (par défaut `ROOTPATH`).
     */
    protected ?string $rootPath = null;

    /**
     * Définit un répertoire racine personnalisé (utile pour les tests).
     */
    public function setRootPath(string $rootPath): self
    {
        $this->rootPath = rtrim($rootPath, '/\\') . DIRECTORY_SEPARATOR;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        return $this->uninstallFiles($this->hasOption('force'), true);
    }

    /**
     * Supprime les fichiers du mode worker présents à la racine cible.
     */
    public function uninstallFiles(bool $force = false, bool $allowConfirm = false): int
    {
        $existing = $this->existingFiles();

        if ($existing === []) {
            $this->warn('Aucun fichier du mode worker à supprimer.')->eol();

            return EXIT_SUCCESS;
        }

        if (! $force) {
            if (! $allowConfirm || ! $this->confirm('Voulez-vous supprimer les fichiers du mode worker FrankenPHP ?')) {
                $this->fail('Désinstallation annulée. Utilisez l\'option "--force" pour confirmer sans interaction.')->eol();

                return EXIT_ERROR;
            }
        }

        $this->newLine();
        $this->warn('Les fichiers suivants vont être supprimés :')->eol();

        foreach ($existing as $file) {
            $this->write(sprintf('  - %s', $file));
        }

        $this->newLine();

        $rootPath = $this->rootPath ?? ROOTPATH;
        $removed  = [];

        foreach ($existing as $file) {
            $path = $rootPath . str_replace('/', DIRECTORY_SEPARATOR, $file);

            if (! @unlink($path)) {
                $this->fail(sprintf('Impossible de supprimer le fichier : %s', clean_path($path)))->eol();

                continue;
            }

            $this->ok(sprintf('  Fichier supprimé : %s', clean_path($path)))->eol();

            $removed[] = $file;
        }

        $this->newLine();

        if ($removed === []) {
            $this->fail('Aucun fichier n\'a été supprimé.')->eol();

            return EXIT_ERROR;
        }

        $this->ok('Fichiers du mode worker supprimés avec succès !')->eol();

        return EXIT_SUCCESS;
    }

    /**
     * Retourne la liste des fichiers du mode worker actuellement présents sur le disque.
     *
     * @return list<string>
     */
    private function existingFiles(): array
    {
        $rootPath = $this->rootPath ?? ROOTPATH;
        $existing = [];

        foreach ($this->files as $file) {
            if (is_file($rootPath . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
                $existing[] = $file;
            }
        }

        return $existing;
    }
}
