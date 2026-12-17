<@php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

<?php if ($mode === 'browser'): ?>
use BlitzPHP\Spec\Browser\Browser;

<?php endif ?>
describe('<?= $describe ?>', function (): void {
<?php if ($mode === 'unit'): ?>
    it('fonctionne comme attendu', function (): void {
        expect(true)->toBe(true);
    });
<?php elseif ($mode === 'console'): ?>
    it('exécute la commande avec succès', function (): void {
        cli()
            ->call('about --no-header')
            ->assertSuccessful()
            ->assertOutputContains('BlitzPHP');
    });
<?php elseif ($mode === 'browser'): ?>
    it('affiche la page d\'accueil dans le navigateur', function (): void {
        browse(function (Browser $browser): void {
            $browser
                ->visit('/')
                ->assertSee('BlitzPHP');
        }, [
            'baseUrl' => env('app.baseURL', 'http://127.0.0.1:8085'),
        ]);
    });
<?php elseif ($mode === 'database'): ?>
    beforeEach(function (): void {
        $this->db = database()->useTransactions();
    });

    it('interagit correctement avec la base de données', function (): void {
        // $this->db->assertDatabaseHas('users', ['email' => 'alice@example.com']);
        expect($this->db)->toBeAnInstanceOf(\BlitzPHP\Spec\Database\DatabaseTester::class);
    });
<?php else: ?>
    it('retourne une réponse réussie', function (): void {
        http()
            ->get('/')
            ->assertOk();
    });
<?php endif ?>
<?php if (! empty($withEach)): ?>

    withEach([
        'premier cas'  => ['valeur-a', 'valeur-a'],
        'deuxième cas' => ['valeur-b', 'valeur-b'],
    ])->it('valide le jeu de données', function (string $input, string $expected): void {
        expect($input)->toBe($expected);
    });
<?php endif ?>
});
