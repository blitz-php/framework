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

use BadMethodCallException;
use BlitzPHP\Container\Services;
use BlitzPHP\Exceptions\FormatException;
use BlitzPHP\Http\Negotiator;
use BlitzPHP\Http\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Façade principale de formatage de données.
 *
 * Implémente FormatterInterface en déléguant à l'adaptateur actif tout en
 * centralisant le registre de formateurs, la normalisation MIME (RFC 6839)
 * et la négociation de contenu HTTP.
 */
class Formatter implements FormatterInterface
{
    /**
     * Formateurs intégrés par défaut.
     *
     * @var array<string, class-string<FormatterInterface>>
     */
    public const DEFAULT_FORMATTERS = [
        'application/json'     => JsonFormatter::class,
        'text/json'            => JsonFormatter::class,
        'json'                 => JsonFormatter::class,
        'application/xml'      => XmlFormatter::class,
        'text/xml'             => XmlFormatter::class,
        'xml'                  => XmlFormatter::class,
        'text/csv'             => CsvFormatter::class,
        'application/csv'      => CsvFormatter::class,
        'csv'                  => CsvFormatter::class,
        'application/x-ndjson' => NdjsonFormatter::class,
        'application/ndjson'   => NdjsonFormatter::class,
        'ndjson'               => NdjsonFormatter::class,
        'jsonl'                => NdjsonFormatter::class,
    ];

    /**
     * @var array<string, callable|FormatterInterface|string>
     */
    private array $formatters = [];

    /**
     * @var array<string, array<int|string, mixed>>
     */
    private array $defaultOptions = [];

    /**
     * Format par défaut lorsque aucun format actif n'est sélectionné.
     */
    private string $defaultFormat = 'json';

    /**
     * Format actif sélectionné via using().
     */
    private ?string $activeFormat = null;

    /**
     * Options spécifiques passées via using().
     *
     * @var array<int|string, mixed>
     */
    private array $activeOptions = [];

    /**
     * Instance d'adaptateur active mise en cache.
     */
    private ?FormatterInterface $adapter = null;

    /**
     * Instance autonome utilisée en fallback statique si le service n'est pas disponible.
     */
    private static ?self $fallbackInstance = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        $this->init($config);
    }

    /**
     * Initialise ou réinitialise la configuration du formateur.
     *
     * @param array<string, mixed> $config
     */
    public function init(array $config): static
    {
        $this->formatters     = self::DEFAULT_FORMATTERS;
        $this->defaultOptions = [];
        $this->defaultFormat  = is_string($config['default'] ?? null) && $config['default'] !== ''
            ? $config['default']
            : 'json';
        $this->activeFormat  = null;
        $this->activeOptions = [];
        $this->adapter       = null;

        if (is_array($config['formatters'] ?? null)) {
            foreach ($config['formatters'] as $key => $formatter) {
                $this->formatters[$this->normalizeMime((string) $key)] = $formatter;
            }
        }

        if (is_array($config['options'] ?? null)) {
            foreach ($config['options'] as $key => $options) {
                if (is_array($options)) {
                    $this->defaultOptions[$this->normalizeMime((string) $key)] = $options;
                }
            }
        }

        return $this;
    }

    /**
     * Sélectionne l'adaptateur actif.
     *
     * @param array<int|string, mixed> $options
     */
    public function using(string $mime, array $options = []): static
    {
        $this->activeFormat  = $mime;
        $this->activeOptions = $options;
        $this->adapter       = null;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function format(mixed $data): string
    {
        return $this->factory()->format($data);
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $data): array
    {
        return $this->factory()->parse($data);
    }

    /**
     * {@inheritDoc}
     */
    public function getMimeType(): string
    {
        return $this->factory()->getMimeType();
    }

    /**
     * Enregistre ou remplace un formateur pour un type MIME ou alias donné.
     *
     * @param array<int|string, mixed> $options
     */
    public function register(string $mimeOrAlias, callable|FormatterInterface|string $formatter, array $options = []): static
    {
        $key = $this->normalizeMime($mimeOrAlias);

        $this->formatters[$key] = $formatter;

        if ($options !== []) {
            $this->defaultOptions[$key] = $options;
        } else {
            unset($this->defaultOptions[$key]);
        }

        $activeKey = $this->resolveKey($this->activeFormat ?? $this->defaultFormat);

        if ($activeKey === null || $activeKey === $key) {
            $this->adapter = null;
        }

        return $this;
    }

    /**
     * Supprime un formateur enregistré pour un type MIME ou alias donné.
     */
    public function unregister(string $mimeOrAlias): static
    {
        $key = $this->normalizeMime($mimeOrAlias);

        unset($this->formatters[$key], $this->defaultOptions[$key]);

        if ($this->normalizeMime($this->activeFormat ?? $this->defaultFormat) === $key) {
            $this->adapter = null;
        }

        return $this;
    }

    /**
     * Vérifie si un formateur existe pour un type MIME ou alias donné (incluant RFC 6839).
     */
    public function has(string $mimeOrAlias): bool
    {
        return $this->resolveKey($mimeOrAlias) !== null;
    }

    /**
     * Retourne l'ensemble des entrées enregistrées.
     *
     * @return array<string, callable|FormatterInterface|string>
     */
    public function all(): array
    {
        return $this->formatters;
    }

    /**
     * Retourne la liste ordonnée des types MIME complets supportés (contenant '/').
     *
     * @return list<string>
     */
    public function supported(): array
    {
        $mimes = [];

        foreach (array_keys($this->formatters) as $key) {
            if (str_contains($key, '/') && ! in_array($key, $mimes, true)) {
                $mimes[] = $key;
            }
        }

        return $mimes;
    }

    /**
     * Résout et retourne une instance de formateur pour le type MIME ou alias donné.
     *
     * @param array<int|string, mixed> $options
     *
     * @throws FormatException
     */
    public function get(string $mime, array $options = []): FormatterInterface
    {
        $key = $this->resolveKey($mime);

        if ($key === null) {
            throw FormatException::invalidMime($mime);
        }

        $entry         = $this->formatters[$key];
        $mergedOptions = array_merge($this->defaultOptions[$key] ?? [], $options);

        if ($entry instanceof FormatterInterface) {
            return $entry;
        }

        if (is_callable($entry)) {
            $instance = $entry($mergedOptions);

            if (! $instance instanceof FormatterInterface) {
                throw FormatException::invalidFormatter(get_debug_type($instance));
            }

            return $instance;
        }

        if (! class_exists($entry) || ! is_subclass_of($entry, FormatterInterface::class)) {
            throw FormatException::invalidFormatter($entry);
        }

        /** @var FormatterInterface */
        return new $entry(...$mergedOptions);
    }

    /**
     * Négocie le formateur adapté à l'en-tête Accept d'une requête HTTP.
     *
     * @throws FormatException
     */
    public function negotiate(ServerRequestInterface $request, ?string $default = null): FormatterInterface
    {
        $supported = $this->supported();

        if ($supported === []) {
            if ($default !== null) {
                return $this->get($default);
            }

            throw FormatException::invalidMime('*/*');
        }

        $fallback = $default ?? $supported[0];
        $header   = trim($request->getHeaderLine('Accept'));

        if ($header === '') {
            return $this->get($fallback);
        }

        if ($request instanceof ServerRequest) {
            $negotiable = $supported;

            if ($default !== null) {
                $defaultMime = $this->get($default)->getMimeType();
                $negotiable  = [$defaultMime, ...array_values(array_filter(
                    $supported,
                    static fn (string $mime): bool => $mime !== $defaultMime,
                ))];
            }

            $matched = (new Negotiator($request))->media($negotiable, true);

            if ($matched !== '') {
                return $this->get($matched);
            }
        }

        $acceptable = (new Negotiator())->parseHeader($header);

        foreach ($acceptable as $accept) {
            if ($accept['q'] <= 0.0) {
                continue;
            }

            $value = strtolower(trim($accept['value']));

            if ($value === '*' || $value === '*/*') {
                return $this->get($fallback);
            }

            if ($this->has($value)) {
                return $this->get($value);
            }

            if (str_ends_with($value, '/*')) {
                $prefix = substr($value, 0, -1);

                foreach ($supported as $mime) {
                    if (str_starts_with($mime, $prefix)) {
                        return $this->get($mime);
                    }
                }
            }
        }

        return $this->get($fallback);
    }

    /**
     * Délègue dynamiquement les appels de méthode à l'adaptateur actif (modèle Mail::__call()).
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $adapter = $this->factory();

        if (! method_exists($adapter, $method)) {
            throw new BadMethodCallException(sprintf('Method "%s::%s()" does not exist.', $adapter::class, $method));
        }

        $result = $adapter->{$method}(...$arguments);

        if ($result instanceof FormatterInterface) {
            if ($result === $adapter) {
                return $this;
            }

            $clone          = clone $this;
            $clone->adapter = $result;

            return $clone;
        }

        return $result;
    }

    /**
     * Raccourci statique compatible pour obtenir un formateur par type MIME ou alias.
     *
     * @param array<int|string, mixed> $options
     *
     * @throws FormatException
     */
    public static function type(string $mime, array $options = []): FormatterInterface
    {
        return self::sharedInstance()->get($mime, $options);
    }

    /**
     * Réinitialise l'instance partagée du service formatter.
     */
    public static function reset(): void
    {
        self::$fallbackInstance = null;
        Services::resetSingle('formatter');
    }

    /**
     * Retourne l'instance d'adaptateur active ou l'instancie si nécessaire.
     *
     * @throws FormatException
     */
    protected function factory(): FormatterInterface
    {
        if ($this->adapter instanceof FormatterInterface) {
            return $this->adapter;
        }

        return $this->adapter = $this->get($this->activeFormat ?? $this->defaultFormat, $this->activeOptions);
    }

    /**
     * Résout l'instance partagée via Services::formatter() ou un fallback autonome.
     */
    private static function sharedInstance(): self
    {
        try {
            $instance = Services::formatter();

            if ($instance instanceof self) {
                return $instance;
            }
        } catch (Throwable) {
            // En mode isolé sans conteneur/config, utiliser une instance autonome.
        }

        return self::$fallbackInstance ??= new self();
    }

    /**
     * Résout la clé enregistrée correspondant à un type MIME/alias ou son suffixe RFC 6839.
     */
    private function resolveKey(string $mime): ?string
    {
        $normalized = $this->normalizeMime($mime);

        if ($normalized === '') {
            return null;
        }

        if (array_key_exists($normalized, $this->formatters)) {
            return $normalized;
        }

        if (preg_match('/^[^\/]+\/[^\/]+\+([a-z0-9-]+)$/', $normalized, $matches) === 1) {
            $suffix = $matches[1];

            if (array_key_exists($suffix, $this->formatters)) {
                return $suffix;
            }
        }

        return null;
    }

    /**
     * Normalise un type MIME (minuscules, sans paramètres tels que "; charset=utf-8").
     */
    private function normalizeMime(string $mime): string
    {
        [$type] = explode(';', $mime, 2);

        return strtolower(trim($type));
    }
}
