<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Generators;

/**
 * Génère un nouveau squelette de spécification de test.
 *
 * @internal
 */
final class Test extends GeneratorCommand
{
    protected string $name        = 'make:test';
    protected string $description = 'Génère un nouveau fichier de spécification de test.';
    protected array $arguments    = [
        'name' => ['Le nom du test (ex: UserController, Auth/Login).'],
    ];
    protected array $options = [
        '--unit'      => ['Génère un test unitaire dans spec/Unit/.'],
        '--http'      => ['Inclut un squelette de test fonctionnel HTTP.'],
        '--database'  => ['Inclut un squelette de test base de données avec transactions.'],
        '--console'   => ['Génère un test de commande Klinge dans spec/Console/.'],
        '--browser'   => ['Génère un test navigateur réel dans spec/Browser/.'],
        '--with-each' => ['Inclut un exemple de data provider withEach().'],
        '--force'     => ["Forcer l'écrasement du fichier existant."],
    ];
    protected string $component     = 'Test';
    protected string $directory     = 'Feature';
    protected string $template      = 'test.tpl.php';
    protected string $classNameLang = 'CLI.generator.className.test';

    /**
     * {@inheritDoc}
     */
    protected function process(array $parameters)
    {
        $rawName = $parameters[0] ?? $parameters['name'] ?? null;

        if (! is_string($rawName) || trim($rawName) === '') {
            // @codeCoverageIgnoreStart
            $rawName = $this->prompt(lang($this->classNameLang));
            $this->eol();
            // @codeCoverageIgnoreEnd
        }

        $suite = $this->resolveSuite();
        $clean = $this->normalizeSpecName($rawName);

        if ($clean === '') {
            $this->error('Nom de test invalide.');

            return EXIT_ERROR;
        }

        $testRoot = defined('TEST_PATH') ? rtrim(TEST_PATH, '\\/') : rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . 'spec';
        $target   = $testRoot . DIRECTORY_SEPARATOR . $suite . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean) . '.spec.php';

        $isFile = is_file($target);

        if (! $this->option('force') && $isFile) {
            $this->displayFileExists($target);

            return EXIT_SUCCESS;
        }

        $dir = dirname($target);
        if (! is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }

        helper('filesystem');

        $content = $this->buildTestContent($suite, $clean);

        if (! write_file($target, $content)) {
            $this->displayFileError($target);

            return EXIT_ERROR;
        }

        if ($this->option('force') && $isFile) {
            $this->displayFileOverwrited($target);

            return EXIT_SUCCESS;
        }

        $this->displayFileCreated($target);

        return EXIT_SUCCESS;
    }

    /**
     * Détermine le sous-répertoire de suite cible.
     */
    protected function resolveSuite(): string
    {
        if ($this->option('unit')) {
            return 'Unit';
        }

        if ($this->option('console')) {
            return 'Console';
        }

        if ($this->option('browser')) {
            return 'Browser';
        }

        return $this->directory;
    }

    /**
     * Normalise le nom du fichier de spécification sans extension ni suffixe redondant.
     */
    protected function normalizeSpecName(string $name): string
    {
        $name = str_replace('\\', '/', trim($name));
        $name = preg_replace('/(\.spec)?\.php$/i', '', $name) ?? $name;
        $name = trim($name, '/');

        if ($name === '') {
            return '';
        }

        helper('inflector');

        $segments = array_map(pascalize(...), array_filter(explode('/', $name), static fn (string $s): bool => $s !== ''));

        return implode('/', $segments);
    }

    /**
     * Génère le contenu du fichier `.spec.php` depuis le template.
     */
    protected function buildTestContent(string $suite, string $relativeName): string
    {
        $describeName = $suite . ' / ' . str_replace('/', ' / ', $relativeName);
        $mode         = 'feature';

        if ($this->option('unit')) {
            $mode = 'unit';
        } elseif ($this->option('console')) {
            $mode = 'console';
        } elseif ($this->option('browser')) {
            $mode = 'browser';
        } elseif ($this->option('database')) {
            $mode = 'database';
        } elseif ($this->option('http')) {
            $mode = 'http';
        }

        $rendered = $this->renderTemplate([
            'describe' => $describeName,
            'mode'     => $mode,
            'withEach' => (bool) $this->option('with-each'),
        ]);

        return str_replace('<@php', '<?php', $rendered);
    }
}
