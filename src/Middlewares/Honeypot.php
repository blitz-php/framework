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

use BlitzPHP\Exceptions\HoneypotException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Verifie si le champ Honeypt est vide. si ce n'est pas le cas, il s'agit d'un robot
 * 
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Filters\Honeypot</a>
 * @credit <a href="https://codeigniter.com">CodeIgniter4 - CodeIgniter\Honeypot\Honeypot</a>
 */
class Honeypot implements MiddlewareInterface
{
    private object $config;

    public function __construct(array $config = [])
    {
        if ($config === []) {
            $config = config('honeypot');
        }

        $this->config = (object) $config;

        if ($this->config->container === '' || ! str_contains($this->config->container, '{template}')) {
            $this->config->container = '<div style="display:none">{template}</div>';
        }

        if ($this->config->template === '') {
            throw HoneypotException::noTemplate();
        }

        if ($this->config->name === '') {
            throw HoneypotException::noNameField();
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->hasContent($request)) {
            throw HoneypotException::isBot();
        }

        return $this->attachHoneypot($handler->handle($request));
    }

    /**
     * Checks the request if honeypot field has data.
     */
    protected function hasContent(ServerRequestInterface $request): bool
    {
        $value = $request->getParsedBody()[$this->config->name] ?? null;

        return ! in_array($value, [null, false, 0, 0.0, '', '0', []], true);
    }

     /**
     * Attaches Honeypot template to response.
     */
    protected function attachHoneypot(ResponseInterface $response): ResponseInterface
    {
        if (empty($bodyBefore = $response->getBody()->getContents())) {
            return $response;
        }

        /* if ($response->getCSP()->enabled()) {
            // Add id attribute to the container tag.
            $this->config->container = str_ireplace(
                '>{template}',
                ' id="' . $this->config->container_id . '">{template}',
                $this->config->container,
            );
        } */

        $prepField = $this->prepareTemplate($this->config->template);

        $bodyAfter  = str_ireplace('</form>', $prepField . '</form>', $bodyBefore);

        /* if ($response->getCSP()->enabled() && ($bodyBefore !== $bodyAfter)) {
            // Add style tag for the container tag in the head tag.
            $style     = '<style ' . csp_style_nonce() . '>#' . $this->config->container_id . ' { display:none }</style>';
            $bodyAfter = str_ireplace('</head>', $style . '</head>', $bodyAfter);
        } */

        return $response->withBody(Utils::streamFor($bodyAfter));
    }

    /**
     * Prepares the template by adding label
     * content and field name.
     */
    protected function prepareTemplate(string $template): string
    {
        $template = str_ireplace('{label}', $this->config->label, $template);
        $template = str_ireplace('{name}', $this->config->name, $template);

        if ($this->config->hidden) {
            return str_ireplace('{template}', $template, $this->config->container);
        }

        return $template;
    }
}
