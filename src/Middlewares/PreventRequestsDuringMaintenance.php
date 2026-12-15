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

use BlitzPHP\Container\Services;
use BlitzPHP\Contracts\Http\StatusCode;
use BlitzPHP\Http\Request;
use BlitzPHP\Maintenance\MaintenanceModeBypassCookie;
use BlitzPHP\Utilities\String\Text;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Bloque les requêtes HTTP entrantes lorsque l'application est en mode maintenance.
 */
class PreventRequestsDuringMaintenance extends BaseMiddleware implements MiddlewareInterface
{
    /**
     * Liste des URIs exclues du mode maintenance pour ce middleware.
     *
     * @var list<string>
     */
    protected array $except = [];

    /**
     * {@inheritDoc}
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $maintenance = Services::maintenance();

        if (! $maintenance->active()) {
            return $handler->handle($request);
        }

        $data = $maintenance->data();
        $path = trim($request->getUri()->getPath(), '/');

        if (! empty($data['secret']) && is_string($data['secret'])) {
            $secret = trim($data['secret'], '/');

            if ($secret !== '' && $path === $secret) {
                return $this->bypassResponse($data['secret']);
            }

            if ($this->hasValidBypassCookie($request, $data['secret'])) {
                return $handler->handle($request);
            }
        }

        if ($this->inExceptArray($request, $maintenance->getExcludedUris(), $data)) {
            return $handler->handle($request);
        }

        if (! empty($data['redirect']) && is_string($data['redirect'])) {
            $redirect = '/' . ltrim($data['redirect'], '/');
            $reqPath  = '/' . $path;

            if ($reqPath !== $redirect) {
                return Services::response(false)
                    ->withStatus(StatusCode::FOUND)
                    ->withHeader('Location', $redirect)
                    ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
            }
        }

        return $this->renderMaintenanceResponse($request, $data);
    }

    /**
     * Génère la réponse de redirection vers `/` avec le cookie signé de contournement.
     */
    protected function bypassResponse(string $secret): ResponseInterface
    {
        $cookie = MaintenanceModeBypassCookie::create($secret);

        return Services::response(false)
            ->withStatus(StatusCode::FOUND)
            ->withHeader('Location', '/')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withCookie($cookie);
    }

    /**
     * Vérifie si la requête possède un cookie de contournement valide.
     */
    protected function hasValidBypassCookie(ServerRequestInterface $request, string $secret): bool
    {
        $cookies = $request->getCookieParams();
        $value   = $cookies[MaintenanceModeBypassCookie::COOKIE_NAME] ?? '';

        return is_string($value) && MaintenanceModeBypassCookie::isValid($value, $secret);
    }

    /**
     * Détermine si la requête correspond à une URI exclue du mode maintenance.
     *
     * @param list<string>         $configuredExcept
     * @param array<string, mixed> $data
     */
    protected function inExceptArray(ServerRequestInterface $request, array $configuredExcept, array $data): bool
    {
        $uris = array_merge($this->except, $configuredExcept, (array) ($data['except'] ?? []));

        if ($uris === []) {
            return false;
        }

        $rawPath = $request->getUri()->getPath();
        $path    = $rawPath === '/' ? '/' : trim($rawPath, '/');

        foreach ($uris as $pattern) {
            if (! is_string($pattern) || $pattern === '') {
                continue;
            }

            $pattern = $pattern === '/' ? '/' : trim($pattern, '/');

            if ($pattern === $path || Text::is($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Construit la réponse HTTP (HTML ou JSON) affichée durant la maintenance.
     *
     * @param array<string, mixed> $data
     */
    protected function renderMaintenanceResponse(ServerRequestInterface $request, array $data): ResponseInterface
    {
        $status = (int) ($data['status'] ?? StatusCode::SERVICE_UNAVAILABLE);
        if ($status < 400 || $status >= 600) {
            $status = StatusCode::SERVICE_UNAVAILABLE;
        }

        $response = Services::response(false)
            ->withStatus($status)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');

        if (! empty($data['retry']) && is_numeric($data['retry'])) {
            $response = $response->withHeader('Retry-After', (string) (int) $data['retry']);
        }

        if (! empty($data['refresh']) && is_numeric($data['refresh'])) {
            $response = $response->withHeader('Refresh', (string) (int) $data['refresh']);
        }

        if ($this->wantsJson($request)) {
            $payload = [
                'status'  => $status,
                'message' => ! empty($data['message']) ? (string) $data['message'] : 'Service temporairement indisponible pour maintenance.',
            ];

            if (! empty($data['retry']) && is_numeric($data['retry'])) {
                $payload['retry_after'] = (int) $data['retry'];
            }

            return $response
                ->withType('application/json')
                ->withStringBody(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        if (! empty($data['template']) && is_string($data['template'])) {
            $html = $data['template'];
        } else {
            $html = $this->renderTemplate($status, $data);
        }

        return $response
            ->withType('text/html')
            ->withStringBody($html);
    }

    /**
     * Détermine si le client attend une réponse JSON.
     */
    protected function wantsJson(ServerRequestInterface $request): bool
    {
        if ($request instanceof Request) {
            return $request->expectsJson() || $request->isJson() || $request->is('ajax');
        }

        $accept = strtolower($request->getHeaderLine('Accept'));

        return str_contains($accept, 'application/json') || str_contains($accept, '+json');
    }

    /**
     * Rend la vue d'erreur personnalisée de l'application ou la vue intégrée par défaut.
     *
     * @param array<string, mixed> $data
     */
    protected function renderTemplate(int $status, array $data): string
    {
        $errorViewDir = (string) config('exceptions.error_view_path', VIEW_PATH . 'errors');
        $candidates   = [
            rtrim($errorViewDir, '/\\') . DIRECTORY_SEPARATOR . $status . '.php',
            rtrim($errorViewDir, '/\\') . DIRECTORY_SEPARATOR . '503.php',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Maintenance' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . '503.php',
        ];

        foreach ($candidates as $file) {
            if (is_file($file)) {
                return $this->evaluateTemplate($file, [
                    'status'  => $status,
                    'message' => $data['message'] ?? null,
                    'retry'   => $data['retry'] ?? null,
                    'refresh' => $data['refresh'] ?? null,
                    'data'    => $data,
                ]);
            }
        }

        return '<h1>503 - Maintenance en cours</h1>';
    }

    /**
     * Évalue un fichier de vue PHP de manière isolée.
     *
     * @param array<string, mixed> $variables
     */
    protected function evaluateTemplate(string $__templateFile, array $variables): string
    {
        $renderer = static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            include $__file;

            return (string) ob_get_clean();
        };

        return $renderer($__templateFile, $variables);
    }
}
