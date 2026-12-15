<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Debug\Toolbar\Collectors;

/**
 * Collecteur de fichiers pour la barre d'outils de débogage
 *
 * @credit	<a href="https://codeigniter.com">CodeIgniter 4.2 - CodeIgniter\Debug\Toolbar\Collectors\Files</a>
 */
class FilesCollector extends BaseCollector
{
    /**
     * {@inheritDoc}
     */
    protected bool $hasTimeline = false;

    /**
     * {@inheritDoc}
     */
    protected bool $hasTabContent = true;

    /**
     * {@inheritDoc}
     */
    protected string $title = 'Fichiers';

    /**
     * {@inheritDoc}
     */
    public function getTitleDetails(): string
    {
        return '( ' . count($this->includeFiles()) . ' )';
    }

    /**
     * {@inheritDoc}
     *
     * @return array{
     *  coreFiles: list<array{path: string, name: string}>,
     *  userFiles: list<array{path: string, name: string}>,
     *  blitzFiles: list<array{path: string, name: string}>,
     *  vendorFiles: list<array{path: string, name: string}>,
     *  countCoreFiles: int,
     *  countUserFiles: int,
     *  countBlitzFiles: int,
     *  countVendorFiles: int,
     * }
     */
    public function display(): array
    {
        $rawFiles    = $this->includeFiles();
        $coreFiles   = [];
        $userFiles   = [];
        $blitzFiles  = [];
        $vendorFiles = [];

        foreach ($rawFiles as $file) {
            $path = clean_path($file);

            if (str_contains($path, 'SYST_PATH')) {
                $coreFiles[] = [
                    'path' => $path,
                    'name' => basename($file),
                ];
            } elseif (str_contains($path, 'BLITZ_PATH')) {
                $blitzFiles[] = [
                    'path' => $path,
                    'name' => basename($file),
                ];
            } elseif (str_contains($path, 'VENDOR_PATH')) {
                $vendorFiles[] = [
                    'path' => $path,
                    'name' => basename($file),
                ];
            } else {
                $userFiles[] = [
                    'path' => $path,
                    'name' => basename($file),
                ];
            }
        }

        sort($userFiles);
        sort($coreFiles);
        sort($blitzFiles);
        sort($vendorFiles);

        return [
            'coreFiles'        => $coreFiles,
            'countCoreFiles'   => count($coreFiles),
            'blitzFiles'       => $blitzFiles,
            'countBlitzFiles'  => count($blitzFiles),
            'userFiles'        => $userFiles,
            'countUserFiles'   => count($userFiles),
            'vendorFiles'      => $vendorFiles,
            'countVendorFiles' => count($vendorFiles),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getBadgeValue(): int
    {
        return count($this->includeFiles());
    }

    /**
     * {@inheritDoc}
     *
     * Icon from https://icons8.com - 1em package
     */
    public function icon(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYCAYAAADgdz34AAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAJcEhZcwAADsMAAA7DAcdvqGQAAAGBSURBVEhL7ZQ9S8NQGIVTBQUncfMfCO4uLgoKbuKQOWg+OkXERRE1IAXrIHbVDrqIDuLiJgj+gro7S3dnpfq88b1FMTE3VZx64HBzzvvZWxKnj15QCcPwCD5HUfSWR+JtzgmtsUcQBEva5IIm9SwSu+95CAWbUuy67qBa32ByZEDpIaZYZSZMjjQuPcQUq8yEyYEb8FSerYeQVGbAFzJkX1PyQWLhgCz0BxTCekC1Wp0hsa6yokzhed4oje6Iz6rlJEkyIKfUEFtITVtQdAibn5rMyaYsMS+a5wTv8qeXMhcU16QZbKgl3hbs+L4/pnpdc87MElZgq10p5DxGdq8I7xrvUWUKvG3NbSK7ubngYzdJwSsF7TiOh9VOgfcEz1UayNe3JUPM1RWC5GXYgTfc75B4NBmXJnAtTfpABX0iPvEd9ezALwkplCFXcr9styiNOKc1RRZpaPM9tcqBwlWzGY1qPL9wjqRBgF5BH6j8HWh2S7MHlX8PrmbK+k/8PzjOOzx1D3i1pKTTAAAAAElFTkSuQmCC';
    }

    /**
     * @internal Utilisée pour les tests uniquement
     */
    protected function includeFiles(): array
    {
        return get_included_files();
    }
}
