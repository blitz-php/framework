<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Middlewares;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Génère un identifiant de requête unique pour chaque requête entrante et l'ajoute au contexte de la requête.
 * Si la requête entrante contient déjà l'en-tête `X-Request-ID`, celui-ci est utilisé à la place.
 *
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Filters\RequestId</a>
 */
class RequestId implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $requestId = trim($request->getHeaderLine('X-Request-ID'));

        if (! $this->isValidRequestId($requestId)) {
            $requestId = bin2hex(random_bytes(16));
        }

        context()->set('request_id', $requestId);

        $response = $handler->handle($request->withHeader('X-Request-ID', $requestId));

        if (context()->has('request_id')) {
            $response = $response->withHeader('X-Request-ID', context()->get('request_id'));
        }

        return $response;
    }

    private function isValidRequestId(string $requestId): bool
    {
        if ($requestId === '') {
            return false;
        }

        if (strlen($requestId) > 64) {
            return false;
        }

        return preg_match('/^[A-Za-z0-9._:-]+$/', $requestId) === 1;
    }
}
