<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Maintenance\Handlers;

use BlitzPHP\Contracts\Maintenance\MaintenanceModeInterface;

/**
 * Gestionnaire du mode maintenance basé sur un fichier local.
 */
class FileHandler implements MaintenanceModeInterface
{
    /**
     * Chemin complet vers le fichier témoin de maintenance.
     */
    protected string $path;

    /**
     * Initialise le gestionnaire fichier.
     */
    public function __construct(?string $path = null)
    {
        $this->path = $path ?: (FRAMEWORK_STORAGE_PATH . 'down');
    }

    /**
     * {@inheritDoc}
     */
    public function activate(array $payload): void
    {
        $directory = dirname($this->path);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents(
            $this->path,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            LOCK_EX,
        );

        if (! empty($payload['template']) && is_string($payload['template'])) {
            file_put_contents(
                $this->templatePath(),
                $this->compileTemplate($payload['template']),
                LOCK_EX,
            );
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deactivate(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }

        $templatePath = $this->templatePath();

        if (is_file($templatePath)) {
            @unlink($templatePath);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function active(): bool
    {
        return is_file($this->path);
    }

    /**
     * {@inheritDoc}
     */
    public function data(): array
    {
        if (! $this->active()) {
            return [];
        }

        $contents = @file_get_contents($this->path);

        if (! is_string($contents) || $contents === '') {
            return [];
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Retourne le chemin vers le fichier témoin de maintenance.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Retourne le chemin vers le fichier de template pré-rendu éventuel.
     */
    public function templatePath(): string
    {
        return dirname($this->path) . DIRECTORY_SEPARATOR . 'maintenance.php';
    }

    /**
     * Encapsule le rendu HTML pré-compilé dans un fichier PHP autonome.
     */
    protected function compileTemplate(string $html): string
    {
        return "<?php\n\nreturn " . var_export($html, true) . ";\n";
    }
}
