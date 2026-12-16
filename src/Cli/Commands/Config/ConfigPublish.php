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

use BlitzPHP\Cli\Console\Command;
use Symfony\Component\Finder\Finder;

class ConfigPublish extends Command
{
    protected string $group       = 'Configuration';
    protected string $service     = 'Service de configuration';
    protected string $name        = 'config:publish';
    protected string $description = 'Publie des fichiers de configuration dans votre application.';
    protected array $arguments    = [
        'name' => ['Le nom du fichier de configuration à publier.'],
    ];
    protected array $options = [
        '--all'             => ['Publie tous les fichiers de configuration.'],
        '-c|--config'       => ['Clés de premier niveau à publier, séparées par des virgules (ex: handlers,context).'],
        '--skip-on-missing' => ['Ignore les fichiers ou clés de configuration non reconnus.'],
        '--force'           => ['Ecrase les fichiers de configuration existants.'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $config       = $this->getBaseConfigurationFiles();
        $name         = $this->argument('name');
        $skip         = (bool) $this->option('skip-on-missing');
        $selectedKeys = $this->parseSelectedKeys($this->option('config'));
        $names        = [];

        if ($name === null) {
            if ($this->option('all')) {
                $names = array_keys($config);
            } else {
                $names = $this->choices('Quel fichier de configuration souhaitez-vous publier ?', array_keys($config));
            }
        } elseif (is_string($name)) {
            $names = array_values(array_filter(array_map('trim', explode(',', $name)), static fn (string $v): bool => $v !== ''));
        }

        if ($names === []) {
            $this->badge()->info('Aucune configuration à publier');

            return EXIT_SUCCESS;
        }

        if ($selectedKeys !== [] && ($this->option('all') || count($names) > 1)) {
            $this->badge()->errorFull("L'option --config ne peut être utilisée qu'avec un seul fichier de configuration à la fois.");

            return EXIT_ERROR;
        }

        $published = 0;

        foreach ($names as $name) {
            if (! isset($config[$name])) {
                $this->badge()->errorFull("Fichier de configuration '{$name}' non reconnu.");

                if (! $skip) {
                    return EXIT_ERROR;
                }

                continue;
            }

            $result = $this->eol()->publish($name, $config[$name], config_path($name), $selectedKeys);

            if ($result === false) {
                return EXIT_ERROR;
            }

            if ($result === true) {
                $published++;
            }
        }

        $this->eol()->success(sprintf('%d fichier%s publié%s avec succès', $published, $published > 1 ? 's' : '', $published > 1 ? 's' : ''));

        return EXIT_SUCCESS;
    }

    /**
     * Publie le fichier donné (complet ou filtré selon `$selectedKeys`) vers la destination donnée.
     *
     * @param list<string> $selectedKeys
     *
     * @return bool|null `true` si publié, `null` si ignoré sans erreur, `false` en cas d'erreur
     */
    protected function publish(string $name, string $file, string $destination, array $selectedKeys = []): ?bool
    {
        if (file_exists($destination) && ! $this->option('force')) {
            $this->badge()->warningFull("Le fichier de configuration '{$name}' existe déjà.");

            return null;
        }

        if ($selectedKeys === []) {
            copy($file, $destination);
            $this->badge()->successFull("Fichier de configuration '{$name}' publié.");

            return true;
        }

        $parsed = $this->extractTopLevelConfig((string) file_get_contents($file));

        if ($parsed === null || $parsed['entries'] === []) {
            $this->badge()->errorFull("Impossible d'extraire les clés de premier niveau depuis '{$name}'.");

            return false;
        }

        $availableKeys = array_keys($parsed['entries']);
        $unknownKeys   = array_values(array_diff($selectedKeys, $availableKeys));
        $validKeys     = array_values(array_intersect($selectedKeys, $availableKeys));

        if ($unknownKeys !== []) {
            $message = sprintf(
                "Clé(s) introuvable(s) dans '%s' : %s. Clés disponibles : %s.",
                $name,
                implode(', ', $unknownKeys),
                implode(', ', $availableKeys),
            );

            if (! $this->option('skip-on-missing')) {
                $this->badge()->errorFull($message);

                return false;
            }

            $this->badge()->warningFull($message);

            if ($validKeys === []) {
                return null;
            }
        }

        $dir = dirname($destination);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($destination, $this->buildReducedConfig($parsed, $validKeys));

        $this->badge()->successFull(sprintf(
            "Fichier de configuration '%s' publié (clés : %s).",
            $name,
            implode(', ', $validKeys),
        ));

        return true;
    }

    /**
     * Analyse la liste de clés passée à l'option `--config`.
     *
     * @return list<string>
     */
    protected function parseSelectedKeys(mixed $option): array
    {
        if (! is_string($option) || trim($option) === '') {
            return [];
        }

        $keys = array_map('trim', explode(',', $option));

        return array_values(array_unique(array_filter($keys, static fn (string $k): bool => $k !== '')));
    }

    /**
     * Extrait les en-têtes (`declare`, `use`, commentaires) et les blocs de premier niveau d'un fichier de configuration.
     *
     * @return array{declares: list<string>, uses: list<array{statement: string, symbols: list<string>}>, headerComment: string, entries: array<string, string>}|null
     */
    protected function extractTopLevelConfig(string $source): ?array
    {
        $tokens        = token_get_all($source);
        $count         = count($tokens);
        $offset        = 0;
        $declares      = [];
        $uses          = [];
        $headerComment = '';
        $entries       = [];

        $inReturn         = false;
        $arrayDepth       = 0;
        $braceDepth       = 0;
        $entryStartOffset = null;
        $currentKey       = null;
        $prevSigTokens    = [];
        $collectingStmt   = null; // 'declare' | 'use' | null
        $stmtBuffer       = '';

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $id    = is_array($token) ? $token[0] : null;
            $text  = is_array($token) ? $token[1] : $token;
            $start = $offset;
            $offset += strlen($text);

            if (! $inReturn) {
                if ($collectingStmt !== null) {
                    $stmtBuffer .= $text;
                    if ($text === ';') {
                        if ($collectingStmt === 'declare') {
                            $declares[] = trim($stmtBuffer);
                        } else {
                            $uses[] = [
                                'statement' => trim($stmtBuffer),
                                'symbols'   => $this->extractUseSymbols($stmtBuffer),
                            ];
                        }
                        $collectingStmt = null;
                        $stmtBuffer     = '';
                    }

                    continue;
                }

                if ($text === '{') {
                    $braceDepth++;
                } elseif ($text === '}') {
                    $braceDepth = max(0, $braceDepth - 1);
                }

                if ($braceDepth === 0) {
                    if ($id === T_DECLARE) {
                        $collectingStmt = 'declare';
                        $stmtBuffer     = $text;

                        continue;
                    }
                    if ($id === T_USE) {
                        $collectingStmt = 'use';
                        $stmtBuffer     = $text;

                        continue;
                    }
                    if ($id === T_COMMENT || $id === T_DOC_COMMENT) {
                        $headerComment .= ($headerComment !== '' ? "\n\n" : '') . trim($text);

                        continue;
                    }
                    if ($id === T_RETURN) {
                        for ($j = $i + 1; $j < $count; $j++) {
                            $next     = $tokens[$j];
                            $nextId   = is_array($next) ? $next[0] : null;
                            $nextText = is_array($next) ? $next[1] : $next;

                            if ($nextId === T_WHITESPACE || $nextId === T_COMMENT || $nextId === T_DOC_COMMENT) {
                                $offset += strlen($nextText);

                                continue;
                            }

                            if ($nextId === T_ARRAY) {
                                $offset += strlen($nextText);

                                continue;
                            }

                            if ($nextText === '[' || $nextText === '(') {
                                $offset += strlen($nextText);
                                $inReturn         = true;
                                $arrayDepth       = 1;
                                $entryStartOffset = $offset;
                                $i                = $j;
                            }
                            break;
                        }
                    }
                }

                continue;
            }

            if ($text === '[' || $text === '(' || $text === '{') {
                $arrayDepth++;
            } elseif ($text === ']' || $text === ')' || $text === '}') {
                $arrayDepth--;

                if ($arrayDepth === 0) {
                    if ($currentKey !== null && $entryStartOffset !== null) {
                        $chunk = rtrim(substr($source, $entryStartOffset, $start - $entryStartOffset));
                        if ($chunk !== '') {
                            $entries[$currentKey] = rtrim($chunk, ',') . ',';
                        }
                    }
                    break;
                }
            } elseif ($arrayDepth === 1) {
                if ($id === T_DOUBLE_ARROW && $currentKey === null) {
                    $lastSig = $prevSigTokens[count($prevSigTokens) - 1] ?? null;
                    if (is_array($lastSig) && $lastSig[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $currentKey = stripslashes(substr($lastSig[1], 1, -1));
                    }
                } elseif ($text === ',' && $currentKey !== null && $entryStartOffset !== null) {
                    $entries[$currentKey] = rtrim(substr($source, $entryStartOffset, $offset - $entryStartOffset));
                    $currentKey           = null;
                    $entryStartOffset     = $offset;
                    $prevSigTokens        = [];

                    continue;
                }
            }

            if ($id !== T_WHITESPACE && $id !== T_COMMENT && $id !== T_DOC_COMMENT) {
                $prevSigTokens[] = $token;
            }
        }

        return [
            'declares'      => $declares,
            'uses'          => $uses,
            'headerComment' => $headerComment,
            'entries'       => $entries,
        ];
    }

    /**
     * Reconstruit un fichier PHP de configuration ne contenant que les clés sélectionnées.
     *
     * @param array{declares: list<string>, uses: list<array{statement: string, symbols: list<string>}>, headerComment: string, entries: array<string, string>} $parsed
     * @param list<string>                                                                                                                                      $keys
     */
    protected function buildReducedConfig(array $parsed, array $keys): string
    {
        $selectedEntries = [];

        foreach ($keys as $key) {
            if (isset($parsed['entries'][$key])) {
                $selectedEntries[] = trim($parsed['entries'][$key], "\r\n");
            }
        }

        $body = implode("\n\n", $selectedEntries);

        $usedStatements = [];

        foreach ($parsed['uses'] as $use) {
            foreach ($use['symbols'] as $symbol) {
                if (preg_match('/\b' . preg_quote($symbol, '/') . '\b/', $body) === 1) {
                    $usedStatements[] = $use['statement'];
                    break;
                }
            }
        }

        $parts = ['<?php'];

        if ($parsed['declares'] !== []) {
            $parts[] = implode("\n", $parsed['declares']);
        }

        if ($parsed['headerComment'] !== '') {
            $parts[] = $parsed['headerComment'];
        }

        if ($usedStatements !== []) {
            $parts[] = implode("\n", $usedStatements);
        }

        $parts[] = "return [\n" . $body . "\n];\n";

        return implode("\n\n", $parts);
    }

    /**
     * Extrait les identifiants finaux exposés par une instruction `use ...;`.
     *
     * @return list<string>
     */
    protected function extractUseSymbols(string $statement): array
    {
        $clean = trim(preg_replace('/^use\s+(?:(?:function|const)\s+)?/i', '', rtrim($statement, "; \t\r\n")));

        if (preg_match('/^([^{}]+)\{([^}]+)\}$/', $clean, $matches) === 1) {
            $items = explode(',', $matches[2]);
        } else {
            $items = explode(',', $clean);
        }

        $symbols = [];

        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }

            if (preg_match('/\bas\s+([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)$/i', $item, $m) === 1) {
                $symbols[] = $m[1];
            } else {
                $segments  = explode('\\', $item);
                $symbols[] = trim((string) end($segments));
            }
        }

        return $symbols;
    }

    /**
     * Récupère un tableau contenant les fichiers de configuration de base.
     */
    protected function getBaseConfigurationFiles(): array
    {
        $config = [];

        foreach (Finder::create()->files()->name('*.php')->in(SYST_PATH . 'Config/stubs') as $file) {
            $name          = basename($path = $file->getRealPath(), '.php');
            $config[$name] = $path;
        }

        $registrars = config()->registrar('config');

        foreach ($registrars as $key => $value) {
            $path = dirname($key);

            foreach ($value as $name) {
                $config[$name] = $path . DIRECTORY_SEPARATOR . $name . '.php';
            }
        }

        return collect($config)->sortKeys()->all();
    }
}
