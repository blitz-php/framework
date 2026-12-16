<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Validation;

use BlitzPHP\Contracts\Container\ContainerInterface;
use BlitzPHP\Exceptions\AuthorizationException;
use BlitzPHP\Exceptions\ValidationException;
use BlitzPHP\Http\Request;
use BlitzPHP\Traits\Support\ForwardsCalls;
use BlitzPHP\Utilities\Helpers;
use BlitzPHP\Validation\Rules\AbstractRule;
use Closure;
use Dimtrovich\Validation\ValidatedInput;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * @mixin ValidatedInput
 */
abstract class DataValidation
{
    use ForwardsCalls;

    /**
     * Source à utiliser pour avoir les données à valider.
     *
     * @example
     * 	`all` toutes les sources (GET, POST, COOKIE)
     *  `post` données issues de la soumission de formulaire ou d'API
     *  `get` données issues de la chaîne de requête
     *  `cookie` données issues des cookies
     * 	`post|get` données issues de $_POST et $_GET respectivement. Si on a la même clé dans plusieurs sources, seule la clé de la première source sera considérée
     */
    protected string $source = 'all';

    /**
     * Indique si le validateur doit s'arrêter dès la première erreur rencontrée.
     */
    protected bool $stopOnFirstFailure = false;

    /**
     * Paramètres supplémentaires transmis pour aider à la validation des données.
     *
     * Par exemple, on peut spécifier (au niveau du contrôleur ou via la route) l'ID à ignorer pour la règle `unique`.
     *
     * @var array<string,mixed>
     *
     * @internal N'est pas destiné à être utilisé ou modifié directement par le développeur
     */
    protected array $params = [];

    /**
     * Requête HTTP en cours de validation.
     */
    protected ?Request $request = null;

    /**
     * Instance de validation sous-jacente construite lors du traitement.
     */
    protected ?Validation $validation = null;

    /**
     * Conteneur des données validées (après transformation éventuelle).
     */
    protected ?ValidatedInput $validatedInput = null;

    /**
     * Règles de validation qui s'appliquent à la requête.
     *
     * @return array<string, AbstractRule|array|string>
     */
    abstract protected function rules(): array;

    /**
     * Détermine si l'utilisateur est autorisé à effectuer cette requête.
     */
    protected function authorize(): bool
    {
        return true;
    }

    /**
     * Gère une tentative d'autorisation échouée.
     *
     * @throws AuthorizationException
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException();
    }

    /**
     * Messages personnalisés pour les erreurs du validateur.
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [];
    }

    /**
     * Attributs personnalisés pour les erreurs du validateur.
     *
     * @return array<string, string>
     */
    protected function attributes(): array
    {
        return [];
    }

    /**
     * Extrait les données à valider à partir de la requête.
     *
     * @return array<string, mixed>
     */
    protected function data(Request $request): array
    {
        if ($this->source === 'all') {
            return $request->all();
        }

        $sources = explode('|', $this->source);
        $data    = [];

        foreach ($sources as $source) {
            $data += match ($source) {
                'post'   => $request->post(),
                'get'    => $request->query(),
                'cookie' => $request->cookie(),
                default  => [],
            };
        }

        return $data;
    }

    /**
     * Prépare et normalise les données avant l'exécution des règles de validation.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function prepareForValidation(array $data): array
    {
        return $data;
    }

    /**
     * Exécute des vérifications complémentaires après la validation des règles de base.
     */
    protected function after(Validation $validation): void
    {
    }

    /**
     * Transforme ou enrichit les données une fois la validation réussie.
     *
     * @param array<string, mixed> $validated
     *
     * @return array<string, mixed>
     */
    protected function passedValidation(array $validated): array
    {
        return $validated;
    }

    /**
     * Gère une tentative de validation échouée.
     *
     * @throws ValidationException
     */
    protected function failedValidation(Validation $validation): void
    {
        throw new ValidationException('', $validation);
    }

    /**
     * Prépare l'instance de validation après vérification de l'autorisation.
     *
     * @internal
     *
     * @param array<int|string, mixed> $params Paramètres supplémentaires transmis pour aider à la validation des données
     *
     * @throws AuthorizationException
     */
    public function process(Request $request, array $params = []): Validation
    {
        $this->request        = $request;
        $this->params         = $params;
        $this->validatedInput = null;

        if (! $this->authorize()) {
            $this->failedAuthorization();
        }

        $data = $this->prepareForValidation($this->data($request));

        $validation = new Validation();

        $validation->data($data)
            ->rules($this->rules())
            ->messages($this->messages())
            ->alias($this->attributes())
            ->stopOnFirstFailure($this->stopOnFirstFailure)
            ->after(fn (Validation $validator) => $this->after($validator))
            ->transform(fn (array $validated): array => $this->passedValidation($validated))
            ->onFail(fn (Validation $validator) => $this->failedValidation($validator));

        return $this->validation = $validation;
    }

    /**
     * Autorise, exécute et valide la requête puis retourne l'instance résolue.
     *
     * Utilisé notamment lors de l'injection automatique d'une classe DataValidation dans un contrôleur.
     *
     * @param array<int|string, mixed> $params
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function validateResolved(Request $request, array $params = []): static
    {
        $this->process($request, $params);
        $this->validatedInput = $this->validation->safe();

        return $this;
    }

    /**
     * Retourne l'ensemble des données validées (transformées) ou une clé précise.
     */
    public function validated(?string $key = null, mixed $default = null): mixed
    {
        $data = $this->ensureValidatedInput()->all();

        if ($key === null) {
            return $data;
        }

        return Helpers::dataGet($data, $key, $default);
    }

    /**
     * Retourne un conteneur ValidatedInput ou un sous-ensemble des clés demandées.
     *
     * @param list<string>|null $keys
     */
    public function safe(?array $keys = null): array|ValidatedInput
    {
        $input = $this->ensureValidatedInput();

        return is_array($keys) ? $input->only($keys) : $input;
    }

    /**
     * Récupère une entrée brute depuis la requête associée.
     */
    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($this->request === null) {
            return $key === null ? [] : $default;
        }

        if ($key === null) {
            return $this->request->all();
        }

        return $this->request->input($key, $default);
    }

    /**
     * Retourne la requête HTTP associée à cette validation.
     */
    public function request(): ?Request
    {
        return $this->request;
    }

    /**
     * Retourne l'instance Validation sous-jacente.
     */
    public function validator(): ?Validation
    {
        return $this->validation;
    }

    /**
     * Récupère un paramètre supplémentaire (ex. paramètre de route ou argument transmis).
     */
    public function param(int|string $name, mixed $default = null): mixed
    {
        return $this->params[$name] ?? $default;
    }

    /**
     * Résout et valide automatiquement les paramètres typés DataValidation d'un contrôleur ou d'une closure.
     *
     * @param array{0: class-string|object, 1: string}|callable $callable
     * @param array<int|string, mixed>                          $params
     *
     * @return array<int|string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function resolveCallableParameters(array|callable $callable, array $params, Request $request, ContainerInterface $container): array
    {
        $reflection = self::reflectCallable($callable);
        $parameters = $reflection->getParameters();

        $hasDataValidation = false;

        foreach ($parameters as $parameter) {
            if (self::extractDataValidationClass($parameter) !== null) {
                $hasDataValidation = true;

                break;
            }
        }

        if (! $hasDataValidation) {
            return $params;
        }

        $positionalValues = [];
        $namedParams      = [];

        foreach ($params as $key => $value) {
            if (is_int($key)) {
                $positionalValues[] = $value;
            } else {
                $namedParams[$key] = $value;
            }
        }

        $resolved         = $namedParams;
        $validationParams = $params;
        $positionalIndex  = 0;

        // Passe 1 : associer les arguments positionnels (route) aux paramètres scalaires/non-injectés
        foreach ($parameters as $parameter) {
            $name = $parameter->getName();

            if ($parameter->isVariadic()) {
                while (array_key_exists($positionalIndex, $positionalValues)) {
                    $resolved[] = $positionalValues[$positionalIndex++];
                }

                continue;
            }

            if (self::extractDataValidationClass($parameter) !== null) {
                continue;
            }

            if (self::isResolvableClassParameter($parameter) && ! array_key_exists($name, $namedParams)) {
                continue;
            }

            if (! array_key_exists($name, $namedParams) && array_key_exists($positionalIndex, $positionalValues)) {
                $value                   = $positionalValues[$positionalIndex++];
                $resolved[$name]         = $value;
                $validationParams[$name] = $value;
            }
        }

        // Passe 2 : instancier, autoriser et valider les paramètres DataValidation
        foreach ($parameters as $parameter) {
            $validationClass = self::extractDataValidationClass($parameter);

            if ($validationClass === null) {
                continue;
            }

            $name = $parameter->getName();

            if (isset($resolved[$name]) && $resolved[$name] instanceof $validationClass) {
                continue;
            }

            /** @var self $instance */
            $instance = $container->make($validationClass);
            $instance->validateResolved($request, $validationParams);

            $resolved[$name] = $instance;
        }

        return $resolved;
    }

    /**
     * Getter magique pour accéder aux données validées puis aux paramètres supplémentaires.
     *
     * @param mixed $name
     */
    public function __get($name): mixed
    {
        if (is_string($name) && $this->validatedInput !== null && $this->validatedInput->has($name)) {
            return $this->validatedInput->__get($name);
        }

        return $this->params[$name] ?? null;
    }

    /**
     * Vérifie l'existence d'une donnée validée ou d'un paramètre supplémentaire.
     */
    public function __isset(string $name): bool
    {
        if ($this->validatedInput !== null && $this->validatedInput->has($name)) {
            return true;
        }

        return isset($this->params[$name]);
    }

    /**
     * Transfère les appels de méthodes inconnues vers le conteneur ValidatedInput.
     */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->forwardCallTo($this->ensureValidatedInput(), $method, $parameters);
    }

    /**
     * Garantit que le conteneur de données validées est initialisé.
     */
    protected function ensureValidatedInput(): ValidatedInput
    {
        if ($this->validatedInput !== null) {
            return $this->validatedInput;
        }

        if ($this->validation !== null) {
            return $this->validatedInput = $this->validation->safe();
        }

        return new ValidatedInput([]);
    }

    /**
     * Retourne la réflexion d'un callable ou d'une paire [contrôleur, méthode].
     *
     * @param array{0: class-string|object, 1: string}|callable $callable
     */
    private static function reflectCallable(array|callable $callable): ReflectionFunctionAbstract
    {
        if (is_array($callable)) {
            return new ReflectionMethod($callable[0], $callable[1]);
        }

        if (is_object($callable) && ! ($callable instanceof Closure) && method_exists($callable, '__invoke')) {
            return new ReflectionMethod($callable, '__invoke');
        }

        return new ReflectionFunction($callable);
    }

    /**
     * Retourne le nom de classe DataValidation du paramètre si applicable.
     *
     * @return class-string<self>|null
     */
    private static function extractDataValidationClass(ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $name = $type->getName();

        if (class_exists($name) && is_subclass_of($name, self::class)) {
            return $name;
        }

        return null;
    }

    /**
     * Détermine si un paramètre correspond à une classe/interface injectable par le conteneur.
     */
    private static function isResolvableClassParameter(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return false;
        }

        $name = $type->getName();

        if (enum_exists($name)) {
            return false;
        }

        return class_exists($name) || interface_exists($name);
    }
}
