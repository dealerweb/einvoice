<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * The fonts of a document. Many of them may share a map or a list of widths, and a small file can hold thousands of both:
 * what is shared is read and kept once, what is kept does not grow without end - it is read anew then -, and the caller
 * learns how much work the reading was.
 *
 * @internal
 */
final class Fonts
{
    /** A map of a font is a few kilobytes, one of 65,536 codes a megabyte - one larger than 2 MiB is none. */
    private const MAP_LIMIT = 2097152;

    /** The entries of maps, glyphs and lists of widths that are kept: some 60 MB. */
    private const MOST_KEPT = 200000;

    /** A glyph has a number of two bytes: a list of widths names no more of them. */
    private const GLYPHS = 65536;

    /** @var array<int, Font> by the ids of their dictionaries, which the document keeps */
    private array $fonts = [];

    /** @var array<int, CharacterMap|null> by the ids of their streams */
    private array $maps = [];

    /** @var array<string, array{array<int, float>, list<array{int, int, float}>}> by the references to them */
    private array $widths = [];

    private int $kept = 0;

    private int $work = 0;

    public function __construct(private readonly Document $document) {}

    public function of(Dictionary $dictionary): Font
    {
        $id = spl_object_id($dictionary);
        if (! isset($this->fonts[$id])) {
            if ($this->kept > self::MOST_KEPT) {
                [$this->fonts, $this->maps, $this->widths, $this->kept] = [[], [], [], 0];
            }
            $this->fonts[$id] = Font::read($this->document, $dictionary, $this);
            $size = $this->fonts[$id]->size();
            $this->kept += 100 + intdiv($size, 4);
            $this->work += 10 * (50 + $size);
        }

        return $this->fonts[$id];
    }

    /**
     * Counts the glyphs a font keeps since a text was shown with it.
     */
    public function count(Font $font): void
    {
        $growth = $font->growth();
        $this->kept += $growth;
        $this->work += 50 * $growth;
    }

    /**
     * What reading fonts took since this was asked last, in bytes of content that take as long.
     */
    public function work(): int
    {
        [$work, $this->work] = [$this->work, 0];

        return $work;
    }

    /**
     * A map of a font, null for one that cannot be read.
     */
    public function map(Stream $stream): ?CharacterMap
    {
        $id = spl_object_id($stream);
        if (! array_key_exists($id, $this->maps)) {
            $work = 0;
            try {
                $this->maps[$id] = CharacterMap::parse(Filter::decode($stream, self::MAP_LIMIT, $this->document->resolve(...), $work));
                $this->kept += $this->maps[$id]->size();
                $work += 30 * $this->maps[$id]->size();
            } catch (InvalidPdf) {
                $this->maps[$id] = null;
                $work += strlen($stream->data);
            }
            $this->work += 2 * $work;
        }

        return $this->maps[$id];
    }

    /**
     * The widths of the glyphs of a composite font (W of its descendant): those named one by one, and the ranges of one
     * width in their order - in units of the font.
     *
     * @return array{array<int, float>, list<array{int, int, float}>}
     */
    public function widths(Dictionary $descendant): array
    {
        $list = $descendant->get('W');
        $id = $list instanceof Reference ? "$list->number $list->generation" : 'of ' . spl_object_id($descendant);
        if (! isset($this->widths[$id])) {
            $this->widths[$id] = $this->readWidths($this->document->resolve($list));
            $this->kept += count($this->widths[$id][0]) + count($this->widths[$id][1]);
        }

        return $this->widths[$id];
    }

    /**
     * @return array{array<int, float>, list<array{int, int, float}>}
     */
    private function readWidths(mixed $items): array
    {
        $document = $this->document;
        $items = is_array($items) ? array_values($items) : [];
        $widths = [];
        $ranges = [];
        $read = 0;
        // Either the first glyph and a list of widths, or the first and the last glyph and the width of all of them.
        for ($index = 0; $index + 1 < count($items) && $read < 2 * self::GLYPHS; $read++) {
            $first = $document->resolve($items[$index]);
            $second = $document->resolve($items[$index + 1]);
            if (! is_int($first) || $first < 0 || $first >= self::GLYPHS) {
                break;
            }
            if (is_array($second)) {
                foreach (array_slice(array_values($second), 0, self::GLYPHS - $first) as $offset => $width) {
                    $widths[$first + $offset] = Real::value($document->resolve($width)) ?? 0.0;
                    $read++;
                }
                $index += 2;

                continue;
            }
            $width = Real::value($document->resolve($items[$index + 2] ?? null));
            if (! is_int($second) || $width === null) {
                break;
            }
            $ranges[] = [$first, $second, $width];
            $index += 3;
        }
        sort($ranges);
        $this->work += 20 * $read;

        return [$widths, $ranges];
    }
}
