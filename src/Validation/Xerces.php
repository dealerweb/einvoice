<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

use Closure;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use LibXMLError;
use RuntimeException;

/**
 * How the XML Schema validator of Java (Xerces in the JDK), which the official validators use, reads the values of
 * some built-in types where libxml reads them differently - for the schema check of the Validator:
 *  - anyURI: Xerces escapes characters outside URIs as %XX (UTF-8) and reads the rest after RFC 2396 with the
 *    brackets of RFC 2732 against a base URI; an authority that is neither a server nor a registry it reads as part of
 *    the path. libxml follows RFC 3986: "http://x:1a/" and "http://x?a=[1]" it rejects, "http://" and "x:" it accepts.
 *  - date, time, dateTime: the year is an int of Java (-2147483648 to 2147483647, not 0); libxml reads it as a long of
 *    the platform - 32 bits on Windows, 64 bits on Linux.
 * Every value as the type's whitespace facet (collapse) leaves it.
 *
 * And how it measures a string for the length facets (length, minLength, maxLength): in the code units of UTF-16, as
 * Java holds it - a character beyond the Basic Multilingual Plane counts as two; libxml counts characters (lengths()).
 *
 * @internal
 */
final class Xerces
{
    /** Characters of RFC 2396: unreserved (alphanumeric and marks), reserved with RFC 2732's brackets. */
    private const MARKS = "-_.!~*'()";
    private const RESERVED = ';/?:@&=+$,[]';
    private const USERINFO = ';:&=+$,';
    private const PATH = ';/:@&=+$,';

    /** The characters Xerces escapes before it reads an anyURI (besides the controls and all beyond ASCII). */
    private const ESCAPED = ' <>"{}|\\^~`';

    /** ASCII only, whatever locale the application set (ctype_* follows setlocale()). */
    private const DIGITS = '0123456789';
    private const HEX = '0123456789ABCDEFabcdef';
    private const ALPHANUMERIC = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /** The codes of libxml for the findings of the facets length, minLength and maxLength (cvc-...-valid). */
    private const LENGTH_FACETS = [1830, 1831, 1832];

    /** The codes of libxml for a value that is none of its type - atomic, list, union (cvc-datatype-valid.1.2). */
    private const NOT_OF_ITS_TYPE = [1824, 1825, 1826];

    /**
     * Blocks of 2048 characters of the Basic Multilingual Plane: two characters of the first block the document does
     * not use stand in for one character beyond the plane - the Private Use Area (U+E000 to U+F7FF), then the
     * ideographs and syllables from U+3400 to U+D3FF.
     */
    private const STAND_IN_BLOCKS = [
        0xE000, 0xE800, 0xF000, 0x3400, 0x3C00, 0x4400, 0x4C00, 0x5400, 0x5C00, 0x6400, 0x6C00, 0x7400, 0x7C00, 0x8400,
        0x8C00, 0x9400, 0x9C00, 0xA400, 0xAC00, 0xB400, 0xBC00, 0xC400, 0xCC00,
    ];

    /**
     * What libxml reports for a document, with the findings of the length facets (length, minLength, maxLength) as
     * Xerces has them. For Xerces the length of a string is the number of its UTF-16 code units: a character beyond
     * the Basic Multilingual Plane (an emoji, a rare ideograph) counts as two. libxml counts characters. A unit code
     * of two emojis is longer than three for Xerces, not for libxml; a text of one emoji is as long as two for
     * Xerces, not for libxml.
     *
     * The two agree unless the document has such a character. Then the document is checked once more, with two
     * characters of the plane the document does not use (STAND_IN_BLOCKS: of the Private Use Area, as a rule) standing
     * in for each of them - libxml counts them as Xerces counts the original, whatever the type and the schema; the
     * length of a list (its items) and of a binary (its octets) is the same in both. The findings of the length facets
     * are those of that check, with the characters of the document. The stand-ins go into the document itself and out
     * again after the check: a copy would lose the lines beyond 65,535, which libxml keeps with the texts of the
     * document (XML_PARSE_BIG_LINES), and the findings there their line.
     *
     * Where the stand-ins change whether a value is one of its type at all - a name: libxml from 2.14 on reads the
     * characters beyond the plane as name characters, those of the Private Use Area never are -, the two checks do
     * not apply the facets to the same value: on such a line the findings of libxml stay. So do all of them in a
     * document that uses characters of every block.
     *
     * @param list<LibXMLError> $errors what libxml reports for the document
     * @param callable(DOMDocument): list<LibXMLError> $validate what libxml reports for a document
     *
     * @return list<LibXMLError>
     */
    public static function lengths(DOMDocument $document, array $errors, callable $validate): array
    {
        $root = $document->documentElement;
        // An element is written as UTF-8, whatever encoding the document names - but in an attribute of a document
        // that names none, libxml before 2.14 writes a character beyond ASCII as a character reference.
        $text = $root === null ? '' : (string) $document->saveXML($root);
        // a first byte of four, or a reference with five digits and more: a character beyond the plane
        if (preg_match('/[\xF0-\xF4]|&#x?[0-9A-Fa-f]{5}/', $text) !== 1) {
            return $errors;
        }
        $text = preg_replace_callback('/&#(x[0-9A-Fa-f]{1,6}|[0-9]{1,7});/', static function (array $reference): string {
            $code = $reference[1][0] === 'x' ? hexdec(substr($reference[1], 1)) : (int) $reference[1];
            $character = is_int($code) && $code <= 0x10FFFF ? mb_chr($code, 'UTF-8') : false;

            return $character === false ? $reference[0] : $character;
        }, $text) ?? $text;
        $base = null;
        foreach (self::STAND_IN_BLOCKS as $block) {
            if (preg_match(sprintf('/[\x{%X}-\x{%X}]/u', $block, $block + 0x7FF), $text) === 0) {
                $base = $block;
                break;
            }
        }
        if ($base === null) {
            return $errors;
        }

        $restore = self::standIn($document, $base);
        if ($restore === []) {
            return $errors;
        }
        try {
            $counted = $validate($document);
        } finally {
            foreach ($restore as $undo) {
                $undo();
            }
        }

        // the lines on which a value is one of its type in one of the two checks only
        [$own, $other] = [self::linesNotOfTheirType($errors), self::linesNotOfTheirType($counted)];
        $unsure = [];
        foreach ($own + $other as $line => $count) {
            if (($own[$line] ?? 0) !== ($other[$line] ?? 0)) {
                $unsure[$line] = true;
            }
        }
        $isLength = static fn(LibXMLError $error): bool => in_array($error->code, self::LENGTH_FACETS, true);
        $kept = array_values(array_filter($errors, static fn(LibXMLError $error): bool => ! $isLength($error) || isset($unsure[$error->line])));
        $taken = array_values(array_filter($counted, static fn(LibXMLError $error): bool => $isLength($error) && ! isset($unsure[$error->line])));
        if ($taken === [] && count($kept) === count($errors)) {
            return $errors;
        }
        // with the characters of the document
        $pairs = sprintf('/([\x{%X}-\x{%X}])([\x{%X}-\x{%X}])/u', $base, $base + 0x3FF, $base + 0x400, $base + 0x7FF);
        $original = static function (array $pair) use ($base): string {
            return mb_chr(0x10000 + ((mb_ord($pair[1], 'UTF-8') - $base) << 10) + mb_ord($pair[2], 'UTF-8') - $base - 0x400, 'UTF-8');
        };
        foreach ($taken as $error) {
            $error->message = preg_replace_callback($pairs, $original, $error->message) ?? $error->message;
        }
        $result = [...$kept, ...$taken];
        // in the order of the document, as libxml reports
        usort($result, static fn(LibXMLError $a, LibXMLError $b): int => $a->line <=> $b->line);

        return $result;
    }

    /**
     * Replaces each character beyond the Basic Multilingual Plane in the attributes and texts of a document by two
     * characters of a block of 2048 (the first of its first half, the second of its second half - as the two
     * surrogates of UTF-16 stand for the character). Returns how to undo it: one closure for each value changed, which
     * gives it back as it was - the nodes stay the nodes they are.
     *
     * @return list<Closure(): void>
     */
    private static function standIn(DOMDocument $document, int $base): array
    {
        $standIn = static function (array $match) use ($base): string {
            $offset = mb_ord($match[0], 'UTF-8') - 0x10000;

            return mb_chr($base + ($offset >> 10), 'UTF-8') . mb_chr($base + 0x400 + ($offset & 0x3FF), 'UTF-8');
        };
        // the attribute stays the node it is, its text is replaced - as text, not as markup
        $replace = static function (DOMAttr $attribute, string $text) use ($document): void {
            foreach (iterator_to_array($attribute->childNodes) as $child) {
                $attribute->removeChild($child);
            }
            $attribute->appendChild($document->createTextNode($text));
        };
        $undo = [];
        $node = $document->documentElement;
        while ($node !== null) {
            array_push($undo, ...self::standInNode($node, $standIn, $replace));
            // the next node of the document
            $next = $node->firstChild;
            while ($next === null && $node !== null) {
                $next = $node->nextSibling;
                $node = $next === null ? $node->parentNode : $node;
            }
            $node = $next;
        }

        return $undo;
    }

    /**
     * The stand-ins in one node: its attributes or its text, and how to undo them. A method of its own: in the loop of
     * standIn() the type inference of the optimizer of OPcache warned ("Narrowing occurred during type inference",
     * PHP 8.2 to 8.6) - a framework that turns warnings into errors failed the first check after a reload.
     *
     * @param Closure(array<array-key, string>): string $standIn
     * @param Closure(DOMAttr, string): void $replace
     *
     * @return list<Closure(): void>
     */
    private static function standInNode(DOMNode $node, Closure $standIn, Closure $replace): array
    {
        $undo = [];
        if ($node instanceof DOMElement) {
            foreach ($node->attributes as $attribute) {
                $value = $attribute->value;
                if (preg_match('/[\xF0-\xF4]/', $value) === 1) {
                    $replace($attribute, preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', $standIn, $value) ?? $value);
                    $undo[] = static function () use ($replace, $attribute, $value): void {
                        $replace($attribute, $value);
                    };
                }
            }
        } elseif ($node instanceof DOMText && preg_match('/[\xF0-\xF4]/', $node->data) === 1) {
            $data = $node->data;
            $node->data = preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', $standIn, $data) ?? $data;
            $undo[] = static function () use ($node, $data): void {
                $node->data = $data;
            };
        }

        return $undo;
    }

    /**
     * @param list<LibXMLError> $errors
     *
     * @return array<int, int> line => the number of values that are none of their type
     */
    private static function linesNotOfTheirType(array $errors): array
    {
        $lines = [];
        foreach ($errors as $error) {
            if (in_array($error->code, self::NOT_OF_ITS_TYPE, true)) {
                $lines[$error->line] = ($lines[$error->line] ?? 0) + 1;
            }
        }

        return $lines;
    }

    public static function anyUri(string $value): bool
    {
        $uri = self::escaped(self::collapsed($value));
        if ($uri === '') {
            return true;
        }
        $length = strlen($uri);
        $index = 0;
        $scheme = false;
        $colon = strpos($uri, ':');
        if ($colon !== false) {
            if ($colon === 0) {
                return false;
            }
            $before = substr($uri, 0, $colon);
            if (strpbrk($before, '/?#') === false) {
                // a scheme: a letter, then letters, digits, "+", "-" and "."; something must follow it, not just a fragment
                if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*$/D', $before) !== 1 || $colon === $length - 1 || $uri[$colon + 1] === '#') {
                    return false;
                }
                $scheme = true;
                $index = $colon + 1;
            }
        }

        if ($index + 1 < $length && $uri[$index] === '/' && $uri[$index + 1] === '/') {
            $start = $index + 2;
            $end = $start + strcspn($uri, '/?#', $start);
            if ($end > $start) {
                // an authority that is neither a server nor a registry is read as a path from the two slashes on
                if (self::isAuthority(substr($uri, $start, $end - $start))) {
                    $index = $end;
                }
            } elseif ($end < $length) {
                $index = $end;
            } else {
                return false;
            }
        }

        return self::isRest($uri, $index, $scheme);
    }

    public static function date(string $value): bool
    {
        return self::parses(static function (string $text): array {
            $length = strlen($text);
            $date = self::datePart($text, $length);
            if ($date['end'] < $length) {
                if (! in_array($text[$date['end']], ['Z', '+', '-'], true)) {
                    throw new RuntimeException('time zone');
                }
                $date += self::timeZone($text, $date['end'], $length);
            }

            return $date;
        }, $value);
    }

    public static function time(string $value): bool
    {
        return self::parses(static fn(string $text): array => ['year' => 2000, 'month' => 1, 'day' => 15] + self::timePart($text, 0, strlen($text)), $value);
    }

    public static function dateTime(string $value): bool
    {
        return self::parses(static function (string $text): array {
            $separator = strpos($text, 'T');
            if ($separator === false) {
                throw new RuntimeException('no T');
            }
            $date = self::datePart($text, $separator);
            if ($date['end'] !== $separator) {
                throw new RuntimeException('between date and time');
            }

            return $date + self::timePart($text, $separator + 1, strlen($text));
        }, $value);
    }

    /**
     * Whether the authority of a URI is a server (host, port, user) or a registry (characters of a path).
     */
    private static function isAuthority(string $authority): bool
    {
        $end = strlen($authority);
        $user = null;
        $start = 0;
        $at = strpos($authority, '@');
        if ($at !== false) {
            $user = substr($authority, 0, $at);
            $start = $at + 1;
        }
        // the host reaches up to the last colon, an IPv6 reference up to its "]" (and its colon)
        $index = $start;
        $hasPort = false;
        if ($start < $end) {
            if ($authority[$start] === '[') {
                $bracket = strpos($authority, ']', $start);
                $index = $bracket === false ? $end : $bracket;
                if ($index + 1 < $end && $authority[$index + 1] === ':') {
                    $index++;
                    $hasPort = true;
                } else {
                    $index = $end;
                }
            } else {
                $colon = strrpos($authority, ':');
                $index = $colon !== false && $colon > $start ? $colon : $end;
                $hasPort = $index !== $end;
            }
        }
        $host = substr($authority, $start, $index - $start);
        $port = -1;
        if ($host !== '' && $hasPort && $index + 1 < $end) {
            $port = self::port(substr($authority, $index + 1));
        }

        $server = self::isHost($host) && $port >= -1 && $port <= 65535 && ($user === null || self::isEscaped($user, self::USERINFO));

        return $server || self::isEscaped($authority, self::PATH);
    }

    /**
     * The port as Java's Integer.parseInt() reads it: -2 for what it cannot read, and for -1.
     */
    private static function port(string $text): int
    {
        if (preg_match('/^[+-]?(\d+)$/D', $text, $match) !== 1) {
            return -2;
        }
        $digits = ltrim($match[1], '0');
        $limit = $text[0] === '-' ? '2147483648' : '2147483647';
        if (strlen($digits) > 10 || (strlen($digits) === 10 && strcmp($digits, $limit) > 0)) {
            return -2;
        }
        $port = (int) $text;

        return $port === -1 ? -2 : $port;
    }

    /**
     * A host: an IPv6 reference, an IPv4 address (when its last label begins with a digit) or a host name of
     * labels of letters, digits and "-" (at most 63 characters, 255 in all).
     */
    private static function isHost(string $host): bool
    {
        $length = strlen($host);
        if ($length === 0) {
            return false;
        }
        if ($host[0] === '[') {
            return self::isIpv6Reference($host);
        }
        if ($host[0] === '.' || $host[0] === '-' || $host[$length - 1] === '-') {
            return false;
        }
        $dot = strrpos($host, '.');
        if ($host[$length - 1] === '.') {
            $dot = strrpos(substr($host, 0, (int) $dot), '.');
        }
        $label = $dot === false ? 0 : $dot + 1;
        if ($label < $length && self::is(self::DIGITS, $host[$label])) {
            return self::isIpv4($host);
        }
        if ($length > 255) {
            return false;
        }
        $count = 0;
        for ($i = 0; $i < $length; $i++) {
            $char = $host[$i];
            if ($char === '.') {
                if (! self::is(self::ALPHANUMERIC, $host[$i - 1]) || ($i + 1 < $length && ! self::is(self::ALPHANUMERIC, $host[$i + 1]))) {
                    return false;
                }
                $count = 0;
            } elseif (! self::is(self::ALPHANUMERIC, $char) && $char !== '-') {
                return false;
            } elseif (++$count > 63) {
                return false;
            }
        }

        return true;
    }

    /**
     * Four groups of one to three digits up to 255, separated by dots - as Xerces checks it.
     */
    private static function isIpv4(string $address): bool
    {
        $length = strlen($address);
        $dots = 0;
        $digits = 0;
        for ($i = 0; $i < $length; $i++) {
            $char = $address[$i];
            if ($char === '.') {
                if (($i > 0 && ! self::is(self::DIGITS, $address[$i - 1])) || ($i + 1 < $length && ! self::is(self::DIGITS, $address[$i + 1]))) {
                    return false;
                }
                $digits = 0;
                if (++$dots > 3) {
                    return false;
                }
            } elseif (! self::is(self::DIGITS, $char) || ++$digits > 3) {
                return false;
            } elseif ($digits === 3 && (int) substr($address, $i - 2, 3) > 255) {
                return false;
            }
        }

        return $dots === 3;
    }

    /**
     * "[" IPv6 address "]": 128 bits in groups of up to four hex digits, "::" for groups of zeros, an IPv4 address
     * at the end - as Xerces checks it.
     */
    private static function isIpv6Reference(string $address): bool
    {
        $length = strlen($address);
        $end = $length - 1;
        if ($length <= 2 || $address[0] !== '[' || $address[$end] !== ']') {
            return false;
        }
        $groups = 0;
        $index = self::hexSequence($address, 1, $end, $groups);
        if ($index === -1) {
            return false;
        }
        if ($index === $end) {
            return $groups === 8;
        }
        if (! ($index + 1 < $end && $address[$index] === ':')) {
            return false;
        }
        if ($address[$index + 1] !== ':') {
            return $groups === 6 && self::isIpv4(substr($address, $index + 1, $end - $index - 1));
        }
        if (++$groups > 8) {
            return false;
        }
        $index += 2;
        if ($index === $end) {
            return true;
        }
        $before = $groups;
        $index = self::hexSequence($address, $index, $end, $groups);
        if ($index === $end) {
            return true;
        }
        if ($index === -1) {
            return false;
        }
        $from = $groups > $before ? $index + 1 : $index;

        return self::isIpv4(substr($address, $from, $end - $from));
    }

    /**
     * Groups of hex digits separated by ":" from $index up to $end, counted in $groups: the index where something
     * else begins ("::" or an IPv4 address - then back at its first digit), $end, or -1.
     */
    private static function hexSequence(string $address, int $index, int $end, int &$groups): int
    {
        $digits = 0;
        $start = $index;
        for (; $index < $end; $index++) {
            $char = $address[$index];
            if ($char === ':') {
                if ($digits > 0 && ++$groups > 8) {
                    return -1;
                }
                if ($digits === 0 || ($index + 1 < $end && $address[$index + 1] === ':')) {
                    return $index;
                }
                $digits = 0;
            } elseif (! self::is(self::HEX, $char)) {
                if ($char === '.' && $digits < 4 && $digits > 0 && $groups <= 6) {
                    $back = $index - $digits - 1;

                    return $back >= $start ? $back : $back + 1;
                }

                return -1;
            } elseif (++$digits > 4) {
                return -1;
            }
        }

        return $digits > 0 && ++$groups <= 8 ? $end : -1;
    }

    /**
     * Path, query and fragment from $index on: a path of path characters (an opaque part after a scheme without "/"
     * may hold every URI character), then "?" with URI characters, then "#" with URI characters; "%" followed by two
     * hex digits anywhere.
     */
    private static function isRest(string $uri, int $index, bool $scheme): bool
    {
        $length = strlen($uri);
        $opaque = $scheme && $index < $length && $uri[$index] !== '/';
        $allowed = $opaque ? self::MARKS . self::RESERVED : self::MARKS . self::PATH;
        $part = 'path';
        for (; $index < $length; $index++) {
            $char = $uri[$index];
            if ($char === '?' && $part === 'path') {
                $part = 'query';
                $allowed = self::MARKS . self::RESERVED;
            } elseif ($char === '#' && $part !== 'fragment') {
                $part = 'fragment';
                $allowed = self::MARKS . self::RESERVED;
            } elseif ($char === '%') {
                if ($index + 2 >= $length || ! self::is(self::HEX, $uri[$index + 1]) || ! self::is(self::HEX, $uri[$index + 2])) {
                    return false;
                }
                $index += 2;
            } elseif (! self::is(self::ALPHANUMERIC . $allowed, $char)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether $text holds only the given characters, alphanumerics, marks and "%" with two hex digits.
     */
    private static function isEscaped(string $text, string $characters): bool
    {
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($char === '%') {
                if ($i + 2 >= $length || ! self::is(self::HEX, $text[$i + 1]) || ! self::is(self::HEX, $text[$i + 2])) {
                    return false;
                }
                $i += 2;
            } elseif (! self::is(self::ALPHANUMERIC . self::MARKS . $characters, $char)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The anyURI as Xerces reads it: every byte beyond ASCII (UTF-8), every control and the characters of ESCAPED as
     * %XX.
     */
    private static function escaped(string $value): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]|[' . preg_quote(self::ESCAPED, '/') . ']/', static fn(array $match): string => sprintf('%%%02X', ord($match[0])), $value);
    }

    private static function collapsed(string $value): string
    {
        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', $value), ' ');
    }

    /**
     * Whether $parse reads the collapsed value and its date, time and zone are in range.
     *
     * @param callable(string): array{year: int, month: int, day: int, hour?: int, minute?: int, second?: float, zoneHour?: int, zoneMinute?: int} $parse
     */
    private static function parses(callable $parse, string $value): bool
    {
        try {
            $data = $parse(self::collapsed($value));
        } catch (RuntimeException) {
            return false;
        }
        $hour = $data['hour'] ?? 0;
        $minute = $data['minute'] ?? 0;
        $second = $data['second'] ?? 0.0;
        $zoneHour = $data['zoneHour'] ?? 0;
        $zoneMinute = $data['zoneMinute'] ?? 0;

        return $data['year'] !== 0
            && $data['month'] >= 1 && $data['month'] <= 12
            && $data['day'] >= 1 && $data['day'] <= self::days($data['year'], $data['month'])
            && (($hour >= 0 && $hour <= 23) || ($hour === 24 && $minute === 0 && $second === 0.0))
            && $minute >= 0 && $minute <= 59
            && $second >= 0 && $second < 60
            && $zoneHour >= -14 && $zoneHour <= 14
            && (abs($zoneHour) !== 14 || $zoneMinute === 0)
            && $zoneMinute >= -59 && $zoneMinute <= 59;
    }

    /**
     * CCYY-MM-DD from the start of $text, the year searched for before $end.
     *
     * @return array{year: int, month: int, day: int, end: int}
     */
    private static function datePart(string $text, int $end): array
    {
        $start = str_starts_with($text, '-') ? 1 : 0;
        $dash = $end > $start ? strpos(substr($text, 0, $end), '-', $start) : false;
        if ($dash === false) {
            throw new RuntimeException('year');
        }
        $digits = $dash - $start;
        if ($digits < 4 || ($digits > 4 && $text[$start] === '0')) {
            throw new RuntimeException('year');
        }
        $year = self::year(substr($text, 0, $dash));
        $month = self::number($text, $dash + 1, 2);
        if (($text[$dash + 3] ?? '') !== '-') {
            throw new RuntimeException('month');
        }

        return ['year' => $year, 'month' => $month, 'day' => self::number($text, $dash + 4, 2), 'end' => $dash + 6];
    }

    /**
     * hh:mm:ss[.s+] and a time zone, from $start to $end.
     *
     * @return array{hour: int, minute: int, second: float, zoneHour?: int, zoneMinute?: int}
     */
    private static function timePart(string $text, int $start, int $end): array
    {
        $hour = self::number($text, $start, 2);
        if (($text[$start + 2] ?? '') !== ':') {
            throw new RuntimeException('hour');
        }
        $minute = self::number($text, $start + 3, 2);
        if (($text[$start + 5] ?? '') !== ':') {
            throw new RuntimeException('minute');
        }
        // the zone is searched from the minutes on
        $sign = strcspn($text, 'Z+-', $start + 3) + $start + 3;
        $sign = $sign < $end ? $sign : -1;
        $secondStart = $start + 6;
        $secondEnd = $sign < 0 ? $end : $sign;
        $seconds = substr($text, $secondStart, max(0, $secondEnd - $secondStart));
        if (preg_match('/^\d\d(\.\d+)?$/D', $seconds) !== 1) {
            throw new RuntimeException('second');
        }
        $time = ['hour' => $hour, 'minute' => $minute, 'second' => (float) $seconds];

        return $sign > 0 ? $time + self::timeZone($text, $sign, $end) : $time;
    }

    /**
     * "Z", or "+hh:mm" / "-hh:mm" up to $end.
     *
     * @return array{zoneHour: int, zoneMinute: int}
     */
    private static function timeZone(string $text, int $sign, int $end): array
    {
        if ($text[$sign] === 'Z') {
            if ($end > $sign + 1) {
                throw new RuntimeException('after Z');
            }

            return ['zoneHour' => 0, 'zoneMinute' => 0];
        }
        if ($sign > $end - 6 || ($text[$sign + 3] ?? '') !== ':' || $sign + 6 !== $end) {
            throw new RuntimeException('zone');
        }
        $negate = $text[$sign] === '-' ? -1 : 1;

        return ['zoneHour' => $negate * self::number($text, $sign + 1, 2), 'zoneMinute' => $negate * self::number($text, $sign + 4, 2)];
    }

    /**
     * The year as Java reads it into an int: digits, a leading "-", from -2147483648 to 2147483647.
     */
    private static function year(string $text): int
    {
        if (preg_match('/^(-?)(\d+)$/D', $text, $match) !== 1) {
            throw new RuntimeException('year');
        }
        $digits = ltrim($match[2], '0');
        $limit = $match[1] === '-' ? '2147483648' : '2147483647';
        if (strlen($digits) > 10 || (strlen($digits) === 10 && strcmp($digits, $limit) > 0)) {
            throw new RuntimeException('year beyond an int');
        }

        return (int) $text;
    }

    /**
     * $count ASCII digits at $start.
     */
    private static function number(string $text, int $start, int $count): int
    {
        $digits = substr($text, $start, $count);
        if (strlen($digits) !== $count || strspn($digits, self::DIGITS) !== $count) {
            throw new RuntimeException('digits');
        }

        return (int) $digits;
    }

    /**
     * Whether $char (one byte) is one of $characters.
     */
    private static function is(string $characters, string $char): bool
    {
        return $char !== '' && str_contains($characters, $char);
    }

    private static function days(int $year, int $month): int
    {
        return match ($month) {
            4, 6, 9, 11 => 30,
            2 => $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0) ? 29 : 28,
            default => 31,
        };
    }
}
