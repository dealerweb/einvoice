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
final class TextReader extends ContentReader
{
    /** A text in a content is no longer (bytes): the format allows half of it. */
    private const MAX_TEXT = 65535;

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

    /** @var array<int, true> the forms being read */
    private array $forms = [];

    private function __construct(Document $document)
    {
        parent::__construct($document);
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
            foreach ($reader->pages() as [$page]) {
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

    private function readPage(Dictionary $page): void
    {
        $this->page = new PageText(...($this->rectangle($page->get('CropBox')) ?? $this->rectangle($page->get('MediaBox')) ?? [0.0, 0.0, 612.0, 792.0]));
        $this->state = new TextState();
        $this->states = [];
        $this->isComplete = true;

        $resources = $this->document->resolve($page->get('Resources'));
        $resources = $resources instanceof Dictionary ? $resources : new Dictionary();
        $this->run($this->content($page), $resources);
        $this->readAnnotations($page, $resources);
    }

    /**
     * One that has nothing to do with text is passed over.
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

    protected function showInlinePicture(string $entries, Dictionary $resources): void
    {
        $this->addPicture(false);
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
