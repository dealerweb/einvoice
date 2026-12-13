<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * Reads the text of the pages of a PDF (ISO 32000-1, 7.8, 8.10 and 9.4): runs through their content - the operators
 * that place and show text, those that change the coordinates, the forms and annotations a page shows - and gives each
 * word with its place to PageText. What draws something else is noted, not drawn.
 *
 * A picture has no text: that of a scanned page is there only where a text recognition wrote it behind the picture.
 *
 * @internal
 */
final class TextReader
{
    private const WHITESPACE = "\0\t\n\f\r ";

    private const DELIMITERS = '()<>[]{}/%';

    /** Forms in forms deeper than this, and more graphics states saved than these, are no page but an attack. */
    private const MAX_FORMS = 16;

    private const MAX_STATES = 1000;

    /** A text in a content is no longer (bytes): the format allows half of it. */
    private const MAX_TEXT = 65535;

    /** No operator takes as many operands. */
    private const MAX_OPERANDS = 512;

    /** Nor do the operands of one hold more values, with those in arrays and dictionaries. */
    private const MAX_VALUES = 200000;

    /** How much is read of a PDF: bytes of content (128 MiB), and operators and characters. */
    private const MAX_BYTES = 134217728;

    /** How much the content of one page may hold (32 MiB): it is read as one. */
    private const MAX_CONTENT = 33554432;

    private const MAX_STEPS = 5000000;

    /** What running through a content costs at least, as operators: that of a form may be shown over and over. */
    private const RUN = 100;

    /** After this many damaged places the rest of a content is not read. */
    private const MAX_DAMAGES = 100;

    private const IDENTITY = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    private PageText $page;

    private TextState $state;

    /** @var list<TextState> the states saved, to be restored */
    private array $states = [];

    /** @var array{float, float, float, float, float, float} from the text to the content: moves with each character */
    private array $textMatrix = self::IDENTITY;

    /** @var array{float, float, float, float, float, float} the same at the start of the line */
    private array $lineMatrix = self::IDENTITY;

    private readonly Fonts $fonts;

    /** @var array<int, true> the streams that cannot be decoded, by their ids */
    private array $damaged = [];

    /** @var array<int, true> the forms being read */
    private array $forms = [];

    /** Whether all of the page could be read so far. */
    private bool $isComplete = true;

    private int $bytes = 0;

    private int $steps = 0;

    private int $damages = 0;

    private function __construct(private readonly Document $document)
    {
        $this->page = new PageText(0.0, 0.0, 0.0, 0.0);
        $this->state = new TextState();
        $this->fonts = new Fonts($document);
    }

    /**
     * @param bool $inPart the text of the pages up to one that holds more than can be read is enough; it is not complete then
     * @throws InvalidPdf the pages hold more than can be read
     */
    public static function read(Document $document, bool $inPart = false): DocumentText
    {
        $reader = new self($document);
        $text = new DocumentText();
        try {
            foreach ($reader->pages() as $page) {
                $reader->readPage($page);
                $text->add($reader->page, $reader->isComplete);
            }
        } catch (InvalidPdf $exception) {
            if (! $inPart) {
                throw $exception;
            }
            $text->isComplete = false;
        }

        return $text;
    }

    /**
     * The pages in their order, with the entries they inherit from the nodes of the page tree above them.
     *
     * @return list<Dictionary>
     */
    private function pages(): array
    {
        $catalog = $this->document->resolve($this->document->trailer->get('Root'));
        $pages = [];
        $seen = [];
        $pending = [[$catalog instanceof Dictionary ? $catalog->get('Pages') : null, []]];
        while ($pending !== []) {
            [$node, $inherited] = array_pop($pending);
            $node = $this->document->resolve($node);
            if (! $node instanceof Dictionary || isset($seen[spl_object_id($node)])) {
                continue;
            }
            $seen[spl_object_id($node)] = true;
            $entries = array_filter($node->entries, static fn(mixed $value): bool => $value !== null) + $inherited;
            $kids = $this->document->resolve($node->get('Kids'));
            if (! is_array($kids) || $node->name('Type') === 'Page') {
                $pages[] = new Dictionary($entries);

                continue;
            }
            $inherited = array_intersect_key($entries, ['Resources' => true, 'MediaBox' => true, 'CropBox' => true]);
            $this->spend(10 * count($kids));
            foreach (array_reverse($kids) as $kid) {
                $pending[] = [$kid, $inherited];
            }
        }

        return $pages;
    }

    private function readPage(Dictionary $page): void
    {
        $this->page = new PageText(...($this->rectangle($page->get('CropBox')) ?? $this->rectangle($page->get('MediaBox')) ?? [0.0, 0.0, 612.0, 792.0]));
        $this->state = new TextState();
        $this->states = [];
        $this->isComplete = true;

        $resources = $this->document->resolve($page->get('Resources'));
        $resources = $resources instanceof Dictionary ? $resources : new Dictionary();
        $contents = $this->document->resolve($page->get('Contents'));
        // The content may be divided anywhere between two tokens: its parts are read as one.
        $content = '';
        foreach (is_array($contents) ? $contents : [$contents] as $part) {
            $this->spend(1);
            $part = $this->document->resolve($part);
            $content .= ($part instanceof Stream ? $this->decode($part) : '') . "\n";
            if (strlen($content) > self::MAX_CONTENT) {
                throw new InvalidPdf('A page of the PDF holds more than can be read.');
            }
        }
        $this->run($content, $resources);
        $this->readAnnotations($page, $resources);
    }

    /**
     * Runs through the operators of a content.
     */
    private function run(string $content, Dictionary $resources): void
    {
        $length = strlen($content);
        $this->spend(self::RUN);
        $lexer = new Lexer($content, isContent: true);
        $operands = [];
        $values = 0;
        $position = 0;
        while (true) {
            $position += strspn($content, self::WHITESPACE, $position);
            if ($position >= $length) {
                return;
            }
            $size = strspn($content, '0123456789.+-', $position);
            if ($size > 0) {
                if (count($operands) < self::MAX_OPERANDS) {
                    $operands[] = (float) substr($content, $position, $size);
                }
                $position += $size;

                continue;
            }
            $size = strcspn($content, self::WHITESPACE . self::DELIMITERS, $position);
            if ($size > 0) {
                $this->spend(1);
                $operator = substr($content, $position, $size);
                $position += $size;
                if ($operator === 'BI') {
                    $this->addPicture(false);
                    $position = $this->endOfPicture($content, $position);
                } else {
                    $this->operate($operator, $operands, $resources);
                }
                $operands = [];
                $values = 0;

                continue;
            }
            $character = $content[$position];
            if ($character === '%') {
                $position += strcspn($content, "\r\n", $position);
            } elseif (str_contains('(</[', $character) && count($operands) < self::MAX_OPERANDS) {
                $start = $position;
                try {
                    $operands[] = $lexer->value($position);
                } catch (InvalidPdf) {
                    // What can be read after the damage is.
                    $this->isComplete = false;
                    if (++$this->damages > self::MAX_DAMAGES || $lexer->exhausted()) {
                        return;
                    }
                    $position = max($start, min($position, $length)) + 1;
                }
                $values += $lexer->values();
                $this->bytes += 20 * $lexer->values();
                $this->spend(0);
                if ($values > self::MAX_VALUES) {
                    throw new InvalidPdf('A page of the PDF holds more than can be read.');
                }
            } else {
                $position++;
            }
        }
    }

    /**
     * Counts what is read: a small file can hold pages without end.
     *
     * @throws InvalidPdf the pages hold more than can be read
     */
    private function spend(int $steps): void
    {
        $this->steps += $steps;
        if ($this->steps > self::MAX_STEPS || $this->bytes > self::MAX_BYTES) {
            throw new InvalidPdf('The pages of the PDF hold more than can be read.');
        }
    }

    /**
     * Does what an operator says with the operands before it; one that has nothing to do with text is passed over.
     *
     * @param list<mixed> $operands
     */
    private function operate(string $operator, array $operands, Dictionary $resources): void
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
            case 'cm':
                $state->matrix = self::product(self::matrix($operands) ?? self::IDENTITY, $state->matrix);

                break;
            case 'gs':
                $this->applyState($this->resource($resources, 'ExtGState', $operands));

                break;
            case 'Do':
                $this->showObject($this->resource($resources, 'XObject', $operands), $resources);

                break;
            case 'BT':
                $this->textMatrix = $this->lineMatrix = self::IDENTITY;

                break;
            case 'Tf':
                $font = $this->resource($resources, 'Font', $operands);
                $state->font = $font instanceof Dictionary ? $font : null;
                $state->size = self::number($operands, 0);

                break;
            case 'Tc':
                $state->characterSpacing = self::number($operands, 0);

                break;
            case 'Tw':
                $state->wordSpacing = self::number($operands, 0);

                break;
            case 'Tz':
                $state->scale = self::number($operands, 0) / 100;

                break;
            case 'TL':
                $state->leading = self::number($operands, 0);

                break;
            case 'Tr':
                $state->mode = (int) max(0.0, min(7.0, self::number($operands, 0)));

                break;
            case 'Tm':
                $this->textMatrix = $this->lineMatrix = self::matrix($operands) ?? self::IDENTITY;

                break;
            case 'Td':
                $this->moveLine(self::number($operands, 1), self::number($operands, 0));

                break;
            case 'TD':
                $state->leading = -self::number($operands, 0);
                $this->moveLine(self::number($operands, 1), self::number($operands, 0));

                break;
            case 'T*':
                $this->moveLine(0.0, -$state->leading);

                break;
            case 'Tj':
                $this->show(array_slice($operands, -1));

                break;
            case 'TJ':
                $items = end($operands);
                $this->show(is_array($items) ? array_values($items) : []);

                break;
            case "'":
                $this->moveLine(0.0, -$state->leading);
                $this->show(array_slice($operands, -1));

                break;
            case '"':
                $state->wordSpacing = self::number($operands, 2);
                $state->characterSpacing = self::number($operands, 1);
                $this->moveLine(0.0, -$state->leading);
                $this->show(array_slice($operands, -1));

                break;
            case 'f':
            case 'F':
            case 'f*':
            case 'S':
            case 's':
            case 'B':
            case 'B*':
            case 'b':
            case 'b*':
            case 'sh':
                $this->page->drawing();

                break;
        }
    }

    /**
     * Moves the start of the line and goes there.
     */
    private function moveLine(float $x, float $y): void
    {
        $this->textMatrix = $this->lineMatrix = self::product([1.0, 0.0, 0.0, 1.0, $x, $y], $this->lineMatrix);
    }

    /**
     * Shows texts one after the other; a number between two moves the second one back, in thousandths of the size of
     * the font. Characters without a gap between them are one word.
     *
     * @param list<mixed> $items
     */
    private function show(array $items): void
    {
        $state = $this->state;
        if ($state->font === null) {
            // Without the font nothing says what the codes stand for.
            $this->isComplete = false;

            return;
        }
        $font = $this->font($state->font);
        if ($font->isGuessed()) {
            $this->isComplete = false;
        }
        $size = $state->size * $state->scale;
        $characterSpacing = $state->characterSpacing * $state->scale;
        $wordSpacing = $font->hasSingleBytes() ? $state->wordSpacing * $state->scale : 0.0;
        $place = 0.0;
        $word = '';
        $start = 0.0;
        $end = 0.0;
        $space = false;
        foreach ($items as $item) {
            if (! $item instanceof Text) {
                $shift = (Real::value($item) ?? 0.0) / -1000;
                if ($word !== '' && abs($shift) >= PageText::SPACE) {
                    $this->addWord($word, $font, $start, $end, $space);
                    $word = '';
                    $space = false;
                }
                $place += $shift * $size;

                continue;
            }
            $this->spend(1 + strlen($item->bytes) * $font->cost());
            if (strlen($item->bytes) > self::MAX_TEXT) {
                $this->isComplete = false;

                continue;
            }
            foreach ($font->codes($item->bytes) as $code) {
                [$characters, $width] = $font->glyph($code);
                if (isset($characters[4])) {
                    $this->spend(strlen($characters));
                }
                $next = $place + $width * $size + $characterSpacing + ($code === 32 ? $wordSpacing : 0.0);
                if ($characters === ' ') {
                    if ($word !== '') {
                        $this->addWord($word, $font, $start, $end, $space);
                        $word = '';
                    }
                    $space = true;
                } elseif ($characters !== '') {
                    $start = $word === '' ? $place : $start;
                    $word .= $characters;
                    $end = $next;
                }
                $place = $next;
            }
        }
        if ($word !== '') {
            $this->addWord($word, $font, $start, $end, $space);
        }
        $this->fonts->count($font);
        $this->textMatrix = self::product([1.0, 0.0, 0.0, 1.0, $place, 0.0], $this->textMatrix);
    }

    /**
     * Gives a word to the page, which runs along the base line of the text from one place to another.
     */
    private function addWord(string $word, Font $font, float $start, float $end, bool $space): void
    {
        $state = $this->state;
        $size = $state->size * $font->scale();
        [$a, $b, $c, $d, $x, $y] = self::product($this->textMatrix, $state->matrix);
        $this->page->word(
            $word,
            [$x + $start * $a, $y + $start * $b],
            [$x + $end * $a, $y + $end * $b],
            abs($size * $state->scale) * hypot($a, $b),
            abs($size) * hypot($c, $d),
            $space,
            $state->isInvisible(),
        );
    }

    private function font(Dictionary $dictionary): Font
    {
        $font = $this->fonts->of($dictionary);
        $this->bytes += $this->fonts->work();
        $this->spend(1);

        return $font;
    }

    /**
     * What a dictionary of the graphics state sets: the font, and whether a picture lets through what is under it.
     */
    private function applyState(mixed $settings): void
    {
        if (! $settings instanceof Dictionary) {
            return;
        }
        $font = $this->document->resolve($settings->get('Font'));
        $dictionary = is_array($font) ? $this->document->resolve($font[0] ?? null) : null;
        if (is_array($font) && $dictionary instanceof Dictionary) {
            $this->state->font = $dictionary;
            $this->state->size = Real::value($this->document->resolve($font[1] ?? null)) ?? 0.0;
        }
        $opacity = Real::value($this->document->resolve($settings->get('ca')));
        $blend = $this->document->resolve($settings->get('BM'));
        if ($opacity !== null || $blend !== null) {
            $this->state->isTranslucent = ($opacity !== null && $opacity < 1) || ($blend instanceof Name && $blend->value !== 'Normal');
        }
    }

    private function showObject(mixed $object, Dictionary $resources): void
    {
        if (! $object instanceof Stream) {
            return;
        }
        $entries = $object->dictionary;
        if ($entries->name('Subtype') === 'Form') {
            $this->readForm($object, $resources);
        } elseif ($entries->name('Subtype') === 'Image') {
            $isStencil = $this->document->resolve($entries->get('ImageMask')) === true;
            $this->addPicture(! $isStencil && $entries->get('SMask') === null && $entries->get('Mask') === null);
        }
    }

    /**
     * A picture fills the unit square of the coordinates.
     */
    private function addPicture(bool $isOpaque): void
    {
        [$a, $b, $c, $d] = $this->state->matrix;
        $this->page->picture(abs($a * $d - $b * $c), $isOpaque && ! $this->state->isTranslucent);
    }

    /**
     * The place after a picture in the content itself (BI ... ID ... EI): its data may hold anything, its end is an EI
     * after which content follows.
     */
    private function endOfPicture(string $content, int $position): int
    {
        if (preg_match('/[\0\t\n\f\r >\])]ID[\0\t\n\f\r ]/', $content, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            $position = $match[0][1] + 4;
            while (preg_match('/[\0\t\n\f\r >]EI(?=[\0\t\n\f\r \/(<\[]|$)/', $content, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
                $position = $match[0][1] + 3;
                if (preg_match('/[^\t\n\f\r -~]/', substr($content, $position, 16)) === 0) {
                    return $position;
                }
            }
        }
        $this->isComplete = false;

        return strlen($content);
    }

    /**
     * The content of a form, in its own coordinates and with its own resources - those around it where it has none.
     */
    private function readForm(Stream $form, Dictionary $resources): void
    {
        $id = spl_object_id($form);
        if (isset($this->forms[$id]) || count($this->forms) >= self::MAX_FORMS) {
            return;
        }
        $outer = [$this->state, $this->states, $this->textMatrix, $this->lineMatrix];
        $this->forms[$id] = true;
        $this->states = [];
        $this->state = clone $this->state;
        $this->state->matrix = self::product($this->formMatrix($form), $this->state->matrix);
        $own = $this->document->resolve($form->dictionary->get('Resources'));
        $this->run($this->decode($form), $own instanceof Dictionary ? $own : $resources);
        unset($this->forms[$id]);
        [$this->state, $this->states, $this->textMatrix, $this->lineMatrix] = $outer;
    }

    /**
     * @return array{float, float, float, float, float, float}
     */
    private function formMatrix(Stream $form): array
    {
        return self::matrix($this->numbers($form->dictionary->get('Matrix'))) ?? self::IDENTITY;
    }

    /**
     * What the annotations of a page show: fields filled in, notes written on the page, stamps.
     */
    private function readAnnotations(Dictionary $page, Dictionary $resources): void
    {
        $annotations = $this->document->resolve($page->get('Annots'));
        foreach (is_array($annotations) ? $annotations : [] as $annotation) {
            $this->spend(10);
            $annotation = $this->document->resolve($annotation);
            if (! $annotation instanceof Dictionary) {
                continue;
            }
            $flags = $this->document->resolve($annotation->get('F'));
            $appearance = $this->document->resolve($annotation->get('AP'));
            $form = $appearance instanceof Dictionary ? $this->document->resolve($appearance->get('N')) : null;
            if ($form instanceof Dictionary) {
                // One for each state, such as that of a box to tick.
                $form = $this->document->resolve($form->get($annotation->name('AS') ?? ''));
            }
            // Not those hidden (2) or shown on paper only (32).
            if (is_int($flags) && ($flags & (2 | 32)) !== 0) {
                continue;
            }
            if ($form instanceof Stream) {
                $this->readAppearance($form, $this->rectangle($annotation->get('Rect')), $resources);
            } elseif ($annotation->name('Subtype') === 'Widget' && $this->hasText($annotation)) {
                // A field whose text the program that shows the page has to draw.
                $this->isComplete = false;
            }
        }
    }

    /**
     * Whether a field of a form holds a text - its own or that of the field it is a part of.
     */
    private function hasText(Dictionary $field): bool
    {
        $parent = $this->document->resolve($field->get('Parent'));
        $value = $this->document->resolve($field->get('V') ?? ($parent instanceof Dictionary ? $parent->get('V') : null));

        return $value instanceof Text && $value->bytes !== '';
    }

    /**
     * The form an annotation shows, whose box fills the place of the annotation (12.5.5).
     *
     * @param array{float, float, float, float}|null $place
     */
    private function readAppearance(Stream $form, ?array $place, Dictionary $resources): void
    {
        $box = $this->rectangle($form->dictionary->get('BBox'));
        if ($place === null || $box === null) {
            return;
        }
        // The box in the coordinates around the form.
        $matrix = $this->formMatrix($form);
        $x = [];
        $y = [];
        foreach ([[$box[0], $box[1]], [$box[2], $box[1]], [$box[2], $box[3]], [$box[0], $box[3]]] as [$across, $up]) {
            $corner = self::product([1.0, 0.0, 0.0, 1.0, $across, $up], $matrix);
            $x[] = $corner[4];
            $y[] = $corner[5];
        }
        $width = max($x) - min($x);
        $height = max($y) - min($y);
        $across = $width > 0 ? ($place[2] - $place[0]) / $width : 1.0;
        $up = $height > 0 ? ($place[3] - $place[1]) / $height : 1.0;

        $this->state = new TextState();
        $this->states = [];
        $this->state->matrix = [$across, 0.0, 0.0, $up, $place[0] - min($x) * $across, $place[1] - min($y) * $up];
        $this->readForm($form, $resources);
    }

    /**
     * The entry of a kind of resources that the operands name.
     *
     * @param list<mixed> $operands
     */
    private function resource(Dictionary $resources, string $kind, array $operands): mixed
    {
        $entries = $this->document->resolve($resources->get($kind));
        foreach ($operands as $operand) {
            if ($entries instanceof Dictionary && $operand instanceof Name) {
                return $this->document->resolve($entries->get($operand->value));
            }
        }

        return null;
    }

    /**
     * The decoded content of a stream, empty where it cannot be decoded. What decoding takes counts as read, also that
     * of a form shown over and over.
     *
     * @throws InvalidPdf the pages hold more than can be read
     */
    private function decode(Stream $stream): string
    {
        $id = spl_object_id($stream);
        $content = '';
        $work = 0;
        try {
            $content = isset($this->damaged[$id]) ? '' : Filter::decode($stream, Filter::LIMIT, $this->document->resolve(...), $work);
        } catch (InvalidPdf) {
            $this->damaged[$id] = true;
            // How much it gave before the damage is not known; a page too large to be read is no reason to read no other.
            $work += min(100 * strlen($stream->data), intdiv(Filter::LIMIT, 8));
        }
        $this->isComplete = $this->isComplete && ! isset($this->damaged[$id]);
        $this->bytes += $work;
        $this->spend(10);

        return $content;
    }

    /**
     * A rectangle by its left, lower, right and upper side, null for none or one without an area.
     *
     * @return array{float, float, float, float}|null
     */
    private function rectangle(mixed $value): ?array
    {
        $numbers = $this->numbers($value);
        if (count($numbers) !== 4) {
            return null;
        }
        [$x, $y, $right, $top] = $numbers;

        return $x === $right || $y === $top ? null : [min($x, $right), min($y, $top), max($x, $right), max($y, $top)];
    }

    /**
     * The numbers of an array of the document, six at most.
     *
     * @return list<float>
     */
    private function numbers(mixed $array): array
    {
        $array = $this->document->resolve($array);
        $numbers = [];
        foreach (is_array($array) ? array_slice($array, 0, 6) : [] as $item) {
            $numbers[] = Real::value($this->document->resolve($item)) ?? 0.0;
        }

        return $numbers;
    }

    /**
     * An operand that is a number, counted from the last one (0); zero where there is none.
     *
     * @param list<mixed> $operands
     */
    private static function number(array $operands, int $fromEnd): float
    {
        $operand = $operands[count($operands) - 1 - $fromEnd] ?? null;

        return is_float($operand) ? $operand : 0.0;
    }

    /**
     * The last six operands as a matrix, null where there are fewer.
     *
     * @param list<mixed> $operands
     * @return array{float, float, float, float, float, float}|null
     */
    private static function matrix(array $operands): ?array
    {
        if (count($operands) < 6) {
            return null;
        }

        return [self::number($operands, 5), self::number($operands, 4), self::number($operands, 3), self::number($operands, 2), self::number($operands, 1), self::number($operands, 0)];
    }

    /**
     * Two changes of the coordinates as one, the first one done first.
     *
     * @param array{float, float, float, float, float, float} $first
     * @param array{float, float, float, float, float, float} $second
     * @return array{float, float, float, float, float, float}
     */
    private static function product(array $first, array $second): array
    {
        return [
            $first[0] * $second[0] + $first[1] * $second[2],
            $first[0] * $second[1] + $first[1] * $second[3],
            $first[2] * $second[0] + $first[3] * $second[2],
            $first[2] * $second[1] + $first[3] * $second[3],
            $first[4] * $second[0] + $first[5] * $second[2] + $second[4],
            $first[4] * $second[1] + $first[5] * $second[3] + $second[5],
        ];
    }
}
