<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Routes;

use BlitzPHP\Router\RouteCollection;

/**
 * Générez un exemple de chemin d'URI à partir de l'expression régulière de la clé de route.
 */
final class SampleURIGenerator
{
    /**
     * Espace réservé inséré dans un segment d'URI d'exemple lorsqu'aucun exemple ne peut être résolu.
     * L'URI obtenue ne correspond à aucune route, donc la commande ``klinge route:list``
     * signale ses middlewares comme ``<unknown>``.
     */
    public const UNKNOWN_SAMPLE = '::unknown::';

    private readonly RouteCollection $routes;
    private readonly PlaceholderSampleGenerator $sampleGenerator;
    
    private array $placeholderSamples;

    /**
     * Exemple de chemin URI pour l'espace réservé.
     *
     * @var array<string, string>
     */
    private array $samples = [
        'any'      => '123/abc',
        'segment'  => 'abc_123',
        'alphanum' => 'abc123',
        'num'      => '123',
        'alpha'    => 'abc',
        'hash'     => 'abc_123',
        'slug'     => 'abc-123',
    ];

    /**
     * Exemples résolus mémorisés, indexés par nom de placeholder.
     *
     * @var array<string, string>
     */
    private array $resolvedCache = [];

    public function __construct(?RouteCollection $routes = null, array $placeholder_samples = [])
    {
        $this->routes             = $routes ?? service('routes');
        $this->placeholderSamples = $placeholder_samples !== [] ? $placeholder_samples : config('routing.placeholder_samples', []);
        $this->sampleGenerator    = new PlaceholderSampleGenerator();
    }

    /**
     * @param string $routeKey clé de routage regex
     *
     * @return string exemple de chemin URI
     */
    public function get(string $routeKey): string
    {
        $sampleUri = $routeKey;

        if (str_contains($routeKey, '{locale}')) {
            $sampleUri = str_replace(
                '{locale}',
                config('app.locale'),
                $routeKey,
            );
        }

        foreach ($this->routes->getPlaceholders() as $placeholder => $regex) {
            $sample = $this->resolveSample($placeholder, $regex);

            $sampleUri = str_replace('(' . $regex . ')', $sample, $sampleUri);
        }

        // auto route
        return str_replace('[/...]', '/1/2/3/4/5', $sampleUri);
    }

    private function resolveSample(string $placeholder, string $regex): string
    {
        if (isset($this->resolvedCache[$placeholder])) {
            return $this->resolvedCache[$placeholder];
        }

        $sample = $this->matchingSample($this->placeholderSamples[$placeholder] ?? null, $regex)
            ?? $this->matchingSample($this->samples[$placeholder] ?? null, $regex)
            ?? $this->sampleGenerator->generate($regex)
            ?? self::UNKNOWN_SAMPLE;

        $this->resolvedCache[$placeholder] = $sample;

        return $sample;
    }

    /**
     * Retourne l'exemple fourni lorsqu'il est défini et correspond à l'expression régulière
     * du placeholder, sinon ``null`` afin de passer à la source suivante.
     * Protège à la fois les exemples configurés et prédéfinis, puisqu'un nom prédéfini
     * peut être redéfini avec une expression régulière différente via
     * ``RouteCollection::addPlaceholder()``.
     */
    private function matchingSample(?string $sample, string $regex): ?string
    {
        if ($sample === null) {
            return null;
        }

        return @preg_match('#^(?:' . $regex . ')$#', $sample) === 1 ? $sample : null;
    }
}
