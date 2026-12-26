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

/**
 * Utilitaire d'analyse et de manipulation de fichiers de configuration PHP
 * retournant un tableau associatif de premier niveau.
 */
class ConfigFileManipulator
{
    /**
     * Analyse une liste de clés séparées par des virgules (option CLI).
     *
     * @return list<string>
     */
    public function parseKeyList(mixed $option): array
    {
        if (! is_string($option) || trim($option) === '') {
            return [];
        }

        $keys = array_map('trim', explode(',', $option));

        return array_values(array_unique(array_filter($keys, static fn (string $k): bool => $k !== '')));
    }

    /**
     * Extrait les en-têtes (`declare`, `use`, commentaires), les blocs de premier niveau
     * et les offsets de structure d'un fichier de configuration PHP.
     *
     * @return array{
     *     declares: list<string>,
     *     uses: list<array{statement: string, symbols: list<string>}>,
     *     headerComment: string,
     *     entries: array<string, string>,
     *     openTagEndOffset: int|null,
     *     lastDeclareEndOffset: int|null,
     *     lastUseEndOffset: int|null,
     *     returnStartOffset: int|null,
     *     arrayOpenOffset: int|null,
     *     arrayCloseOffset: int|null,
     *     lastSigOffsetInArray: int|null,
     *     lastSigTextInArray: string|null,
     * }|null
     */
    public function parse(string $source): ?array
    {
        $tokens               = token_get_all($source);
        $count                = count($tokens);
        $offset               = 0;
        $declares             = [];
        $uses                 = [];
        $headerComment        = '';
        $entries              = [];
        $openTagEndOffset     = null;
        $lastDeclareEndOffset = null;
        $lastUseEndOffset     = null;
        $returnStartOffset    = null;
        $arrayOpenOffset      = null;
        $arrayCloseOffset     = null;
        $lastSigOffsetInArray = null;
        $lastSigTextInArray   = null;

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
                if ($id === T_OPEN_TAG && $openTagEndOffset === null) {
                    $openTagEndOffset = $offset;

                    continue;
                }

                if ($collectingStmt !== null) {
                    $stmtBuffer .= $text;
                    if ($text === ';') {
                        if ($collectingStmt === 'declare') {
                            $declares[]           = trim($stmtBuffer);
                            $lastDeclareEndOffset = $offset;
                        } else {
                            $uses[] = [
                                'statement' => trim($stmtBuffer),
                                'symbols'   => $this->extractUseSymbols($stmtBuffer),
                            ];
                            $lastUseEndOffset = $offset;
                        }
                        $collectingStmt = null;
                        $stmtBuffer     = '';
                    }

                    continue;
                }

                if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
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
                                $returnStartOffset = $start;
                                $arrayOpenOffset   = $offset;
                                $inReturn          = true;
                                $arrayDepth        = 1;
                                $entryStartOffset  = $offset;
                                $i                 = $j;
                            }
                            break;
                        }
                    }
                }

                continue;
            }

            if ($text === '[' || $text === '(' || $text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $arrayDepth++;
            } elseif ($text === ']' || $text === ')' || $text === '}') {
                $arrayDepth--;

                if ($arrayDepth === 0) {
                    $arrayCloseOffset = $start;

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
                    $lastSigOffsetInArray = $offset;
                    $lastSigTextInArray   = $text;

                    continue;
                }
            }

            if ($id !== T_WHITESPACE && $id !== T_COMMENT && $id !== T_DOC_COMMENT) {
                $prevSigTokens[]      = $token;
                $lastSigOffsetInArray = $offset;
                $lastSigTextInArray   = $text;
            }
        }

        if (! $inReturn || $arrayOpenOffset === null || $arrayCloseOffset === null) {
            return null;
        }

        return [
            'declares'             => $declares,
            'uses'                 => $uses,
            'headerComment'        => $headerComment,
            'entries'              => $entries,
            'openTagEndOffset'     => $openTagEndOffset,
            'lastDeclareEndOffset' => $lastDeclareEndOffset,
            'lastUseEndOffset'     => $lastUseEndOffset,
            'returnStartOffset'    => $returnStartOffset,
            'arrayOpenOffset'      => $arrayOpenOffset,
            'arrayCloseOffset'     => $arrayCloseOffset,
            'lastSigOffsetInArray' => $lastSigOffsetInArray,
            'lastSigTextInArray'   => $lastSigTextInArray,
        ];
    }

    /**
     * Extrait les identifiants finaux exposés par une instruction `use ...;`.
     *
     * @return list<string>
     */
    public function extractUseSymbols(string $statement): array
    {
        $clean = trim((string) preg_replace('/^use\s+(?:(?:function|const)\s+)?/i', '', rtrim($statement, "; \t\r\n")));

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
     * Reconstruit un fichier PHP de configuration ne contenant que les clés sélectionnées.
     *
     * @param array{declares: list<string>, uses: list<array{statement: string, symbols: list<string>}>, headerComment: string, entries: array<string, string>} $parsed
     * @param list<string>                                                                                                                                      $keys
     */
    public function buildReducedConfig(array $parsed, array $keys): string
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
     * Retourne les clés de premier niveau présentes dans le fichier source mais absentes de la destination.
     *
     * @return list<string>|null `null` si l'un des deux fichiers n'a pas pu être analysé
     */
    public function findMissingKeys(string $sourceContent, string $destinationContent): ?array
    {
        $sourceParsed = $this->parse($sourceContent);
        $destParsed   = $this->parse($destinationContent);

        if ($sourceParsed === null || $destParsed === null) {
            return null;
        }

        return array_values(array_diff(
            array_keys($sourceParsed['entries']),
            array_keys($destParsed['entries']),
        ));
    }

    /**
     * Ajoute les clés demandées (absentes de la destination) et leurs imports `use` requis
     * dans le contenu PHP du fichier de configuration destination, sans altérer l'existant.
     *
     * @param list<string> $keys
     *
     * @return string|null `null` si l'un des deux fichiers n'a pas pu être analysé
     */
    public function appendKeys(string $sourceContent, string $destinationContent, array $keys): ?string
    {
        $sourceParsed = $this->parse($sourceContent);
        $destParsed   = $this->parse($destinationContent);

        if ($sourceParsed === null || $destParsed === null) {
            return null;
        }

        $keysToAdd = [];

        foreach ($keys as $key) {
            if (isset($sourceParsed['entries'][$key]) && ! array_key_exists($key, $destParsed['entries'])) {
                $keysToAdd[] = $key;
            }
        }

        if ($keysToAdd === []) {
            return $destinationContent;
        }

        $eol             = str_contains($destinationContent, "\r\n") ? "\r\n" : "\n";
        $selectedEntries = [];

        foreach ($keysToAdd as $key) {
            $entry             = trim($sourceParsed['entries'][$key], "\r\n");
            $entry             = str_replace(["\r\n", "\r", "\n"], $eol, $entry);
            $selectedEntries[] = $entry;
        }

        $body = implode($eol . $eol, $selectedEntries);

        // Détecter les instructions `use` requises et non encore importées dans la destination
        $existingStatements = [];
        $existingSymbols    = [];

        foreach ($destParsed['uses'] as $destUse) {
            $existingStatements[trim($destUse['statement'])] = true;

            foreach ($destUse['symbols'] as $symbol) {
                $existingSymbols[strtolower($symbol)] = true;
            }
        }

        $missingUses = [];

        foreach ($sourceParsed['uses'] as $srcUse) {
            $statement = trim($srcUse['statement']);
            if (isset($existingStatements[$statement])) {
                continue;
            }

            foreach ($srcUse['symbols'] as $symbol) {
                if (
                    ! isset($existingSymbols[strtolower($symbol)])
                    && preg_match('/\b' . preg_quote($symbol, '/') . '\b/', $body) === 1
                ) {
                    $missingUses[] = str_replace(["\r\n", "\r", "\n"], $eol, $statement);
                    break;
                }
            }
        }

        /** @var list<array{start: int, length: int, replacement: string}> $edits */
        $edits = [];

        $arrayOpenOffset      = $destParsed['arrayOpenOffset'];
        $arrayCloseOffset     = $destParsed['arrayCloseOffset'];
        $lastSigOffsetInArray = $destParsed['lastSigOffsetInArray'];
        $lastSigTextInArray   = $destParsed['lastSigTextInArray'];

        if ($lastSigOffsetInArray === null) {
            $edits[] = [
                'start'       => $arrayOpenOffset,
                'length'      => $arrayCloseOffset - $arrayOpenOffset,
                'replacement' => $eol . $body . $eol,
            ];
        } else {
            $between = substr($destinationContent, $lastSigOffsetInArray, $arrayCloseOffset - $lastSigOffsetInArray);

            if (str_ends_with($between, "\n\n") || str_ends_with($between, "\r\n\r\n")) {
                $prefix = '';
            } elseif (str_ends_with($between, "\n")) {
                $prefix = $eol;
            } else {
                $prefix = $eol . $eol;
            }

            $edits[] = [
                'start'       => $arrayCloseOffset,
                'length'      => 0,
                'replacement' => $prefix . $body . $eol,
            ];

            if ($lastSigTextInArray !== ',') {
                $edits[] = [
                    'start'       => $lastSigOffsetInArray,
                    'length'      => 0,
                    'replacement' => ',',
                ];
            }
        }

        if ($missingUses !== []) {
            $usesText = implode($eol, $missingUses);

            if ($destParsed['lastUseEndOffset'] !== null) {
                $edits[] = [
                    'start'       => $destParsed['lastUseEndOffset'],
                    'length'      => 0,
                    'replacement' => $eol . $usesText,
                ];
            } elseif ($destParsed['returnStartOffset'] !== null) {
                $edits[] = [
                    'start'       => $destParsed['returnStartOffset'],
                    'length'      => 0,
                    'replacement' => $usesText . $eol . $eol,
                ];
            } elseif ($destParsed['lastDeclareEndOffset'] !== null) {
                $edits[] = [
                    'start'       => $destParsed['lastDeclareEndOffset'],
                    'length'      => 0,
                    'replacement' => $eol . $eol . $usesText,
                ];
            } elseif ($destParsed['openTagEndOffset'] !== null) {
                $edits[] = [
                    'start'       => $destParsed['openTagEndOffset'],
                    'length'      => 0,
                    'replacement' => $eol . $usesText . $eol,
                ];
            }
        }

        // Appliquer les éditions par offset décroissant afin de préserver les positions suivantes
        usort($edits, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

        $result = $destinationContent;

        foreach ($edits as $edit) {
            $result = substr_replace($result, $edit['replacement'], $edit['start'], $edit['length']);
        }

        return $result;
    }
}
