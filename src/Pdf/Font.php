<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * A font of a PDF as reading its text needs it (ISO 32000-1, 9.5 to 9.10): which codes the bytes of a text are, which
 * characters a code shows and how wide it is.
 *
 * The characters come from the ToUnicode map of the font; where it has none or does not name a code, from the encoding
 * of a simple font. A composite font whose codes have one byte is one that Ghostscript made of a simple font for PDF/A
 * - its codes are still those of the encoding of Windows. Where nothing says what a code shows, it is UNREADABLE.
 *
 * @internal
 */
final class Font
{
    /** What a code reads as whose characters the PDF does not name. */
    public const UNREADABLE = "\u{FFFD}";

    /** Fonts of signs instead of letters: without a map of their own nothing says which sign a code shows. */
    private const SIGNS = '/symbol|dingbats|webdings|marlett/i';

    /**
     * Characters read as plain ones: ligatures as their letters, every space and hyphen as the usual one, the signs
     * that word processors put before the items of a list as a bullet.
     */
    private const PLAIN = [
        "\u{FB00}" => 'ff', "\u{FB01}" => 'fi', "\u{FB02}" => 'fl', "\u{FB03}" => 'ffi', "\u{FB04}" => 'ffl', "\u{FB05}" => 'st', "\u{FB06}" => 'st',
        "\t" => ' ', "\n" => ' ', "\r" => ' ', "\u{A0}" => ' ', "\u{2000}" => ' ', "\u{2001}" => ' ', "\u{2002}" => ' ', "\u{2003}" => ' ',
        "\u{2004}" => ' ', "\u{2005}" => ' ', "\u{2006}" => ' ', "\u{2007}" => ' ', "\u{2008}" => ' ', "\u{2009}" => ' ', "\u{200A}" => ' ',
        "\u{202F}" => ' ', "\u{205F}" => ' ', "\u{3000}" => ' ',
        "\u{AD}" => '-', "\u{2010}" => '-', "\u{2011}" => '-', "\u{2212}" => '-',
        "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{FEFF}" => '',
        "\u{F0B7}" => "\u{2022}", "\u{F0A7}" => "\u{2022}",
    ];

    /** @var array<int, array{string, float}> the characters and the width of a code, kept when first asked for */
    private array $glyphs = [];

    /** How many of them were asked for with growth(). */
    private int $counted = 0;

    private ?CharacterMap $unicode = null;

    /** The encoding of a composite font, where it is a map of its own. */
    private ?CharacterMap $map = null;

    private bool $composite = false;

    private bool $hasSigns = false;

    private bool $isGuessed = false;

    /** The name of the encoding: the base encoding of a simple font, or the predefined map of a composite one. */
    private string $encoding = '';

    /** @var array<int, string> the names of the glyphs of the codes a simple font encodes differently (Differences) */
    private array $differences = [];

    /** @var array<int, float> the widths, in units of the font, by code - of a composite font by glyph */
    private array $widths = [];

    /** @var list<array{int, int, float}> first and last glyph of a range of one width */
    private array $widthRanges = [];

    private float $defaultWidth = 0.0;

    /** The font of every reader that gives the widths where the PDF names none. */
    private ?StandardFont $standard = null;

    /** One unit of the widths as a part of the size of the font. */
    private float $unit = 0.001;

    private float $scale = 1.0;

    private function __construct() {}

    public static function read(Document $document, Dictionary $dictionary, Fonts $fonts): self
    {
        $font = new self();
        $unicode = $document->resolve($dictionary->get('ToUnicode'));
        $font->unicode = $unicode instanceof Stream ? $fonts->map($unicode) : null;
        if ($dictionary->name('Subtype') === 'Type0') {
            $font->readComposite($document, $dictionary, $fonts);
        } else {
            $font->readSimple($document, $dictionary);
        }

        return $font;
    }

    /**
     * The codes of a text.
     *
     * @return list<int>
     */
    public function codes(string $bytes): array
    {
        if (! $this->composite) {
            return array_values(unpack('C*', $bytes) ?: []);
        }

        return $this->map !== null ? $this->map->codes($bytes) : CharacterMap::pairs($bytes);
    }

    /**
     * How many entries the font itself has: names of characters and widths.
     */
    public function size(): int
    {
        return count($this->differences) + ($this->composite ? 0 : count($this->widths));
    }

    /**
     * How many glyphs are kept now that were not when this was last asked.
     */
    public function growth(): int
    {
        $growth = count($this->glyphs) - $this->counted;
        $this->counted += $growth;

        return $growth;
    }

    /**
     * How much work a byte of a text is: a map may name many ranges of valid codes.
     */
    public function cost(): int
    {
        return $this->map?->cost() ?? 1;
    }

    /**
     * How large the letters of the font are at the size 1: those of a Type 3 font have the size its units give them.
     */
    public function scale(): float
    {
        return $this->scale;
    }

    /**
     * Whether a code is one byte: the word spacing of a text counts for the code 32 of such a font only.
     */
    public function hasSingleBytes(): bool
    {
        return ! $this->composite || $this->map?->hasSingleBytes() === true;
    }

    /**
     * Whether the PDF says nothing about the characters of the font: they are read with the usual encoding, which a font
     * of its own numbers need not have.
     */
    public function isGuessed(): bool
    {
        return $this->isGuessed;
    }

    /**
     * What a code shows - UTF-8, nothing for a glyph without characters - and its width as a part of the size of the
     * font.
     *
     * @return array{string, float}
     */
    public function glyph(int $code): array
    {
        if (! isset($this->glyphs[$code])) {
            $characters = self::plain($this->unicode?->characters($code)) ?? self::plain($this->encoded($code)) ?? self::UNREADABLE;
            $width = $this->standard?->width($characters) ?? $this->width($this->map?->glyph($code) ?? $code);
            $this->glyphs[$code] = [$characters, $width * $this->unit];
        }

        return $this->glyphs[$code];
    }

    private function width(int $glyph): float
    {
        return $this->widths[$glyph] ?? CharacterMap::find($this->widthRanges, $glyph)[2] ?? $this->defaultWidth;
    }

    /**
     * The characters of a code by the encoding of the font.
     */
    private function encoded(int $code): ?string
    {
        if (! $this->composite) {
            return match (true) {
                isset($this->differences[$code]) => Encoding::named($this->differences[$code]),
                $this->hasSigns && $code !== 32 => null,
                default => Encoding::character($this->encoding, $code),
            };
        }
        // A ToUnicode map that does not name the code knows better than a guess.
        if ($this->unicode !== null) {
            return null;
        }
        if ($this->map !== null) {
            return $this->map->hasSingleBytes() ? Encoding::character('WinAnsiEncoding', $code) : null;
        }
        // The predefined maps of Unicode (UniGB-UCS2-H, UniJIS-UTF16-H): the code is the character.
        return str_starts_with($this->encoding, 'Uni') ? Encoding::codePoint($code) : null;
    }

    /**
     * Characters without what tells nothing to a reader of the text; null for none that can be read: control characters
     * and those for private use.
     */
    private static function plain(?string $characters): ?string
    {
        $characters = $characters === null ? null : strtr($characters, self::PLAIN);

        return $characters === null || preg_match('/[\x00-\x1F\x7F-\x{9F}\x{E000}-\x{F8FF}\x{FFFD}-\x{FFFF}]/u', $characters) !== 0 ? null : $characters;
    }

    private function readSimple(Document $document, Dictionary $dictionary): void
    {
        $type = $dictionary->name('Subtype');
        $baseFont = substr($dictionary->name('BaseFont') ?? '', 0, 200);
        $this->hasSigns = preg_match(self::SIGNS, $baseFont) === 1;
        $encoding = $document->resolve($dictionary->get('Encoding'));
        $base = match (true) {
            $encoding instanceof Name => $encoding->value,
            $encoding instanceof Dictionary => ($name = $document->resolve($encoding->get('BaseEncoding'))) instanceof Name ? $name->value : null,
            default => null,
        };
        $this->encoding = $base ?? ($type === 'TrueType' ? 'WinAnsiEncoding' : 'StandardEncoding');
        $differences = $encoding instanceof Dictionary ? $document->resolve($encoding->get('Differences')) : null;
        $code = 0;
        // For 256 codes at most: their names, and a code before each one.
        foreach (is_array($differences) ? array_slice($differences, 0, 512) : [] as $item) {
            $item = $document->resolve($item);
            if (is_int($item)) {
                $code = $item;
            } elseif ($item instanceof Name) {
                $this->differences[$code++] = $item->value;
            }
        }

        $widths = $document->resolve($dictionary->get('Widths'));
        $descriptor = $document->resolve($dictionary->get('FontDescriptor'));
        $missing = $descriptor instanceof Dictionary ? Real::value($document->resolve($descriptor->get('MissingWidth'))) : null;
        $flags = $descriptor instanceof Dictionary ? $document->resolve($descriptor->get('Flags')) : null;
        // The flag of a font with characters outside the usual ones (9.8.2).
        $this->isGuessed = $encoding === null && $this->unicode === null && is_int($flags) && ($flags & 4) !== 0;
        if (! is_array($widths) || $widths === []) {
            $this->standard = new StandardFont($baseFont);
        } else {
            $first = $document->resolve($dictionary->get('FirstChar'));
            foreach (array_slice($widths, 0, 256) as $index => $width) {
                $this->widths[(is_int($first) ? $first : 0) + $index] = Real::value($document->resolve($width)) ?? 0.0;
            }
            $this->defaultWidth = $missing ?? 0.0;
        }
        if ($type === 'Type3') {
            // The glyphs of a Type 3 font are drawn in units of its own.
            $matrix = $document->resolve($dictionary->get('FontMatrix'));
            $this->unit = abs(is_array($matrix) ? Real::value($document->resolve($matrix[0] ?? null)) ?? 0.001 : 0.001);
            // A character is about half as wide as the font is large. Pictures of letters have the unit of a pixel.
            $drawn = array_filter($this->widths, static fn(float $width): bool => $width > 0);
            $half = $drawn === [] ? 0.0 : array_sum($drawn) / count($drawn) * $this->unit;
            $this->scale = $half > 0 && ($half < 0.15 || $half > 1.5) ? $half * 2 : 1.0;
        }
    }

    private function readComposite(Document $document, Dictionary $dictionary, Fonts $fonts): void
    {
        $this->composite = true;
        $encoding = $document->resolve($dictionary->get('Encoding'));
        $this->map = $encoding instanceof Stream ? $fonts->map($encoding) : null;
        $this->encoding = $encoding instanceof Name ? $encoding->value : '';

        $descendants = $document->resolve($dictionary->get('DescendantFonts'));
        $descendant = is_array($descendants) ? $document->resolve($descendants[0] ?? null) : null;
        $this->defaultWidth = 1000.0;
        if ($descendant instanceof Dictionary) {
            [$this->widths, $this->widthRanges] = $fonts->widths($descendant);
            $this->defaultWidth = Real::value($document->resolve($descendant->get('DW'))) ?? 1000.0;
        }
    }
}
