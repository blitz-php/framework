<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Encryption;

use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Loader\DotEnv;

/**
 * Effectue une rotation de la clé de chiffrement en déplaçant la clé actuelle vers `previousKeys`.
 */
class RotateKey extends Command
{
    /**
     * @var list<string>
     */
    private const VALID_PREFIXES = ['hex2bin', 'base64'];

    protected string $group       = 'Sécurité';
    protected string $name        = 'key:rotate';
    protected string $description = 'Effectue une rotation de la clé de chiffrement en déplaçant la clé actuelle vers `encryption.previousKeys` dans le fichier `.env`.';
    protected string $service     = 'Service de chiffrement';
    protected array $options      = [
        '--force, -f' => ['Ignorer la confirmation de rotation de la clé.'],
        '--length'    => ['La longueur de la chaîne aléatoire de la nouvelle clé, en octets.', 32],
        '--prefix'    => ['Préfixe de la nouvelle clé (doit être hex2bin ou base64).', 'hex2bin'],
        '--keep'      => ['Nombre maximal d\'anciennes clés à conserver. Les plus anciennes sont supprimées. 0 signifie illimité.', 0],
    ];

    public function handle()
    {
        $prefix = $this->option('prefix', 'hex2bin');

        if (! in_array($prefix, self::VALID_PREFIXES, true)) {
            $prefix = $this->choice('Veuillez utiliser un préfixe valide.', self::VALID_PREFIXES); // @codeCoverageIgnore
        }

        if (! in_array($prefix, self::VALID_PREFIXES, true)) {
            $this->error(sprintf('Préfixe invalide "%s". Utilisez "hex2bin" ou "base64".', $prefix));

            return EXIT_ERROR;
        }

        $currentKey = env('encryption.key', '');

        if ($currentKey === '') {
            $this->error('Aucune clé `encryption.key` existante à faire tourner. Exécutez d\'abord `klinge key:generate`.');

            return EXIT_ERROR;
        }

        if (! $this->confirmOverwrite()) {
            $this->error('Rotation de la clé annulée : passez `--force` pour effectuer la rotation en mode non interactif.');

            return EXIT_ERROR;
        }

        $keep = $this->option('keep', '0');

        if ((! is_int($keep) && (! is_string($keep) || ! ctype_digit($keep))) || (int) $keep < 0) {
            $this->error('L\'option `--keep` doit être un entier positif ou nul.');

            return EXIT_ERROR;
        }

        $length = $this->option('length', '32');

        if ((! is_int($length) && (! is_string($length) || ! ctype_digit($length))) || (int) $length < 1) {
            $this->error('L\'option `--length` doit être un entier strictement positif.');

            return EXIT_ERROR;
        }

        $previousKeys = $this->mergePreviousKeys($currentKey, $this->parsePreviousKeys(), (int) $keep);

        // Écrire d'abord previousKeys. Si l'appel suivant à `key:generate` échoue,
        // le pire cas reste un fichier `.env` toujours déchiffrable (l'ancienne clé est conservée sur le disque).
        $envFile = rtrim($envPath = config('paths.env_directory', ROOTPATH), '/\\') . DS . '.env';

        if (! is_file($envFile)) {
            $this->error(sprintf('Rotation impossible : fichier `.env` introuvable à %s.', clean_path($envFile)));

            return EXIT_ERROR;
        }

        if (! is_writable($envFile)) {
            $this->error(sprintf('Rotation impossible : le fichier `.env` à %s n\'est pas accessible en écriture.', clean_path($envFile)));

            return EXIT_ERROR;
        }

        if (! $this->writePreviousKeys($previousKeys, $envPath)) {
            // @codeCoverageIgnoreStart
            $this->error(sprintf('Échec lors de l\'écriture de `encryption.previousKeys` dans %s.', clean_path($envFile)));

            return EXIT_ERROR;
            // @codeCoverageIgnoreEnd
        }

        putenv('encryption.key');
        unset($_ENV['encryption.key'], $_SERVER['encryption.key']);

        $exitCode = $this->app->callSilent('key:generate', options: [
            'force'  => true,
            'prefix' => $prefix,
            'length' => (int) $length,
        ]);

        if ($exitCode !== EXIT_SUCCESS) {
            return $exitCode; // @codeCoverageIgnore
        }

        $count = count($previousKeys);

        $this->ok(sprintf(
            'Clé de chiffrement renouvelée. %d %s conservée(s) pour le déchiffrement rétroactif.',
            $count,
            $count === 1 ? 'clé précédente' : 'clés précédentes',
        ));
        $this->warn('Ré-enchiffrez les données existantes avec la nouvelle clé dès que possible.');

        return EXIT_SUCCESS;
    }

    /**
     * Vérifie si l'on doit écraser la clé de chiffrement existante.
     */
    protected function confirmOverwrite(): bool
    {
        return $this->option('force') || $this->confirm('Voulez-vous modifier la clé existante ?');
    }

    /**
     * Lit la valeur existante de `encryption.previousKeys` depuis l'environnement
     * sous forme de liste séparée par des virgules, en ignorant les entrées vides.
     *
     * @return list<string>
     */
    private function parsePreviousKeys(): array
    {
        $raw = env('encryption.previousKeys', '');

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $raw)),
            static fn (string $v): bool => $v !== '',
        ));
    }

    /**
     * Ajoute l'ancienne clé en tête, déduplique tout en conservant l'ordre du plus récent
     * au plus ancien, et limite optionnellement la longueur de la liste.
     *
     * @param list<string> $existing
     *
     * @return list<string>
     */
    private function mergePreviousKeys(string $currentKey, array $existing, int $keep): array
    {
        $merged = [$currentKey, ...$existing];
        $seen   = [];
        $result = [];

        foreach ($merged as $key) {
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[]   = $key;
        }

        if ($keep > 0) {
            return array_slice($result, 0, $keep);
        }

        return $result;
    }

    /**
     * Remplace ou insère la ligne `encryption.previousKeys` dans le fichier `.env`.
     * L'appelant doit s'assurer que `$envFile` existe et est accessible en écriture ;
     * `key:generate` gère la ligne `encryption.key`.
     *
     * @param list<string> $previousKeys
     */
    private function writePreviousKeys(array $previousKeys, string $envPath): bool
    {
        return (new DotEnv($envPath))->update(['encryption.previousKeys' => implode(',', $previousKeys)], false);
    }
}
