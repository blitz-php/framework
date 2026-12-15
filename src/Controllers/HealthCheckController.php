<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Controllers;

use BlitzPHP\Contracts\Http\StatusCode;
use BlitzPHP\Enums\Method;
use BlitzPHP\Event\Event;
use Closure;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Contrôleur de vérification de santé de l'application (Health Check).
 */
class HealthCheckController extends BaseController
{
    /**
     * Sondes personnalisées enregistrées pour diagnostiquer la disponibilité de l'application.
     *
     * @var array<string, Closure>
     */
    protected static array $checks = [];

    /**
     * Enregistre une sonde de santé nommée exécutée lors des appels à `/up`.
     */
    public static function check(string $name, Closure $callback): void
    {
        static::$checks[$name] = $callback;
    }

    /**
     * Retourne les sondes de santé enregistrées.
     *
     * @return array<string, Closure>
     */
    public static function getChecks(): array
    {
        return static::$checks;
    }

    /**
     * Supprime toutes les sondes enregistrées (principalement utile pour les tests).
     */
    public static function flushChecks(): void
    {
        static::$checks = [];
    }

    /**
     * Exécute le diagnostic de disponibilité et retourne une réponse HTTP 200 ou 503.
     */
    public function index(): ResponseInterface
    {
        $startTime    = microtime(true);
        $healthy      = true;
        $errorMessage = null;
        $checkResults = [];

        try {
            if (! $this->dispatchDiagnosingEvent()) {
                $healthy      = false;
                $errorMessage = 'Diagnostic de santé refusé par un écouteur.';
            }
        } catch (Throwable $e) {
            $healthy      = false;
            $errorMessage = $e->getMessage();
            service('logger')->error($e);
        }

        $container = service('container');

        foreach (static::$checks as $name => $callback) {
            try {
                $ok = $container->call($callback);

                if ($ok === false) {
                    $healthy               = false;
                    $checkResults[$name]   = 'fail';
                    $errorMessage        ??= sprintf('La sonde de santé "%s" a échoué.', $name);
                } else {
                    $checkResults[$name] = 'ok';
                }
            } catch (Throwable $e) {
                $healthy             = false;
                $checkResults[$name] = 'fail';
                $errorMessage      ??= $e->getMessage();
                service('logger')->error($e);
            }
        }

        $durationMs = round((microtime(true) - $startTime) * 1000, 2);
        $status     = $healthy ? StatusCode::OK : StatusCode::SERVICE_UNAVAILABLE;

        $response = $this->response
            ->withStatus($status)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');

        if (strtoupper($this->request->getMethod()) === Method::HEAD) {
            return $response->withStringBody('');
        }

        if ($this->wantsJsonResponse()) {
            $payload = [
                'status'      => $healthy ? 'up' : 'down',
                'timestamp'   => date(DATE_ATOM),
                'duration_ms' => $durationMs,
            ];

            if ($checkResults !== []) {
                $payload['checks'] = $checkResults;
            }

            if (! $healthy) {
                $payload['message'] = (on_dev() || config('app.debug'))
                    ? ($errorMessage ?: 'Service indisponible.')
                    : 'Service indisponible.';
            }

            return $response
                ->withType('application/json')
                ->withStringBody(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        return $response
            ->withType('text/html')
            ->withStringBody($this->renderHtml($healthy, $durationMs, $checkResults, $errorMessage));
    }

    /**
     * Détermine si le client attend une réponse JSON.
     */
    protected function wantsJsonResponse(): bool
    {
        return $this->request->expectsJson()
            || $this->request->isJson()
            || $this->request->is('ajax');
    }

    /**
     * Exécute les écouteurs `'health:diagnosing'` sans avaler leurs exceptions.
     */
    protected function dispatchDiagnosingEvent(): bool
    {
        $priorityGroups = service('event')->getListeners('health:diagnosing');

        if ($priorityGroups === []) {
            return true;
        }

        krsort($priorityGroups, SORT_NUMERIC);
        $event = class_exists(Event::class)
            ? new Event('health:diagnosing', $this, ['request' => $this->request])
            : $this->request;

        foreach ($priorityGroups as $callbacks) {
            $items = is_callable($callbacks) ? [$callbacks] : (is_array($callbacks) ? $callbacks : []);

            foreach ($items as $callback) {
                $result = $callback($event);

                if ($result === false) {
                    return false;
                }

                if ($event instanceof Event && $event->isPropagationStopped()) {
                    return true;
                }
            }
        }

        return true;
    }

    /**
     * Génère la page HTML autonome du diagnostic de santé.
     *
     * @param array<string, string> $checks
     */
    protected function renderHtml(bool $healthy, float $durationMs, array $checks, ?string $errorMessage): string
    {
        $title   = $healthy ? 'Application opérationnelle' : 'Service indisponible';
        $badge   = $healthy ? 'UP' : 'DOWN';
        $color   = $healthy ? '#16a34a' : '#dc2626';
        $bgBadge = $healthy ? '#dcfce7' : '#fee2e2';

        $detailsHtml = '';
        if ($checks !== []) {
            $items = '';
            foreach ($checks as $name => $state) {
                $stateColor = $state === 'ok' ? '#16a34a' : '#dc2626';
                $items .= sprintf(
                    '<li><span>%s</span><strong style="color:%s">%s</strong></li>',
                    esc((string) $name),
                    $stateColor,
                    esc(strtoupper($state))
                );
            }
            $detailsHtml = '<ul class="checks">' . $items . '</ul>';
        }

        $errorHtml = '';
        if (! $healthy && (on_dev() || config('app.debug')) && $errorMessage) {
            $errorHtml = '<p class="error">' . esc($errorMessage) . '</p>';
        }

        return <<<HTML
            <!DOCTYPE html>
            <html lang="fr">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>{$title}</title>
                <style>
                    body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
                    .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 2rem 2.5rem; max-width: 440px; width: 90%; box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06); }
                    .row { display: flex; align-items: center; gap: .75rem; }
                    .badge { display: inline-flex; align-items: center; padding: .25rem .65rem; border-radius: 9999px; font-size: .75rem; font-weight: 700; color: {$color}; background: {$bgBadge}; }
                    h1 { margin: 0; font-size: 1.2rem; }
                    .meta { margin: .75rem 0 0; font-size: .9rem; color: #64748b; }
                    .checks { list-style: none; padding: .75rem 0 0; margin: 1rem 0 0; border-top: 1px solid #e2e8f0; }
                    .checks li { display: flex; justify-content: space-between; padding: .3rem 0; font-size: .9rem; }
                    .error { margin: .75rem 0 0; font-size: .85rem; color: #b91c1c; background: #fef2f2; padding: .5rem .75rem; border-radius: 6px; }
                </style>
            </head>
            <body>
                <main class="card">
                    <div class="row">
                        <span class="badge">{$badge}</span>
                        <h1>{$title}</h1>
                    </div>
                    <p class="meta">Temps de réponse : {$durationMs} ms</p>
                    {$errorHtml}
                    {$detailsHtml}
                </main>
            </body>
            </html>
            HTML;
    }
}
