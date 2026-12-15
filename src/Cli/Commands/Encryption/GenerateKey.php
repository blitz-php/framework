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
use BlitzPHP\Security\Encryption\Encryption;

/**
 * Genere une nouvelle cle d'encryption.
 */
class GenerateKey extends Command
{
    protected string $group       = 'Sécurité';
    protected string $name        = 'key:generate';
    protected string $description = 'Génère une nouvelle clé de chiffrement et la met dans le fichier `.env`.';
    protected string $service     = 'Service de chiffrement';
    protected array $options      = [
        '--force, -f' => ['Force l\'écrasement de clé existante dans le fichier `.env`.'],
        '--length'    => ['La longueur de la chaîne aléatoire qui doit être retournée en bytes.', 32],
        '--prefix'    => ['Prefix à ajouter à la clé encodée (doit être hex2bin ou base64).', 'hex2bin'],
        '--show'      => ['Indique qu\'on souhaite afficher la clé générée dans le terminal sans l\'écrire dans le fichier `.env`.'],
    ];

    /**
     * @var list<string>
     */
    private const VALID_PREFIXES = ['hex2bin', 'base64'];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $prefix = $this->option('prefix', 'hex2bin');

        if (! in_array($prefix, self::VALID_PREFIXES, true)) {
            $prefix = $this->choice('Veuillez utiliser un préfixe valide.', self::VALID_PREFIXES); // @codeCoverageIgnore
        }

        $length = $this->option('length', 32);

        if ((! is_int($length) && (! is_string($length) || ! ctype_digit($length))) || (int) $length < 1) {
            $this->writer->error('L\'option --length doit être un entier positif.', true);

            return EXIT_ERROR;
        }

        $this->task('Génération d\'une nouvelle clé de chiffrement');

        $encodedKey = $this->generateRandomKey($prefix, (int) $length);

        if ($this->option('show')) {
            $this->writer->warn($encodedKey, true);

            return EXIT_SUCCESS;
        }

        if (! $this->setNewEncryptionKey($encodedKey)) {
            $this->writer->error('Erreur dans la configuration d\'une nouvelle clé de chiffrement dans le fichier `.env`.', true);

            return EXIT_ERROR;
        }

        $this->badge()->success('Une nouvelle clé de chiffrement de l\'application a été définie avec succès.');

        return EXIT_SUCCESS;
    }

    /**
     * Genere une cle et l'encode.
     */
    protected function generateRandomKey(string $prefix, int $length): string
    {
        $key = Encryption::createKey($length);

        if ($prefix === 'hex2bin') {
            return 'hex2bin:' . bin2hex($key);
        }

        return 'base64:' . base64_encode($key);
    }

    /**
     * Definit la nouvelle cle d'encryption dans le fichier .env
     */
    protected function setNewEncryptionKey(string $key): bool
    {
        $currentKey = env('encryption.key', '');

        if ($currentKey !== '' && ! $this->confirmOverwrite()) {
            // Pas testable car require une entree au clavier
            return false; // @codeCoverageIgnore
        }

        return $this->writeNewEncryptionKeyToFile($key);
    }

    /**
     * Verifie si on doit ecraser la cle d'encryption existante.
     */
    protected function confirmOverwrite(): bool
    {
        return $this->option('force') || $this->confirm('Voulez-vous modifier la clé existante ?');
    }

    /**
     * Écrit la nouvelle clé de chiffrement dans le fichier `.env`.
     */
    protected function writeNewEncryptionKeyToFile(string $key): bool
    {
        $baseEnv = ROOTPATH . '.env.example';
        $envFile = rtrim($envPath = config('paths.env_directory', ROOTPATH), '/\\') . DS . '.env';

        if (! is_file($envFile)) {
            if (! is_file($baseEnv)) {
                $this->writer->warn('Le fichier `.env.example` livré par défaut et le fichier `.env` personnalisé sont manquants.');
                $this->eol()->write('Voici votre nouvelle clé à la place: ');
                $this->writer->warn($key, true);

                return false;
            }

            copy($baseEnv, $envFile);
        }

        if (! is_writable($envFile)) {
            $this->writer->warn('Le fichier `.env` n\'est pas accessible en écriture.');
            $this->eol()->write('Voici votre nouvelle clé à la place: ');
            $this->writer->warn($key, true);

            return false;
        }
        
        return (new DotEnv($envPath))->update(['encryption.key' => $key]);
    }
}
