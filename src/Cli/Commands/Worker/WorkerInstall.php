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
 * Installe les fichiers nécessaires pour exécuter BlitzPHP en mode worker FrankenPHP.
 *
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Commands\Worker\WorkerInstall</a>
 */
class WorkerInstall extends Command
{
    protected string $group       = 'Worker Mode';
    protected string $name        = 'worker:install';
    protected string $description = 'Installe le mode worker FrankenPHP en créant les fichiers de configuration nécessaires.';
    protected string $service     = 'Service Worker';
    protected array $options      = [
        '-f|--force' => ['Écrase les fichiers existants s\'ils sont déjà présents.'],
    ];

    /**
     * Correspondance entre les templates et leur chemin de destination relatif à la racine du projet.
     *
     * @var array<string, string>
     */
    private array $templates = [
        'frankenphp-worker.php.tpl' => 'public/frankenphp-worker.php',
        'Caddyfile.tpl'             => 'Caddyfile',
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
        return $this->installFiles($this->hasOption('force'));
    }

    /**
     * Copie les templates du mode worker vers la racine cible.
     */
    public function installFiles(bool $force = false): int
    {
        $rootPath = $this->rootPath ?? ROOTPATH;

        $this->warn('Installation du mode Worker FrankenPHP')->newLine();

        $created = [];

        foreach ($this->templates as $template => $destination) {
            $source = __DIR__ . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . $template;
            $target = $rootPath . str_replace('/', DIRECTORY_SEPARATOR, $destination);

            $isFile = is_file($target);

            if (! $force && $isFile) {
                continue;
            }

            $content = @file_get_contents($source);

            if ($content === false) {
                $this->fail(sprintf('Impossible de lire le template : %s', $template))->eol();

                return EXIT_ERROR;
            }

            $targetDir = dirname($target);
            if (! is_dir($targetDir) && ! @mkdir($targetDir, 0777, true)) {
                $this->fail(sprintf('Impossible de créer le dossier : %s', clean_path($targetDir)))->eol();

                return EXIT_ERROR;
            }

            if (@file_put_contents($target, $content) === false) {
                $this->fail(sprintf('Impossible de créer le fichier : %s', clean_path($target)))->eol();

                return EXIT_ERROR;
            }

            if ($force && $isFile) {
                $this->warn(sprintf('  Fichier écrasé : %s', clean_path($target)))->eol();
            } else {
                $this->ok(sprintf('  Fichier créé : %s', clean_path($target)))->eol();
            }

            $created[] = $destination;
        }

        if ($created === []) {
            $this->warn('Les fichiers du mode worker existent déjà.')->eol();
            $this->warn('Utilisez l\'option "--force" pour écraser les fichiers existants.')->eol();

            return EXIT_ERROR;
        }

        $this->newLine();
        $this->ok('Fichiers du mode worker créés avec succès !')->newLine();

        $this->showNextSteps();

        return EXIT_SUCCESS;
    }

    /**
     * Affiche les instructions suivantes pour démarrer FrankenPHP.
     */
    private function showNextSteps(): void
    {
        $this->warn('Prochaines étapes :')->newLine();

        $this->write('1. Publier la configuration (optionnel) :');
        $this->ok('   php klinge config:publish worker')->newLine();

        $this->write('2. Démarrer FrankenPHP :');
        $this->ok('   frankenphp run')->newLine();

        $this->write('3. Tester votre application :');
        $this->ok('   curl http://localhost:8080/')->eol();
    }
}
