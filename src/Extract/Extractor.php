<?php

declare(strict_types=1);

namespace Vigilante\Extract;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Convierte HTML en texto plano estable, una línea por bloque visual.
 *
 * El texto resultante es lo que se compara entre versiones, así que se
 * eliminan scripts, estilos y espacios sobrantes para que solo cuente el
 * contenido que ve una persona.
 */
final class Extractor
{
    private const SKIP = ['script', 'style', 'noscript', 'template', 'svg', 'iframe', 'head', 'object', 'canvas'];

    private const BLOCK = [
        'address', 'article', 'aside', 'blockquote', 'body', 'dd', 'details', 'div', 'dl', 'dt',
        'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'header', 'hr', 'li', 'main', 'nav', 'ol', 'option', 'p', 'pre', 'section', 'summary',
        'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul',
    ];

    public function extract(string $html, ?string $selector = null): string
    {
        $document = $this->load($html);
        $selector = $selector !== null ? trim($selector) : '';

        if ($selector === '') {
            $body = $document->getElementsByTagName('body')->item(0);
            $nodes = [$body ?? $document->documentElement];
        } else {
            $xpath = new DOMXPath($document);
            $result = $xpath->query(CssToXPath::convert($selector));
            $nodes = $result === false ? [] : iterator_to_array($result);
            if ($nodes === []) {
                throw SelectorNotFound::for($selector);
            }
        }

        $buffer = '';
        foreach ($nodes as $node) {
            if ($node !== null) {
                $this->collect($node, $buffer);
                $buffer .= "\n";
            }
        }

        return self::normalize($buffer);
    }

    private function load(string $html): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // El Fetcher ya entrega UTF-8. Pasar lo no ASCII a entidades numéricas hace que
        // libxml no lo reinterprete aunque la página declare otro <meta charset>.
        $ascii = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        $document->loadHTML($ascii, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    private function collect(DOMNode $node, string &$buffer): void
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            $buffer .= $node->nodeValue;

            return;
        }
        if (!$node instanceof DOMElement && $node->nodeType !== XML_DOCUMENT_NODE) {
            return;
        }

        $name = $node instanceof DOMElement ? strtolower($node->nodeName) : '';
        if (in_array($name, self::SKIP, true) || ($node instanceof DOMElement && $node->hasAttribute('hidden'))) {
            return;
        }
        if ($name === 'br') {
            $buffer .= "\n";

            return;
        }

        $isBlock = in_array($name, self::BLOCK, true);
        if ($isBlock) {
            $buffer .= "\n";
        }
        foreach ($node->childNodes as $child) {
            $this->collect($child, $buffer);
        }
        if ($name === 'td' || $name === 'th') {
            $buffer .= ' ';
        } elseif ($isBlock) {
            $buffer .= "\n";
        }
    }

    /** Colapsa espacios (incluido &nbsp;) y elimina líneas vacías. */
    public static function normalize(string $text): string
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $line) ?? '');
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }
}
