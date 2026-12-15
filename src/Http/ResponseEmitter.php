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
use BlitzPHP\Session\Cookie\Cookie;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Émetteur de réponse
 *
 * Émet une réponse à l'API du serveur PHP.
 *
 * Cet émetteur offre quelques changements par rapport aux émetteurs proposés par
 * diactors :
 *
 * - Les cookies sont émis en utilisant setcookie() pour ne pas entrer en conflit avec ext/session
 * - Pour les serveurs fastcgi avec PHP-FPM, session_write_close() est appelé simplement
 * avant fastcgi_finish_request() pour s'assurer que les données de session sont enregistrées
 * correctement (en particulier sur les backends de session plus lents).
 *
 * @credit      CakePHP 4.0 (Cake\Http\ResponseEmitter)
 */
class ResponseEmitter
{
    /**
     * Constructeur
     *
     * @param int  $maxBufferLength    Taille maximale de la mémoire tampon de sortie pour chaque itération.
     * @param bool $flushOutputBuffers Supprimer les tampons de sortie imbriqués avant d'émettre des corps en direct.
     */
    public function __construct(
        protected int $maxBufferLength = 8192,
        protected bool $flushOutputBuffers = false,
    ) {
    }

    /**
     * Émet une réponse.
     *
     * Émet une réponse, comprenant la ligne d'état, les en-têtes et le corps du message,
     * en fonction de l'environnement.
     *
     * @param bool|null $bodyIsRange Indique si Content-Range est déjà appliqué au corps.
     */
    public function emit(ResponseInterface $response, ?bool $bodyIsRange = null): bool
    {
        if ($this->flushOutputBuffers && ! $response->getBody()->isSeekable()) {
            $this->drainOutputBuffers();
        }

        $file = '';
        $line = 0;

        if (headers_sent($file, $line)) {
            $message = "Impossible d'émettre les en-têtes. En-têtes envoyés dans le fichier={$file} ligne={$line}";
            if (on_dev()) {
                trigger_error($message, E_USER_WARNING);
            }

            logger()->warning($message);
        }

        $this->emitStatusLine($response);
        $this->emitHeaders($response);
        $this->flush();

        $statusCode = $response->getStatusCode();
        $range      = $statusCode >= 200 && ! in_array($statusCode, [StatusCode::NO_CONTENT, 205, StatusCode::NOT_MODIFIED], true)
            ? $this->parseContentRange($response->getHeaderLine('Content-Range'))
            : false;

        if (is_array($range) && $bodyIsRange === null) {
            $body        = $response->getBody();
            $size        = $body->getSize();
            $bodyIsRange = $body->isReadable() && ($size === null || $size === $range[2] - $range[1] + 1);
        }

        if (is_array($range) && ! $bodyIsRange) {
            $this->emitBodyRange($range, $response);
        } else {
            $this->emitBody($response);
        }

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        return true;
    }

    /**
     * Émettre des en-têtes de réponse.
     *
     * Boucle à travers chaque en-tête, émettant chacun ; si la valeur d'en-tête
     * est un tableau avec plusieurs valeurs, garantit que chacune est envoyée
     * de manière à créer des en-têtes agrégés (au lieu de remplacer
     * la précédente).
     */
    public function emitHeaders(ResponseInterface $response): void
    {
        $cookies = [];
        if ($response instanceof Response) {
            $cookies = iterator_to_array($response->getCookieCollection());
        }

        foreach ($response->getHeaders() as $name => $values) {
            if (strtolower($name) === 'set-cookie') {
                $cookies = array_merge($cookies, $values);

                continue;
            }
            $first = true;

            foreach ($values as $value) {
                header(sprintf(
                    '%s: %s',
                    $name,
                    $value,
                ), $first);
                $first = false;
            }
        }

        $this->emitCookies($cookies);
    }

    /**
     * Emet le corps du message.
     */
    protected function emitBody(ResponseInterface $response): void
    {
        $body = $response->getBody();
        if ($response->getStatusCode() < 200 || in_array($response->getStatusCode(), [StatusCode::NO_CONTENT, 205, StatusCode::NOT_MODIFIED], true)) {
            if (! $body->isSeekable()) {
                $body->close();
            }

            return;
        }

        if (! $body->isReadable()) {
            echo $body;

            return;
        }

        $live = ! $body->isSeekable();
        if (! $live) {
            $body->rewind();
        }

        try {
            do {
                $chunk = $body->read($this->maxBufferLength);
                $eof   = $body->eof();
                if ($chunk === '' && ! $eof) {
                    throw new RuntimeException(
                        'Impossible d\'émettre un flux qui ne renvoie aucune donnée avant EOF ; utilisez un flux bloquant.',
                    );
                }
                echo $chunk;
                if ($live && ob_get_level() <= 1) {
                    if (ob_get_level() === 1) {
                        ob_flush();
                    }
                    flush();
                }
            } while (! $eof);
        } finally {
            if ($live) {
                $body->close();
            }
        }
    }

    /**
     * Vide les tampons de sortie imbriqués avant le streaming, en conservant le tampon externe.
     */
    protected function drainOutputBuffers(): void
    {
        $buffers = ob_get_status(true);

        foreach (array_slice($buffers, 1) as $buffer) {
            if (! ($buffer['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE)) {
                throw new RuntimeException('Impossible de vider un tampon de sortie non supprimable.');
            }
        }

        if (isset($buffers[0]) && ! ($buffers[0]['flags'] & PHP_OUTPUT_HANDLER_FLUSHABLE)) {
            throw new RuntimeException('Impossible de vider le tampon de sortie externe.');
        }

        while (ob_get_level() > 1) {
            $buffer = ob_get_status();
            if ($buffer['buffer_used'] > 0 && $buffer['name'] !== 'default output handler') {
                throw new RuntimeException('Videz les gestionnaires de sortie personnalisés non vides avant d\'émettre une réponse en direct.');
            }
            if (ob_get_length() === 0) {
                ob_end_clean();
            } else {
                ob_end_flush();
            }
        }
    }

    /**
     * Émettre une plage du corps du message.
     *
     * @param array $range La plage de données à émettre
     */
    protected function emitBodyRange(array $range, ResponseInterface $response): void
    {
        [, $first, $last] = $range;

        $body = $response->getBody();

        if (! $body->isSeekable()) {
            $contents = $body->getContents();
            echo substr($contents, $first, $last - $first + 1);

            return;
        }

        $body->seek($first);
        $pos    = 0;
        $length = $last - $first + 1; /** @var int $length */

        while (! $body->eof() && $pos < $length) {
            $chunk = $body->read(min($this->maxBufferLength, $length - $pos));
            if ($chunk === '') {
                break;
            }

            echo $chunk;
            $pos += strlen($chunk);
        }
    }

    /**
     * Émettre la ligne d'état.
     *
     * Émet la ligne d'état en utilisant la version du protocole et le code d'état de
     * la réponse; si une expression de raison est disponible, elle est également émise.
     */
    protected function emitStatusLine(ResponseInterface $response): void
    {
        $reasonPhrase = $response->getReasonPhrase();
        header(sprintf(
            'HTTP/%s %d%s',
            $response->getProtocolVersion(),
            $response->getStatusCode(),
            ($reasonPhrase !== '' && $reasonPhrase !== '0' ? ' ' . $reasonPhrase : ''),
        ));
    }

    /**
     * émettre des cookies en utilisant setcookie()
     *
     * @param list<CookieInterface|string> $cookies Un tableau d'en-têtes Set-Cookie.
     */
    protected function emitCookies(array $cookies): void
    {
        foreach ($cookies as $cookie) {
            $this->setCookie($cookie);
        }
    }

    /**
     * Methode d'aide pour definir le cookie.
     */
    protected function setCookie(CookieInterface|string $cookie): bool
    {
        if (is_string($cookie)) {
            $cookie = Cookie::createFromHeaderString($cookie, ['path' => '']);
        }

        return setcookie($cookie->getName(), $cookie->getScalarValue(), $cookie->getOptions());
    }

    /**
     * Boucle à travers le tampon de sortie, en vidant chacun, avant d'émettre
     * la réponse.
     *
     * @param int|null $maxBufferLevel Vide jusqu'à ce niveau de tampon.
     */
    protected function flush(?int $maxBufferLevel = null): void
    {
        $maxBufferLevel ??= ob_get_level();

        while (ob_get_level() > $maxBufferLevel) {
            ob_end_flush();
        }
    }

    /**
     * Analyser l'en-tête de la plage de contenu
     * https://www.w3.org/Protocols/rfc2616/rfc2616-sec14.html#sec14.16
     *
     * @param string $header L'en-tête Content-Range à analyser.
     *
     * @return array|false [unité, premier, dernier, longueur] ; renvoie faux si non
     *                     une plage de contenu ou une plage de contenu non valide est fournie
     */
    protected function parseContentRange(string $header): array|false
    {
        if (preg_match('/(?P<unit>[\w]+)\s+(?P<first>\d+)-(?P<last>\d+)\/(?P<length>\d+|\*)/', $header, $matches)) {
            return [
                $matches['unit'],
                (int) $matches['first'],
                (int) $matches['last'],
                $matches['length'] === '*' ? '*' : (int) $matches['length'],
            ];
        }

        return false;
    }
}
