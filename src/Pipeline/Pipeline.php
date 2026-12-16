<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Pipeline;

use BlitzPHP\Container\Services;
use BlitzPHP\Contracts\Container\ContainerInterface;
use BlitzPHP\Contracts\Database\ConnectionInterface;
use BlitzPHP\Contracts\Pipeline\PipelineInterface;
use BlitzPHP\Traits\Conditionable;
use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Permet de faire transiter une valeur à travers une séquence d'étapes (closures, objets ou classes).
 *
 * @credit <a href="https://laravel.com">Laravel - Illuminate\Pipeline\Pipeline</a>
 */
class Pipeline implements PipelineInterface
{
    use Conditionable;

    /**
     * L'objet ou la donnée passant à travers le pipeline.
     */
    protected mixed $passable = null;

    /**
     * Liste ordonnée des étapes (pipes) du pipeline.
     *
     * @var array<int, mixed>
     */
    protected array $pipes = [];

    /**
     * Méthode à invoquer sur les étapes de type classe ou objet.
     */
    protected string $method = 'handle';

    /**
     * Callback exécuté systématiquement dans le bloc `finally`.
     */
    protected ?Closure $finally = null;

    /**
     * Indique si l'exécution du pipeline doit être encapsulée dans une transaction base de données.
     */
    protected bool $withinTransaction = false;

    /**
     * Connexion ou nom du groupe base de données utilisé pour la transaction.
     */
    protected ConnectionInterface|string|null $transactionConnection = null;

    /**
     * Nombre maximal de tentatives en cas de deadlock sur la transaction.
     */
    protected int $transactionAttempts = 1;

    /**
     * Crée une nouvelle instance de pipeline.
     */
    public function __construct(protected ?ContainerInterface $container = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function send(mixed $passable): static
    {
        $this->passable = $passable;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function through(mixed $pipes): static
    {
        $this->pipes = is_array($pipes) ? $pipes : func_get_args();

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function pipe(mixed $pipes): static
    {
        array_push($this->pipes, ...(is_array($pipes) ? $pipes : func_get_args()));

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function via(string $method): static
    {
        $this->method = $method;

        return $this;
    }

    /**
     * Définit un callback toujours exécuté en fin de pipeline (succès ou exception).
     */
    public function finally(Closure $callback): static
    {
        $this->finally = $callback;

        return $this;
    }

    /**
     * Enveloppe l'exécution du pipeline dans une transaction base de données.
     */
    public function withinTransaction(ConnectionInterface|string|null $connection = null, int $attempts = 1): static
    {
        $this->withinTransaction     = true;
        $this->transactionConnection = $connection;
        $this->transactionAttempts   = max(1, $attempts);

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function then(Closure $destination): mixed
    {
        $pipeline = array_reduce(
            array_reverse($this->pipes()),
            $this->carry(),
            $this->prepareDestination($destination),
        );

        $execute = fn (): mixed => $pipeline($this->passable);

        try {
            if (! $this->withinTransaction) {
                return $execute();
            }

            return $this->resolveTransactionConnection()->transaction($execute, $this->transactionAttempts);
        } finally {
            if ($this->finally !== null) {
                ($this->finally)($this->passable);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function thenReturn(): mixed
    {
        return $this->then(static fn (mixed $passable): mixed => $passable);
    }

    /**
     * Définit l'instance du conteneur utilisée pour résoudre les étapes par nom de classe.
     */
    public function setContainer(ContainerInterface $container): static
    {
        $this->container = $container;

        return $this;
    }

    /**
     * Retourne la liste des étapes configurées.
     *
     * @return array<int, mixed>
     */
    protected function pipes(): array
    {
        return $this->pipes;
    }

    /**
     * Retourne le conteneur d'injection de dépendances actif.
     */
    protected function getContainer(): ContainerInterface
    {
        if ($this->container === null) {
            $this->container = Services::container();
        }

        return $this->container;
    }

    /**
     * Prépare la destination finale du pipeline.
     */
    protected function prepareDestination(Closure $destination): Closure
    {
        return static fn (mixed $passable): mixed => $destination($passable);
    }

    /**
     * Construit la fonction d'enchaînement entre chaque étape du pipeline.
     */
    protected function carry(): Closure
    {
        return function (Closure $stack, mixed $pipe): Closure {
            return function (mixed $passable) use ($stack, $pipe): mixed {
                if ($pipe instanceof Closure) {
                    return $pipe($passable, $stack);
                }

                if (is_array($pipe) && count($pipe) === 2) {
                    if (is_callable($pipe)) {
                        return $pipe($passable, $stack);
                    }

                    if (is_string($pipe[0]) && class_exists($pipe[0])) {
                        $instance = $this->getContainer()->make($pipe[0]);

                        return $instance->{$pipe[1]}($passable, $stack);
                    }
                }

                if (is_string($pipe)) {
                    [$name, $parameters] = $this->parsePipeString($pipe);

                    $instance = class_exists($name) ? $this->getContainer()->make($name) : throw new InvalidArgumentException(
                        sprintf("La classe d'étape '%s' du pipeline est introuvable.", $name),
                    );

                    if (method_exists($instance, $this->method)) {
                        return $instance->{$this->method}($passable, $stack, ...$parameters);
                    }

                    if (is_callable($instance)) {
                        return $instance($passable, $stack, ...$parameters);
                    }

                    throw new InvalidArgumentException(
                        sprintf("L'étape '%s' doit implémenter la méthode '%s()' ou '__invoke()'.", $name, $this->method),
                    );
                }

                if (is_object($pipe)) {
                    if (method_exists($pipe, $this->method)) {
                        return $pipe->{$this->method}($passable, $stack);
                    }

                    if (is_callable($pipe)) {
                        return $pipe($passable, $stack);
                    }
                }

                throw new InvalidArgumentException('Étape de pipeline invalide : une Closure, un callable, un nom de classe ou un objet est attendu.');
            };
        };
    }

    /**
     * Analyse une chaîne de type `Classe:param1,param2` en nom de classe et liste d'arguments.
     *
     * @return array{0: string, 1: list<string>}
     */
    protected function parsePipeString(string $pipe): array
    {
        [$name, $parameters] = array_pad(explode(':', $pipe, 2), 2, []);

        if (is_string($parameters)) {
            $parameters = explode(',', $parameters);
        }

        return [$name, $parameters];
    }

    /**
     * Résout la connexion base de données utilisée pour `withinTransaction()`.
     */
    protected function resolveTransactionConnection(): ConnectionInterface
    {
        if ($this->transactionConnection instanceof ConnectionInterface) {
            return $this->transactionConnection;
        }

        if (! class_exists(\BlitzPHP\Database\Config\Services::class)) {
            throw new RuntimeException('Le composant BlitzPHP\\Database est requis pour utiliser withinTransaction().');
        }

        return \BlitzPHP\Database\Config\Services::database($this->transactionConnection);
    }
}
