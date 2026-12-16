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

namespace BlitzPHP\Context;

use __PHP_Incomplete_Class;
use BlitzPHP\Contracts\Event\EventInterface;
use BlitzPHP\Contracts\Event\EventManagerInterface;
use BlitzPHP\Traits\Conditionable;
use BlitzPHP\Traits\Macroable;
use BlitzPHP\Utilities\Helpers;
use BlitzPHP\Utilities\Iterable\Arr;
use Closure;
use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;
use Throwable;

/**
 * Stocke et expose le contexte d'exécution courant (requestId, user, route, etc.).
 *
 * Les données sont réparties en deux compartiments :
 *  - `$data`       : données publiques, incluses dans les logs et propagées aux jobs ;
 *  - `$hiddenData` : données sensibles, exclues des logs et de la sérialisation standard.
 *
 * Les clés supportent la notation pointée (`foo.bar.baz`) pour accéder aux
 * tableaux imbriqués, de manière uniforme en lecture comme en écriture.
 *
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Context\Context</a>
 * @credit <a href="https://laravel.com">Laravel - Illuminate\Log\Context\Repository</a>
 */
final class Context
{
    use Conditionable;
    use Macroable;

    /**
     * Nom de l'événement déclenché avant la déshydratation du contexte.
     */
    public const EVENT_DEHYDRATING = 'context.dehydrating';

    /**
     * Nom de l'événement déclenché après l'hydratation du contexte.
     */
    public const EVENT_HYDRATED = 'context.hydrated';

    /**
     * Données publiques du contexte, incluses dans les logs.
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * Données sensibles du contexte, exclues des logs et de la sérialisation standard.
     *
     * @var array<string, mixed>
     */
    private array $hiddenData = [];

    /**
     * Gestionnaire d'événements utilisé pour les hooks de déshydratation et d'hydratation.
     */
    private ?EventManagerInterface $events = null;

    /**
     * Callback personnalisé appelé en cas d'échec de désérialisation lors de l'hydratation.
     *
     * @var callable|null
     */
    private static $handleUnserializeExceptionsUsing;

    /**
     * Crée une nouvelle instance de contexte.
     */
    public function __construct(?EventManagerInterface $events = null)
    {
        $this->events = $events;
    }

    /**
     * Définit une paire clé/valeur dans le contexte public.
     *
     * Écrase toute valeur existante partageant la même clé.
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param array<string, mixed>|string $key   Clé identifiant la donnée, ou tableau de paires clé/valeur.
     * @param mixed                       $value Valeur à stocker (ignorée si $key est un tableau).
     */
    public function set(array|string $key, mixed $value = null): self
    {
        $this->writeTo($this->data, $key, $value);

        return $this;
    }

    /**
     * Ajoute une ou plusieurs paires clé/valeur dans le contexte public.
     *
     * Alias de {@see self::set()}
     *
     * @param array<string, mixed>|string $key   Clé identifiant la donnée, ou tableau de paires clé/valeur.
     * @param mixed                       $value Valeur à stocker (ignorée si $key est un tableau).
     */
    public function add(array|string $key, mixed $value = null): self
    {
        return $this->set($key, $value);
    }

    /**
     * Ajoute une valeur dans le contexte public uniquement si la clé n'existe pas encore.
     *
     * @param string $key   Clé identifiant la donnée.
     * @param mixed  $value Valeur à stocker.
     */
    public function addIf(string $key, mixed $value): self
    {
        if (! $this->has($key)) {
            $this->add($key, $value);
        }

        return $this;
    }

    /**
     * Définit une paire clé/valeur dans le contexte caché (non inclus dans les logs).
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param array<string, mixed>|string $key   Clé identifiant la donnée, ou tableau de paires clé/valeur.
     * @param mixed                       $value Valeur à stocker (ignorée si $key est un tableau).
     */
    public function setHidden(#[SensitiveParameter] array|string $key, #[SensitiveParameter] mixed $value = null): self
    {
        $this->writeTo($this->hiddenData, $key, $value);

        return $this;
    }

    /**
     * Ajoute une ou plusieurs paires clé/valeur dans le contexte caché (exclu des logs).
     *
     * Alias de {@see self::setHidden()}
     *
     * @param array<string, mixed>|string $key   Clé identifiant la donnée, ou tableau de paires clé/valeur.
     * @param mixed                       $value Valeur à stocker (ignorée si $key est un tableau).
     */
    public function addHidden(#[SensitiveParameter] array|string $key, #[SensitiveParameter] mixed $value = null): self
    {
        return $this->setHidden($key, $value);
    }

    /**
     * Ajoute une valeur dans le contexte caché uniquement si la clé n'existe pas encore.
     *
     * @param string $key   Clé identifiant la donnée.
     * @param mixed  $value Valeur à stocker.
     */
    public function addHiddenIf(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $value): self
    {
        if (! $this->hasHidden($key)) {
            $this->addHidden($key, $value);
        }

        return $this;
    }

    /**
     * Incrémente un compteur dans le contexte public.
     *
     * @param string $key    Clé du compteur.
     * @param int    $amount Valeur d'incrément.
     */
    public function increment(string $key, int $amount = 1): self
    {
        $this->add(
            $key,
            (int) $this->get($key, 0) + $amount,
        );

        return $this;
    }

    /**
     * Décrémente un compteur dans le contexte public.
     *
     * @param string $key    Clé du compteur.
     * @param int    $amount Valeur de décrément.
     */
    public function decrement(string $key, int $amount = 1): self
    {
        return $this->increment($key, $amount * -1);
    }

    /**
     * Exécute un callback avec des données de contexte temporaires, puis restaure l'état initial.
     *
     * @template TReturn of mixed
     *
     * @param callable(): TReturn  $callback Fonction à exécuter dans la portée temporaire.
     * @param array<string, mixed> $data     Données publiques à fusionner pendant l'exécution.
     * @param array<string, mixed> $hidden   Données cachées à fusionner pendant l'exécution.
     *
     * @return TReturn
     *
     * @throws Throwable
     */
    public function scope(callable $callback, array $data = [], #[SensitiveParameter] array $hidden = []): mixed
    {
        $dataBefore   = $this->data;
        $hiddenBefore = $this->hiddenData;

        if ($data !== []) {
            $this->add($data);
        }

        if ($hidden !== []) {
            $this->addHidden($hidden);
        }

        try {
            return $callback();
        } finally {
            $this->data       = $dataBefore;
            $this->hiddenData = $hiddenBefore;
        }
    }

    /**
     * Empile une ou plusieurs valeurs dans une pile du contexte public.
     *
     * @param string $key       Clé de la pile.
     * @param mixed  ...$values Valeurs à ajouter en fin de pile.
     *
     * @throws RuntimeException Si la clé existe déjà et ne contient pas une liste.
     */
    public function push(string $key, mixed ...$values): self
    {
        if (! $this->isStackableIn($this->data, $key)) {
            throw new RuntimeException("Impossible d'empiler une valeur dans la pile de contexte pour la clé [{$key}].");
        }

        $stack = $this->readFrom($this->data, $key, []);
        $this->writeTo($this->data, $key, [...$stack, ...$values]);

        return $this;
    }

    /**
     * Dépile et retourne la dernière valeur d'une pile du contexte public.
     *
     * @param string $key Clé de la pile.
     *
     * @throws RuntimeException Si la clé n'est pas une pile ou est vide.
     */
    public function pop(string $key): mixed
    {
        if (! $this->isStackableIn($this->data, $key) || ! $this->has($key)) {
            throw new RuntimeException("Impossible de dépiler une valeur de la pile de contexte pour la clé [{$key}].");
        }

        $stack = $this->readFrom($this->data, $key, []);

        if ($stack === []) {
            throw new RuntimeException("Impossible de dépiler une valeur de la pile de contexte pour la clé [{$key}].");
        }

        $value = array_pop($stack);
        $this->writeTo($this->data, $key, $stack);

        return $value;
    }

    /**
     * Empile une ou plusieurs valeurs dans une pile du contexte caché.
     *
     * @param string $key       Clé de la pile.
     * @param mixed  ...$values Valeurs à ajouter en fin de pile.
     *
     * @throws RuntimeException Si la clé existe déjà et ne contient pas une liste.
     */
    public function pushHidden(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed ...$values): self
    {
        if (! $this->isStackableIn($this->hiddenData, $key)) {
            throw new RuntimeException("Impossible d'empiler une valeur dans la pile de contexte caché pour la clé [{$key}].");
        }

        $stack = $this->readFrom($this->hiddenData, $key, []);
        $this->writeTo($this->hiddenData, $key, [...$stack, ...$values]);

        return $this;
    }

    /**
     * Dépile et retourne la dernière valeur d'une pile du contexte caché.
     *
     * @param string $key Clé de la pile.
     *
     * @throws RuntimeException Si la clé n'est pas une pile ou est vide.
     */
    public function popHidden(#[SensitiveParameter] string $key): mixed
    {
        if (! $this->isStackableIn($this->hiddenData, $key) || ! $this->hasHidden($key)) {
            throw new RuntimeException("Impossible de dépiler une valeur de la pile de contexte caché pour la clé [{$key}].");
        }

        $stack = $this->readFrom($this->hiddenData, $key, []);

        if ($stack === []) {
            throw new RuntimeException("Impossible de dépiler une valeur de la pile de contexte caché pour la clé [{$key}].");
        }

        $value = array_pop($stack);
        $this->writeTo($this->hiddenData, $key, $stack);

        return $value;
    }

    /**
     * Vérifie si une pile du contexte public contient une valeur donnée (ou satisfait une closure).
     *
     * @param string $key    Clé de la pile.
     * @param mixed  $value  Valeur recherchée ou prédicat `Closure($item, $index)`.
     * @param bool   $strict Comparaison stricte (`===`).
     *
     * @throws RuntimeException Si la clé existe et ne correspond pas à une pile.
     */
    public function stackContains(string $key, mixed $value, bool $strict = false): bool
    {
        return $this->stackContainsIn($this->data, $key, $value, $strict);
    }

    /**
     * Vérifie si une pile du contexte caché contient une valeur donnée (ou satisfait une closure).
     *
     * @param string $key    Clé de la pile.
     * @param mixed  $value  Valeur recherchée ou prédicat `Closure($item, $index)`.
     * @param bool   $strict Comparaison stricte (`===`).
     *
     * @throws RuntimeException Si la clé existe et ne correspond pas à une pile.
     */
    public function hiddenStackContains(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $value, bool $strict = false): bool
    {
        return $this->stackContainsIn($this->hiddenData, $key, $value, $strict);
    }

    /**
     * Récupère une valeur du contexte public, ou retourne la valeur par défaut si absente.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur (ou closure) retournée si la clé n'existe pas.
     *
     * @return mixed Valeur associée à la clé, ou $default si absente.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->readFrom($this->data, $key, $default);
    }

    /**
     * Récupère une valeur du contexte caché, ou retourne la valeur par défaut si absente.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur (ou closure) retournée si la clé n'existe pas.
     *
     * @return mixed Valeur associée à la clé, ou $default si absente.
     */
    public function getHidden(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $default = null): mixed
    {
        return $this->readFrom($this->hiddenData, $key, $default);
    }

    /**
     * Récupère une valeur du contexte public puis la supprime immédiatement.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur (ou closure) retournée si la clé n'existe pas.
     */
    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    /**
     * Récupère une valeur du contexte caché puis la supprime immédiatement.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur (ou closure) retournée si la clé n'existe pas.
     */
    public function pullHidden(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $default = null): mixed
    {
        $value = $this->getHidden($key, $default);
        $this->forgetHidden($key);

        return $value;
    }

    /**
     * Récupère une valeur du contexte public, ou l'enregistre et la retourne si elle est absente.
     *
     * @param string $key   Clé identifiant la donnée.
     * @param mixed  $value Valeur ou closure résolue et enregistrée si la clé n'existe pas.
     */
    public function remember(string $key, mixed $value): mixed
    {
        if ($this->has($key)) {
            return $this->get($key);
        }

        $resolved = Helpers::value($value);
        $this->add($key, $resolved);

        return $resolved;
    }

    /**
     * Récupère une valeur du contexte caché, ou l'enregistre et la retourne si elle est absente.
     *
     * @param string $key   Clé identifiant la donnée.
     * @param mixed  $value Valeur ou closure résolue et enregistrée si la clé n'existe pas.
     */
    public function rememberHidden(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $value): mixed
    {
        if ($this->hasHidden($key)) {
            return $this->getHidden($key);
        }

        $resolved = Helpers::value($value);
        $this->addHidden($key, $resolved);

        return $resolved;
    }

    /**
     * Récupère uniquement les clés demandées depuis le contexte public.
     *
     * Les clés absentes sont silencieusement ignorées.
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $keys Clés à extraire.
     *
     * @return array<string, mixed> Paires clé/valeur existantes parmi les clés demandées.
     */
    public function only(array|string $keys): array
    {
        return $this->dotOnly($this->data, $keys);
    }

    /**
     * Alias de {@see self::only()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $keys Clés à extraire.
     *
     * @return array<string, mixed>
     */
    public function getOnly(array|string $keys): array
    {
        return $this->only($keys);
    }

    /**
     * Récupère uniquement les clés demandées depuis le contexte caché.
     *
     * Les clés absentes sont silencieusement ignorées.
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $keys Clés à extraire.
     *
     * @return array<string, mixed> Paires clé/valeur existantes parmi les clés demandées.
     */
    public function onlyHidden(#[SensitiveParameter] array|string $keys): array
    {
        return $this->dotOnly($this->hiddenData, $keys);
    }

    /**
     * Alias de {@see self::onlyHidden()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $keys Clés à extraire.
     *
     * @return array<string, mixed>
     */
    public function getOnlyHidden(#[SensitiveParameter] array|string $keys): array
    {
        return $this->onlyHidden($keys);
    }

    /**
     * Récupère toutes les clés du contexte public sauf celles indiquées.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $keys Clés à exclure.
     *
     * @return array<string, mixed> Paires clé/valeur restantes.
     */
    public function except(array|string $keys): array
    {
        return Arr::except($this->data, $keys);
    }

    /**
     * Alias de {@see self::except()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $keys Clés à exclure.
     *
     * @return array<string, mixed>
     */
    public function getExcept(array|string $keys): array
    {
        return $this->except($keys);
    }

    /**
     * Récupère toutes les clés du contexte caché sauf celles indiquées.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $keys Clés à exclure.
     *
     * @return array<string, mixed> Paires clé/valeur restantes.
     */
    public function exceptHidden(#[SensitiveParameter] array|string $keys): array
    {
        return Arr::except($this->hiddenData, $keys);
    }

    /**
     * Alias de {@see self::exceptHidden()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $keys Clés à exclure.
     *
     * @return array<string, mixed>
     */
    public function getExceptHidden(#[SensitiveParameter] array|string $keys): array
    {
        return $this->exceptHidden($keys);
    }

    /**
     * Retourne l'intégralité des données publiques du contexte.
     *
     * @return array<string, mixed> Toutes les paires clé/valeur publiques.
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * Alias de {@see self::all()} conservé pour la rétrocompatibilité.
     *
     * @return array<string, mixed>
     */
    public function getAll(): array
    {
        return $this->all();
    }

    /**
     * Retourne l'intégralité des données cachées du contexte.
     *
     * @return array<string, mixed> Toutes les paires clé/valeur cachées.
     */
    public function allHidden(): array
    {
        return $this->hiddenData;
    }

    /**
     * Alias de {@see self::allHidden()} conservé pour la rétrocompatibilité.
     *
     * @return array<string, mixed>
     */
    public function getAllHidden(): array
    {
        return $this->allHidden();
    }

    /**
     * Vérifie l'existence d'une clé dans le contexte public.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key Clé à vérifier.
     *
     * @return bool Vrai si la clé existe (même si sa valeur vaut `null`), faux sinon.
     */
    public function has(string $key): bool
    {
        return $this->hasIn($this->data, $key);
    }

    /**
     * Vérifie l'absence d'une clé dans le contexte public.
     *
     * @param string $key Clé à vérifier.
     */
    public function missing(string $key): bool
    {
        return ! $this->has($key);
    }

    /**
     * Vérifie l'existence d'une clé dans le contexte caché.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key Clé à vérifier.
     *
     * @return bool Vrai si la clé existe (même si sa valeur vaut `null`), faux sinon.
     */
    public function hasHidden(#[SensitiveParameter] string $key): bool
    {
        return $this->hasIn($this->hiddenData, $key);
    }

    /**
     * Vérifie l'absence d'une clé dans le contexte caché.
     *
     * @param string $key Clé à vérifier.
     */
    public function missingHidden(#[SensitiveParameter] string $key): bool
    {
        return ! $this->hasHidden($key);
    }

    /**
     * Indique si les deux compartiments du contexte (public et caché) sont vides.
     */
    public function isEmpty(): bool
    {
        return $this->data === [] && $this->hiddenData === [];
    }

    /**
     * Supprime une ou plusieurs clés du contexte public.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function forget(array|string $key): self
    {
        $this->removeFrom($this->data, $key);

        return $this;
    }

    /**
     * Alias de {@see self::forget()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function remove(array|string $key): self
    {
        return $this->forget($key);
    }

    /**
     * Supprime une ou plusieurs clés du contexte caché.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function forgetHidden(#[SensitiveParameter] array|string $key): self
    {
        $this->removeFrom($this->hiddenData, $key);

        return $this;
    }

    /**
     * Alias de {@see self::forgetHidden()} conservé pour la rétrocompatibilité.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function removeHidden(#[SensitiveParameter] array|string $key): self
    {
        return $this->forgetHidden($key);
    }

    /**
     * Vide l'intégralité du contexte, données publiques et cachées confondues.
     */
    public function flush(): self
    {
        $this->data       = [];
        $this->hiddenData = [];

        return $this;
    }

    /**
     * Alias de {@see self::flush()} conservé pour la rétrocompatibilité.
     */
    public function clearAll(): self
    {
        return $this->flush();
    }

    /**
     * Vide uniquement les données publiques du contexte.
     */
    public function clear(): self
    {
        $this->data = [];

        return $this;
    }

    /**
     * Vide uniquement les données cachées du contexte.
     */
    public function clearHidden(): self
    {
        $this->hiddenData = [];

        return $this;
    }

    /**
     * Enregistre un callback exécuté lorsque le contexte s'apprête à être déshydraté.
     *
     * Le callback reçoit la copie de l'instance {@see self} qui sera sérialisée,
     * permettant d'ajouter ou d'ajuster des données sans altérer le contexte du processus courant.
     *
     * @param callable(self): void $callback
     */
    public function dehydrating(callable $callback): self
    {
        $this->events()->on(
            self::EVENT_DEHYDRATING,
            static fn (EventInterface $event) => $callback($event->getTarget()),
        );

        return $this;
    }

    /**
     * Enregistre un callback exécuté une fois que le contexte a été hydraté.
     *
     * @param callable(self): void $callback
     */
    public function hydrated(callable $callback): self
    {
        $this->events()->on(
            self::EVENT_HYDRATED,
            static fn (EventInterface $event) => $callback($event->getTarget()),
        );

        return $this;
    }

    /**
     * Définit un gestionnaire personnalisé pour les exceptions survenues lors de la désérialisation.
     *
     * @param (callable(Throwable, string, string, bool): mixed)|null $callback
     */
    public function handleUnserializeExceptionsUsing(?callable $callback): self
    {
        self::$handleUnserializeExceptionsUsing = $callback;

        return $this;
    }

    /**
     * Déshydrate les données du contexte (publiques et cachées) pour la propagation inter-processus (ex. file d'attente).
     *
     * @internal
     *
     * @return array{data: array<string, string>, hidden: array<string, string>}|null
     */
    public function dehydrate(): ?array
    {
        // On ne passe pas par `clone` car `__clone()` réinitialise intentionnellement `$hiddenData`.
        $instance             = new self($this->events);
        $instance->data       = $this->data;
        $instance->hiddenData = $this->hiddenData;

        $instance->events()->emit(self::EVENT_DEHYDRATING, $instance);

        if ($instance->isEmpty()) {
            return null;
        }

        $serialize = static fn (mixed $value): string => serialize($value);

        return [
            'data'   => array_map($serialize, $instance->data),
            'hidden' => array_map($serialize, $instance->hiddenData),
        ];
    }

    /**
     * Hydrate le contexte courant à partir d'un état préalablement déshydraté.
     *
     * @internal
     *
     * @param array{data?: array<string, string>, hidden?: array<string, string>}|null $context
     *
     * @throws RuntimeException En cas de classe incomplète après désérialisation.
     * @throws Throwable        Si la désérialisation échoue sans gestionnaire personnalisé.
     */
    public function hydrate(?array $context): self
    {
        $unserialize = static function (string $value, string $key, bool $hidden): mixed {
            try {
                $restored = unserialize($value);

                if ($restored instanceof __PHP_Incomplete_Class) {
                    throw new RuntimeException('La valeur désérialisée est une classe incomplète : ' . json_encode($restored));
                }

                return $restored;
            } catch (Throwable $e) {
                if (self::$handleUnserializeExceptionsUsing !== null) {
                    return (self::$handleUnserializeExceptionsUsing)($e, $key, $value, $hidden);
                }

                throw $e;
            }
        };

        $data = [];

        foreach ($context['data'] ?? [] as $key => $value) {
            $data[$key] = $unserialize($value, (string) $key, false);
        }

        $hidden = [];

        foreach ($context['hidden'] ?? [] as $key => $value) {
            $hidden[$key] = $unserialize($value, (string) $key, true);
        }

        $this->flush();
        $this->data       = $data;
        $this->hiddenData = $hidden;

        $this->events()->emit(self::EVENT_HYDRATED, $this);

        return $this;
    }

    /**
     * Retourne une représentation du contexte pour `var_dump()` / `debug_zval_dump()`.
     *
     * Les données cachées sont encapsulées dans un {@see SensitiveParameterValue}
     * afin d'être masquées dans les sorties de débogage.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'data'       => $this->data,
            'hiddenData' => new SensitiveParameterValue($this->hiddenData),
        ];
    }

    /**
     * Réinitialise les données cachées lors du clonage.
     *
     * Choix délibéré : les données sensibles ne doivent pas se propager via
     * un clone de l'objet. Ne pas "corriger" ce comportement sans raison forte.
     */
    public function __clone()
    {
        $this->hiddenData = [];
    }

    /**
     * Sérialise uniquement les données publiques.
     *
     * Les données cachées sont volontairement exclues de la sérialisation
     * pour éviter toute fuite accidentelle (session, cache, file d'attente...).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [
            'data' => $this->data,
        ];
    }

    /**
     * Restaure le contexte à partir de données sérialisées.
     *
     * Le compartiment caché est systématiquement réinitialisé : il ne doit
     * jamais provenir d'une source sérialisée externe.
     *
     * @param array<string, mixed> $data Données issues de {@see self::__serialize()}.
     */
    public function __unserialize(array $data): void
    {
        $this->data       = $data['data'] ?? [];
        $this->hiddenData = [];
    }

    /**
     * Retourne le gestionnaire d'événements associé au contexte.
     */
    private function events(): EventManagerInterface
    {
        return $this->events ??= service('event');
    }

    /**
     * Indique si une clé peut être utilisée comme pile (absente ou contenant une liste indexée).
     *
     * @param array<string, mixed> $target Tableau cible.
     * @param string               $key    Clé à inspecter.
     */
    private function isStackableIn(#[SensitiveParameter] array $target, #[SensitiveParameter] string $key): bool
    {
        if (! $this->hasIn($target, $key)) {
            return true;
        }

        $value = $this->readFrom($target, $key);

        return is_array($value) && array_is_list($value);
    }

    /**
     * Vérifie si une pile contient une valeur donnée ou satisfait une closure.
     *
     * @param array<string, mixed> $target Tableau source.
     * @param string               $key    Clé de la pile.
     * @param mixed                $value  Valeur ou closure de comparaison.
     * @param bool                 $strict Comparaison stricte.
     *
     * @throws RuntimeException Si la clé existe et n'est pas une pile.
     */
    private function stackContainsIn(#[SensitiveParameter] array $target, #[SensitiveParameter] string $key, #[SensitiveParameter] mixed $value, bool $strict = false): bool
    {
        if (! $this->isStackableIn($target, $key)) {
            throw new RuntimeException("La clé [{$key}] n'est pas une pile.");
        }

        if (! $this->hasIn($target, $key)) {
            return false;
        }

        $stack = $this->readFrom($target, $key, []);

        if ($value instanceof Closure) {
            foreach ($stack as $index => $item) {
                if ($value($item, $index)) {
                    return true;
                }
            }

            return false;
        }

        return in_array($value, $stack, $strict);
    }

    /**
     * Indique si une clé utilise la notation pointée.
     *
     * @param string $key Clé à inspecter.
     *
     * @return bool Vrai si la clé contient au moins un point, faux sinon.
     */
    private function hasDotNotation(string $key): bool
    {
        return str_contains($key, '.');
    }

    /**
     * Extrait uniquement les clés spécifiées en supportant la notation pointée.
     *
     * @param array<string, mixed> $source
     * @param list<string>|string  $keys
     *
     * @return array<string, mixed>
     */
    private function dotOnly(#[SensitiveParameter] array $source, #[SensitiveParameter] array|string $keys): array
    {
        $result = [];

        foreach ((array) $keys as $key) {
            if (! $this->hasIn($source, $key)) {
                continue;
            }

            $value = $this->readFrom($source, $key);

            if (! $this->hasDotNotation($key)) {
                $result[$key] = $value;
            } else {
                Arr::set($result, $key, $value);
            }
        }

        return $result;
    }

    /**
     * Écrit une ou plusieurs paires clé/valeur dans le tableau cible.
     *
     * Le cas scalaire est normalisé en tableau à une entrée pour ne conserver
     * qu'une seule boucle d'écriture, quelle que soit la forme de l'entrée.
     *
     * @param array<string, mixed>        $target Tableau cible (passé par référence).
     * @param array<string, mixed>|string $key    Clé unique ou tableau de paires clé/valeur.
     * @param mixed                       $value  Valeur à écrire (ignorée si $key est un tableau).
     */
    private function writeTo(#[SensitiveParameter] array &$target, #[SensitiveParameter] array|string $key, #[SensitiveParameter] mixed $value): void
    {
        // Normalisation : on itère toujours sur un tableau de paires clé/valeur.
        $pairs = is_string($key) ? [$key => $value] : $key;

        foreach ($pairs as $k => $v) {
            if (! $this->hasDotNotation($k)) {
                $target[$k] = $v;
            } else {
                Arr::set($target, $k, $v);
            }
        }
    }

    /**
     * Lit une valeur dans le tableau cible, avec valeur par défaut si absente.
     *
     * Le paramètre $default est entièrement géré ici : ne pas le repasser à
     * {@see Arr::get()} en aval, sous peine de double application.
     *
     * @param array<string, mixed> $target  Tableau source (passé par valeur : lecture seule).
     * @param string               $key     Clé à lire, éventuellement en notation pointée.
     * @param mixed                $default Valeur (ou closure) retournée si la clé est absente.
     *
     * @return mixed Valeur trouvée, ou $default.
     */
    private function readFrom(#[SensitiveParameter] array $target, #[SensitiveParameter] string $key, #[SensitiveParameter] mixed $default = null): mixed
    {
        if (! $this->hasIn($target, $key)) {
            return Helpers::value($default);
        }

        // Sortie rapide pour le cas courant : clé simple, pas de notation pointée.
        if (! $this->hasDotNotation($key)) {
            return $target[$key];
        }

        return Arr::get($target, $key);
    }

    /**
     * Vérifie l'existence d'une clé dans le tableau cible.
     *
     * @param array<string, mixed> $target Tableau source (lecture seule).
     * @param string               $key    Clé à vérifier, éventuellement en notation pointée.
     *
     * @return bool Vrai si la clé existe, faux sinon.
     */
    private function hasIn(#[SensitiveParameter] array $target, #[SensitiveParameter] string $key): bool
    {
        if (! $this->hasDotNotation($key)) {
            return array_key_exists($key, $target);
        }

        return Arr::has($target, $key);
    }

    /**
     * Supprime une ou plusieurs clés du tableau cible.
     *
     * Le transtypage `(array) $key` normalise les deux formes d'entrée en une
     * liste de clés à parcourir : on itère donc uniquement sur des valeurs.
     *
     * @param array<string, mixed> $target Tableau cible (passé par référence).
     * @param list<string>|string  $key    Clé unique ou liste de clés à supprimer.
     */
    private function removeFrom(#[SensitiveParameter] array &$target, #[SensitiveParameter] array|string $key): void
    {
        foreach ((array) $key as $k) {
            if (! $this->hasDotNotation($k)) {
                unset($target[$k]);

                continue;
            }

            Arr::forget($target, $k);
        }
    }
}
