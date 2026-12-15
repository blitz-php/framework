<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Cli\Commands\Maintenance;

use BlitzPHP\Cli\Console\Command;
use Throwable;

/**
 * Met l'application en mode maintenance.
 */
class Down extends Command
{
    /**
     * {@inheritDoc}
     */
    protected string $group = 'BlitzPHP';

    /**
     * {@inheritDoc}
     */
    protected string $service = 'Mode Maintenance';

    /**
     * {@inheritDoc}
     */
    protected string $name = 'down';

    /**
     * {@inheritDoc}
     */
    protected string $description = "Met l'application en mode maintenance.";

    /**
     * Options de la commande.
     *
     * @var array<string, array<int, mixed>>
     */
    protected array $options = [
        '--redirect'           => ['URL vers laquelle rediriger toutes les requêtes.'],
        '--render'             => ['Vue à pré-rendre pour la page de maintenance (ex: errors/503).'],
        '--retry'              => ['Nombre de secondes avant nouvelle tentative (en-tête Retry-After).'],
        '--refresh'            => ['Nombre de secondes avant rafraîchissement automatique du navigateur (en-tête Refresh).'],
        '--secret'             => ['Jeton secret permettant de contourner le mode maintenance.'],
        '-g|--generate-secret' => ['Génère automatiquement un jeton secret de contournement.'],
        '--status'             => ['Code de statut HTTP renvoyé (503 par défaut).', 503],
        '--message'            => ['Message personnalisé affiché sur la page de maintenance.'],
        '--except'             => ['URIs à exclure du mode maintenance (séparées par des virgules).'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        try {
            $maintenance = service('maintenance');

            if ($maintenance->active()) {
                $this->warn("L'application est déjà en mode maintenance.")->eol();

                return EXIT_SUCCESS;
            }

            $payload = $this->buildPayload();
            $maintenance->activate($payload);

            $this->ok("L'application est maintenant en mode maintenance.")->eol();

            if (! empty($payload['secret'])) {
                $this->info('Jeton de contournement : ' . $payload['secret']);
                $this->write('URL de contournement   : ' . rtrim((string) config('app.base_url', ''), '/') . '/' . ltrim((string) $payload['secret'], '/'))->eol();
            }
        } catch (Throwable $e) {
            $this->error("Impossible d'activer le mode maintenance : {$e->getMessage()}")->eol();

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }

    /**
     * Construit le tableau de métadonnées stocké pour le mode maintenance.
     *
     * @return array<string, mixed>
     */
    protected function buildPayload(): array
    {
        $retry   = $this->option('retry');
        $refresh = $this->option('refresh');
        $status  = (int) ($this->option('status') ?: 503);

        if ($status < 400 || $status >= 600) {
            $status = 503;
        }

        $secret         = $this->option('secret');
        $generateSecret = (bool) ($this->option('generateSecret') ?: $this->option('generate-secret'));
        if ($generateSecret && (empty($secret) || ! is_string($secret))) {
            $secret = bin2hex(random_bytes(16));
        }

        $exceptRaw = $this->option('except');
        $except    = [];
        if (is_string($exceptRaw) && trim($exceptRaw) !== '') {
            $except = array_values(array_filter(array_map('trim', explode(',', $exceptRaw))));
        } elseif (is_array($exceptRaw)) {
            $except = array_values(array_filter(array_map('trim', $exceptRaw)));
        }

        $redirect = $this->option('redirect');
        $message  = $this->option('message');

        $payload = [
            'time'     => time(),
            'retry'    => (is_numeric($retry) && (int) $retry > 0) ? (int) $retry : null,
            'refresh'  => (is_numeric($refresh) && (int) $refresh > 0) ? (int) $refresh : null,
            'secret'   => (is_string($secret) && $secret !== '') ? $secret : null,
            'status'   => $status,
            'redirect' => (is_string($redirect) && $redirect !== '') ? '/' . ltrim($redirect, '/') : null,
            'message'  => (is_string($message) && $message !== '') ? $message : null,
            'except'   => $except,
            'template' => null,
        ];

        $render = $this->option('render');
        if (is_string($render) && trim($render) !== '') {
            $payload['template'] = view(trim($render), $payload)->get();
        }

        return $payload;
    }
}
