<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice;

use Dealerweb\EInvoice\Exception\InvalidXml;

/**
 * A file signed as CAdES - CMS SignedData (RFC 5652), as a FatturaPA is signed (".xml.p7m"), in DER (also with
 * elements of indefinite length, as BER has them) or in Base64 -: the content it carries. The signature is not
 * checked.
 *
 * @internal used by the reading and the validator
 */
final class SignedFile
{
    /** The object identifier of SignedData (1.2.840.113549.1.7.2) with its tag and length. */
    private const SIGNED_DATA = "\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x07\x02";

    /** How deep elements nest at most where the content is looked for. */
    private const MAX_DEPTH = 32;

    public static function isSigned(string $data): bool
    {
        return self::der($data) !== null;
    }

    /**
     * The content the file carries, as it is.
     *
     * @throws InvalidXml the data is no signed file, the file is damaged or carries no content (a detached signature)
     */
    public static function content(string $data): string
    {
        $der = self::der($data) ?? throw new InvalidXml('The file is no signed file (CAdES, .p7m).');
        [$tag, $start, $end] = self::element($der, 0, 0);
        $info = $tag === 0x30 ? self::children($der, $start, $end) : [];
        if (count($info) < 2 || $info[1][0] !== 0xA0) {
            throw self::damaged();
        }
        $signedData = self::children($der, $info[1][1], $info[1][2])[0] ?? throw self::damaged();
        // version, digest algorithms, the encapsulated content
        $parts = $signedData[0] === 0x30 ? self::children($der, $signedData[1], $signedData[2]) : [];
        $encapsulated = $parts[2] ?? throw self::damaged();
        $content = $encapsulated[0] === 0x30 ? self::children($der, $encapsulated[1], $encapsulated[2]) : [];
        if (count($content) < 2) {
            throw new InvalidXml('The signed file carries no content: its signature is detached.');
        }
        if ($content[1][0] !== 0xA0) {
            throw self::damaged();
        }
        $octets = self::children($der, $content[1][1], $content[1][2])[0] ?? throw self::damaged();

        return self::octets($der, $octets, 0);
    }

    /**
     * The DER of a signed file - as it is, or decoded from Base64, also between the lines of PEM -, null for other
     * data.
     */
    private static function der(string $data): ?string
    {
        if (self::isSignedData($data)) {
            return $data;
        }
        if (preg_match('/\A\s*(?:-----BEGIN [A-Z0-9 ]+-----)?([A-Za-z0-9+\/=\s]+)(?:-----END [A-Z0-9 ]+-----\s*)?\z/', $data, $match) !== 1) {
            return null;
        }
        $decoded = base64_decode((string) preg_replace('/\s+/', '', $match[1]), true);

        return is_string($decoded) && self::isSignedData($decoded) ? $decoded : null;
    }

    private static function isSignedData(string $der): bool
    {
        return str_starts_with($der, "\x30") && str_contains(substr($der, 0, 24), self::SIGNED_DATA);
    }

    /**
     * An element: its tag, the start and the end of its content, the end of the element - of definite length or of
     * indefinite length, whose content ends with the end-of-contents octets.
     *
     * @return array{int, int, int, int}
     * @throws InvalidXml the element is damaged
     */
    private static function element(string $der, int $at, int $depth): array
    {
        $size = strlen($der);
        if ($depth > self::MAX_DEPTH || $at + 2 > $size) {
            throw self::damaged();
        }
        $tag = ord($der[$at]);
        $position = $at + 1;
        if (($tag & 0x1F) === 0x1F) {
            // a tag number of more octets: up to the one without the high bit
            do {
                if ($position >= $size) {
                    throw self::damaged();
                }
            } while ((ord($der[$position++]) & 0x80) !== 0);
        }
        if ($position >= $size) {
            throw self::damaged();
        }
        $first = ord($der[$position++]);
        if ($first === 0x80) {
            if (($tag & 0x20) === 0) {
                throw self::damaged();
            }
            $end = $position;
            while (substr($der, $end, 2) !== "\0\0") {
                if ($end >= $size) {
                    throw self::damaged();
                }
                $end = self::element($der, $end, $depth + 1)[3];
            }

            return [$tag, $position, $end, $end + 2];
        }
        $length = $first;
        if ($first > 0x80) {
            $count = $first & 0x7F;
            if ($count > 4 || $position + $count > $size) {
                throw self::damaged();
            }
            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($der[$position++]);
            }
        }
        if ($position + $length > $size) {
            throw self::damaged();
        }

        return [$tag, $position, $position + $length, $position + $length];
    }

    /**
     * The elements in a content.
     *
     * @return list<array{int, int, int, int}>
     * @throws InvalidXml an element is damaged
     */
    private static function children(string $der, int $start, int $end): array
    {
        $children = [];
        for ($at = $start; $at < $end; $at = $child[3]) {
            $child = self::element($der, $at, 0);
            if ($child[3] > $end) {
                throw self::damaged();
            }
            $children[] = $child;
        }

        return $children;
    }

    /**
     * The octets of an OCTET STRING - of one element, or of the parts of a constructed one.
     *
     * @param array{int, int, int, int} $element
     * @throws InvalidXml the element is no OCTET STRING or is damaged
     */
    private static function octets(string $der, array $element, int $depth): string
    {
        [$tag, $start, $end] = $element;
        if ($tag === 0x04) {
            return substr($der, $start, $end - $start);
        }
        if ($tag !== 0x24 || $depth > self::MAX_DEPTH) {
            throw self::damaged();
        }
        $octets = '';
        foreach (self::children($der, $start, $end) as $part) {
            $octets .= self::octets($der, $part, $depth + 1);
        }

        return $octets;
    }

    private static function damaged(): InvalidXml
    {
        return new InvalidXml('The signed file (CAdES, .p7m) is damaged.');
    }
}
