<?php

declare(strict_types=1);

namespace BlitzPHP\Context;

use BlitzPHP\Utilities\Iterable\Arr;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Stocke et expose le contexte d'exécution courant (requestId, user, route, etc.).
 *
 * Les données sont réparties en deux compartiments :
 *  - `$data`       : données publiques, incluses dans les logs ;
 *  - `$hiddenData` : données sensibles, exclues des logs et de la sérialisation.
 *
 * Les clés supportent la notation pointée (`foo.bar.baz`) pour accéder aux
 * tableaux imbriqués, de manière uniforme en lecture comme en écriture.
 *
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Context\Context</a>
 */
final class Context
{
    /**
     * Données publiques du contexte, incluses dans les logs.
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * Données sensibles du contexte, exclues des logs et de la sérialisation.
     *
     * @var array<string, mixed>
     */
    private array $hiddenData = [];

    /**
     * Définit une paire clé/valeur dans le contexte public.
     *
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
     * Récupère une valeur du contexte public, ou retourne la valeur par défaut si absente.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur retournée si la clé n'existe pas.
     *
     * @return mixed Valeur associée à la clé, ou $default si absente.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->readFrom($this->data, $key, $default);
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
    public function getOnly(array|string $keys): array
    {
        return $this->dotOnly($this->data, $keys);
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
    public function getExcept(array|string $keys): array
    {
        return Arr::except($this->data, $keys);
    }

    /**
     * Retourne l'intégralité des données publiques du contexte.
     *
     * @return array<string, mixed> Toutes les paires clé/valeur publiques.
     */
    public function getAll(): array
    {
        return $this->data;
    }

    /**
     * Récupère une valeur du contexte caché, ou retourne la valeur par défaut si absente.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key     Clé identifiant la donnée.
     * @param mixed  $default Valeur retournée si la clé n'existe pas.
     *
     * @return mixed Valeur associée à la clé, ou $default si absente.
     */
    public function getHidden(#[SensitiveParameter] string $key, #[SensitiveParameter] mixed $default = null): mixed
    {
        return $this->readFrom($this->hiddenData, $key, $default);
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
    public function getOnlyHidden(#[SensitiveParameter] array|string $keys): array
    {
        return $this->dotOnly($this->hiddenData, $keys);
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
    public function getExceptHidden(#[SensitiveParameter] array|string $keys): array
    {
        return Arr::except($this->hiddenData, $keys);
    }

    /**
     * Retourne l'intégralité des données cachées du contexte.
     *
     * @return array<string, mixed> Toutes les paires clé/valeur cachées.
     */
    public function getAllHidden(): array
    {
        return $this->hiddenData;
    }

    /**
     * Vérifie l'existence d'une clé dans le contexte public.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key Clé à vérifier.
     *
     * @return bool Vrai si la clé existe, faux sinon.
     */
    public function has(string $key): bool
    {
        return $this->hasIn($this->data, $key);
    }

    /**
     * Vérifie l'existence d'une clé dans le contexte caché.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param string $key Clé à vérifier.
     *
     * @return bool Vrai si la clé existe, faux sinon.
     */
    public function hasHidden(string $key): bool
    {
        return $this->hasIn($this->hiddenData, $key);
    }

    /**
     * Supprime une ou plusieurs clés du contexte public.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function remove(array|string $key): self
    {
        $this->removeFrom($this->data, $key);

        return $this;
    }

    /**
     * Supprime une ou plusieurs clés du contexte caché.
     *
     * Supporte la notation pointée pour les tableaux imbriqués.
     *
     * @param list<string>|string $key Clé(s) à supprimer.
     */
    public function removeHidden(#[SensitiveParameter] array|string $key): self
    {
        $this->removeFrom($this->hiddenData, $key);

        return $this;
    }

    /**
     * Vide l'intégralité du contexte, données publiques et cachées confondues.
     */
    public function clearAll(): self
    {
        $this->clear();
        $this->clearHidden();

        return $this;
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
     * @param mixed                $default Valeur retournée si la clé est absente.
     *
     * @return mixed Valeur trouvée, ou $default.
     */
    private function readFrom(#[SensitiveParameter] array $target, #[SensitiveParameter] string $key, #[SensitiveParameter] mixed $default = null): mixed
    {
        if (! $this->hasIn($target, $key)) {
            return $default;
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
