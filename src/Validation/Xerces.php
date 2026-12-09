<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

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
