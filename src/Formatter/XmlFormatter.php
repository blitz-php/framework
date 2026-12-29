<?php

declare(strict_types=1);

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Formatter;

use BlitzPHP\Exceptions\FormatException;
use BlitzPHP\Utilities\String\Inflector;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMText;

/**
 * Formateur de données XML basé sur DOMDocument / libxml.
 */
class XmlFormatter implements FormatterInterface
{
    private readonly DataNormalizer $normalizer;

    public function __construct(
        private string $rootNode = 'xml',
        private string $encoding = 'utf-8',
        private bool $prettyPrint = false,
        private string $attributesKey = '@attributes',
        private string $valueKey = '@value',
        private string $defaultItemNode = 'item',
        ?DataNormalizer $normalizer = null,
    ) {
        if (! extension_loaded('dom') || ! extension_loaded('libxml')) {
            throw FormatException::missingExtension('dom');
        }

        $this->normalizer = $normalizer ?? new DataNormalizer();
    }

    /**
     * {@inheritDoc}
     */
    public function format(mixed $data): string
    {
        $normalized = $this->normalizer->normalize($data);

        $dom               = new DOMDocument('1.0', $this->encoding);
        $dom->formatOutput = $this->prettyPrint;

        $rootName = $this->sanitizeNodeName($this->rootNode, 'xml');
        $root     = $dom->createElement($rootName);
        $dom->appendChild($root);

        if (is_array($normalized)) {
            $this->arrayToDom($dom, $root, $normalized, $rootName);
        } elseif ($normalized !== null) {
            $root->appendChild($dom->createTextNode($this->stringifyScalar($normalized)));
        }

        $xml = $dom->saveXML();

        if ($xml === false) {
            throw FormatException::encodingFailed('xml');
        }

        return $xml;
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $data): array
    {
        if (trim($data) === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $dom = new DOMDocument();

            if (! $dom->loadXML($data, LIBXML_NONET | LIBXML_NOCDATA) || $dom->documentElement === null) {
                $error = libxml_get_last_error();

                throw FormatException::invalidXml($error !== false ? trim($error->message) : 'Malformed XML.');
            }

            $parsed = $this->domElementToArray($dom->documentElement);

            if (is_array($parsed)) {
                return $parsed;
            }

            return $parsed === '' ? [] : [$parsed];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getMimeType(): string
    {
        return 'application/xml';
    }

    /**
     * Retourne une nouvelle instance avec le nom de nœud racine spécifié.
     */
    public function withRootNode(string $rootNode): static
    {
        $clone           = clone $this;
        $clone->rootNode = $rootNode;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec l'encodage spécifié.
     */
    public function withEncoding(string $encoding): static
    {
        $clone           = clone $this;
        $clone->encoding = $encoding;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec l'indentation activée ou désactivée.
     */
    public function withPrettyPrint(bool $prettyPrint = true): static
    {
        $clone              = clone $this;
        $clone->prettyPrint = $prettyPrint;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec la clé d'attributs spécifiée.
     */
    public function withAttributesKey(string $key): static
    {
        $clone                = clone $this;
        $clone->attributesKey = $key;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec la clé de valeur texte spécifiée.
     */
    public function withValueKey(string $key): static
    {
        $clone           = clone $this;
        $clone->valueKey = $key;

        return $clone;
    }

    /**
     * Retourne une nouvelle instance avec le nom de nœud d'élément par défaut spécifié.
     */
    public function withDefaultItemNode(string $node): static
    {
        $clone                  = clone $this;
        $clone->defaultItemNode = $node;

        return $clone;
    }

    /**
     * Convertit récursivement un tableau normalisé en nœuds DOM.
     *
     * @param array<int|string, mixed> $data
     */
    private function arrayToDom(DOMDocument $dom, DOMElement $parent, array $data, string $parentNodeName): void
    {
        foreach ($data as $key => $value) {
            if (($key === $this->attributesKey || $key === '_attributes') && is_array($value)) {
                foreach ($value as $attrName => $attrValue) {
                    $safeAttr = $this->sanitizeNodeName((string) $attrName, 'attr');
                    $parent->setAttribute($safeAttr, $this->stringifyScalar($attrValue));
                }

                continue;
            }

            if ($key === $this->valueKey && ! is_array($value)) {
                $parent->appendChild($dom->createTextNode($this->stringifyScalar($value)));

                continue;
            }

            $nodeName = $this->resolveNodeName($key, $parentNodeName);
            $element  = $dom->createElement($nodeName);
            $parent->appendChild($element);

            if (is_array($value)) {
                $this->arrayToDom($dom, $element, $value, $nodeName);
            } else {
                $element->appendChild($dom->createTextNode($this->stringifyScalar($value)));
            }
        }
    }

    /**
     * Convertit récursivement un élément DOM en tableau ou scalaire.
     */
    private function domElementToArray(DOMElement $element): mixed
    {
        $result = [];

        if ($element->hasAttributes()) {
            $attributes = [];

            /** @var DOMAttr $attr */
            foreach ($element->attributes as $attr) {
                $attributes[$attr->name] = $attr->value;
            }

            $result[$this->attributesKey] = $attributes;
        }

        $hasElementChild = false;
        $textContent     = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $hasElementChild = true;
                $childValue      = $this->domElementToArray($child);
                $tagName         = $child->tagName;

                if (array_key_exists($tagName, $result)) {
                    if (! is_array($result[$tagName]) || ! array_is_list($result[$tagName])) {
                        $result[$tagName] = [$result[$tagName]];
                    }

                    $result[$tagName][] = $childValue;
                } else {
                    $result[$tagName] = $childValue;
                }
            } elseif ($child instanceof DOMText) {
                $textContent .= $child->nodeValue ?? '';
            }
        }

        if (! $hasElementChild) {
            if ($result === []) {
                return $textContent;
            }

            if (trim($textContent) !== '') {
                $result[$this->valueKey] = $textContent;
            }
        }

        return $result;
    }

    /**
     * Détermine un nom de balise valide pour une clé donnée.
     */
    private function resolveNodeName(int|string $key, string $parentNodeName): string
    {
        if (is_int($key) || is_numeric($key)) {
            $singular = Inflector::singularize($parentNodeName);
            $name     = ($singular !== '' && $singular !== $parentNodeName) ? $singular : $this->defaultItemNode;

            return $this->sanitizeNodeName($name, $this->defaultItemNode);
        }

        return $this->sanitizeNodeName($key, $this->defaultItemNode);
    }

    /**
     * Assainit un nom de balise/attribut pour le rendre conforme à la spec XML W3C.
     */
    private function sanitizeNodeName(string $name, string $fallback): string
    {
        $sanitized = preg_replace('/[^a-zA-Z0-9_\-.]/', '', $name) ?? '';

        if ($sanitized === '') {
            return $fallback;
        }

        if (preg_match('/^[0-9\-.]/', $sanitized) === 1) {
            return '_' . $sanitized;
        }

        return $sanitized;
    }

    /**
     * Convertit une valeur scalaire/nulle en chaîne XML sûre.
     */
    private function stringifyScalar(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }
}
