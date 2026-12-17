<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Testing;

use BlitzPHP\Cli\Console\Command;

/**
 * Exécute la suite de tests de l'application via blitz-php/spec.
 *
 * @codeCoverageIgnore
 * @internal
 */
final class Test extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'test';
    protected string $description = 'Exécute la suite de tests de l\'application.';
    protected string $service     = 'Service d\'exécution des tests';
    protected array $arguments    = [
        'path' => ['Chemin optionnel d\'un fichier ou répertoire de specs à exécuter.'],
    ];
    protected array $options = [
        '--filter'          => ['Filtre les spécifications par motif (--grep).'],
        '--testsuite'       => ['Exécute une suite spécifique (ex: Unit, Feature, Console, Browser).'],
        '--coverage'        => ['Active la couverture de code (niveau 1 à 4).'],
        '--clover'          => ['Exporte le rapport de couverture Clover XML vers un fichier.'],
        '--stop-on-failure' => ['Arrête l\'exécution dès le premier échec (--ff=1).'],
        '--reporter'        => ['Reporter de sortie (dot, verbose, tree, bar, tap).'],
        '--no-colors'       => ['Désactive les couleurs ANSI.'],
        '--no-header'       => ['Masque la bannière d\'en-tête.'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $binary = $this->resolveSpecBinary();
        if ($binary === null) {
            $this->error('Binaire `spec` introuvable. Installez `blitz-php/spec` via : composer require --dev blitz-php/spec');

            return EXIT_ERROR;
        }

        $command = $this->buildTestCommand($binary);
        $status  = EXIT_SUCCESS;

        $previousEnv   = getenv('ENVIRONMENT');
        $previousXdbg  = getenv('XDEBUG_MODE');
        $coverageLevel = $this->option('coverage');

        putenv('ENVIRONMENT=testing');
        if ($coverageLevel !== null && $coverageLevel !== false) {
            putenv('XDEBUG_MODE=coverage');
        }

        try {
            passthru($command, $status);
        } finally {
            putenv($previousEnv !== false ? "ENVIRONMENT={$previousEnv}" : 'ENVIRONMENT');
            if ($coverageLevel !== null && $coverageLevel !== false) {
                putenv($previousXdbg !== false ? "XDEBUG_MODE={$previousXdbg}" : 'XDEBUG_MODE');
            }
        }

        return is_int($status) ? $status : EXIT_SUCCESS;
    }

    /**
     * Résout le chemin vers le binaire `spec` installé dans vendor.
     */
    protected function resolveSpecBinary(): ?string
    {
        $vendorDir = defined('VENDOR_PATH')
            ? rtrim(VENDOR_PATH, '\\/')
            : rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . 'vendor';

        $candidates = [
            $vendorDir . DIRECTORY_SEPARATOR . 'blitz-php' . DIRECTORY_SEPARATOR . 'spec' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'spec',
            $vendorDir . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'spec',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Construit la ligne de commande complète avec échappement strict des arguments.
     *
     * @param array<string, mixed> $overrides Valeurs forcées pour les tests (path, filter, testsuite, coverage, clover, stop-on-failure, reporter, no-colors, no-header)
     */
    protected function buildTestCommand(string $binary, array $overrides = []): string
    {
        $parts = [
            escapeshellarg(PHP_BINARY),
            escapeshellarg($binary),
        ];

        $path      = array_key_exists('path', $overrides) ? $overrides['path'] : $this->argument('path');
        $testsuite = array_key_exists('testsuite', $overrides) ? $overrides['testsuite'] : $this->option('testsuite');

        if (is_string($path) && trim($path) !== '') {
            $parts[] = escapeshellarg('--spec=' . trim($path));
        } elseif (is_string($testsuite) && trim($testsuite) !== '') {
            $testRoot = defined('TEST_PATH') ? rtrim(TEST_PATH, '\\/') : 'spec';
            $parts[]  = escapeshellarg('--spec=' . $testRoot . DIRECTORY_SEPARATOR . trim($testsuite, '\\/'));
        }

        $filter = array_key_exists('filter', $overrides) ? $overrides['filter'] : $this->option('filter');
        if (is_string($filter) && trim($filter) !== '') {
            $parts[] = escapeshellarg('--grep=' . trim($filter));
        }

        $coverage = array_key_exists('coverage', $overrides) ? $overrides['coverage'] : $this->option('coverage');
        if ($coverage !== null && $coverage !== false) {
            $level   = is_numeric($coverage) ? (string) $coverage : '3';
            $parts[] = escapeshellarg('--coverage=' . $level);
        }

        $clover = array_key_exists('clover', $overrides) ? $overrides['clover'] : $this->option('clover');
        if (is_string($clover) && trim($clover) !== '') {
            $parts[] = escapeshellarg('--clover=' . trim($clover));
        }

        $stopOnFailure = array_key_exists('stop-on-failure', $overrides) ? $overrides['stop-on-failure'] : $this->option('stop-on-failure');
        if ($stopOnFailure) {
            $parts[] = '--ff=1';
        }

        $reporter = array_key_exists('reporter', $overrides) ? $overrides['reporter'] : $this->option('reporter');
        if (is_string($reporter) && trim($reporter) !== '') {
            $parts[] = escapeshellarg('--reporter=' . trim($reporter));
        }

        $noColors = array_key_exists('no-colors', $overrides) ? $overrides['no-colors'] : $this->option('no-colors');
        if ($noColors) {
            $parts[] = '--no-colors';
        }

        $noHeader = array_key_exists('no-header', $overrides) ? $overrides['no-header'] : $this->option('no-header');
        if ($noHeader) {
            $parts[] = '--no-header';
        }

        return implode(' ', $parts);
    }
}
