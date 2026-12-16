<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Http;

use BlitzPHP\Contracts\Http\StatusCode;
use BlitzPHP\Contracts\Session\CookieInterface;
use BlitzPHP\Exceptions\HttpException;
use BlitzPHP\Exceptions\LoadException;
use BlitzPHP\Http\Concerns\ResponseTrait;
use BlitzPHP\Session\Cookie\Cookie;
use BlitzPHP\Session\Cookie\CookieCollection;
use DateTime;
use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Psr7\MessageTrait;
use GuzzleHttp\Psr7\Stream;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use SplFileInfo;
use Stringable;

/**
 * Les réponses contiennent le texte de la réponse, l'état et les en-têtes d'une réponse HTTP.
 *
 * Il existe des packages externes tels que `fig/http-message-util` qui fournissent HTTP
 * constantes de code d'état. Ceux-ci peuvent être utilisés avec n'importe quelle méthode qui accepte ou
 * renvoie un entier de code d'état. Gardez à l'esprit que ces constantes peuvent
 * inclure les codes d'état qui sont maintenant autorisés, ce qui lancera un
 * `\InvalidArgumentException`.
 *
 * @credit CakePHP <a href="https://api.cakephp.org/4.3/class-Cake.Http.Response.html">Cake\Http\Response</a>
 */
class Response implements ResponseInterface, Stringable
{
    use MessageTrait;
    use ResponseTrait;

    /**
     * @var int
     */
    public const STATUS_CODE_MIN = 100;

    /**
     * @var int
     */
    public const STATUS_CODE_MAX = 599;

    /**
     * Codes d'état HTTP autorisés et leur description par défaut.
     *
     * @var array<int, string>
     */
    protected array $_statusCodes = StatusCode::VALID_CODES;

    /**
     * Code de statut à envoyer au client
     */
    protected int $_status = StatusCode::OK;

    /**
     * Objet de fichier pour le fichier à lire comme réponse
     */
    protected ?SplFileInfo $_file = null;

    /**
     * Gamme de fichiers. Utilisé pour demander des plages de fichiers.
     *
     * @var list<int>
     */
    protected array $_fileRange = [];

    /**
     * Le jeu de caractères avec lequel le corps de la réponse est encodé
     */
    protected string $_charset = 'UTF-8';

    /**
     * Contient toutes les directives de cache qui seront converties
     * dans les en-têtes lors de l'envoi de la requête
     *
     * @var array<string, mixed>
     */
    protected array $_cacheDirectives = [];

    /**
     * Collecte de cookies à envoyer au client
     */
    protected CookieCollection $_cookies;

    /**
     * Phrase de raison
     */
    protected string $_reasonPhrase = 'OK';

    /**
     * Options du mode flux.
     */
    protected string $_streamMode = 'wb+';

    /**
     * Cible de flux ou objet de ressource.
     *
     * @var resource|string
     */
    protected $_streamTarget = 'php://memory';

    /**
     * Constructeur
     *
     * @param array<string, mixed> $options liste de paramètres pour configurer la réponse. Les valeurs possibles sont :
     *
     * - body : le texte de réponse qui doit être envoyé au client
     * - status : le code d'état HTTP avec lequel répondre
     * - type : une chaîne complète de type mime ou une extension mappée dans cette classe
     * - charset : le jeu de caractères pour le corps de la réponse
     *
     * @throws InvalidArgumentException
     */
    public function __construct(array $options = [])
    {
        $this->_streamTarget = $options['streamTarget'] ?? $this->_streamTarget;
        $this->_streamMode   = $options['streamMode'] ?? $this->_streamMode;

        if (isset($options['stream'])) {
            if (! $options['stream'] instanceof StreamInterface) {
                throw new InvalidArgumentException("L'option Stream doit être un objet qui implémente StreamInterface.");
            }
            $this->stream = $options['stream'];
        } else {
            $this->_createStream();
        }

        if (isset($options['body'])) {
            $this->stream->write($options['body']);
        }

        if (isset($options['status'])) {
            $this->_setStatus($options['status']);
        }

        if (! isset($options['charset'])) {
            $options['charset'] = config('app.charset');
        }
        $this->_charset = $options['charset'];

        $type = 'text/html';
        if (isset($options['type'])) {
            $type = $this->resolveType($options['type']);
        }
        $this->_setContentType($type);

        $this->_cookies = new CookieCollection();
    }

    /**
     * Crée l'objet de flux.
     */
    protected function _createStream(): void
    {
        $this->stream = new Stream(Utils::tryFopen($this->_streamTarget, $this->_streamMode));
    }

    /**
     * Formate l'en-tête Content-Type en fonction du contentType et du jeu de caractères configurés
     * le jeu de caractères ne sera défini dans l'en-tête que si la réponse est de type texte
     */
    protected function _setContentType(string $type): void
    {
        if (in_array($this->_status, [StatusCode::NOT_MODIFIED, StatusCode::NO_CONTENT], true)) {
            $this->_clearHeader('Content-Type');

            return;
        }
        $allowed = [
            'application/javascript', 'application/xml', 'application/rss+xml',
        ];

        $charset = false;
        if (
            $this->_charset
            && (
                str_starts_with($type, 'text/')
                || in_array($type, $allowed, true)
            )
        ) {
            $charset = true;
        }

        if ($charset && ! str_contains($type, ';')) {
            $this->_setHeader('Content-Type', "{$type}; charset={$this->_charset}");
        } else {
            $this->_setHeader('Content-Type', $type);
        }
    }

    /**
     * Effectuez une redirection vers une nouvelle URL, en deux versions : en-tête ou emplacement.
     *
     * @param string   $uri  L'URI vers laquelle rediriger
     * @param int|null $code Le type de redirection, par défaut à 302
     *
     * @throws HttpException Pour un code d'état invalide.
     */
    public function redirect(string $uri, string $method = 'auto', ?int $code = null): static
    {
        // Suppose une réponse de code d'état 302 ; remplacer si nécessaire
        if ($code === null || $code === 0) {
            $code = StatusCode::FOUND;
        }

        // Environnement IIS probable ? Utilisez 'refresh' pour une meilleure compatibilité
        if ($method === 'auto' && isset($_SERVER['SERVER_SOFTWARE']) && str_contains($_SERVER['SERVER_SOFTWARE'], 'Microsoft-IIS')) {
            $method = 'refresh';
        }

        // remplace le code d'état pour HTTP/1.1 et supérieur
        // reference: http://en.wikipedia.org/wiki/Post/Redirect/Get
        if (isset($_SERVER['SERVER_PROTOCOL'], $_SERVER['REQUEST_METHOD']) && $this->getProtocolVersion() >= 1.1 && $method !== 'refresh') {
            $code = ($_SERVER['REQUEST_METHOD'] !== 'GET') ? StatusCode::SEE_OTHER : ($code === StatusCode::FOUND ? StatusCode::TEMPORARY_REDIRECT : $code);
        }

        $new = $method === 'refresh'
            ? $this->withHeader('Refresh', '0;url=' . $uri)
            : $this->withLocation($uri);

        return $new->withStatus($code);
    }

    /**
     * Renvoie une instance avec un en-tête d'emplacement mis à jour.
     *
     * Si le code d'état actuel est 200, il sera remplacé
     * avec 302.
     *
     * @param string $url L'emplacement vers lequel rediriger.
     *
     * @return static Une nouvelle réponse avec l'en-tête Location défini.
     */
    public function withLocation(string $url): static
    {
        $new = $this->withHeader('Location', $url);
        if ($new->_status === StatusCode::OK) {
            $new->_status = StatusCode::FOUND;
        }

        return $new;
    }

    /**
     * Définit un en-tête.
     *
     * @phpstan-param non-empty-string $header
     */
    protected function _setHeader(string $header, string $value): void
    {
        $normalized                     = strtolower($header);
        $this->headerNames[$normalized] = $header;
        $this->headers[$header]         = [$value];
    }

    /**
     * Effacer l'en-tête
     *
     * @phpstan-param non-empty-string $header
     */
    protected function _clearHeader(string $header): void
    {
        $normalized = strtolower($header);
        if (! isset($this->headerNames[$normalized])) {
            return;
        }
        $original = $this->headerNames[$normalized];
        unset($this->headerNames[$normalized], $this->headers[$original]);
    }

    /**
     * Obtient le code d'état de la réponse.
     *
     * Le code d'état est un code de résultat entier à 3 chiffres de la tentative du serveur
     * pour comprendre et satisfaire la demande.
     */
    public function getStatusCode(): int
    {
        return $this->_status;
    }

    /**
     * Renvoie une instance avec le code d'état spécifié et, éventuellement, la phrase de raison.
     *
     * Si aucune expression de raison n'est spécifiée, les implémentations PEUVENT choisir par défaut
     * à la RFC 7231 ou à l'expression de raison recommandée par l'IANA pour la réponse
     * code d'état.
     *
     * Cette méthode DOIT être mise en œuvre de manière à conserver la
     * immuabilité du message, et DOIT retourner une instance qui a le
     * état mis à jour et expression de raison.
     *
     * Si le code d'état est 304 ou 204, l'en-tête Content-Type existant
     * sera effacé, car ces codes de réponse n'ont pas de corps.
     *
     * Il existe des packages externes tels que `fig/http-message-util` qui fournissent HTTP
     * constantes de code d'état. Ceux-ci peuvent être utilisés avec n'importe quelle méthode qui accepte ou
     * renvoie un entier de code d'état. Cependant, gardez à l'esprit que ces constantes
     * peut inclure des codes d'état qui sont maintenant autorisés, ce qui lancera un
     * `\InvalidArgumentException`.
     *
     * @see https://tools.ietf.org/html/rfc7231#section-6
     * @see https://www.iana.org/assignments/http-status-codes/http-status-codes.xhtml
     *
     * @param int    $code         Le code d'état entier à 3 chiffres à définir.
     * @param string $reasonPhrase La phrase de raison à utiliser avec le
     *                             code d'état fourni ; si aucun n'est fourni, les implémentations PEUVENT
     *                             utilisez les valeurs par défaut comme suggéré dans la spécification HTTP.
     *
     * @throws HttpException Pour les arguments de code d'état non valides.
     */
    public function withStatus($code, $reasonPhrase = ''): static
    {
        $new = clone $this;
        $new->_setStatus($code, $reasonPhrase);

        return $new;
    }

    /**
     * Modificateur pour l'état de la réponse
     *
     * @throws HttpException Pour les arguments de code d'état non valides.
     */
    protected function _setStatus(int $code, string $reasonPhrase = ''): void
    {
        if ($code < static::STATUS_CODE_MIN || $code > static::STATUS_CODE_MAX) {
            throw HttpException::invalidStatusCode($code);
        }

        if (preg_match('/[^\x09\x20-\x7E\x80-\xFF]/', $reasonPhrase)) {
            throw new InvalidArgumentException('Phrase de raison HTTP invalide.');
        }

        if (! array_key_exists($code, $this->_statusCodes) && ($reasonPhrase === '' || $reasonPhrase === '0')) {
            throw HttpException::unkownStatusCode($code);
        }

        $this->_status = $code;
        if ($reasonPhrase === '' && isset($this->_statusCodes[$code])) {
            $reasonPhrase = $this->_statusCodes[$code];
        }
        $this->_reasonPhrase = $reasonPhrase;

        // Ces codes d'état n'ont pas de corps et ne peuvent pas avoir de types de contenu.
        if (in_array($code, [StatusCode::NOT_MODIFIED, StatusCode::NO_CONTENT], true)) {
            $this->_clearHeader('Content-Type');
        }
    }

    /**
     * Obtient la phrase de motif de réponse associée au code d'état.
     *
     * Parce qu'une phrase de raison n'est pas un élément obligatoire dans une réponse
     * ligne d'état, la valeur de la phrase de raison PEUT être nulle. Implémentations MAI
     * choisissez de renvoyer la phrase de raison recommandée par défaut RFC 7231 (ou celles
     * répertorié dans le registre des codes d'état HTTP IANA) pour la réponse
     * code d'état.
     *
     * @see https://tools.ietf.org/html/rfc7231#section-6
     * @see http://www.iana.org/assignments/http-status-codes/http-status-codes.xhtml
     */
    public function getReasonPhrase(): string
    {
        return $this->_reasonPhrase;
    }

    /**
     * Définit une définition de type de contenu dans la collection.
     *
     * Ex : setTypeMap('xhtml', ['application/xhtml+xml', 'application/xhtml'])
     *
     * Ceci est nécessaire pour RequestHandlerComponent et la reconnaissance des types.
     *
     * @param string              $type     Type de contenu.
     * @param list<string>|string $mimeType Définition du type mime.
     */
    public function setTypeMap(string $type, array|string $mimeType): void
    {
        MimeType::setMimeTypes($type, $mimeType);
    }

    /**
     * Renvoie le type de contenu actuel.
     */
    public function getType(): string
    {
        $header = $this->getHeaderLine('Content-Type');
        if (str_contains($header, ';')) {
            return explode(';', $header)[0];
        }

        return $header;
    }

    /**
     * Obtenez une réponse mise à jour avec le type de contenu défini.
     *
     * Si vous tentez de définir le type sur une réponse de code d'état 304 ou 204, le
     * Le type de contenu ne prendra pas effet car ces codes d'état n'ont pas de types de contenu.
     *
     * @param string $contentType Soit une extension de fichier qui sera mappée à un type MIME, soit un type MIME concret.
     */
    public function withType(string $contentType): static
    {
        $mappedType = $this->resolveType($contentType);
        $new        = clone $this;
        $new->_setContentType($mappedType);

        return $new;
    }

    /**
     * Traduire et valider les types de contenu.
     *
     * @param string $contentType Type de contenu ou alias de type.
     *
     * @return string Le type de contenu résolu
     *
     * @throws InvalidArgumentException Lorsqu'un type de contenu ou un alias non valide est utilisé.
     */
    protected function resolveType(string $contentType): string
    {
        if (str_contains($contentType, '/')) {
            return $contentType;
        }

        $mimeType = MimeType::getMimeType($contentType);
        if ($mimeType === null) {
            throw new InvalidArgumentException(sprintf('`%s` est un content type invalide.', $contentType));
        }

        return $mimeType;
    }

    /**
     * Renvoie la définition du type mime pour un alias
     *
     * par exemple `getMimeType('pdf'); // renvoie 'application/pdf'`
     *
     * @param string $alias l'alias du type de contenu à mapper
     *
     * @return array|false|string Type mime mappé en chaîne ou false si $alias n'est pas mappé
     */
    public function getMimeType(string $alias)
    {
        $mimeTypes = MimeType::getMimeTypes($alias);

        if ($mimeTypes === null) {
            return false;
        }

        return count($mimeTypes) === 1 ? $mimeTypes[0] : $mimeTypes;
    }

    /**
     * Mappe un type de contenu vers un alias
     *
     * par exemple `mapType('application/pdf'); // renvoie 'pdf'`
     *
     * @param array|string $ctype Soit un type de contenu de chaîne à mapper, soit un tableau de types.
     *
     * @return array|string|null Alias pour les types fournis.
     */
    public function mapType($ctype)
    {
        if (is_array($ctype)) {
            return array_map($this->mapType(...), $ctype);
        }

        return MimeType::getExtension($ctype);
    }

    /**
     * Renvoie le jeu de caractères actuel.
     */
    public function getCharset(): string
    {
        return $this->_charset;
    }

    /**
     * Obtenez une nouvelle instance avec un jeu de caractères mis à jour.
     */
    public function withCharset(string $charset): static
    {
        $new           = clone $this;
        $new->_charset = $charset;
        $new->_setContentType($this->getType());

        return $new;
    }

    /**
     * Créez une nouvelle instance avec des en-têtes pour indiquer au client de ne pas mettre en cache la réponse
     */
    public function withDisabledCache(): static
    {
        return $this->withHeader('Expires', 'Mon, 26 Jul 1997 05:00:00 GMT')
            ->withHeader('Last-Modified', $this->getRfc7231())
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
    }

    /**
     * Créez une nouvelle instance avec les en-têtes pour activer la mise en cache du client.
     *
     * @param int|string $since un temps valide depuis que le texte de la réponse n'a pas été modifié
     * @param int|string $time  une heure valide pour l'expiration du cache
     */
    public function withCache($since, $time = '+1 day'): static
    {
        if (! is_int($time)) {
            $time = strtotime($time);
            if ($time === false) {
                throw new InvalidArgumentException(
                    'Paramètre $time invalide. Assurez-vous que votre valeur peut être analysée par strtotime.',
                );
            }
        }

        return $this->withHeader('Date', $this->getRfc7231(time()))
            ->withModified($since)
            ->withExpires($time)
            ->withSharable(true)
            ->withMaxAge($time - time());
    }

    /**
     * Créez une nouvelle instance avec le jeu de directives public/privé Cache-Control.
     *
     * @param bool     $public Si défini sur true, l'en-tête Cache-Control sera défini comme public
     *                         si défini sur false, la réponse sera définie sur privé.
     * @param int|null $time   temps en secondes après lequel la réponse ne doit plus être considérée comme fraîche.
     */
    public function withSharable(bool $public, ?int $time = null): static
    {
        $new = clone $this;
        unset($new->_cacheDirectives['private'], $new->_cacheDirectives['public']);

        $key                         = $public ? 'public' : 'private';
        $new->_cacheDirectives[$key] = true;

        if ($time !== null) {
            $new->_cacheDirectives['max-age'] = $time;
        }
        $new->_setCacheControl();

        return $new;
    }

    /**
     * Créez une nouvelle instance avec la directive Cache-Control s-maxage.
     *
     * Le max-age est le nombre de secondes après lesquelles la réponse ne doit plus être prise en compte
     * un bon candidat pour être extrait d'un cache partagé (comme dans un serveur proxy).
     *
     * @param int $seconds Le nombre de secondes pour max-age partagé
     */
    public function withSharedMaxAge(int $seconds): static
    {
        $new                               = clone $this;
        $new->_cacheDirectives['s-maxage'] = $seconds;
        $new->_setCacheControl();

        return $new;
    }

    /**
     * Créez une instance avec l'ensemble de directives Cache-Control max-age.
     *
     * Le max-age est le nombre de secondes après lesquelles la réponse ne doit plus être prise en compte
     * un bon candidat à récupérer dans le cache local (client).
     *
     * @param int $seconds Les secondes pendant lesquelles une réponse mise en cache peut être considérée comme valide
     */
    public function withMaxAge(int $seconds): static
    {
        $new                              = clone $this;
        $new->_cacheDirectives['max-age'] = $seconds;
        $new->_setCacheControl();

        return $new;
    }

    /**
     * Créez une instance avec le jeu de directives must-revalidate de Cache-Control.
     *
     * Définit la directive Cache-Control must-revalidate.
     * must-revalidate indique que la réponse ne doit pas être servie
     * obsolète par un cache en toutes circonstances sans revalidation préalable
     * avec l'origine.
     *
     * @param bool $enable active ou désactive la directive.
     */
    public function withMustRevalidate(bool $enable): static
    {
        $new = clone $this;
        if ($enable) {
            $new->_cacheDirectives['must-revalidate'] = true;
        } else {
            unset($new->_cacheDirectives['must-revalidate']);
        }
        $new->_setCacheControl();

        return $new;
    }

    /**
     * Méthode d'assistance pour générer un en-tête Cache-Control valide à partir du jeu d'options
     * dans d'autres méthodes
     */
    protected function _setCacheControl(): void
    {
        $control = '';

        foreach ($this->_cacheDirectives as $key => $val) {
            $control .= $val === true ? $key : sprintf('%s=%s', $key, $val);
            $control .= ', ';
        }
        $control = rtrim($control, ', ');
        $this->_setHeader('Cache-Control', $control);
    }

    /**
     * Créez une nouvelle instance avec l'ensemble d'en-tête Expires.
     *
     * ### Exemples:
     *
     * ```
     * // Va expirer le cache de réponse maintenant
     * $response->withExpires('maintenant')
     *
     * // Définira l'expiration dans les prochaines 24 heures
     * $response->withExpires(new DateTime('+1 jour'))
     * ```
     *
     * @param DateTimeInterface|int|string|null $time Chaîne d'heure valide ou instance de \DateTime.
     */
    public function withExpires($time): static
    {
        return $this->withHeader('Expires', $this->getRfc7231($time));
    }

    /**
     * Créez une nouvelle instance avec le jeu d'en-tête Last-Modified.
     *
     * ### Exemples:
     *
     * ```
     * // Va expirer le cache de réponse maintenant
     * $response->withModified('now')
     *
     * // Définira l'expiration dans les prochaines 24 heures
     * $response->withModified(new DateTime('+1 jour'))
     * ```
     *
     * @param DateTimeInterface|int|string $time Chaîne d'heure valide ou instance de \DateTime.
     */
    public function withModified($time): static
    {
        return $this->withHeader('Last-Modified', $this->getRfc7231($time));
    }

    /**
     * Créer une nouvelle instance comme "non modifiée"
     *
     * Cela supprimera tout contenu du corps défini le code d'état
     * à "304" et en supprimant les en-têtes qui décrivent
     * un corps de réponse.
     */
    public function withNotModified(): static
    {
        $new = $this->withStatus(StatusCode::NOT_MODIFIED);
        $new->_createStream();
        $remove = [
            'Allow',
            'Content-Encoding',
            'Content-Language',
            'Content-Length',
            'Content-MD5',
            'Content-Type',
            'Last-Modified',
        ];

        foreach ($remove as $header) {
            $new = $new->withoutHeader($header);
        }

        return $new;
    }

    /**
     * Créez une nouvelle instance avec l'ensemble d'en-tête Vary.
     *
     * Si un tableau est passé, les valeurs seront implosées dans une virgule
     * chaîne séparée. Si aucun paramètre n'est passé, alors un
     * le tableau avec la valeur actuelle de l'en-tête Vary est renvoyé
     *
     * @param list<string>|string $cacheVariances Une seule chaîne Vary ou un tableau contenant la liste des écarts.
     */
    public function withVary($cacheVariances): static
    {
        return $this->withHeader('Vary', (array) $cacheVariances);
    }

    /**
     * Créez une nouvelle instance avec l'ensemble d'en-tête Etag.
     *
     * Les Etags sont une indication forte qu'une réponse peut être mise en cache par un
     * Client HTTP. Une mauvaise façon de générer des Etags est de créer un hachage de
     * la sortie de la réponse, génère à la place un hachage unique du
     * composants uniques qui identifient une demande, comme un
     * l'heure de modification, un identifiant de ressource et tout ce que vous considérez
     * qui rend la réponse unique.
     *
     * Le deuxième paramètre est utilisé pour informer les clients que le contenu a
     * modifié, mais sémantiquement, il est équivalent aux valeurs mises en cache existantes. Envisager
     * une page avec un compteur de visites, deux pages vues différentes sont équivalentes, mais
     * ils diffèrent de quelques octets. Cela permet au client de décider s'il doit
     * utiliser les données mises en cache.
     *
     * @param string $hash Le hachage unique qui identifie cette réponse
     * @param bool   $weak Si la réponse est sémantiquement la même que
     *                     autre avec le même hash ou non. La valeur par défaut est false
     */
    public function withEtag(string $hash, bool $weak = false): static
    {
        $hash = sprintf('%s"%s"', $weak ? 'W/' : '', $hash);

        return $this->withHeader('Etag', $hash);
    }

    /**
     * Renvoie un objet DateTime initialisé au paramètre $time et utilisant UTC
     * comme fuseau horaire
     *
     * @param DateTimeInterface|int|string|null $time Chaîne d'heure valide ou instance de \DateTimeInterface.
     */
    protected function _getUTCDate($time = null): DateTimeInterface
    {
        if ($time instanceof DateTimeInterface) {
            $result = clone $time;
        } elseif (is_int($time)) {
            $result = new DateTime(date('Y-m-d H:i:s', $time));
        } else {
            $result = new DateTime($time ?? 'now');
        }

        /** @phpstan-ignore-next-line */
        return $result->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Formate une date selon le format RFC 7231 (HTTP-date GMT).
     */
    protected function getRfc7231(DateTimeInterface|int|string|null $time = null): string
    {
        return $this->_getUTCDate($time)->format('D, d M Y H:i:s \G\M\T');
    }

    /**
     * Définit le bon gestionnaire de mise en mémoire tampon de sortie pour envoyer une réponse compressée.
     * Les réponses seront compressé avec zlib, si l'extension est disponible.
     *
     * @return bool false si le client n'accepte pas les réponses compressées ou si aucun gestionnaire n'est disponible, true sinon
     */
    public function compress(): bool
    {
        return ini_get('zlib.output_compression') !== '1'
            && extension_loaded('zlib')
            && (str_contains((string) env('HTTP_ACCEPT_ENCODING'), 'gzip'))
            && ob_start('ob_gzhandler');
    }

    /**
     * Retourne VRAI si la sortie résultante sera compressée par PHP
     */
    public function outputCompressed(): bool
    {
        return str_contains((string) env('HTTP_ACCEPT_ENCODING'), 'gzip')
            && (ini_get('zlib.output_compression') === '1' || in_array('ob_gzhandler', ob_list_handlers(), true));
    }

    /**
     * Créez une nouvelle instance avec l'ensemble d'en-tête Content-Disposition.
     *
     * @param string $filename Le nom du fichier car le navigateur téléchargera la réponse
     */
    public function withDownload(string $filename): static
    {
        return $this->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Créez une nouvelle réponse avec l'ensemble d'en-tête Content-Length.
     *
     * @param int|string $bytes Nombre d'octets
     */
    public function withLength(int|string $bytes): static
    {
        return $this->withHeader('Content-Length', (string) $bytes);
    }

    /**
     * Créez une nouvelle réponse avec l'ensemble d'en-tête de lien.
     *
     * ### Exemples
     *
     * ```
     * $response = $response->withAddedLink('http://example.com?page=1', ['rel' => 'prev'])
     * ->withAddedLink('http://example.com?page=3', ['rel' => 'next']);
     * ```
     *
     * Générera :
     *
     * ```
     * Link : <http://example.com?page=1> ; rel="prev"
     * Link : <http://example.com?page=3> ; rel="suivant"
     * ```
     *
     * @param string               $url     L'URL LinkHeader.
     * @param array<string, mixed> $options Les paramètres LinkHeader.
     */
    public function withAddedLink(string $url, array $options = []): static
    {
        $params = [];

        foreach ($options as $key => $option) {
            $params[] = $key . '="' . $option . '"';
        }

        $param = '';
        if ($params !== []) {
            $param = '; ' . implode('; ', $params);
        }

        return $this->withAddedHeader('Link', '<' . $url . '>' . $param);
    }

    /**
     * Vérifie si une réponse n'a pas été modifiée selon le 'If-None-Match'
     * (Etags) et requête 'If-Modified-Since' (dernière modification)
     * en-têtes. Si la réponse est détectée comme n'étant pas modifiée, elle
     * est marqué comme tel afin que le client puisse en être informé.
     *
     * Pour marquer une réponse comme non modifiée, vous devez définir au moins
     * l'en-tête de réponse etag Last-Modified avant d'appeler cette méthode. Autrement
     * une comparaison ne sera pas possible.
     *
     * *Avertissement* Cette méthode modifie la réponse sur place et doit être évitée.
     *
     * @param ServerRequest $request Objet de requête
     *
     * @return bool Indique si la réponse a été marquée comme non modifiée ou non.
     */
    public function isNotModified(ServerRequest $request): bool
    {
        $etags       = preg_split('/\s*,\s*/', trim($request->getHeaderLine('If-None-Match')), 0, PREG_SPLIT_NO_EMPTY) ?: [];
        $responseTag = $this->getHeaderLine('Etag');
        $etagMatches = null;
        if ($responseTag && $etags) {
            // If-None-Match utilise la comparaison faible (RFC 7232), qui ignore le préfixe W/.
            $opaqueTags = array_map(
                static fn (string $etag): string => (string) preg_replace('#^W/#', '', $etag),
                $etags,
            );
            $etagMatches = in_array('*', $etags, true)
                || in_array(preg_replace('#^W/#', '', $responseTag), $opaqueTags, true);
        }

        $modifiedSince = $request->getHeaderLine('If-Modified-Since');
        $timeMatches   = null;
        if ($modifiedSince && $this->hasHeader('Last-Modified')) {
            $since = strtotime($modifiedSince);
            if ($since !== false) {
                $timeMatches = strtotime($this->getHeaderLine('Last-Modified')) <= $since;
            }
        }
        if ($etagMatches === null && $timeMatches === null) {
            return false;
        }

        return $etagMatches !== false && $timeMatches !== false;
    }

    /**
     * Conversion de chaînes. Récupère le corps de la réponse sous forme de chaîne.
     * N'envoie *pas* d'en-têtes.
     * Si body est un appelable, une chaîne vide est renvoyée.
     */
    public function __toString(): string
    {
        $this->stream->rewind();

        return $this->stream->getContents();
    }

    /**
     * Créez une nouvelle réponse avec un jeu de cookies.
     *
     * ### Exemple
     *
     * ```
     * // ajouter un objet cookie
     * $response = $response->withCookie(new Cookie('remember_me', 1));
     */
    public function withCookie(CookieInterface $cookie): static
    {
        $new           = clone $this;
        $new->_cookies = $new->_cookies->add($cookie);

        return $new;
    }

    /**
     * Créez une nouvelle réponse avec un jeu de cookies expiré.
     *
     * ### Exemple
     *
     * ```
     * // ajouter un objet cookie
     * $response = $response->withExpiredCookie(new Cookie('remember_me'));
     */
    public function withExpiredCookie(CookieInterface $cookie): static
    {
        $cookie = $cookie->withExpired();

        $new           = clone $this;
        $new->_cookies = $new->_cookies->add($cookie);

        return $new;
    }

    /**
     * Lire un seul cookie à partir de la réponse.
     *
     * Cette méthode fournit un accès en lecture aux cookies en attente. Ce sera
     * ne lit pas l'en-tête `Set-Cookie` s'il est défini.
     *
     * @param string $name Le nom du cookie que vous souhaitez lire.
     *
     * @return array|null Soit les données du cookie, soit null
     */
    public function getCookie(string $name): ?array
    {
        if (! $this->hasCookie($name)) {
            return null;
        }

        return $this->_cookies->get($name)->toArray();
    }

    /**
     * Vérifier si la reponse contient un cookie avec le nom donné
     */
    public function hasCookie(string $name, ?string $value = null): bool
    {
        if (! $this->_cookies->has($name)) {
            return false;
        }

        if ($value !== null) {
            return $this->_cookies->get($name)->getValue() === $value;
        }

        return true;
    }

    /**
     * Obtenez tous les cookies dans la réponse.
     *
     * Renvoie un tableau associatif de nom de cookie => données de cookie.
     */
    public function getCookies(): array
    {
        $out = [];
        /** @var list<Cookie> $cookies */
        $cookies = $this->_cookies;

        foreach ($cookies as $cookie) {
            $out[$cookie->getName()] = $cookie->toArray();
        }

        return $out;
    }

    /**
     * Obtenez la CookieCollection à partir de la réponse
     */
    public function getCookieCollection(): CookieCollection
    {
        return $this->_cookies;
    }

    /**
     * Obtenez une nouvelle instance avec la collection de cookies fournie.
     */
    public function withCookieCollection(CookieCollection $cookieCollection): static
    {
        $new           = clone $this;
        $new->_cookies = $cookieCollection;

        return $new;
    }

    /**
     * Créez une nouvelle instance basée sur un fichier.
     *
     * Cette méthode augmentera à la fois le corps et un certain nombre d'en-têtes associés.
     *
     * Si `$_SERVER['HTTP_RANGE']` est défini, une tranche du fichier sera
     * retourné au lieu du fichier entier.
     *
     * ### Touches d'options
     *
     * - nom : autre nom de téléchargement
     * - download : si `true` définit l'en-tête de téléchargement et force le fichier à
     * être téléchargé plutôt qu'affiché en ligne.
     *
     * @param SplFileInfo|string   $file    Chemin d'accès absolu au fichier ou instance de \SplFileInfo.
     * @param array<string, mixed> $options Options Voir ci-dessus.
     *
     * @throws LoadException
     */
    public function withFile(SplFileInfo|string $file, array $options = []): static
    {
        $file = is_string($file) ? $this->validateFile($file) : $file;
        $options += [
            'name'     => null,
            'download' => null,
        ];

        $extension = strtolower($file->getExtension());
        $mapped    = MimeType::getMimeTypeForFile($file->getRealPath());
        if ($extension === '' && $options['download'] === null) {
            $options['download'] = true;
        }

        $new = clone $this;
        if ($mapped) {
            $new = $new->withType($mapped);
        }

        $fileSize = $file->getSize();
        if ($options['download']) {
            $name = $options['name'] ?: $file->getFilename();
            $new  = $new->withDownload($name)
                ->withHeader('Content-Transfer-Encoding', 'binary');
        }

        $new       = $new->withHeader('Accept-Ranges', 'bytes');
        $httpRange = (string) env('HTTP_RANGE');
        if ($httpRange !== '' && $httpRange !== '0') {
            $new->_fileRange($file, $httpRange);
        } else {
            $new = $new->withHeader('Content-Length', (string) $fileSize);
        }
        $new->_file  = $file;
        $new->stream = new Stream(Utils::tryFopen($file->getPathname(), 'rb'));

        return $new;
    }

    /**
     * Méthode pratique pour définir une chaîne dans le corps de la réponse
     *
     * @param string|null $string La chaîne à envoyer
     */
    public function withStringBody(?string $string): static
    {
        $new = clone $this;

        return $new->withBody(Utils::streamFor($string));
    }

    /**
     * Valider qu'un chemin de fichier est un corps de réponse valide.
     *
     * @throws LoadException
     */
    protected function validateFile(string $path): SplFileInfo
    {
        if (str_contains($path, '../') || str_contains($path, '..\\')) {
            throw new LoadException('Le fichier demandé contient `..` et ne sera pas lu.');
        }
        if (! is_file($path)) {
            $path = APP_PATH . $path;
        }

        $file = new SplFileInfo($path);
        if (! $file->isFile() || ! $file->isReadable()) {
            if (on_dev()) {
                throw new LoadException(sprintf('Le fichier demandé %s est introuvable ou illisible.', $path));
            }

            throw new LoadException('Le fichier demandé est introuvable.');
        }

        return $file;
    }

    /**
     * Obtenir le fichier actuel s'il en existe un.
     *
     * @return SplFileInfo|null Le fichier à utiliser dans la réponse ou null
     */
    public function getFile(): ?SplFileInfo
    {
        return $this->_file;
    }

    /**
     * Appliquez une plage de fichiers à un fichier et définissez le décalage de fin.
     *
     * Si une plage non valide est demandée, un code d'état 416 sera utilisé
     * dans la réponse.
     *
     * @param SplFileInfo $file      Le fichier sur lequel définir une plage.
     * @param string      $httpRange La plage à utiliser.
     */
    protected function _fileRange(SplFileInfo $file, string $httpRange): void
    {
        $fileSize = $file->getSize();
        $lastByte = $fileSize - 1;
        $start    = 0;
        $end      = $lastByte;

        preg_match('/^bytes\s*=\s*(\d+)?\s*-\s*(\d+)?$/', $httpRange, $matches);
        if ($matches !== []) {
            $start = $matches[1];
            $end   = $matches[2] ?? '';
        }

        if ($start === '') {
            // Un suffixe plus long que le fichier sélectionne tout le fichier.
            $start = max(0, $fileSize - (int) $end);
            $end   = $lastByte;
        }
        if ($end === '' || (int) $end > $lastByte) {
            // Une position finale au-delà de la fin du fichier sélectionne jusqu'à la fin.
            $end = $lastByte;
        }

        if ($start > $end || $end > $lastByte || $start > $lastByte) {
            $this->_setStatus(StatusCode::RANGE_NOT_SATISFIABLE);
            $this->_setHeader('Content-Range', 'bytes 0-' . $lastByte . '/' . $fileSize);

            return;
        }

        $this->_setHeader('Content-Length', (string) ((int) $end - (int) $start + 1));
        $this->_setHeader('Content-Range', 'bytes ' . $start . '-' . $end . '/' . $fileSize);
        $this->_setStatus(StatusCode::PARTIAL_CONTENT);
        /**
         * @var int $start
         * @var int $end
         */
        $this->_fileRange = [$start, $end];
    }

    /**
     * Retourne un tableau qui peut être utilisé pour décrire l'état interne de cet objet.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'status'          => $this->_status,
            'contentType'     => $this->getType(),
            'headers'         => $this->headers,
            'file'            => $this->_file,
            'fileRange'       => $this->_fileRange,
            'cookies'         => $this->_cookies,
            'cacheDirectives' => $this->_cacheDirectives,
            'body'            => (string) $this->getBody(),
        ];
    }
}
