<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;
use Dealerweb\EInvoice\Exception\InvalidXml;
use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use Dealerweb\EInvoice\Xml;
use DOMAttr;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * The XMP metadata of a PDF (ISO 16684-1): what it says about the document, each property by its namespace and name -
 * written as an element or as an attribute -, and the extension schemas that PDF/A asks to be declared in it.
 *
 * @internal
 */
final class XmpMetadata
{
    /** The identification of PDF/A: pdfaid:part and pdfaid:conformance. */
    public const PDFA = 'http://www.aiim.org/pdfa/ns/id/';

    private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

    private const EXTENSION = 'http://www.aiim.org/pdfa/ns/extension/';

    private const SCHEMA = 'http://www.aiim.org/pdfa/ns/schema#';

    private const PROPERTY = 'http://www.aiim.org/pdfa/ns/property#';

    /** How much metadata is unpacked (32 MiB), and how much is read of it without the long texts in it (1 MiB). */
    private const MAX_BYTES = 33554432;

    private const MAX_XML = 1048576;

    /** A text of more bytes is none of those looked for, but a picture or a history. */
    private const MAX_TEXT = 10000;

    /** More properties or schemas than these are not read. */
    private const MAX_NODES = 10000;

    /** @var array<string, array<string, array{string, string}>> the value and the prefix, by namespace and name */
    private array $properties = [];

    /** @var array<string, array{prefix: string, properties: list<string>}> by namespace */
    private array $schemas = [];

    /**
     * @param bool $isUnread the metadata is damaged or too large: nothing can be said about it
     * @param string|null $problem why it is no XML, null where it is
     */
    private function __construct(?DOMXPath $xpath, public readonly bool $isUnread = false, public readonly ?string $problem = null)
    {
        if ($xpath === null) {
            return;
        }
        foreach (self::nodes($xpath, '//rdf:RDF/rdf:Description/* | //rdf:RDF/rdf:Description/@*') as $node) {
            if (($node instanceof DOMElement || $node instanceof DOMAttr) && $node->namespaceURI !== null) {
                $this->properties[$node->namespaceURI][(string) $node->localName] ??= [trim($node->textContent), $node->prefix];
            }
        }
        foreach (self::nodes($xpath, '//pdfaExtension:schemas/*/rdf:li') as $item) {
            $uri = self::text($xpath, './/pdfaSchema:namespaceURI | .//@pdfaSchema:namespaceURI', $item);
            if ($uri === null) {
                continue;
            }
            $this->schemas[$uri] ??= [
                'prefix' => self::text($xpath, './/pdfaSchema:prefix | .//@pdfaSchema:prefix', $item) ?? '',
                'properties' => array_map(static fn(DOMNode $name): string => trim($name->textContent), self::nodes($xpath, './/pdfaProperty:name | .//@pdfaProperty:name', $item)),
            ];
        }
    }

    /**
     * The metadata of the document, null where the PDF has none.
     */
    public static function of(Document $document, Dictionary $catalog): ?self
    {
        try {
            $stream = $document->resolve($catalog->get('Metadata'));
            if (! $stream instanceof Stream) {
                return null;
            }
            $xmp = Filter::decode($stream, self::MAX_BYTES, $document->resolve(...));
        } catch (InvalidPdf) {
            return new self(null, isUnread: true);
        }
        $xmp = strlen($xmp) > self::MAX_XML ? self::withoutLongTexts($xmp) : $xmp;
        if (strlen($xmp) > self::MAX_XML) {
            return new self(null, isUnread: true);
        }
        // The wrapper of the packet says how it is encoded by a byte order mark - some programs write one of no encoding.
        $xmp = trim(preg_replace('/<\?xpacket\b.*?\?>/s', '', $xmp) ?? $xmp, "\0\t\n\r ");
        try {
            $xml = Xml::load($xmp, LIBXML_NOCDATA);
        } catch (InvalidXml|UnsupportedDocument $exception) {
            try {
                // Programs write names into it as they have them: in Latin-1, with control characters, also as references.
                $plain = mb_check_encoding($xmp, 'UTF-8') ? $xmp : mb_convert_encoding($xmp, 'UTF-8', 'Windows-1252');
                $xml = Xml::load((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|&#(?:0*(?:[0-8]|1[124-9]|2\d|3[01])|x0*(?:[0-8BCEF]|1[0-9A-F]));/i', '', (string) $plain), LIBXML_NOCDATA);
            } catch (InvalidXml|UnsupportedDocument) {
                return new self(null, problem: $exception->getMessage());
            }
        }
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('rdf', self::RDF);
        $xpath->registerNamespace('pdfaExtension', self::EXTENSION);
        $xpath->registerNamespace('pdfaSchema', self::SCHEMA);
        $xpath->registerNamespace('pdfaProperty', self::PROPERTY);

        return new self($xpath);
    }

    /**
     * The metadata without the long texts between its tags.
     */
    private static function withoutLongTexts(string $xmp): string
    {
        $short = '';
        $kept = 0;
        $open = strpos($xmp, '<');
        while ($open !== false) {
            $close = strpos($xmp, '>', $open);
            $next = $close === false ? false : strpos($xmp, '<', $close);
            if ($close !== false && $next !== false && $next - $close > self::MAX_TEXT) {
                $short .= substr($xmp, $kept, $close + 1 - $kept);
                $kept = $next;
            }
            $open = $next;
        }

        return $short . substr($xmp, $kept);
    }

    /**
     * The value of a property, null where the metadata does not have it.
     */
    public function value(string $namespace, string $name): ?string
    {
        return $this->properties[$namespace][$name][0] ?? null;
    }

    /**
     * The prefix a property is written with.
     */
    public function prefix(string $namespace, string $name): ?string
    {
        return $this->properties[$namespace][$name][1] ?? null;
    }

    /**
     * The namespaces that have a property of this name.
     *
     * @return list<string>
     */
    public function namespacesOf(string $name): array
    {
        return array_keys(array_filter($this->properties, static fn(array $properties): bool => isset($properties[$name])));
    }

    /**
     * The extension schema declared for a namespace: its prefix and the names of its properties.
     *
     * @return array{prefix: string, properties: list<string>}|null
     */
    public function schema(string $namespace): ?array
    {
        return $this->schemas[$namespace] ?? null;
    }

    private static function text(DOMXPath $xpath, string $expression, DOMNode $context): ?string
    {
        $node = self::nodes($xpath, $expression, $context)[0] ?? null;

        return $node === null ? null : trim($node->textContent);
    }

    /**
     * @return list<DOMNode>
     */
    private static function nodes(DOMXPath $xpath, string $expression, ?DOMNode $context = null): array
    {
        $nodes = $xpath->query("($expression)[position() <= " . self::MAX_NODES . ']', $context);

        return $nodes === false ? [] : array_values(array_filter(iterator_to_array($nodes, false), static fn(mixed $node): bool => $node instanceof DOMNode));
    }
}
