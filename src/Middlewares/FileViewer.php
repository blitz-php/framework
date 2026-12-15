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

use BlitzPHP\Filesystem\Adapters\FilesystemAdapter;
use BlitzPHP\Filesystem\Exceptions\FileNotFoundException;
use BlitzPHP\Filesystem\FilesystemManager;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class FileViewer implements MiddlewareInterface
{
    /**
     * Chemin d'accès du fichier qu'on souhaite afficher (relatif au disque résolu).
     */
    protected string $path = '';

    /**
     * Spécifie si le middleware doit directement renvoyer le fichier au navigateur.
     * Si false, une classe fille doit surcharger {@see self::buildResponse()} pour
     * produire la réponse ; sinon une LogicException est levée (fail-fast explicite).
     */
    protected bool $render = true;

    protected ?FilesystemAdapter $disk = null;

    /**
     * Cache-Control appliqué aux fichiers servis (secondes). 0 = pas de header.
     */
    protected int $maxAge = HOUR;

    /**
     * Extensions autorisées à être servies. Tableau vide = tout autoriser
     * (comportement historique). Recommandé de le renseigner en prod.
     *
     * @var list<string>
     */
    protected array $allowedExtensions = [];

    /**
     * Force le Content-Type à partir de l'extension, pour éviter les
     * reniflements MIME (XSS stockée via .html/.svg/.php mal uploadés).
     */
    protected bool $forceMimeType = true;

    public function __construct(protected FilesystemManager $filesystem, protected Response $response)
    {
    }

    /**
     * @param Request $request
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $config = config('filesystems');

        if ([] === ($config['viewable'] ?? [])) {
            return $handler->handle($request);
        }

        $rawPath = trim(urldecode($request->getPath()), '/');

        if (! $this->isSafePath($rawPath)) {
            // Chemin manifestement malveillant : on ne traite pas, on laisse
            // le routing applicatif répondre (ou renvoyer 404).
            return $handler->handle($request);
        }

        [$prefix, $this->path] = $this->splitPath($rawPath);

        if ('' === $prefix || '' === $this->path) {
            return $handler->handle($request);
        }

        // Résolution du disque (la plus longue URL gagne, pour gérer
        //    correctement les URLs imbriquées type /media et /media/uploads)
        $this->disk = $this->resolveDisk($config['disks'] ?? [], $prefix);

        if (null === $this->disk) {
            return $handler->handle($request);
        }

        if (! $this->disk->exists($this->path)) {
            throw FileNotFoundException::fileNotFound($this->path);
        }

        if (! $this->isExtensionAllowed($this->path)) {
            throw FileNotFoundException::fileNotFound($this->path);
        }

        return $this->buildResponse($request);
    }

    /**
     * Construit la réponse HTTP à partir du fichier courant.
     * Surchargeable par une classe fille (ex. watermark, contrôle d'accès, etc.).
     */
    protected function buildResponse(Request $request): ResponseInterface
    {
        if ('' === $this->path || null === $this->disk) {
            throw new \LogicException(
                'FileViewer::buildResponse() ne peut être appelé sans chemin et disque résolus.'
            );
        }

        $absolutePath = $this->disk->path($this->path);

        $response = $request->boolean('download')
            ? $this->response->download($absolutePath)
            : $this->response->file($absolutePath);

        return $this->decorateResponse($response, $absolutePath);
    }

    /**
     * Ajoute les headers de cache et force éventuellement le Content-Type.
     * Surchargeable.
     */
    protected function decorateResponse(ResponseInterface $response, string $absolutePath): ResponseInterface
    {
        if ($this->forceMimeType) {
            $mime = $this->guessMimeType($absolutePath);
            if (null !== $mime) {
                $response = $response->withHeader('Content-Type', $mime);
            }
        }

        if ($this->maxAge > 0) {
            $response = $response->withHeader(
                'Cache-Control',
                sprintf('public, max-age=%d', $this->maxAge)
            );
        }

        // Anti-sniffing : empêche IE/Chrome de deviner un type différent
        $response = $response->withHeader('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * Rejette les chemins contenant des segments de traversée ou des
     * caractères de contrôle. Défense en profondeur : le disque doit
     * aussi sandboxer, mais on ne s'y fie pas seul.
     */
    protected function isSafePath(string $path): bool
    {
        if ('' === $path) {
            return false;
        }

        // Caractères de contrôle (y compris NUL) : jamais légitimes dans une URL
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return false;
        }

        // Segments . / .. / vides
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Sépare préfixe et chemin relatif, sans index manquant.
     *
     * @return array{0: string, 1: string}
     */
    protected function splitPath(string $path): array
    {
        $pos = strpos($path, '/');

        if (false === $pos) {
            return [$path, ''];
        }

        return [substr($path, 0, $pos), substr($path, $pos + 1)];
    }

    /**
     * Sélectionne le disque dont l'URL est la plus spécifique (la plus longue)
     * pour éviter les collisions entre URLs imbriquées.
     *
     * @param array<string, array{url?: string}> $disks
     */
    protected function resolveDisk(array $disks, string $prefix): ?FilesystemAdapter
    {
        $bestName = null;
        $bestLen  = -1;

        foreach ($disks as $name => $disk) {
            $url = trim($disk['url'] ?? '', '/');

            // str_ends_with($url, '') renverrait toujours true : on exclut
            // le préfixe vide (déjà géré en amont) et les URLs vides.
            if ('' === $url || ! str_ends_with($url, $prefix)) {
                continue;
            }

            if (strlen($url) > $bestLen) {
                $bestLen  = strlen($url);
                $bestName = $name;
            }
        }

        return null === $bestName ? null : $this->filesystem->disk($bestName);
    }

    protected function isExtensionAllowed(string $path): bool
    {
        if ([] === $this->allowedExtensions) {
            return true;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, $this->allowedExtensions, true);
    }

    protected function guessMimeType(string $absolutePath): ?string
    {
        if (! function_exists('mime_content_type')) {
            return null;
        }

        $mime = @mime_content_type($absolutePath);

        // Liste noire : ne jamais laisser le navigateur interpréter ces types
        // comme du contenu actif, même si l'extension est autorisée.
        $dangerous = [
            'text/html',
            'application/xhtml+xml',
            'application/x-php',
            'text/x-php',
            'application/javascript',
            'text/javascript',
        ];

        if ($mime === false || in_array($mime, $dangerous, true)) {
            return 'application/octet-stream';
        }

        return $mime;
    }
}
