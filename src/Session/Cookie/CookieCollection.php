<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Session\Cookie;

use ArrayIterator;
use BlitzPHP\Contracts\Session\CookieInterface;
use BlitzPHP\Utilities\Helpers;
use Countable;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use IteratorAggregate;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Traversable;
use TypeError;

/**
 * Fournit une collection immuable d'objets cookies.
 * Ajout ou suppression à une collection renvoie une *nouvelle* collection que vous devez conserver.
 *
 * @template-implements IteratorAggregate<string, CookieInterface>
 * @phpstan-consistent-constructor
 *
 * @credit <a href="https://api.cakephp.org/4.3/class-Cake.Http.Cookie.CookieCollection.html">CakePHP - \Cake\Http\Cookie\CookieCollection</a>
 */
class CookieCollection implements IteratorAggregate, Countable
{
    /**
     * Cookies stockés dans la collection
     *
     * @var array<string, CookieInterface>
     */
    protected array $cookies = [];

    /**
     * Domaines des cookies reçus sans attribut Domain explicite, indexés par identifiant de cookie.
     *
     * @var array<string, string>
     */
    protected array $hostOnlyDomains = [];

    /**
     * Constructeur
     *
     * @param list<CookieInterface> $cookies Tableau de cookies
     */
    public function __construct(array $cookies = [])
    {
        $this->validateCookies($cookies);

        foreach ($cookies as $cookie) {
            $this->cookies[$cookie->getId()] = $cookie;
        }
    }

    /**
     * Crée une collection de cookies à partir d'un tableau d'en-têtes Set-Cookie
     *
     * @param list<string>         $headers  Tableau des valeurs d'en-tête Set-Cookie
     * @param array<string, mixed> $defaults Attributs par défaut pour les cookies
     */
    public static function createFromHeader(array $headers, array $defaults = []): static
    {
        $cookies = [];
        $hostOnlyDomains = [];
        $sourceDomain = isset($defaults['domain']) ? static::normalizeDomain($defaults['domain']) : null;
        if ($sourceDomain !== null) {
            $defaults['domain'] = '';
        }
        foreach ($headers as $value) {
            try {
                $cookie = Cookie::createFromHeaderString($value, $defaults);
                $domainMatch = true;
                $hostOnly = false;
                if ($sourceDomain) {
                    $hostOnly = $cookie->getDomain() === '';
                    $cookieDomain = $hostOnly ? $sourceDomain : static::normalizeDomain($cookie->getDomain());
                    $cookie = $cookie->withDomain($cookieDomain);
                    $domainMatch = $cookieDomain === $sourceDomain || (
                        filter_var(trim($sourceDomain, '[]'), FILTER_VALIDATE_IP) === false &&
                        str_ends_with($sourceDomain, ".{$cookieDomain}")
                    );
                    if (!str_starts_with($cookie->getPath(), '/')) {
                        $cookie = $cookie->withPath($defaults['path'] ?? '/');
                    }
                }
                if ($domainMatch) {
                    $cookies[] = $cookie;
                    if ($hostOnly) {
                        $hostOnlyDomains[$cookie->getId()] = $sourceDomain;
                    } else {
                        unset($hostOnlyDomains[$cookie->getId()]);
                    }
                }
            } catch (Exception|TypeError) {
                // @mago-expect lint:no-empty-catch-clause Ne pas échouer sur des cookies invalides
            }
        }

        $collection = new static($cookies);
        $collection->hostOnlyDomains = $hostOnlyDomains;

        return $collection;
    }

    /**
     * Crée une nouvelle collection à partir des cookies d'une requête serveur
     */
    public static function createFromServerRequest(ServerRequestInterface $request): static
    {
        $cookieParams = $request->getCookieParams();
        $cookies      = [];

        foreach ($cookieParams as $name => $value) {
            $cookies[] = Cookie::create((string) $name, $value);
        }

        return new static($cookies);
    }

    /**
     * Retourne le nombre de cookies dans la collection
     */
    public function count(): int
    {
        return count($this->cookies);
    }

    /**
     * Vérifie si la collection est vide
     */
    public function isEmpty(): bool
    {
        return empty($this->cookies);
    }

    /**
     * Ajoute un cookie et retourne une nouvelle collection mise à jour
     *
     * Les cookies sont stockés par ID (nom;domaine;chemin). Si un cookie avec le même
     * ID existe déjà, il sera remplacé.
     */
    public function add(CookieInterface $cookie): static
    {
        $new                            = clone $this;
        $new->cookies[$cookie->getId()] = $cookie;
        unset($new->hostOnlyDomains[$cookie->getId()]);

        return $new;
    }

    /**
     * Ajoute plusieurs cookies à la collection
     *
     * @param list<CookieInterface> $cookies Cookies à ajouter
     */
    public function addMany(array $cookies): static
    {
        $new = clone $this;

        foreach ($cookies as $cookie) {
            if (! $cookie instanceof CookieInterface) {
                throw new InvalidArgumentException(
                    'Tous les éléments doivent implémenter CookieInterface'
                );
            }
            $new->cookies[$cookie->getId()] = $cookie;
            unset($new->hostOnlyDomains[$cookie->getId()]);
        }

        return $new;
    }

    /**
     * Récupère le premier cookie correspondant au nom spécifié
     *
     * @throws InvalidArgumentException Si le cookie n'est pas trouvé
     */
    public function get(string $name): CookieInterface
    {
        $cookie = $this->find($name);

        if ($cookie === null) {
            throw new InvalidArgumentException(
                sprintf('Cookie "%s" non trouvé dans la collection', $name)
            );
        }

        return $cookie;
    }

    /**
     * Recherche le premier cookie correspondant au nom spécifié
     */
    public function find(string $name): ?CookieInterface
    {
        $name = mb_strtolower($name);

        foreach ($this->cookies as $cookie) {
            if (mb_strtolower($cookie->getName()) === $name) {
                return $cookie;
            }
        }

        return null;
    }

    /**
     * Recherche tous les cookies correspondant au nom spécifié
     *
     * @return list<CookieInterface>
     */
    public function findAll(string $name): array
    {
        $name  = mb_strtolower($name);
        $found = [];

        foreach ($this->cookies as $cookie) {
            if (mb_strtolower($cookie->getName()) === $name) {
                $found[] = $cookie;
            }
        }

        return $found;
    }

    /**
     * Vérifie si un cookie avec le nom spécifié existe dans la collection
     */
    public function has(string $name): bool
    {
        return $this->find($name) !== null;
    }

    /**
     * Accesseur magique pour récupérer un cookie par son nom
     */
    public function __get(string $name): ?CookieInterface
    {
        return $this->find($name);
    }

    /**
     * Vérificateur magique pour l'existence d'un cookie
     */
    public function __isset(string $name): bool
    {
        return $this->has($name);
    }

    /**
     * Crée une nouvelle collection sans les cookies correspondant au nom spécifié
     */
    public function remove(string $name): static
    {
        $new  = clone $this;
        $name = mb_strtolower($name);

        foreach ($new->cookies as $id => $cookie) {
            if (mb_strtolower($cookie->getName()) === $name) {
                unset($new->cookies[$id], $new->hostOnlyDomains[$id]);
            }
        }

        return $new;
    }

    /**
     * Crée une nouvelle collection sans les cookies spécifiés
     *
     * @param list<string> $names Noms des cookies à supprimer
     */
    public function removeMany(array $names): static
    {
        $new = clone $this;

        foreach ($names as $name) {
            $name = mb_strtolower($name);

            foreach ($new->cookies as $id => $cookie) {
                if (mb_strtolower($cookie->getName()) === $name) {
                    unset($new->cookies[$id], $new->hostOnlyDomains[$id]);
                }
            }
        }

        return $new;
    }

    /**
     * Filtre la collection en gardant seulement les cookies valides pour un contexte donné
     *
     * @param string $scheme Protocole (http/https)
     * @param string $host   Hôte de destination
     * @param string $path   Chemin de destination
     */
    public function filter(string $scheme, string $host, string $path): static
    {
        $now             = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $cookies         = [];
        $hostOnlyDomains = [];

        foreach ($this->cookies as $id => $cookie) {
            if (! $this->isCookieMatching($cookie, $scheme, $host, $path, $now)) {
                continue;
            }

            $cookies[] = $cookie;
            if (isset($this->hostOnlyDomains[$id])) {
                $hostOnlyDomains[$id] = $this->hostOnlyDomains[$id];
            }
        }

        $filtered                  = new static($cookies);
        $filtered->hostOnlyDomains = $hostOnlyDomains;

        return $filtered;
    }

    /**
     * Vérifie que tous les éléments sont des instances valides de CookieInterface
     *
     * @param list<CookieInterface> $cookies Cookies à valider
     *
     * @throws InvalidArgumentException
     */
    protected function validateCookies(array $cookies): void
    {
        foreach ($cookies as $index => $cookie) {
            if (! $cookie instanceof CookieInterface) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Attendu un tableau de CookieInterface, mais reçu "%s" à l\'index %d',
                        Helpers::typeName($cookie),
                        $index
                    )
                );
            }
        }
    }

    /**
     * Retourne un itérateur pour parcourir la collection
     *
     * @return Traversable<string, CookieInterface>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->cookies);
    }

    /**
     * Retourne tous les cookies sous forme de tableau
     *
     * @return array<string, CookieInterface>
     */
    public function toArray(): array
    {
        return $this->cookies;
    }

    /**
     * Retourne les noms de tous les cookies dans la collection
     *
     * @return list<string>
     */
    public function getNames(): array
    {
        return array_unique(
            array_map(
                static fn (CookieInterface $cookie) => $cookie->getName(),
                $this->cookies
            )
        );
    }

    /**
     * Ajoute les cookies appropriés à une requête HTTP
     *
     * @param array<string, string> $extraCookies Cookies supplémentaires à ajouter
     */
    public function addToRequest(RequestInterface $request, array $extraCookies = []): RequestInterface
    {
        $uri     = $request->getUri();
        $cookies = $this->findMatchingCookies(
            $uri->getScheme(),
            $uri->getHost(),
            $uri->getPath() ?: '/'
        );

        $cookies = $extraCookies + $cookies;

        if (empty($cookies)) {
            return $request;
        }

        $cookiePairs = $this->buildCookieHeader($cookies);

        return $request->withHeader('Cookie', implode('; ', $cookiePairs));
    }

    /**
     * Construit les paires cookie=valeur pour l'en-tête HTTP
     *
     * @param array<string, string> $cookies Cookies à inclure
     *
     * @return list<string>
     */
    protected function buildCookieHeader(array $cookies): array
    {
        $cookiePairs = [];

        foreach ($cookies as $name => $value) {
            $cookie = sprintf('%s=%s', rawurlencode((string) $name), rawurlencode($value));

            // Vérification de la longueur du cookie (RFC 6265)
            if (strlen($cookie) > 4096) {
                Helpers::triggerWarning(sprintf(
                    'Le cookie "%s" dépasse la longueur maximale recommandée de 4096 octets',
                    $name
                ));
            }

            $cookiePairs[] = $cookie;
        }

        return $cookiePairs;
    }

    /**
     * Trouve les cookies correspondant au schéma, hôte et chemin spécifiés
     *
     * @return array<string, string> Tableau associatif nom => valeur
     */
    protected function findMatchingCookies(string $scheme, string $host, string $path): array
    {
        $matches = [];
        $now     = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        foreach ($this->cookies as $cookie) {
            if (! $this->isCookieMatching($cookie, $scheme, $host, $path, $now)) {
                continue;
            }

            $matches[$cookie->getName()] = $cookie->getScalarValue();
        }

        return $matches;
    }

    /**
     * Vérifie si un cookie correspond aux critères de la requête
     */
    protected function isCookieMatching(
        CookieInterface $cookie,
        string $scheme,
        string $host,
        string $path,
        DateTimeImmutable $now
    ): bool {
        // Vérification du protocole sécurisé
        if ($scheme === 'http' && $cookie->isSecure()) {
            return false;
        }

        // Vérification du chemin
        if (! $this->isPathMatching($cookie->getPath(), $path)) {
            return false;
        }

        // Vérification de l'expiration
        if ($cookie->isExpired($now)) {
            return false;
        }

        $host = static::normalizeDomain($host);
        if (isset($this->hostOnlyDomains[$cookie->getId()]) && $host !== $this->hostOnlyDomains[$cookie->getId()]) {
            return false;
        }

        // Vérification du domaine
        return $this->isDomainMatching($cookie->getDomain(), $host);
    }

    /**
     * Vérifie la correspondance du chemin
     */
    protected function isPathMatching(string $cookiePath, string $requestPath): bool
    {
        $prefix = str_ends_with($cookiePath, '/') ? $cookiePath : $cookiePath . '/';

        return $requestPath === $cookiePath || str_starts_with($requestPath, $prefix);
    }

    /**
     * Vérifie la correspondance du domaine
     */
    protected function isDomainMatching(string $cookieDomain, string $requestHost): bool
    {
        $cookieDomain = static::normalizeDomain($cookieDomain);
        $requestHost  = static::normalizeDomain($requestHost);

        if ($cookieDomain === '') {
            return $requestHost === '';
        }

        return $requestHost === $cookieDomain || str_ends_with($requestHost, ".{$cookieDomain}");
    }

    /**
     * Crée une nouvelle collection incluant les cookies d'une réponse HTTP
     */
    public function addFromResponse(ResponseInterface $response, RequestInterface $request): static
    {
        $uri         = $request->getUri();
        $host        = static::normalizeDomain($uri->getHost());
        $path        = $uri->getPath() ?: '/';
        $separator   = strrpos($path, '/');
        $defaultPath = $separator === false || $separator === 0 ? '/' : substr($path, 0, $separator);

        $responseCookies = static::createFromHeader(
            $response->getHeader('Set-Cookie'),
            ['domain' => $host, 'path' => $defaultPath]
        );

        $new = clone $this;

        // Ajoute ou remplace les cookies de la réponse
        foreach ($responseCookies as $cookie) {
            $id                = $cookie->getId();
            $new->cookies[$id] = $cookie;
            unset($new->hostOnlyDomains[$id]);
            if (isset($responseCookies->hostOnlyDomains[$id])) {
                $new->hostOnlyDomains[$id] = $responseCookies->hostOnlyDomains[$id];
            }
        }

        // Supprime les cookies expirés
        $new->removeExpiredCookies($host, $path);

        return $new;
    }

    /**
     * Supprime les cookies expirés de la collection
     */
    protected function removeExpiredCookies(string $host, string $path): void
    {
        $now  = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $host = static::normalizeDomain($host);

        foreach ($this->cookies as $id => $cookie) {
            if (! $cookie->isExpired($now)) {
                continue;
            }

            // Vérifie que le cookie appartient au domaine/path actuel
            if ($this->isDomainMatching($cookie->getDomain(), $host)
                && $this->isPathMatching($cookie->getPath(), $path)) {
                unset($this->cookies[$id], $this->hostOnlyDomains[$id]);
            }
        }
    }

    /**
     * Fusionne cette collection avec une autre
     */
    public function merge(self $other): static
    {
        $new = clone $this;

        foreach ($other->cookies as $id => $cookie) {
            $new->cookies[$id] = $cookie;
            unset($new->hostOnlyDomains[$id]);
            if (isset($other->hostOnlyDomains[$id])) {
                $new->hostOnlyDomains[$id] = $other->hostOnlyDomains[$id];
            }
        }

        return $new;
    }

    /**
     * Crée une nouvelle collection avec seulement les cookies non expirés
     */
    public function withoutExpired(): static
    {
        $now             = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $validCookies    = [];
        $hostOnlyDomains = [];

        foreach ($this->cookies as $id => $cookie) {
            if (! $cookie->isExpired($now)) {
                $validCookies[] = $cookie;
                if (isset($this->hostOnlyDomains[$id])) {
                    $hostOnlyDomains[$id] = $this->hostOnlyDomains[$id];
                }
            }
        }

        $collection                  = new static($validCookies);
        $collection->hostOnlyDomains = $hostOnlyDomains;

        return $collection;
    }

    /**
     * Vérifie si la collection contient des cookies expirés
     */
    public function hasExpired(): bool
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        foreach ($this->cookies as $cookie) {
            if ($cookie->isExpired($now)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retourne une représentation sous forme de chaîne de la collection
     */
    public function __toString(): string
    {
        $names = $this->getNames();

        return sprintf('CookieCollection(%d cookies: %s)', count($this), implode(', ', $names));
    }

    /**
     * Utilise la même représentation ASCII pour le stockage et la recherche de cookies.
     *
     * @param string $domain L'hôte de l'URI ou le domaine du cookie.
     */
    protected static function normalizeDomain(string $domain): string
    {
        $domain = ltrim(strtolower($domain), '.');

        if ($domain === '') {
            return '';
        }

        $host = parse_url('http://' . $domain, PHP_URL_HOST) ?: $domain;

        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7E]/', $host) === 1) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii !== false) {
                $host = $ascii;
            }
        }

        return $host;
    }
}
