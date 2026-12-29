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

namespace BlitzPHP\Formatter;

use BlitzPHP\Exceptions\FormatException;
use JsonException;

/**
 * Formateur de données CSV (RFC 4180, UTF-8 par défaut, sûr PHP 8.4+).
 */
class CsvFormatter implements FormatterInterface
{
    private const UTF8_BOM    = "\xEF\xBB\xBF";
    private const UTF16LE_BOM = "\xFF\xFE";

    private string $delimiter;
    private string $enclosure;
    private string $escape;
    private readonly DataNormalizer $normalizer;

    public function __construct(
        string $delimiter = ',',
        string $enclosure = '"',
        string $escape = '',
        private bool $includeHeaders = true,
        private bool $useBom = false,
        private string $encoding = 'UTF-8',
        private bool $sanitizeFormulas = false,
        private bool $strict = false,
        ?DataNormalizer $normalizer = null,
    ) {
        $this->delimiter  = $delimiter[0] ?? ',';
        $this->enclosure  = $enclosure[0] ?? '"';
        $this->escape     = $escape === '' ? '' : $escape[0];
        $this->normalizer = $normalizer ?? new DataNormalizer();
    }

    /**
     * {@inheritDoc}
     */
    public function format(mixed $data): string
    {
        $normalized = $this->normalizer->normalize($data);

        if ($normalized === null || $normalized === []) {
            return '';
        }

        if (! is_array($normalized)) {
            $normalized = [$normalized];
        }

        $rows = $this->isMultiRow($normalized) ? $normalized : [$normalized];

        $handle = fopen('php://temp/maxmemory:1048576', 'r+b');

        if ($handle === false) {
            throw FormatException::encodingFailed('csv', 'Unable to open temporary stream.');
        }

        try {
            $headers = $this->collectHeaders($rows);

            if ($this->includeHeaders && $headers !== []) {
                fputcsv($handle, $headers, $this->delimiter, $this->enclosure, $this->escape);
            }

            foreach ($rows as $row) {
                $record = [];

                foreach ($headers as $column) {
                    $record[] = $this->formatCell($row[$column] ?? null);
                }

                fputcsv($handle, $record, $this->delimiter, $this->enclosure, $this->escape);
            }

            rewind($handle);
            $csv = stream_get_contents($handle);

            if ($csv === false) {
                throw FormatException::encodingFailed('csv', 'Unable to read temporary stream.');
            }
        } finally {
            fclose($handle);
        }

        return $this->applyEncodingAndBom($csv);
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $data): array
    {
        $data = $this->normalizeInputEncoding($data);

        if (trim($data) === '') {
            return [];
        }

        $handle = fopen('php://temp/maxmemory:1048576', 'r+b');

        if ($handle === false) {
            throw FormatException::invalidCsv('Unable to open temporary stream.');
        }

        $rows = [];

        try {
            fwrite($handle, $data);
            rewind($handle);

            while (($row = fgetcsv($handle, 0, $this->delimiter, $this->enclosure, $this->escape)) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $rows[] = array_map(static fn (?string $cell): string => $cell ?? '', $row);
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            return [];
        }

        if (! $this->includeHeaders) {
            return $rows;
        }

        $head = array_shift($rows);

        if ($rows === []) {
            return $head;
        }

        $headCount = count($head);
        $result    = [];

        foreach ($rows as $index => $values) {
            $valueCount = count($values);

            if ($valueCount !== $headCount) {
                if ($this->strict) {
                    throw FormatException::invalidCsv(
                        sprintf('Row %d has %d columns, expected %d.', $index + 2, $valueCount, $headCount),
                    );
                }

                $values = $valueCount < $headCount
                    ? array_pad($values, $headCount, '')
                    : array_slice($values, 0, $headCount);
            }

            $result[] = array_combine($head, $values);
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function getMimeType(): string
    {
        return 'text/csv';
    }

    /**
     * Récupère le délimiteur de champ.
     */
    public function getDelimiter(): string
    {
        return $this->delimiter;
    }

    /**
     * Définit le délimiteur de champ.
     */
    public function setDelimiter(string $delimiter): self
    {
        $this->delimiter = $delimiter[0] ?? ',';

        return $this;
    }

    /**
     * Retourne une nouvelle instance avec le délimiteur de champ spécifié.
     */
    public function withDelimiter(string $delimiter): static
    {
        $clone            = clone $this;
        $clone->delimiter = $delimiter[0] ?? ',';

        return $clone;
    }

    /**
     * Récupère l'encadrement du champ (un seul caractère).
     */
    public function getEnclosure(): string
    {
        return $this->enclosure;
    }

    /**
     * Définit l'encadrement du champ (un seul caractère).
     */
    public function setEnclosure(string $enclosure): self
    {
        $this->enclosure = $enclosure[0] ?? '"';

        return $this;
    }

    /**
     * Retourne une nouvelle instance avec l'encadrement de champ spécifié.
     */
    public function withEnclosure(string $enclosure): static
    {
        $clone            = clone $this;
        $clone->enclosure = $enclosure[0] ?? '"';

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec le caractère d'échappement spécifié.
     */
    public function withEscape(string $escape): static
    {
        $clone         = clone $this;
        $clone->escape = $escape === '' ? '' : $escape[0];

        return $clone;
    }

    /**
     * Retourne une nouvelle instance activant ou désactivant les en-têtes.
     */
    public function withHeaders(bool $includeHeaders = true): static
    {
        $clone                 = clone $this;
        $clone->includeHeaders = $includeHeaders;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance activant ou désactivant le BOM.
     */
    public function withBom(bool $useBom = true): static
    {
        $clone         = clone $this;
        $clone->useBom = $useBom;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec l'encodage de sortie spécifié.
     */
    public function withEncoding(string $encoding): static
    {
        $clone           = clone $this;
        $clone->encoding = $encoding;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance activant ou désactivant la protection contre l'injection de formules CSV.
     */
    public function withFormulaSanitization(bool $sanitize = true): static
    {
        $clone                   = clone $this;
        $clone->sanitizeFormulas = $sanitize;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance activant ou désactivant le mode strict lors du parsing.
     */
    public function withStrict(bool $strict = true): static
    {
        $clone         = clone $this;
        $clone->strict = $strict;

        return $clone;
    }

    /**
     * Détermine si le tableau contient plusieurs enregistrements.
     *
     * @param array<int|string, mixed> $data
     */
    private function isMultiRow(array $data): bool
    {
        foreach ($data as $row) {
            if (! is_array($row)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Collecte l'union ordonnée des colonnes présentes sur l'ensemble des lignes.
     *
     * @param array<int|string, mixed> $rows
     *
     * @return list<int|string>
     */
    private function collectHeaders(array $rows): array
    {
        $headers = [];

        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                if (! in_array($key, $headers, true)) {
                    $headers[] = $key;
                }
            }
        }

        return $headers;
    }

    /**
     * Convertit une valeur normalisée en cellule CSV sûre.
     *
     * @throws FormatException
     */
    private function formatCell(mixed $value): string
    {
        if ($value === null) {
            $cell = '';
        } elseif (is_bool($value)) {
            $cell = $value ? 'true' : 'false';
        } elseif (is_array($value)) {
            try {
                $cell = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw FormatException::encodingFailed('csv', $e->getMessage());
            }
        } else {
            $cell = (string) $value;
        }

        if ($this->sanitizeFormulas && $cell !== '') {
            $firstChar = $cell[0];

            if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($cell)) {
                $cell = "'" . $cell;
            }
        }

        return $cell;
    }

    /**
     * Applique l'encodage cible et le BOM éventuel sur la sortie CSV.
     *
     * @throws FormatException
     */
    private function applyEncodingAndBom(string $csv): string
    {
        $targetEncoding = strtoupper($this->encoding);

        if ($targetEncoding !== 'UTF-8') {
            $converted = mb_convert_encoding($csv, $this->encoding, 'UTF-8');

            if ($converted === false) {
                throw FormatException::encodingFailed('csv', sprintf('Failed to convert encoding to "%s".', $this->encoding));
            }

            $csv = $converted;
        }

        if (! $this->useBom) {
            return $csv;
        }

        return match ($targetEncoding) {
            'UTF-8'    => self::UTF8_BOM . $csv,
            'UTF-16LE' => self::UTF16LE_BOM . $csv,
            default    => $csv,
        };
    }

    /**
     * Détecte et retire les BOM courants (UTF-8, UTF-16LE) avant parsing.
     */
    private function normalizeInputEncoding(string $data): string
    {
        if (str_starts_with($data, self::UTF16LE_BOM)) {
            $converted = mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16LE');

            return $converted !== false ? $converted : $data;
        }

        if (str_starts_with($data, self::UTF8_BOM)) {
            return substr($data, 3);
        }

        return $data;
    }
}
