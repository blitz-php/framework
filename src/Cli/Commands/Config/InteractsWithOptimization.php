<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Config;

use Ahc\Cli\Output\Writer;
use ReflectionProperty;
use Throwable;

/**
 * Partage la logique d'exécution et d'affichage des tâches d'optimisation et de nettoyage.
 */
trait InteractsWithOptimization
{
    /**
     * Extrait la liste normalisée des tâches exclues via l'option `--except`.
     *
     * @return list<string>
     */
    protected function parseExcludedTasks(): array
    {
        $raw = $this->option('except');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $items = array_map(
            static fn (string $item): string => strtolower(trim($item)),
            explode(',', $raw),
        );

        return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
    }

    /**
     * Détermine si une tâche donnée est exclue par son nom court ou le nom de commande associé.
     *
     * @param list<string> $excluded
     */
    protected function isTaskExcluded(string $key, callable|string $task, array $excluded): bool
    {
        if (in_array(strtolower($key), $excluded, true)) {
            return true;
        }

        return is_string($task) && in_array(strtolower($task), $excluded, true);
    }

    /**
     * Exécute séquentiellement un ensemble de tâches d'optimisation ou de nettoyage
     * en affichant leur statut et leur durée.
     *
     * @param array<string, callable|string> $tasks
     */
    protected function runOptimizationTasks(string $headline, array $tasks): int
    {
        $excluded   = $this->parseExcludedTasks();
        $hasFailure = false;

        $this->eol()->info($headline)->eol();

        foreach ($tasks as $key => $task) {
            if ($this->isTaskExcluded($key, $task, $excluded)) {
                $this->justify('  ' . $key, $this->color->warn('IGNORE'));

                continue;
            }

            $start   = microtime(true);
            $output  = '';
            $skipped = false;
            $success = true;

            try {
                if (is_string($task)) {
                    [$exitCode, $output] = $this->runSubCommandSilently($task);
                    $success             = $exitCode === EXIT_SUCCESS || $exitCode === null;
                } else {
                    $result = $task($this);
                    if ($result === 'skipped') {
                        $skipped = true;
                    } elseif ($result === false || $result === EXIT_ERROR) {
                        $success = false;
                    }
                }
            } catch (Throwable $e) {
                $success = false;
                $output  = $e->getMessage();
            }

            $elapsed = sprintf('%.2f ms', (microtime(true) - $start) * 1000);

            if ($skipped) {
                $this->justify('  ' . $key, $this->color->warn('IGNORE'));

                continue;
            }

            if ($success) {
                $this->justify('  ' . $key, $this->color->comment($elapsed) . ' ' . $this->color->ok('OK'));

                continue;
            }

            $hasFailure = true;
            $this->justify('  ' . $key, $this->color->comment($elapsed) . ' ' . $this->color->error('ECHEC'));

            $trimmed = trim($output);
            if ($trimmed !== '') {
                $this->error('    ' . $trimmed);
            }
        }

        $this->eol();

        return $hasFailure ? EXIT_ERROR : EXIT_SUCCESS;
    }

    /**
     * Exécute une sous-commande klinge en capturant sa sortie Writer et stdout.
     *
     * @return array{0: mixed, 1: string}
     */
    protected function runSubCommandSilently(string $commandName): array
    {
        $tempStream = fopen('php://temp', 'w+b');
        if ($tempStream === false) {
            return [$this->app->callSilent($commandName), ''];
        }

        $streamProp  = new ReflectionProperty(Writer::class, 'stream');
        $eStreamProp = new ReflectionProperty(Writer::class, 'eStream');

        $origStream  = $streamProp->getValue($this->writer);
        $origEStream = $eStreamProp->getValue($this->writer);

        $streamProp->setValue($this->writer, $tempStream);
        $eStreamProp->setValue($this->writer, $tempStream);

        try {
            $exitCode = $this->app->callSilent($commandName);
        } finally {
            $streamProp->setValue($this->writer, $origStream);
            $eStreamProp->setValue($this->writer, $origEStream);
        }

        rewind($tempStream);
        $captured = stream_get_contents($tempStream) ?: '';
        fclose($tempStream);

        return [$exitCode, $captured];
    }
}
