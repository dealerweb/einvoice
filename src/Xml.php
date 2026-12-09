<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice;

use Dealerweb\EInvoice\Exception\InvalidXml;
use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use DOMDocument;
use DOMNode;
use DOMXPath;
use LibXMLError;
use ValueError;
use XMLReader;

/**
 * Parses the XML of an invoice the same way for reading and for validation - as the XML parser of Java (Xerces in the
 * JDK, which the official validators use) reads it, where libxml reads it differently: XML 1.0 and 1.1 only, the
 * names of XML 1.0 as before its fifth edition, the rules of namespaces, Java's limits for names and attributes, the
 * encodings Java knows. No network, no DOCTYPE (refused before the document is parsed), no size limit for the text of
 * embedded attachments, elements nested at most MAX_DEPTH deep.
 *
 * @internal
 */
final class Xml
{
    /**
     * How deep elements may nest, the root element counted: what libxml reads without PARSEHUGE (256 levels below the
     * root), which lifts the limit. Far beyond any invoice - the rules take a time that grows with the square of the
     * depth. Java has no such limit.
     */
    public const MAX_DEPTH = 257;

    /**
     * Java's limits: a name (its prefix and its local name each, a target of a processing instruction) and the URI of
     * a namespace declaration at most 1000 UTF-16 units long; an element at most 10000 attributes, its namespace
     * declarations counted.
     */
    public const MAX_NAME_LENGTH = 1000;
    public const MAX_ATTRIBUTES = 10000;

    /**
     * libxml's XML_PARSE_OLD10: the names of XML 1.0 as before its fifth edition - the names Java reads in XML 1.0
     * (without it libxml reads those of XML 1.1, as Java does there; both compared for every character of the BMP).
     */
    private const OLD10 = 1 << 17;

    /** libxml's error code XML_ERR_UNKNOWN_VERSION; with OLD10 every version but 1.0 */
    private const UNKNOWN_VERSION = 108;

    /**
     * The errors of namespaces libxml reports and reads on, at which Java stops: XML_NS_ERR_XML_NAMESPACE (xml or
     * xmlns misbound, a prefix bound to an empty URI), XML_NS_ERR_UNDEFINED_NAMESPACE, XML_NS_ERR_ATTRIBUTE_REDEFINED
     * (an attribute twice in one namespace). Names libxml cannot split (XML_NS_ERR_QNAME) checkNamespaces() judges by
     * the name. A colon in the target of a processing instruction (XML_NS_ERR_COLON) Java's parser reads; Saxon refuses
     * it when it builds its tree - a matter of the validator (Scenario::$colonInPiTargets).
     */
    private const NAMESPACE_ERRORS = [200, 201, 203];

    /** libxml's error code XML_NS_ERR_QNAME: a name it cannot split into prefix and local name, kept as it is */
    private const QNAME_ERROR = 202;

    private const XMLNS = 'http://www.w3.org/2000/xmlns/';

    /** @var array<string, int>|null the encoding names Java reads, upper case */
    private static ?array $encodings = null;

    /**
     * @param int $options further libxml options, e.g. LIBXML_NOCDATA
     *
     * @throws InvalidXml the document is empty, not well-formed XML as Java reads it or nested deeper than MAX_DEPTH
     * @throws UnsupportedDocument the document declares a DOCTYPE
     */
    public static function load(string $xml, int $options = 0): DOMDocument
    {
        if (trim($xml) === '') {
            throw new InvalidXml('The document is empty.');
        }

        // An invoice never needs a DTD - refuse it before the document is parsed with PARSEHUGE, which lifts libxml's
        // limits against entity expansion. libxml reads the prolog itself, in the encoding it parses the document in.
        [$doctype] = self::collect(static fn(): ?bool => self::doctype($xml));
        if ($doctype === true) {
            throw new UnsupportedDocument('Documents with a DOCTYPE are not accepted.');
        }

        // PARSEHUGE: embedded attachments can exceed libxml's 10 MB limit for a single text node. Where libxml stopped
        // before the root element - a broken document, or an entity bomb its limits stopped - they stay in force.
        $huge = $doctype === false ? LIBXML_PARSEHUGE : 0;
        $options |= LIBXML_NONET | LIBXML_BIGLINES | $huge;
        [$document, $errors] = self::parse($xml, $options | self::OLD10);
        if ($document === null && self::reports($errors, self::UNKNOWN_VERSION)) {
            // another version than 1.0: XML 1.1 has the names libxml reads without OLD10
            [$document, $errors] = self::parse($xml, $options);
            if ($document !== null && $document->xmlVersion !== '1.1') {
                throw new InvalidXml(sprintf('The document is not well-formed XML: XML version "%s" is not supported.', Rules::excerpt((string) $document->xmlVersion)));
            }
        }
        // the encoding the document declares, before an XML 1.1 document may be read again as UTF-8
        $encoding = $document?->xmlEncoding;
        if ($document !== null && $document->xmlVersion === '1.1') {
            [$document, $errors] = self::xml11($xml, $document, $errors, $options);
        }

        if ($document === null) {
            // libxml's limits stop an entity bomb before the root element: it is told from a broken document by a
            // parse that goes on after the error.
            if ($doctype === null && self::recovered($xml)->doctype !== null) {
                throw new UnsupportedDocument('Documents with a DOCTYPE are not accepted.');
            }

            throw self::notWellFormed($errors);
        }

        if ($document->doctype !== null) {
            throw new UnsupportedDocument('Documents with a DOCTYPE are not accepted.');
        }

        self::checkNamespaces($document, $errors);
        if ($huge !== 0 && (new DOMXPath($document))->evaluate('boolean(/' . str_repeat('*/', self::MAX_DEPTH) . '*)') === true) {
            throw new InvalidXml('The document nests its elements deeper than ' . self::MAX_DEPTH . ' levels.');
        }
        self::checkLimits($xml);
        self::checkEncoding($encoding);

        return $document;
    }

    /**
     * The document as far as libxml reads it, going on after errors - to find out what a document that is not
     * well-formed is meant to be. Null for one without a root element or with a DOCTYPE.
     */
    public static function recover(string $xml): ?DOMDocument
    {
        $document = self::recovered($xml);

        return $document->documentElement !== null && $document->doctype === null ? $document : null;
    }

    /**
     * The text with UTF-8 as the encoding its XML declaration names, if it names one - a byte order mark of UTF-8
     * before it stays.
     */
    public static function declaredUtf8(string $xml): string
    {
        return preg_replace('/^(\xEF\xBB\xBF)?(<\?xml[^>]*?\sencoding\s*=\s*)(["\'])[^"\']*\3/', '${1}${2}${3}UTF-8${3}', $xml, 1) ?? $xml;
    }

    /**
     * The content of a file in the file system - a path or a file:// URL, no stream wrapper: those reach the network
     * (http, ftp, data, php://filter/resource=http://...), and the documents are read without it.
     *
     * @throws InvalidXml the file cannot be read
     */
    public static function readFile(string $path): string
    {
        $shown = addcslashes($path, "\0..\37");
        // PHP takes a scheme of two or more characters before "://", and "data:", as a stream wrapper.
        if ((preg_match('~^[a-z0-9+.-]{2,}://~i', $path) === 1 && stripos($path, 'file://') !== 0) || str_starts_with($path, 'data:')) {
            throw new InvalidXml("Cannot read $shown - only files are read, no stream wrapper.");
        }
        if ($path === '' || str_contains($path, "\0") || is_dir($path)) {
            throw new InvalidXml("Cannot read \"$shown\" - no file.");
        }

        $content = @file_get_contents($path);
        if ($content === false) {
            throw new InvalidXml("Cannot read $shown.");
        }

        return $content;
    }

    /**
     * Runs libxml with its errors collected: returns the result of the call and the errors it raised. Errors the
     * caller had collected before (libxml_use_internal_errors) stay collected - as libxml can only clear them all, the
     * errors of the call are cleared only where there were none before.
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return array{T, list<LibXMLError>}
     */
    public static function collect(callable $call): array
    {
        $previous = libxml_use_internal_errors(true);
        $pending = count(libxml_get_errors());
        try {
            $result = $call();
            $errors = array_slice(libxml_get_errors(), $pending);
        } finally {
            if ($pending === 0) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previous);
        }

        return [$result, $errors];
    }

    /**
     * Whether the document declares a DOCTYPE - read by libxml up to its root element without PARSEHUGE, so in the
     * encoding it will parse the document in (UTF-16, or UTF-7 its XML declaration names). Null: libxml stops before
     * the root element - the document is not well-formed or exceeds libxml's limits.
     */
    private static function doctype(string $xml): ?bool
    {
        $reader = new XMLReader();
        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            return null;
        }

        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    return true;
                }
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    return false;
                }
            }

            return null;
        } finally {
            $reader->close();
        }
    }

    /**
     * The document as far as libxml reads it without PARSEHUGE, going on after errors - its errors discarded.
     */
    private static function recovered(string $xml): DOMDocument
    {
        $document = new DOMDocument();
        $document->recover = true;
        self::collect(static fn(): bool => $document->loadXML($xml, LIBXML_NONET | LIBXML_BIGLINES));

        return $document;
    }

    /**
     * @return array{DOMDocument|null, list<LibXMLError>}
     */
    private static function parse(string $xml, int $options): array
    {
        $document = new DOMDocument();
        [$loaded, $errors] = self::collect(static fn(): bool => $document->loadXML($xml, $options));

        return [$loaded ? $document : null, $errors];
    }

    /**
     * @param list<LibXMLError> $errors
     */
    private static function reports(array $errors, int $code): bool
    {
        foreach ($errors as $error) {
            if ($error->code === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<LibXMLError> $errors
     */
    private static function notWellFormed(array $errors): InvalidXml
    {
        $error = self::reason($errors);

        return $error === null
            ? new InvalidXml('The document is not well-formed XML.')
            : new InvalidXml('The document is not well-formed XML: ' . trim($error->message) . '.', $error->line > 0 ? $error->line : null);
    }

    /**
     * An XML 1.1 document as Java reads it, where libxml reads it as XML 1.0: a C1 control character (but NEL) only as
     * a character reference, NEL and U+2028 as line ends. One in an encoding mbstring does not know as libxml read
     * it. Character references to C0 control characters, which XML 1.1 allows, libxml does not read: such a document
     * is not well-formed here.
     *
     * @param list<LibXMLError> $errors
     *
     * @return array{DOMDocument, list<LibXMLError>}
     */
    private static function xml11(string $xml, DOMDocument $document, array $errors, int $options): array
    {
        $text = self::text($xml, $document->xmlEncoding);
        if ($text === null) {
            return [$document, $errors];
        }
        if (preg_match('/[\x{7F}-\x{84}\x{86}-\x{9F}]/u', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
            throw new InvalidXml(sprintf('The document is not well-formed XML: XML 1.1 allows the character U+%04X only as a character reference.', mb_ord($match[0][0], 'UTF-8')), substr_count($text, "\n", 0, $match[0][1]) + 1);
        }
        $lineEnds = str_replace(["\r\u{85}", "\u{85}", "\u{2028}"], "\n", $text);
        if ($lineEnds === $text) {
            return [$document, $errors];
        }
        [$read, $readErrors] = self::parse(self::declaredUtf8($lineEnds), $options);
        if ($read === null) {
            throw self::notWellFormed($readErrors);
        }

        return [$read, $readErrors];
    }

    /**
     * The document as UTF-8 text, in the encoding libxml read it in: the one of its byte order mark or of its first
     * character, else the one its declaration names, else UTF-8. Null for an encoding mbstring does not know.
     */
    private static function text(string $xml, ?string $declared): ?string
    {
        foreach (['UTF-32BE' => "\0\0\xFE\xFF", 'UTF-32LE' => "\xFF\xFE\0\0", 'UTF-8' => "\xEF\xBB\xBF", 'UTF-16BE' => "\xFE\xFF", 'UTF-16LE' => "\xFF\xFE"] as $encoding => $mark) {
            if (str_starts_with($xml, $mark)) {
                return self::converted(substr($xml, strlen($mark)), $encoding);
            }
        }
        foreach (['UTF-32BE' => "\0\0\0<", 'UTF-32LE' => "<\0\0\0", 'UTF-16BE' => "\0<", 'UTF-16LE' => "<\0"] as $encoding => $start) {
            if (str_starts_with($xml, $start)) {
                return self::converted($xml, $encoding);
            }
        }

        return self::converted($xml, $declared ?? 'UTF-8');
    }

    private static function converted(string $text, string $encoding): ?string
    {
        try {
            $converted = mb_convert_encoding($text, 'UTF-8', $encoding);
        } catch (ValueError) {
            return null;
        }

        return is_string($converted) ? $converted : null;
    }

    /**
     * Namespaces as Java reads them: libxml reports an unbound prefix, a name it cannot split into prefix and local
     * name, an attribute twice in one namespace and a misbound xml or xmlns as an error and reads on - Java stops. A
     * name with an empty prefix (":a") Java reads; XML 1.1 allows an empty declaration (xmlns:p=""), which unbinds the
     * prefix.
     *
     * @param list<LibXMLError> $errors
     */
    private static function checkNamespaces(DOMDocument $document, array $errors): void
    {
        foreach ($errors as $error) {
            if ($error->level >= LIBXML_ERR_ERROR && in_array($error->code, self::NAMESPACE_ERRORS, true) && ! ($document->xmlVersion === '1.1' && str_contains($error->message, 'Empty XML namespace'))) {
                throw new InvalidXml('The document is not well-formed XML: ' . trim($error->message) . '.', $error->line > 0 ? $error->line : null);
            }
        }

        // a name libxml cannot split keeps its colon, in no namespace: Java reads one with an empty prefix, followed by
        // a name without a colon
        if (! self::reports($errors, self::QNAME_ERROR)) {
            return;
        }
        $names = (new DOMXPath($document))->query('//*[contains(local-name(), ":")] | //@*[contains(local-name(), ":")]');
        foreach ($names === false ? [] : $names as $node) {
            if (! $node instanceof DOMNode) {
                continue;
            }
            $name = (string) $node->localName;
            $local = substr($name, 1);
            if (! str_starts_with($name, ':') || str_contains($local, ':') || ! self::isName($local, $document->xmlVersion)) {
                throw new InvalidXml('The document is not well-formed XML: "' . Rules::excerpt($name) . '" is not a qualified name.', $node->getLineNo() > 0 ? $node->getLineNo() : null);
            }
        }
    }

    /**
     * Whether $name is a name in XML of the version, as libxml reads names for the document.
     */
    private static function isName(string $name, ?string $version): bool
    {
        if ($name === '' || strpbrk($name, " \t\r\n<>/=\"'&?!") !== false) {
            return false;
        }
        [$document] = self::parse("<$name/>", LIBXML_NONET | ($version === '1.1' ? 0 : self::OLD10));

        return $document !== null;
    }

    /**
     * Java's limits for names, namespace URIs and attributes (MAX_NAME_LENGTH, MAX_ATTRIBUTES), checked in one pass of a
     * reader where the text lets the document exceed them at all (mayExceedLimits()) - a pass costs about as much as
     * parsing the document.
     */
    private static function checkLimits(string $xml): void
    {
        if (! self::mayExceedLimits($xml)) {
            return;
        }
        // the document was read already: its errors are none
        self::collect(static function () use ($xml): void {
            $reader = new XMLReader();
            if (! $reader->XML($xml, null, LIBXML_NONET | LIBXML_PARSEHUGE)) {
                return;
            }
            try {
                while ($reader->read()) {
                    if ($reader->nodeType === XMLReader::PI) {
                        self::checkName($reader->name);
                    } elseif ($reader->nodeType === XMLReader::ELEMENT) {
                        self::checkName($reader->name);
                        // the namespace declarations of an element count as its attributes
                        if ($reader->attributeCount > self::MAX_ATTRIBUTES) {
                            throw new InvalidXml('The document is not well-formed XML: the element "' . Rules::excerpt($reader->name) . '" has more than ' . self::MAX_ATTRIBUTES . ' attributes.');
                        }
                        while ($reader->moveToNextAttribute()) {
                            self::checkName($reader->name);
                            if ($reader->namespaceURI === self::XMLNS) {
                                self::checkLength($reader->value, 'the namespace');
                            }
                        }
                    }
                }
            } finally {
                $reader->close();
            }
        });
    }

    /**
     * Whether the text lets the document exceed Java's limits at all - cheap, unlike the check itself. A name or a
     * namespace URI of more than MAX_NAME_LENGTH UTF-16 units takes more bytes than that in every encoding: in one
     * compatible with ASCII a run of bytes without a delimiter after "<", "</", "<?" or whitespace, or a long value of a
     * namespace declaration. An element with more than MAX_ATTRIBUTES attributes has as many "=" in its start tag, at
     * least five bytes for each, before the next "<", which no attribute value holds. In UTF-16, UTF-32 or EBCDIC the
     * bytes do not show it: there always.
     */
    private static function mayExceedLimits(string $xml): bool
    {
        if (preg_match('/^(?:\xEF\xBB\xBF)?[<\s]/', $xml) !== 1 || str_contains(substr($xml, 0, 4), "\0")) {
            return true;
        }
        $length = self::MAX_NAME_LENGTH + 1;
        if (preg_match("/(?:<[\\/?]?|\\s)[^\\s<>=\"'\\/]{{$length}}|xmlns(?::[^\\s=]*)?\\s*=\\s*(?:\"[^\"]{{$length}}|'[^']{{$length}})/", $xml) === 1) {
            return true;
        }
        if (substr_count($xml, '=') <= self::MAX_ATTRIBUTES) {
            return false;
        }
        $span = 5 * self::MAX_ATTRIBUTES;
        $offset = 0;
        while (preg_match("/<[^<]{{$span}}/", $xml, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1];
            $next = strpos($xml, '<', $start + 1);
            $end = $next === false ? strlen($xml) : $next;
            if (substr_count($xml, '=', $start, $end - $start) > self::MAX_ATTRIBUTES) {
                return true;
            }
            $offset = $end;
        }

        return false;
    }

    /**
     * A name (a qualified one: its prefix and its local name each) not longer than Java allows.
     */
    private static function checkName(string $name): void
    {
        foreach (explode(':', $name, 2) as $part) {
            self::checkLength($part, 'the name');
        }
    }

    /**
     * A name or namespace URI at most MAX_NAME_LENGTH UTF-16 units long - Java counts a character beyond the BMP twice.
     */
    private static function checkLength(string $text, string $what): void
    {
        if (strlen($text) > self::MAX_NAME_LENGTH && mb_strlen($text, 'UTF-8') + (int) preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $text) > self::MAX_NAME_LENGTH) {
            throw new InvalidXml("The document is not well-formed XML: $what \"" . Rules::excerpt($text) . '" is longer than ' . self::MAX_NAME_LENGTH . ' characters.');
        }
    }

    /**
     * An encoding Java's parser does not read, though libxml does (as "macintosh" or "UTF-7"): the names Java knows,
     * from resources/compiled/encodings.php.
     */
    private static function checkEncoding(?string $encoding): void
    {
        if ($encoding === null) {
            return;
        }
        if (self::$encodings === null) {
            /** @var array{java: string, names: list<string>} $compiled */
            $compiled = require dirname(__DIR__) . '/resources/compiled/encodings.php';
            self::$encodings = array_flip($compiled['names']);
        }
        if (! isset(self::$encodings[strtoupper($encoding)])) {
            throw new InvalidXml('The document is not well-formed XML: Unsupported encoding ' . Rules::excerpt($encoding) . '.');
        }
    }

    /**
     * The error that made the parse fail: the first fatal one - a warning may come before it.
     *
     * @param list<LibXMLError> $errors
     */
    private static function reason(array $errors): ?LibXMLError
    {
        foreach ([LIBXML_ERR_FATAL, LIBXML_ERR_ERROR] as $level) {
            foreach ($errors as $error) {
                if ($error->level === $level) {
                    return $error;
                }
            }
        }

        return $errors[0] ?? null;
    }
}
