<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Contracts\Maintenance;

/**
 * Contrat des gestionnaires de mode maintenance.
 */
interface MaintenanceModeInterface
{
    /**
     * Active le mode maintenance avec les métadonnées fournies.
     *
     * @param array<string, mixed> $payload
     */
    public function activate(array $payload): void;

    /**
     * Désactive le mode maintenance.
     */
    public function deactivate(): void;

    /**
     * Détermine si l'application est actuellement en mode maintenance.
     */
    public function active(): bool;

    /**
     * Retourne les données de configuration du mode maintenance actif.
     *
     * @return array<string, mixed>
     */
    public function data(): array;
}
