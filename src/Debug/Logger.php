<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Debug;

use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;
use Monolog\Formatter\HtmlFormatter;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\Formatter\ScalarFormatter;
use Monolog\Handler\BrowserConsoleHandler;
use Monolog\Handler\ChromePHPHandler;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Handler\FirePHPHandler;
use Monolog\Handler\NativeMailerHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\TelegramBotHandler;
use Monolog\Logger as MonologLogger;
use Monolog\Processor\HostnameProcessor;
use Monolog\Processor\IntrospectionProcessor;
use Monolog\Processor\MemoryUsageProcessor;
use Monolog\Processor\ProcessIdProcessor;
use Monolog\Processor\PsrLogMessageProcessor;
use Monolog\Processor\UidProcessor;
use Monolog\Processor\WebProcessor;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use stdClass;
use Stringable;
use Throwable;
use UnitEnum;

class Logger implements LoggerInterface
{
    use LoggerTrait;

    /**
     * Clé réservée sous laquelle les données du contexte global sont stockées
     * dans le tableau de contexte des journaux lorsque `log_global` est activé.
     */
    public const GLOBAL_CONTEXT_KEY = '_blitz_context';

    /**
     * Options de configuration provenant de app/Config/log.php
     *
     * @var object
     */
    private readonly stdClass $config;

    /**
     * Met en cache les appels de journalisation pour la barre de débogage.
     */
    public array $logCache = [];

    /**
     * Devrions-nous mettre en cache nos éléments enregistrés ?
     *
     * @var bool
     */
    protected $cacheLogs = false;

    /**
     * Instance monolog
     */
    private readonly MonologLogger $monolog;

    /**
     * Indique s'il faut journaliser le contexte global (`BlitzPHP\Context\Context`).
     */
    protected bool $logGlobalContext = false;

    /**
     * Indique s'il faut journaliser les données de contexte passées à chaque appel.
     */
    protected bool $logContext = false;

    /**
     * Indique s'il faut inclure la trace de pile lorsqu'un Throwable est dans le contexte.
     */
    protected bool $logContextTrace = false;

    /**
     * Indique s'il faut conserver les clés de contexte utilisées comme placeholders.
     */
    protected bool $logContextUsedKeys = false;

    public function __construct(array $config = [], bool $debug = BLITZ_DEBUG)
    {
        $config       = $config === [] ? config('log') : $config;
        $this->config = (object) $config;

        $contextConfig            = (array) ($this->config->context ?? []);
        $this->logGlobalContext   = (bool) ($contextConfig['log_global'] ?? $this->logGlobalContext);
        $this->logContext         = (bool) ($contextConfig['log_context'] ?? $this->logContext);
        $this->logContextTrace    = (bool) ($contextConfig['log_trace'] ?? $this->logContextTrace);
        $this->logContextUsedKeys = (bool) ($contextConfig['log_used_keys'] ?? $this->logContextUsedKeys);

        $this->monolog = new MonologLogger(strtolower(str_replace(' ', '-', $this->config->name ?? 'application')));

        foreach (($this->config->handlers ?? []) as $handler => $options) {
            if (isset($options['active']) && $options['active'] === false) {
                continue;
            }
            $this->pushHandler($handler, (object) $options);
        }

        foreach (($this->config->processors ?? []) as $processor) {
            $this->pushProcessor($processor);
        }

        $this->cacheLogs = $debug;
        if ($this->cacheLogs) {
            $this->logCache = [];
        }
    }

    /**
     * {@inheritDoc}
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $message = (string) $message;

        $interpolatedKeys = array_keys(array_filter(
            $context,
            static fn ($key): bool => str_contains($message, '{' . $key . '}'),
            ARRAY_FILTER_USE_KEY,
        ));

        $message = $this->interpolate($message, $context);

        if ($this->logContext) {
            if (! $this->logContextUsedKeys) {
                foreach ($interpolatedKeys as $key) {
                    unset($context[$key]);
                }
            }

            $context = $this->normalizeContext($context);
        } else {
            $context = [];
        }

        if ($this->logGlobalContext) {
            $globalContext = service('context')->getAll();
            if ($globalContext !== []) {
                $context[self::GLOBAL_CONTEXT_KEY] = $globalContext;
            }
        }

        $this->monolog->log($level, $message, $context);

        if ($this->cacheLogs) {
            $this->logCache[] = [
                'level' => $level,
                'msg'   => $message,
            ];
        }
    }

    /**
     * Normalise les valeurs de contexte pour la journalisation structurée.
     * Conformément à PSR-3, si une instance de Throwable est fournie dans la clé `exception`,
     * elle est convertie en représentation tableau.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    protected function normalizeContext(array $context): array
    {
        if (isset($context['exception']) && $context['exception'] instanceof Throwable) {
            $value = $context['exception'];

            $normalized = [
                'class'   => $value::class,
                'message' => $value->getMessage(),
                'code'    => $value->getCode(),
                'file'    => clean_path($value->getFile()),
                'line'    => $value->getLine(),
            ];

            if ($this->logContextTrace) {
                $normalized['trace'] = $value->getTraceAsString();
            }

            $context['exception'] = $normalized;
        }

        return $context;
    }

    /**
     * Remplace les placeholders `{foo}` du message par les valeurs du contexte.
     *
     * @param array<string, mixed> $context
     */
    protected function interpolate(string $message, array $context = []): string
    {
        if ($context === [] || ! str_contains($message, '{')) {
            return $message;
        }

        $replace = [];

        foreach ($context as $key => $val) {
            $placeholder = '{' . $key . '}';

            if (! str_contains($message, $placeholder)) {
                continue;
            }

            $replace[$placeholder] = $this->stringifyContextValue($key, $val);
        }

        return $replace === [] ? $message : strtr($message, $replace);
    }

    /**
     * Convertit une valeur de contexte en chaîne sans lever d'erreur PHP.
     */
    protected function stringifyContextValue(int|string $key, mixed $value): string
    {
        if ($key === 'exception' && $value instanceof Throwable) {
            return $value->getMessage() . ' ' . clean_path($value->getFile()) . ':' . $value->getLine();
        }

        if ($value === null || is_scalar($value)) {
            return (string) $value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format($this->config->date_format ?? 'Y-m-d H:i:s');
        }

        if ($value instanceof UnitEnum) {
            return $value instanceof BackedEnum ? (string) $value->value : $value->name;
        }

        if ($value instanceof Stringable) {
            try {
                return (string) $value;
            } catch (Throwable) {
                return '[object ' . $value::class . ']';
            }
        }

        if (is_array($value)) {
            return print_r($value, true);
        }

        if (is_object($value)) {
            return '[object ' . $value::class . ']';
        }

        return '[' . get_debug_type($value) . ']';
    }

    /**
     * Ajoute les differents gestionnaires prise en charge par la configuration /app/Config/log.php
     */
    private function pushHandler(string $handler, stdClass $options)
    {
        match ($handler) {
            'error'    => $this->pushErrorHandler($options),
            'email'    => $this->pushEmailHandler($options),
            'telegram' => $this->pushTelegramHandler($options),
            'chrome'   => $this->pushChromeHandler($options),
            'firebug'  => $this->pushFirebugHandler($options),
            'browser'  => $this->pushBrowserHandler($options),
            default    => $this->pushFileHandler($options),
        };
    }

    /**
     * Ajoute un gestionnaire de log de type Fichier
     *
     * Enregistre les problèmes dans des fichiers de journalisation
     */
    private function pushFileHandler(stdClass $options): void
    {
        $directory = rtrim($options->path ?? LOG_PATH, DS) . DS;
        $filename  = strtolower(str_replace(' ', '_', $this->config->name ?? 'application'));
        $extension = $options->extension ?? '.log';

        if (($options->dayly_rotation ?? true) === true) {
            $handler = new RotatingFileHandler($directory . $filename . $extension, $options->max_files ?? 0, $options->level ?? LogLevel::DEBUG, true, $options->permissions ?? 0644);
        } else {
            $handler = new StreamHandler($directory . $filename . $extension, $options->level ?? LogLevel::DEBUG, true, $options->permissions ?? 0644);
        }

        $this->monolog->pushHandler(
            $this->setFormatter($handler, ['json', 'line', 'scalar', 'normalizer'], $options->format),
        );
    }

    /**
     * Ajoute un gestionnaire de log de type PHP error_log
     *
     * Enregistre les problèmes dans la fonction PHP error_log().
     */
    private function pushErrorHandler(stdClass $options): void
    {
        $handler = new ErrorLogHandler($options->type ?: ErrorLogHandler::OPERATING_SYSTEM, $options->level ?: LogLevel::DEBUG);

        $this->monolog->pushHandler(
            $this->setFormatter($handler, ['json', 'line'], $options->format),
        );
    }

    /**
     * Ajoute un gestionnaire de log de type Email
     *
     * Envoi un email à l'administrateur en cas de problème
     */
    private function pushEmailHandler(stdClass $options): void
    {
        $handler = new NativeMailerHandler($options->to, $options->subject, $options->from, $options->level ?: LogLevel::ERROR);

        $this->monolog->pushHandler(
            $this->setFormatter($handler, ['html', 'json', 'line'], $options->format),
        );
    }

    private function pushTelegramHandler(stdClass $options): void
    {
        $handler = new TelegramBotHandler($options->api_key, $options->channel, $options->level ?: LogLevel::DEBUG);

        $this->monolog->pushHandler(
            $this->setFormatter($handler, [], $options->format),
        );
    }

    /**
     * Ajoute un gestionnaire de log pour chrome
     *
     * Affichera les log dans la console de chrome
     */
    private function pushChromeHandler(stdClass $options): void
    {
        $handler = new ChromePHPHandler($options->level ?: LogLevel::DEBUG);

        $this->monolog->pushHandler(
            $this->setFormatter($handler, [], $options->format),
        );
    }

    /**
     * Ajoute un gestionnaire de log pour firebug
     *
     * Affichera les log dans la console firebug
     */
    private function pushFirebugHandler(stdClass $options): void
    {
        $handler = new FirePHPHandler();

        $this->monolog->pushHandler(
            $this->setFormatter($handler, [], $options->format),
        );
    }

    /**
     * Ajoute un gestionnaire de log pour les navigateurs
     *
     * Affichera les log dans la console des navigateurs
     */
    private function pushBrowserHandler(stdClass $options): void
    {
        $handler = new BrowserConsoleHandler();

        $this->monolog->pushHandler(
            $this->setFormatter($handler, [], $options->format),
        );
    }

    /**
     * Ajoute les processeur au gestionnaire de log
     *
     * Un processor permet d'ajouter des méta données aux log générés
     */
    private function pushProcessor(string $processor)
    {
        match ($processor) {
            'web'           => $this->monolog->pushProcessor(new WebProcessor()),
            'introspection' => $this->monolog->pushProcessor(new IntrospectionProcessor()),
            'hostname'      => $this->monolog->pushProcessor(new HostnameProcessor()),
            'process_id'    => $this->monolog->pushProcessor(new ProcessIdProcessor()),
            'uid'           => $this->monolog->pushProcessor(new UidProcessor()),
            'memory_usage'  => $this->monolog->pushProcessor(new MemoryUsageProcessor()),
            'psr'           => $this->monolog->pushProcessor(new PsrLogMessageProcessor()),
            default         => throw new InvalidArgumentException('Invalid formatter for log processor. Accepts values: web/introspection/hostname/process_id/uid/memory_usage/psr'),
        };
    }

    /**
     * Definit le formateur des gestionnaire
     *
     * @param array $allowed Formats autorisés
     */
    private function setFormatter(object $handler, array $allowed, ?string $format = 'json'): object
    {
        if (! method_exists($handler, 'setFormatter')) {
            return $handler;
        }

        if ($format === null || $format === '') {
            $format = 'json';
        }
        if ($allowed !== [] && ! in_array($format, $allowed, true)) {
            throw new InvalidArgumentException('Formatage non valide pour le gestionnaire de fichiers de log. Valeurs acceptées : ' . implode('/', $allowed));
        }

        switch ($format) {
            case 'json':
                $handler->setFormatter(new JsonFormatter());
                break;

            case 'line':
                $handler->setFormatter(new LineFormatter(null, $this->config->date_format ?? 'Y-m-d H:i:s'));
                break;

            case 'normalizer':
                $handler->setFormatter(new NormalizerFormatter($this->config->date_format ?? 'Y-m-d H:i:s'));
                break;

            case 'scalar':
                $handler->setFormatter(new ScalarFormatter($this->config->date_format ?? 'Y-m-d H:i:s'));
                break;

            case 'html':
                $handler->setFormatter(new HtmlFormatter($this->config->date_format ?? 'Y-m-d H:i:s'));
                break;

            default:
                break;
        }

        return $handler;
    }
}
