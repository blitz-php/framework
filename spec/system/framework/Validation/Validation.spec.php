<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Container\Container;
use BlitzPHP\Exceptions\AuthorizationException;
use BlitzPHP\Exceptions\ValidationException;
use BlitzPHP\Http\Request;
use BlitzPHP\Validation\DataValidation;
use BlitzPHP\Validation\ErrorBag;
use BlitzPHP\Validation\Validation;
use BlitzPHP\Validation\Validator;

use function Kahlan\expect;

class SpecUserValidation extends DataValidation
{
    protected string $source = 'post|get';

    protected function rules(): array
    {
        return [
            'name'  => 'required|min:2',
            'email' => 'required|email',
        ];
    }

    protected function messages(): array
    {
        return ['name:required' => 'Nom requis'];
    }

    protected function attributes(): array
    {
        return ['name' => 'nom complet'];
    }

    protected function prepareForValidation(array $data): array
    {
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }

    protected function passedValidation(array $validated): array
    {
        $validated['normalized'] = true;

        return $validated;
    }
}

class SpecForbiddenValidation extends DataValidation
{
    protected function rules(): array
    {
        return ['x' => 'required'];
    }

    protected function authorize(): bool
    {
        return false;
    }
}

describe('Validation / Validation & DataValidation', function (): void {
    describe('Validation & ErrorBag', function (): void {
        it('Valide les données valides via Validation et Validator::validate()', function (): void {
            $validation = (new Validation())
                ->data(['name' => 'Alice', 'email' => 'alice@example.com'])
                ->rules(['name' => 'required', 'email' => 'required|email'])
                ->alias('name', 'nom')
                ->messages(['name:required' => 'Requis'])
                ->message('email:email', 'Email invalide')
                ->translations(['required' => ':attribute requis'])
                ->translation('email', ':attribute invalide');

            expect($validation->getData())->toBe(['name' => 'Alice', 'email' => 'alice@example.com']);
            expect($validation->passes())->toBe(true);
            expect($validation->passes())->toBe(true); // cache hasRun
            expect($validation->errors())->toBeAnInstanceOf(ErrorBag::class);
            expect($validation->errors()->empty())->toBe(true);

            $validated = Validator::validate(
                ['title' => 'Hello'],
                ['title' => 'required'],
            );
            expect($validated)->toBe(['title' => 'Hello']);
        });

        it('Gère after(), transform(), addError(), onFail() et stopOnFirstFailure()', function (): void {
            $failedCalled = false;
            $validation   = (new Validation())
                ->data(['name' => 'Bob'])
                ->rules(['name' => 'required'])
                ->after(static function (Validation $v): void {
                    $v->addError('name', 'Erreur custom');
                })
                ->onFail(static function () use (&$failedCalled): void {
                    $failedCalled = true;
                });

            expect($validation->passes())->toBe(false);
            expect($validation->errors()->empty())->toBe(false);
            expect(fn () => $validation->validate())->toThrow(new ValidationException('', $validation));
            expect($failedCalled)->toBe(true);

            $transformed = (new Validation())
                ->data(['name' => 'alice'])
                ->rules(['name' => 'required'])
                ->transform(static fn (array $d): array => ['name' => strtoupper($d['name'])])
                ->validated();
            expect($transformed)->toBe(['name' => 'ALICE']);

            $stopped = (new Validation())
                ->data(['a' => '', 'b' => ''])
                ->rules(['a' => 'required', 'b' => 'required'])
                ->stopOnFirstFailure();
            expect($stopped->passes())->toBe(false);
            expect(count($stopped->errors()->all()))->toBe(1);

            $unrun = new Validation();
            expect(fn () => $unrun->addError('x', 'msg'))->toThrow(new RuntimeException());
        });
    });

    describe('DataValidation', function (): void {
        it('Prépare, valide, transforme et expose les données validées', function (): void {
            $request = (new Request())->withParsedBody([
                'name'  => '  Alice  ',
                'email' => 'alice@example.com',
            ]);

            $dv = (new SpecUserValidation())->validateResolved($request, ['id' => 7]);

            expect($dv->validated())->toBe([
                'name'       => 'Alice',
                'email'      => 'alice@example.com',
                'normalized' => true,
            ]);
            expect($dv->validated('name'))->toBe('Alice');
            expect($dv->validated('missing', 'def'))->toBe('def');
            expect($dv->safe(['email']))->toBe(['email' => 'alice@example.com']);
            expect($dv->input('name'))->toBe('  Alice  ');
            expect($dv->request())->toBe($request);
            expect($dv->validator())->toBeAnInstanceOf(Validation::class);
            expect($dv->param('id'))->toBe(7);
            expect($dv->name)->toBe('Alice');
            expect(isset($dv->name))->toBe(true);
            expect(isset($dv->id))->toBe(true);
        });

        it('Lève AuthorizationException si authorize() retourne false', function (): void {
            $dv = new SpecForbiddenValidation();
            expect(fn () => $dv->process(new Request()))->toThrow(new AuthorizationException());
        });

        it('Lève ValidationException si les règles échouent', function (): void {
            $request = (new Request())->withParsedBody(['name' => 'A', 'email' => 'bad']);
            $dv      = new SpecUserValidation();
            expect(fn () => $dv->validateResolved($request))->toThrow(new ValidationException(''));
        });

        it('Résout les paramètres DataValidation sur un callable', function (): void {
            $request = (new Request())->withParsedBody([
                'name'  => 'Bob',
                'email' => 'bob@example.com',
            ]);

            $cb = static fn (int $id, SpecUserValidation $data): array => [$id, $data->validated('name')];

            $resolved = DataValidation::resolveCallableParameters($cb, [12], $request, service('container'));

            expect($resolved['id'])->toBe(12);
            expect($resolved['data'])->toBeAnInstanceOf(SpecUserValidation::class);
            expect($resolved['data']->validated('name'))->toBe('Bob');

            $simple = static fn (int $id): int => $id;
            expect(DataValidation::resolveCallableParameters($simple, [5], $request, service('container')))->toBe([5]);
        });
    });
});
