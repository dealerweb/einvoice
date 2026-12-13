<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * A character map (CMap) of a font (ISO 32000-1, 9.7.5 and 9.10.3): how many bytes the codes of a text have, and what
 * a code stands for - characters (the ToUnicode map of a font) or a glyph (the encoding of a composite font).
 *
 * How many bytes a map writes a code with does not count: older versions of Ghostscript write the codes of one byte
 * with two in the ToUnicode maps of the fonts they convert for PDF/A.
 *
 * @internal
 */
final class CharacterMap
{
    /** How many ranges that start before a code are tried: they should not overlap, some do. */
    private const TRIED = 16;

    /** More entries than these are not read: a map names 65,536 codes at most, and the longest ones in use a third of it. */
    private const MAX_ENTRIES = 100000;

    private const HEXADECIMAL = '<([0-9A-Fa-f\s]*)>';

    /** @var list<array{string, string}> the ranges of valid codes, the lowest and the highest as bytes */
    private array $spaces = [];

    /** @var list<int> how many bytes a code may have */
    private array $lengths = [];

    private int $size = 0;

    /** @var array<int, string> the characters of a code */
    private array $characters = [];

    /** @var list<array{int, int, string}> first and last code of a range and the characters of the first in UTF-16BE */
    private array $characterRanges = [];

    /** @var array<int, int> the glyph (CID) of a code */
    private array $glyphs = [];

    /** @var list<array{int, int, int}> first and last code of a range and the glyph of the first */
    private array $glyphRanges = [];

    private function __construct() {}

    /**
     * Reads the sections of a map; what else its PostScript says - names, a map it builds on - is not needed.
     */
    public static function parse(string $data): self
    {
        $map = new self();
        $position = 0;
        while (preg_match('/begin(codespacerange|bfchar|bfrange|cidchar|cidrange)/', $data, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            $start = $match[0][1] + strlen($match[0][0]);
            $end = strpos($data, 'end' . $match[1][0], $start);
            $position = $end === false ? strlen($data) : $end;
            $section = substr($data, $start, $position - $start);
            match ($match[1][0]) {
                'codespacerange' => $map->readSpaces($section),
                'bfchar', 'bfrange' => $map->readCharacters($section, $match[1][0] === 'bfrange'),
                default => $map->readGlyphs($section, $match[1][0] === 'cidrange'),
            };
        }
        sort($map->characterRanges);
        sort($map->glyphRanges);
        $map->lengths = array_values(array_unique(array_map(static fn(array $space): int => strlen($space[0]), $map->spaces)));
        sort($map->lengths);

        return $map;
    }

    /**
     * The codes of a text: each as many bytes as the ranges of valid codes say - two where the map names none. Bytes
     * that are no valid code give the code -1.
     *
     * @return list<int>
     */
    public function codes(string $bytes): array
    {
        $lengths = $this->lengths;
        if ($lengths === [1]) {
            return array_values(unpack('C*', $bytes) ?: []);
        }
        if ($lengths === [2] || $lengths === []) {
            return self::pairs($bytes);
        }

        $codes = [];
        $end = strlen($bytes);
        for ($position = 0; $position < $end; $position += $length) {
            $code = -1;
            $length = $lengths[0];
            foreach ($lengths as $candidate) {
                $value = substr($bytes, $position, $candidate);
                if (strlen($value) === $candidate && $this->isValid($value)) {
                    $code = (int) hexdec(bin2hex($value));
                    $length = $candidate;

                    break;
                }
            }
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * How much work a byte of a text is: codes of more than two bytes, or of several lengths, are tried against the ranges.
     */
    public function cost(): int
    {
        return in_array($this->lengths, [[], [1], [2]], true) ? 1 : 1 + intdiv(count($this->spaces), 4);
    }

    /**
     * How many entries the map has.
     */
    public function size(): int
    {
        return $this->size;
    }

    /**
     * The codes of two bytes each; a last odd byte is none.
     *
     * @return list<int>
     */
    public static function pairs(string $bytes): array
    {
        return array_values(unpack('n*', substr($bytes, 0, strlen($bytes) - strlen($bytes) % 2)) ?: []);
    }

    /**
     * Whether every code has one byte.
     */
    public function hasSingleBytes(): bool
    {
        return $this->lengths === [1];
    }

    /**
     * The characters of a code, null where the map names none.
     */
    public function characters(int $code): ?string
    {
        if (isset($this->characters[$code])) {
            return $this->characters[$code];
        }
        $range = self::find($this->characterRanges, $code);
        if ($range === null) {
            return null;
        }
        // The last unit counts up with the code.
        $unit = unpack('n', str_pad(substr($range[2], -2), 2, "\0", STR_PAD_LEFT));

        return $unit === false ? null : self::text(substr($range[2], 0, -2) . pack('n', ($unit[1] + $code - $range[0]) & 0xFFFF));
    }

    /**
     * The glyph (CID) of a code, null where the map names none.
     */
    public function glyph(int $code): ?int
    {
        $range = isset($this->glyphs[$code]) ? null : self::find($this->glyphRanges, $code);

        return $range === null ? $this->glyphs[$code] ?? null : $range[2] + $code - $range[0];
    }

    private function readSpaces(string $section): void
    {
        foreach ($this->entries(self::HEXADECIMAL . '\s*' . self::HEXADECIMAL, $section) as $match) {
            [$low, $high] = [self::bytes($match[1]), self::bytes($match[2] ?? '')];
            if ($low !== '' && strlen($low) <= 4 && strlen($low) === strlen($high)) {
                $this->spaces[] = [$low, $high];
            }
        }
    }

    /**
     * Characters code by code (bfchar), or for a range of codes (bfrange): those of the first one, or a list with those
     * of each one.
     */
    private function readCharacters(string $section, bool $ranges): void
    {
        $pattern = $ranges ? self::HEXADECIMAL . '\s*' . self::HEXADECIMAL . '\s*(?:' . self::HEXADECIMAL . '|\[((?:\s*+<[0-9A-Fa-f\s]*+>)*+)\s*\])' : self::HEXADECIMAL . '\s*' . self::HEXADECIMAL;
        foreach ($this->entries($pattern, $section) as $match) {
            $first = self::code($match[1]);
            $last = $ranges ? self::code($match[2] ?? '') : $first;
            if ($first === null || $last === null || $last < $first) {
                continue;
            }
            if (isset($match[4])) {
                preg_match_all('/' . self::HEXADECIMAL . '/', $match[4], $items);
                $items = array_slice($items[1], 0, min($last - $first + 1, max(0, self::MAX_ENTRIES - $this->size)));
                foreach ($items as $index => $item) {
                    $this->characters[$first + $index] = self::text(self::bytes($item));
                }
                $this->size += count($items);

                continue;
            }
            $bytes = self::bytes($match[$ranges ? 3 : 2] ?? '');
            if ($last === $first) {
                $this->characters[$first] = self::text($bytes);
            } else {
                $this->characterRanges[] = [$first, $last, $bytes];
            }
        }
    }

    private function readGlyphs(string $section, bool $ranges): void
    {
        foreach ($this->entries(self::HEXADECIMAL . ($ranges ? '\s*' . self::HEXADECIMAL : '()') . '\s*(\d{1,9})', $section) as $match) {
            $first = self::code($match[1]);
            $last = $ranges ? self::code($match[2] ?? '') : $first;
            $glyph = $match[3] ?? '';
            if ($first === null || $last === null || $last < $first) {
                continue;
            }
            if ($last === $first) {
                $this->glyphs[$first] = (int) $glyph;
            } else {
                $this->glyphRanges[] = [$first, $last, (int) $glyph];
            }
        }
    }

    /**
     * The entries of a section, one after the other: all of them at once need many times the memory of the map.
     *
     * @return iterable<array<int, string>>
     */
    private function entries(string $pattern, string $section): iterable
    {
        $position = 0;
        while ($this->size < self::MAX_ENTRIES && preg_match("/$pattern/", $section, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            $position = $match[0][1] + strlen($match[0][0]);
            $this->size++;

            yield array_column($match, 0);
        }
    }

    /**
     * Whether bytes are a valid code: each byte between those of the lowest and the highest code of a range.
     */
    private function isValid(string $bytes): bool
    {
        foreach ($this->spaces as [$low, $high]) {
            if (strlen($low) !== strlen($bytes)) {
                continue;
            }
            for ($i = 0; $i < strlen($bytes) && $bytes[$i] >= $low[$i] && $bytes[$i] <= $high[$i]; $i++);
            if ($i === strlen($bytes)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The range a code lies in, of ranges in the order of their first codes: the last one that starts before it, or one
     * of those before that.
     *
     * @template T of int|float|string
     * @param list<array{int, int, T}> $ranges
     * @return array{int, int, T}|null
     */
    public static function find(array $ranges, int $code): ?array
    {
        $low = 0;
        $high = count($ranges);
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($ranges[$middle][0] <= $code) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        for ($index = $low - 1; $index >= 0 && $index >= $low - self::TRIED; $index--) {
            if ($code <= $ranges[$index][1]) {
                return $ranges[$index];
            }
        }

        return null;
    }

    /**
     * A code from its digits, null for none or one of more than four bytes.
     */
    private static function code(string $digits): ?int
    {
        $bytes = self::bytes($digits);

        return $bytes === '' || strlen($bytes) > 4 ? null : (int) hexdec(bin2hex($bytes));
    }

    private static function bytes(string $digits): string
    {
        $digits = preg_replace('/\s+/', '', $digits) ?? '';

        return (string) hex2bin(strlen($digits) % 2 === 1 ? $digits . '0' : $digits);
    }

    /**
     * The characters a map names: UTF-16BE - or one byte, as careless writers have it.
     */
    private static function text(string $bytes): string
    {
        return strlen($bytes) === 1 ? (string) mb_chr(ord($bytes), 'UTF-8') : mb_convert_encoding(substr($bytes, 0, strlen($bytes) - strlen($bytes) % 2), 'UTF-8', 'UTF-16BE');
    }
}
