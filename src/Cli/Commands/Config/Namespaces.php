<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Config;

use BlitzPHP\Cli\Console\Command;

/**
 * Répertorie les namespace dans Config\autoload.php avec le chemin d'accès du serveur complet.
 * Vous aide à vérifier que vous avez la configuration des namespaces correctement.
 */
class Namespaces extends Command
{
    protected string $group       = 'BlitzPHP';
    protected string $name        = 'namespaces';
    protected string $description = 'Vérifie que vos namespaces sont correctement configurés.';
    protected string $service     = 'Service de configuration';
    protected array $options      = [
        '-c|--config-only' => ['Afficher uniquement les namespaces de la config de BlitzPHP.'],
        '-r|--raw'         => ['Afficher chaînes brutes du chemin.'],
        '-m|--max-length'  => ['Spécifiez la longueur maximale des chaînes de chemin d\'accès à la sortie.', 60],
    ];

    public function handle()
    {
        $namespaces = true === (bool) $this->option('config-only', false)
            ? config('autoload.psr4')
            : service('autoloader')->getNamespace();

        $tbody = $this->buildTable(
            $namespaces,
            (bool) $this->option('raw'),
            (int) $this->option('max-length'),
        );

        $this->alert()->info('Namespaces disponible dans votre application');

        $this->table(['Namespace', 'Chemin', 'Trouvé?'], $tbody);

        return EXIT_SUCCESS;
    }

    /**
     * @param array<string, list<string>|string> $namespaces
     *
     * @return list<list<string>>
     */
    private function buildTable(array $namespaces, bool $raw, int $maxLength): array
    {
        $tbody = [];

        foreach ($namespaces as $namespace => $paths) {
            foreach ((array) $paths as $path) {
                $tbody[] = [
                    $namespace,
                    $this->truncate($raw ? $path : clean_path($path), $maxLength),
                    is_dir($path) ? 'Oui' : 'Manque',
                ];
            }
        }

        return $tbody;
    }

    private function truncate(string $string, int $max): string
    {
        if (mb_strlen($string) > $max) {
            return mb_substr($string, 0, $max - 3) . '...';
        }

        return $string;
    }
}
