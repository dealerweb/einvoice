<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * Finds what the pages of a PDF paint with: runs through their content, the forms, patterns and annotations it shows
 * and the glyphs drawn in it, and notes the colours, fonts and pictures that PDF/A has rules for (PaintUse). Only what
 * the pages use counts, as for veraPDF: a font or picture that is shown, a colour that is set - the black every page
 * starts with, where something is painted in it.
 *
 * @internal
 */
final class PaintReader extends ContentReader
{
    /** The filters of PDF/A-3 (ISO 19005-3, 6.1.7.2): all of PDF but LZW - Crypt where it does nothing, as in every PDF that can be read here. */
    private const FILTERS = ['ASCIIHexDecode', 'ASCII85Decode', 'FlateDecode', 'RunLengthDecode', 'CCITTFaxDecode', 'JBIG2Decode', 'DCTDecode', 'JPXDecode', 'Crypt'];

    private const COLOURS_OF_DEVICES = ['DeviceGray', 'DeviceRGB', 'DeviceCMYK'];

    /** The short names in the entries of a picture that stands in the content itself (ISO 32000-1, tables 93 and 94). */
    private const SHORT_KEYS = ['CS' => 'ColorSpace', 'F' => 'Filter', 'I' => 'Interpolate', 'IM' => 'ImageMask'];

    private const SHORT_SPACES = ['G' => 'DeviceGray', 'RGB' => 'DeviceRGB', 'CMYK' => 'DeviceCMYK', 'I' => 'Indexed'];

    private const SHORT_FILTERS = ['AHx' => 'ASCIIHexDecode', 'A85' => 'ASCII85Decode', 'LZW' => 'LZWDecode', 'Fl' => 'FlateDecode', 'RL' => 'RunLengthDecode', 'CCF' => 'CCITTFaxDecode', 'DCT' => 'DCTDecode'];

    /** Colour spaces made of others, one in the other, deeper than this are none. */
    private const MAX_SPACES = 8;

    private readonly PaintUse $use;

    private PaintState $state;

    /** @var list<PaintState> the states saved, to be restored */
    private array $states = [];

    /** @var array<int, true> the forms, patterns and glyphs being read */
    private array $reading = [];

    /** @var array<string, true> those read, by their ids and the state they were shown in */
    private array $read = [];

    /** @var array<int, true> the fonts looked at */
    private array $fonts = [];

    /** @var array<int, true> the streams whose filters were looked at */
    private array $checked = [];

    /** @var array<string, true> the pictures and the names of colour spaces looked at, with the resources they were used with */
    private array $seen = [];

    private int $page = 0;

    /** Whether the content has no resources of its own and takes those around it. */
    private bool $inherits = false;

    /** The resources of the page, or of the annotation: what stands for the black it starts with. */
    private Dictionary $outermost;

    /** Whether the content only says where the colour goes: the colours it sets itself do nothing then. */
    private bool $isStencil = false;

    private function __construct(Document $document)
    {
        parent::__construct($document);
        $this->use = new PaintUse();
        $this->state = new PaintState();
        $this->outermost = new Dictionary();
    }

    /**
     * What the pages paint with. Pages that hold more than can be read are read up to there: it is not complete then.
     */
    public static function read(Document $document): PaintUse
    {
        $reader = new self($document);
        try {
            foreach ($reader->pages() as [$page, $own]) {
                $reader->use->pages[] = $own;
                try {
                    $reader->readPage($page, $own);
                } catch (InvalidPdf) {
                    // The other pages may be whole; where the PDF holds more than can be read, they stop at once.
                    $reader->isComplete = false;
                }
            }
        } catch (InvalidPdf) {
            $reader->isComplete = false;
        }
        $reader->use->isComplete = $reader->isComplete;

        return $reader->use;
    }

    /**
     * @param Dictionary $own the page as the file has it, without what it inherits
     */
    private function readPage(Dictionary $page, Dictionary $own): void
    {
        $this->page++;
        $this->state = new PaintState();
        $this->states = [];
        $this->reading = [];
        $this->isStencil = false;
        $resources = $this->document->resolve($page->get('Resources'));
        $this->outermost = $resources instanceof Dictionary ? $resources : new Dictionary();
        $this->inherits = $own->get('Resources') === null;
        $this->useGroup($page, $this->outermost);
        $this->run($this->content($page), $this->outermost);

        $annotations = $this->document->resolve($page->get('Annots'));
        foreach (is_array($annotations) ? $annotations : [] as $annotation) {
            $this->spend(10);
            $annotation = $this->document->resolve($annotation);
            if (! $annotation instanceof Dictionary) {
                continue;
            }
            $appearance = $this->document->resolve($annotation->get('AP'));
            $forms = $appearance instanceof Dictionary ? $this->document->resolve($appearance->get('N')) : null;
            // One for each state, such as those of a box to tick.
            foreach ($forms instanceof Dictionary ? $forms->entries : [$forms] as $form) {
                $this->spend(1);
                $form = $this->document->resolve($form);
                if ($form instanceof Stream) {
                    $this->state = new PaintState();
                    $this->states = [];
                    $resources = $this->document->resolve($form->dictionary->get('Resources'));
                    $this->outermost = $resources instanceof Dictionary ? $resources : new Dictionary();
                    $this->readContent($form, $this->outermost);
                }
            }
        }
    }

    /**
     * One that paints nothing and changes nothing about how the others paint is passed over.
     *
     * @param list<mixed> $operands
     */
    protected function operate(string $operator, array $operands, Dictionary $resources): void
    {
        $state = $this->state;
        switch ($operator) {
            case 'q':
                if (count($this->states) < self::MAX_STATES) {
                    $this->states[] = clone $state;
                }

                break;
            case 'Q':
                $this->state = array_pop($this->states) ?? $state;

                break;
            case 'gs':
                $settings = $this->used($resources, 'ExtGState', $operands);
                $font = $settings instanceof Dictionary ? $this->document->resolve($settings->get('Font')) : null;
                $font = is_array($font) ? $this->document->resolve($font[0] ?? null) : null;
                $state->font = $font instanceof Dictionary ? $font : $state->font;

                break;
            case 'g':
            case 'rg':
            case 'k':
            case 'cs':
                $state->fillsBlack = false;
                $this->useSpace($operator === 'cs' ? end($operands) : self::space($operator), $resources);

                break;
            case 'G':
            case 'RG':
            case 'K':
            case 'CS':
                $state->strokesBlack = false;
                $this->useSpace($operator === 'CS' ? end($operands) : self::space(strtolower($operator)), $resources);

                break;
            case 'scn':
            case 'SCN':
                if (end($operands) instanceof Name) {
                    $this->usePattern($this->used($resources, 'Pattern', [end($operands)]), $resources);
                }

                break;
            case 'd1':
                // A glyph that says how wide it is and what it covers is painted in the colour of the text.
                $this->isStencil = true;

                break;
            case 'f':
            case 'F':
            case 'f*':
                $this->paint(true, false);

                break;
            case 'S':
            case 's':
                $this->paint(false, true);

                break;
            case 'B':
            case 'B*':
            case 'b':
            case 'b*':
                $this->paint(true, true);

                break;
            case 'sh':
                $this->useShading($this->used($resources, 'Shading', $operands), $resources);

                break;
            case 'Do':
                $this->showObject($this->used($resources, 'XObject', $operands), $resources);

                break;
            case 'Tf':
                $font = $this->used($resources, 'Font', $operands);
                $state->font = $font instanceof Dictionary ? $font : null;

                break;
            case 'Tr':
                $mode = end($operands);
                $state->mode = is_float($mode) ? (int) max(0.0, min(7.0, $mode)) : 0;

                break;
            case 'Tj':
            case 'TJ':
            case "'":
            case '"':
                $this->showText(end($operands), $resources);

                break;
        }
    }

    protected function showInlinePicture(string $entries, Dictionary $resources): void
    {
        $end = preg_match('/[\0\t\n\f\r >\])]ID[\0\t\n\f\r ]/', $entries, $match, PREG_OFFSET_CAPTURE) === 1 ? $match[0][1] + 1 : strlen($entries);
        $position = 0;
        $lexer = new Lexer('<<' . substr($entries, 0, $end) . '>>', isContent: true);
        try {
            $picture = $lexer->value($position);
        } catch (InvalidPdf) {
            $picture = null;
            $this->isComplete = false;
        }
        $this->bytes += $end + 20 * $lexer->values();
        $this->spend(1);
        if (! $picture instanceof Dictionary) {
            return;
        }
        $full = new Dictionary();
        foreach ($picture->entries as $key => $value) {
            $full->set(self::SHORT_KEYS[$key] ?? (string) $key, $value);
        }
        $space = $full->get('ColorSpace');
        if ($space instanceof Name && isset(self::SHORT_SPACES[$space->value])) {
            $full->set('ColorSpace', new Name(self::SHORT_SPACES[$space->value]));
        }
        $this->checkFilters($full, PaintUse::INLINE_FILTER);
        $this->showPicture($full, $resources);
    }

    /**
     * An entry of the resources that the content uses - those around it, where it has none of its own.
     *
     * @param list<mixed> $operands
     */
    private function used(Dictionary $resources, string $kind, array $operands): mixed
    {
        $entry = $this->resource($resources, $kind, $operands);
        if ($entry !== null ? $this->inherits : $resources !== $this->outermost && $this->resource($this->outermost, $kind, $operands) !== null) {
            $this->use->add(PaintUse::RESOURCES, $this->page);
        }

        return $entry;
    }

    /**
     * Something is painted: in the black of the device, where no colour was set.
     */
    private function paint(bool $isFilled, bool $isStroked): void
    {
        if (($isFilled && $this->state->fillsBlack) || ($isStroked && $this->state->strokesBlack)) {
            $this->useSpace(new Name('DeviceGray'), $this->outermost);
        }
    }

    /**
     * Notes the colour space in which a page or form is put together where it is translucent.
     */
    private function useGroup(Dictionary $holder, Dictionary $resources): void
    {
        $group = $this->document->resolve($holder->get('Group'));
        if ($group instanceof Dictionary) {
            $this->useSpace($group->get('CS'), $resources);
        }
    }

    /**
     * Notes the colour space of the device that a colour space is made of - none for one that says what its colours
     * look like, also where the resources say it of one of the device (DefaultRGB and the like).
     */
    private function useSpace(mixed $space, Dictionary $resources, int $depth = 0): void
    {
        $this->spend(1);
        $space = $this->document->resolve($space);
        $kind = is_array($space) ? $this->document->resolve($space[0] ?? null) : $space;
        if (! $kind instanceof Name || $depth > self::MAX_SPACES || $this->isStencil) {
            return;
        }
        if (! is_array($space)) {
            // Whose resources they are decides whether the content may use them (used()).
            $key = spl_object_id($resources) . '|' . spl_object_id($this->outermost) . '|' . (int) $this->inherits . '|' . $kind->value;
            if (isset($this->seen[$key])) {
                return;
            }
            $this->seen[$key] = true;
        }
        if (in_array($kind->value, self::COLOURS_OF_DEVICES, true)) {
            $spaces = $this->document->resolve($resources->get('ColorSpace'));
            if (! $spaces instanceof Dictionary || $spaces->get('Default' . substr($kind->value, 6)) === null) {
                $this->use->add(PaintUse::COLOUR, $this->page, $kind->value);
            }
        } elseif (! is_array($space)) {
            if ($kind->value !== 'Pattern') {
                $this->useSpace($this->used($resources, 'ColorSpace', [$kind]), $resources, $depth + 1);
            }
        } elseif ($kind->value === 'Indexed') {
            // A table of colours of another space.
            $this->useSpace($space[1] ?? null, $resources, $depth + 1);
        } elseif ($kind->value === 'Separation' || $kind->value === 'DeviceN') {
            // Inks, with what stands for them on other devices.
            $this->useSpace($space[2] ?? null, $resources, $depth + 1);
        }
    }

    /**
     * The colour space of the device that an operator sets with the colour.
     */
    private static function space(string $operator): Name
    {
        return new Name(match ($operator) {
            'rg' => 'DeviceRGB',
            'k' => 'DeviceCMYK',
            default => 'DeviceGray',
        });
    }

    private function usePattern(mixed $pattern, Dictionary $resources): void
    {
        if ($pattern instanceof Dictionary) {
            $this->useShading($this->document->resolve($pattern->get('Shading')), $resources);
        } elseif ($pattern instanceof Stream) {
            $outer = [$this->state, $this->states, $this->isStencil];
            $this->state = new PaintState();
            $this->states = [];
            // One without a colour of its own (2) is painted in that given with its name.
            $this->isStencil = $this->document->resolve($pattern->dictionary->get('PaintType')) === 2;
            $this->readContent($pattern, $resources);
            [$this->state, $this->states, $this->isStencil] = $outer;
        }
    }

    private function useShading(mixed $shading, Dictionary $resources): void
    {
        $shading = $shading instanceof Stream ? $shading->dictionary : $shading;
        if ($shading instanceof Dictionary) {
            $this->useSpace($shading->get('ColorSpace'), $resources);
        }
    }

    private function showObject(mixed $object, Dictionary $resources): void
    {
        if (! $object instanceof Stream) {
            return;
        }
        $this->spend(2);
        $entries = $object->dictionary;
        $kind = $this->document->name($entries, 'Subtype');
        if ($kind === 'PS' || $this->document->name($entries, 'Subtype2') === 'PS' || ($kind === 'Form' && $entries->get('PS') !== null)) {
            $this->use->add(PaintUse::POSTSCRIPT, $this->page);
        }
        if ($kind === 'Image') {
            $key = spl_object_id($object) . '|' . spl_object_id($resources) . '|' . (int) $this->state->fillsBlack . '|' . (int) $this->isStencil;
            if (isset($this->seen[$key])) {
                return;
            }
            $this->seen[$key] = true;
            $this->spend(50);
            $this->checkStream($object);
            $this->showPicture($entries, $resources);
            foreach (['SMask', 'Mask'] as $mask) {
                $mask = $this->document->resolve($entries->get($mask));
                if ($mask instanceof Stream) {
                    $this->checkStream($mask);
                    $this->smooth($mask->dictionary);
                }
            }
        } elseif ($kind === 'Form') {
            if ($entries->get('Ref') !== null) {
                $this->use->add(PaintUse::REFERENCE, $this->page);
            }
            if ($entries->get('OPI') !== null) {
                $this->use->add(PaintUse::OPI, $this->page);
            }
            $this->readContent($object, $resources);
        }
    }

    private function showPicture(Dictionary $picture, Dictionary $resources): void
    {
        $this->smooth($picture);
        if ($picture->get('Alternates') !== null || $picture->get('OPI') !== null) {
            $this->use->add(PaintUse::ALTERNATE, $this->page);
        }
        if ($this->document->resolve($picture->get('ImageMask')) === true) {
            // A stencil is painted in the colour set.
            $this->paint(true, false);
        } else {
            $this->useSpace($picture->get('ColorSpace'), $resources);
        }
    }

    private function smooth(Dictionary $picture): void
    {
        if ($this->document->resolve($picture->get('Interpolate')) === true) {
            $this->use->add(PaintUse::INTERPOLATED, $this->page);
        }
    }

    /**
     * Notes the font of a text and the colours it is shown in; one that is not shown (mode 3, the text behind a scan)
     * needs neither.
     */
    private function showText(mixed $text, Dictionary $resources): void
    {
        $state = $this->state;
        $font = $state->font;
        $texts = array_filter(is_array($text) ? $text : [$text], static fn(mixed $item): bool => $item instanceof Text && $item->bytes !== '');
        if ($texts === [] || $state->mode === 3 || $font === null) {
            return;
        }
        $this->spend(count($texts));
        $how = $state->mode % 4;
        $this->paint($how === 0 || $how === 2, $how === 1 || $how === 2);
        if (! isset($this->fonts[spl_object_id($font)])) {
            $this->fonts[spl_object_id($font)] = true;
            $this->readFont($font, $resources);
        }
    }

    /**
     * Notes a font that is not embedded. The glyphs of a Type 3 font are contents: they are read like a form.
     */
    private function readFont(Dictionary $font, Dictionary $resources): void
    {
        $holder = $font;
        $kind = $this->document->name($font, 'Subtype');
        if ($kind === 'Type3') {
            $glyphs = $this->document->resolve($font->get('CharProcs'));
            $own = $this->document->resolve($font->get('Resources'));
            $outer = [$this->state, $this->states, $this->inherits, $this->isStencil];
            $this->inherits = false;
            foreach ($glyphs instanceof Dictionary ? $glyphs->entries : [] as $glyph) {
                $glyph = $this->document->resolve($glyph);
                if ($glyph instanceof Stream) {
                    $this->state = clone $outer[0];
                    $this->states = [];
                    $this->isStencil = $outer[3];
                    $this->run($this->decode($glyph), $own instanceof Dictionary ? $own : $resources);
                }
            }
            [$this->state, $this->states, $this->inherits, $this->isStencil] = $outer;

            return;
        }
        if ($kind === 'Type0') {
            $descendants = $this->document->resolve($font->get('DescendantFonts'));
            $holder = is_array($descendants) ? $this->document->resolve($descendants[0] ?? null) : null;
        }
        $descriptor = $holder instanceof Dictionary ? $this->document->resolve($holder->get('FontDescriptor')) : null;
        foreach (['FontFile', 'FontFile2', 'FontFile3'] as $key) {
            $file = $descriptor instanceof Dictionary ? $this->document->resolve($descriptor->get($key)) : null;
            if ($file instanceof Stream) {
                $this->checkStream($file);

                return;
            }
        }
        $name = $this->document->name($font, 'BaseFont') ?? ($holder instanceof Dictionary ? $this->document->name($holder, 'BaseFont') : null) ?? '';
        $this->use->add(PaintUse::FONT, $this->page, mb_scrub(substr((string) preg_replace('/^[A-Z]{6}\+/', '', $name), 0, 60), 'UTF-8'));
    }

    /**
     * Reads a form or a pattern with its own resources - those around it, where it has none -, once for each state it
     * is shown in.
     */
    private function readContent(Stream $form, Dictionary $resources): void
    {
        $id = spl_object_id($form);
        $key = $id . '|' . (int) $this->isStencil . '|' . $this->state->key();
        if (isset($this->reading[$id]) || isset($this->read[$key]) || count($this->reading) >= self::MAX_FORMS) {
            $this->spend(1);

            return;
        }
        $outer = [$this->state, $this->states, $this->inherits];
        $this->reading[$id] = true;
        $this->read[$key] = true;
        $this->state = clone $this->state;
        $this->states = [];
        $own = $this->document->resolve($form->dictionary->get('Resources'));
        $this->inherits = ! $own instanceof Dictionary;
        $this->useGroup($form->dictionary, $own instanceof Dictionary ? $own : $resources);
        $this->run($this->decode($form), $own instanceof Dictionary ? $own : $resources);
        unset($this->reading[$id]);
        [$this->state, $this->states, $this->inherits] = $outer;
    }

    protected function decode(Stream $stream): string
    {
        $this->checkStream($stream);

        return parent::decode($stream);
    }

    private function checkStream(Stream $stream): void
    {
        if (isset($this->checked[spl_object_id($stream)])) {
            return;
        }
        $this->checked[spl_object_id($stream)] = true;
        if ($stream->dictionary->get('F') !== null) {
            $this->use->add(PaintUse::EXTERNAL, $this->page);
        }
        $this->checkFilters($stream->dictionary, PaintUse::FILTER);
    }

    private function checkFilters(Dictionary $entries, string $kind): void
    {
        $filters = $this->document->resolve($entries->get('Filter'));
        foreach (is_array($filters) ? array_slice($filters, 0, 16) : [$filters] as $filter) {
            $filter = $this->document->resolve($filter);
            $name = $filter instanceof Name ? self::SHORT_FILTERS[$filter->value] ?? $filter->value : null;
            if ($name !== null && ! in_array($name, self::FILTERS, true)) {
                $this->use->add($kind, $this->page, mb_scrub(substr($name, 0, 60), 'UTF-8'));
            }
        }
    }
}
