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

use BlitzPHP\Contracts\Autoloader\LocatorInterface;
use BlitzPHP\Exceptions\ValidationException;
use BlitzPHP\Validation\Rules\AbstractRule;
use Closure;
use Dimtrovich\Validation\Validation as BaseValidation;
use Rakit\Validation\Attribute;
use Rakit\Validation\Rules\Interfaces\BeforeValidate;
use Rakit\Validation\Rules\Interfaces\ModifyValue;
use Rakit\Validation\Validation as RakitValidation;
use RuntimeException;

class Validation extends BaseValidation
{
    /**
     * {@inheritDoc}
     */
    protected string $exception = ValidationException::class;

    /**
     * Données brutes à valider.
     *
     * @var array<string, mixed>
     */
    protected array $inputData = [];

    /**
     * Instance sous-jacente de validation Rakit.
     */
    protected ?RakitValidation $rakitValidation = null;

    /**
     * Indique si la validation doit s'arrêter dès le premier échec rencontré.
     */
    protected bool $stopOnFirstFailure = false;

    /**
     * Indique si la validation a déjà été exécutée pour l'état courant.
     */
    protected bool $hasRun = false;

    /**
     * Cache des données validées après transformation.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $transformedData = null;

    /**
     * Callbacks exécutés après la validation des règles de base.
     *
     * @var list<Closure(self): void>
     */
    protected array $afterCallbacks = [];

    /**
     * Transformateurs appliqués aux données après une validation réussie.
     *
     * @var list<Closure(array<string, mixed>): array<string, mixed>>
     */
    protected array $transformers = [];

    /**
     * Callback personnalisé exécuté en cas d'échec lors de l'appel à validate()/validated().
     *
     * @var (Closure(self): void)|null
     */
    protected ?Closure $failCallback = null;

    public function __construct()
    {
        parent::__construct(config('app.locale'));

        $this->discoverRules();
    }

    /**
     * Définit les données à valider.
     */
    public function data(array $data): self
    {
        $this->inputData = $data;
        $this->resetValidationState();

        return parent::data($data);
    }

    /**
     * Retourne les données brutes actuellement configurées pour la validation.
     *
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->inputData;
    }

    /**
     * Définit si la validation doit s'arrêter dès la première erreur rencontrée.
     */
    public function stopOnFirstFailure(bool $stop = true): self
    {
        $this->stopOnFirstFailure = $stop;
        $this->resetValidationState();

        return $this;
    }

    /**
     * Enregistre un ou plusieurs callbacks exécutés après les règles de validation.
     *
     * @param callable|list<callable> $callback
     */
    public function after(array|callable $callback): self
    {
        $callbacks = is_array($callback) && ! is_callable($callback) ? $callback : [$callback];

        foreach ($callbacks as $item) {
            if (is_callable($item)) {
                $this->afterCallbacks[] = $item instanceof Closure ? $item : Closure::fromCallable($item);
            }
        }

        $this->resetValidationState();

        return $this;
    }

    /**
     * Enregistre un transformateur appliqué aux données validées après réussite.
     *
     * @param Closure(array<string, mixed>): array<string, mixed> $transformer
     */
    public function transform(Closure $transformer): self
    {
        $this->transformers[]  = $transformer;
        $this->transformedData = null;

        return $this;
    }

    /**
     * Enregistre un callback appelé en cas d'échec lors de validate() / validated().
     *
     * @param Closure(self): void $callback
     */
    public function onFail(Closure $callback): self
    {
        $this->failCallback = $callback;

        return $this;
    }

    /**
     * Ajoute manuellement une erreur sur un champ (utile dans un hook after()).
     */
    public function addError(string $key, string $message, string $rule = 'custom'): self
    {
        if ($this->rakitValidation === null) {
            throw new RuntimeException("La validation doit être exécutée avant d'ajouter des erreurs personnalisées.");
        }

        $this->rakitValidation->errors->add($key, $rule, $message);
        $this->transformedData = null;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function alias(array|string $key, string $value = ''): self
    {
        $this->resetValidationState();

        return parent::alias($key, $value);
    }

    /**
     * {@inheritDoc}
     */
    public function rules(array $rules): self
    {
        $this->resetValidationState();

        return parent::rules($rules);
    }

    /**
     * {@inheritDoc}
     */
    public function rule(string $key, mixed $rule): self
    {
        $this->resetValidationState();

        return parent::rule($key, $rule);
    }

    /**
     * {@inheritDoc}
     */
    public function messages(array $messages): self
    {
        $this->resetValidationState();

        return parent::messages($messages);
    }

    /**
     * {@inheritDoc}
     */
    public function message(string $key, string $message): self
    {
        $this->resetValidationState();

        return parent::message($key, $message);
    }

    /**
     * {@inheritDoc}
     */
    public function translations(array $translations): self
    {
        $this->resetValidationState();

        return parent::translations($translations);
    }

    /**
     * {@inheritDoc}
     */
    public function translation(string $key, string $value): self
    {
        $this->resetValidationState();

        return parent::translation($key, $value);
    }

    /**
     * {@inheritDoc}
     */
    public function passes(): bool
    {
        if ($this->hasRun && $this->rakitValidation !== null) {
            return $this->rakitValidation->passes();
        }

        $this->rakitValidation = $this->createRakitValidation();
        $this->rakitValidation->setMessages($this->translations);
        $this->rakitValidation->setTranslations($this->translations);
        $this->rakitValidation->setAliases($this->aliases);
        $this->rakitValidation->validate();

        $this->setValidation($this->rakitValidation);
        $this->hasRun          = true;
        $this->transformedData = null;

        if (! ($this->stopOnFirstFailure && $this->rakitValidation->fails())) {
            foreach ($this->afterCallbacks as $callback) {
                $callback($this);

                if ($this->stopOnFirstFailure && $this->rakitValidation->fails()) {
                    break;
                }
            }
        }

        return $this->rakitValidation->passes();
    }

    /**
     * {@inheritDoc}
     *
     * @throws ValidationException
     */
    public function validate(): array
    {
        return $this->validated();
    }

    /**
     * {@inheritDoc}
     *
     * @throws ValidationException
     */
    public function validated(): array
    {
        if (! $this->hasRun) {
            $this->passes();
        }

        if ($this->rakitValidation === null || $this->rakitValidation->fails()) {
            if ($this->failCallback !== null) {
                ($this->failCallback)($this);
            }

            throw new ValidationException('', $this);
        }

        if ($this->transformedData !== null) {
            return $this->transformedData;
        }

        $validated = $this->rakitValidation->getValidatedData();

        foreach ($this->transformers as $transformer) {
            $validated = $transformer($validated);
        }

        return $this->transformedData = $validated;
    }

    /**
     * {@inheritDoc}
     */
    public function errors(): ErrorBag
    {
        return ErrorBag::fromBase(parent::errors());
    }

    /**
     * {@inheritDoc}
     *
     * @param list<AbstractRule> $rules
     */
    protected function registerRules(array $rules): void
    {
        $container = service('container');

        foreach ($rules as $key => $value) {
            if (is_int($key)) {
                $name = $value::name();
                $rule = $value;
            } else {
                $name = $value;
                $rule = $key;
            }

            $this->addValidator($name, $container->get($rule));
        }
    }

    /**
     * Définit les fichiers qui pourront être considérés comme règles de validation.
     *
     * @return list<string> Chemins absolus des fichiers
     */
    protected function files(LocatorInterface $locator): array
    {
        $files = array_merge(
            $locator->listFiles('Rules/'), // Règles de l'application ou des fournisseurs
            $locator->listFiles('Validation/Rules/'), // Règles internes du framework
        );

        return array_unique($files);
    }

    /**
     * Réinitialise l'état d'exécution lorsque la configuration change.
     */
    protected function resetValidationState(): void
    {
        $this->hasRun          = false;
        $this->transformedData = null;
    }

    /**
     * Construit l'instance RakitValidation (avec ou sans arrêt au premier échec).
     */
    protected function createRakitValidation(): RakitValidation
    {
        if (! $this->stopOnFirstFailure) {
            return $this->validator->make($this->inputData, $this->rules, $this->messages);
        }

        $messages   = array_merge($this->validator->getMessages(), $this->messages);
        $validation = new class ($this->validator, $this->inputData, $this->rules, $messages) extends RakitValidation {
            /**
             * Exécute la validation en s'arrêtant dès le premier attribut invalide.
             */
            public function validate(array $inputs = [])
            {
                $this->errors = new \Rakit\Validation\ErrorBag();
                $this->inputs = array_merge($this->inputs, $this->resolveInputAttributes($inputs));

                foreach ($this->attributes as $attribute) {
                    foreach ($attribute->getRules() as $rule) {
                        if ($rule instanceof BeforeValidate) {
                            $rule->beforeValidate();
                        }
                    }
                }

                foreach ($this->attributes as $attribute) {
                    $this->validateAttribute($attribute);

                    if ($this->fails()) {
                        break;
                    }
                }
            }

            /**
             * Valide un attribut en s'arrêtant dès la première règle en échec.
             */
            protected function validateAttribute(Attribute $attribute)
            {
                if ($this->isArrayAttribute($attribute)) {
                    foreach ($this->parseArrayAttribute($attribute) as $attr) {
                        $this->validateAttribute($attr);

                        if ($this->fails()) {
                            break;
                        }
                    }

                    return;
                }

                $attributeKey = $attribute->getKey();
                $rules        = $attribute->getRules();
                $value        = $this->getValue($attributeKey);
                $isEmptyValue = $this->isEmptyValue($value);

                if ($attribute->hasRule('nullable') && $isEmptyValue) {
                    $rules = [];
                }

                $isValid = true;

                foreach ($rules as $ruleValidator) {
                    $ruleValidator->setAttribute($attribute);

                    if ($ruleValidator instanceof ModifyValue) {
                        $value        = $ruleValidator->modifyValue($value);
                        $isEmptyValue = $this->isEmptyValue($value);
                    }

                    $valid = $ruleValidator->check($value);

                    if ($isEmptyValue && $this->ruleIsOptional($attribute, $ruleValidator)) {
                        continue;
                    }

                    if (! $valid) {
                        $isValid = false;
                        $this->addError($attribute, $value, $ruleValidator);

                        break;
                    }
                }

                if ($isValid) {
                    $this->setValidData($attribute, $value);
                } else {
                    $this->setInvalidData($attribute, $value);
                }
            }
        };

        $validation->setTranslations($this->validator->getTranslations());

        return $validation;
    }

    /**
     * Recherche toutes les règles de validation dans le framework et dans le code de l'utilisateur
     * et collecte leurs instances pour fonctionner avec elles.
     */
    private function discoverRules(): void
    {
        $files = $this->files($locator = service('locator'));
        $rules = [];

        foreach ($files as $file) {
            $className = $locator->getClassname($file);

            if ($className !== '' && class_exists($className) && is_subclass_of($className, AbstractRule::class)) {
                $rules[] = $className;
            }
        }

        $this->registerRules($rules);
    }
}
