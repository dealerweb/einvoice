<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * Runs through the content of the pages of a PDF (ISO 32000-1, 7.8): its operators with their operands, for a class
 * that does what they say. A small file can hold pages without end - what is read is counted, and refused when it is
 * more than any document has.
 *
 * @internal
 */
abstract class ContentReader
{
    private const WHITESPACE = "\0\t\n\f\r ";

    private const DELIMITERS = '()<>[]{}/%';

    /** Forms in forms deeper than this, and more graphics states saved than these, are no page but an attack. */
    protected const MAX_FORMS = 16;

    protected const MAX_STATES = 1000;

    /** No operator takes as many operands. */
    private const MAX_OPERANDS = 512;

    /** Nor do the operands of one hold more values, with those in arrays and dictionaries. */
    private const MAX_VALUES = 200000;

    /** The entries of a picture in the content itself are no longer (bytes). */
    private const MAX_ENTRIES = 4096;

    /** How much is read of a PDF: bytes of content (128 MiB), and operators and characters. */
    private const MAX_BYTES = 134217728;

    /** How much the content of one page may hold (32 MiB): it is read as one. */
    private const MAX_CONTENT = 33554432;

    private const MAX_STEPS = 5000000;

    /** What running through a content costs at least, as operators: that of a form may be shown over and over. */
    private const RUN = 100;

    /** After this many damaged places the rest of a content is not read. */
    private const MAX_DAMAGES = 100;

    /** @var array<int, true> the streams that cannot be decoded, by their ids */
    private array $damaged = [];

    /** Whether all of the page could be read so far. */
    protected bool $isComplete = true;

    protected int $bytes = 0;

    private int $steps = 0;

    private int $damages = 0;

    protected function __construct(protected readonly Document $document) {}

    /**
     * Does what an operator says with the operands before it; one that does not matter here is passed over.
     *
     * @param list<mixed> $operands
     */
    abstract protected function operate(string $operator, array $operands, Dictionary $resources): void;

    /**
     * Shows a picture that stands in the content itself.
     *
     * @param string $entries what stands between BI and the data: its entries, as written
     */
    abstract protected function showInlinePicture(string $entries, Dictionary $resources): void;

    /**
     * The pages in their order: each with the entries it inherits from the nodes of the page tree above it, and as the
     * file has it.
     *
     * @return list<array{Dictionary, Dictionary}>
     */
    protected function pages(): array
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
                $pages[] = [new Dictionary($entries), $node];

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

    /**
     * The content of a page. It may be divided anywhere between two tokens: its parts are read as one.
     *
     * @throws InvalidPdf the page holds more than can be read
     */
    protected function content(Dictionary $page): string
    {
        $contents = $this->document->resolve($page->get('Contents'));
        $content = '';
        foreach (is_array($contents) ? $contents : [$contents] as $part) {
            $this->spend(1);
            $part = $this->document->resolve($part);
            $content .= ($part instanceof Stream ? $this->decode($part) : '') . "\n";
            if (strlen($content) > self::MAX_CONTENT) {
                throw new InvalidPdf('A page of the PDF holds more than can be read.');
            }
        }

        return $content;
    }

    /**
     * Runs through the operators of a content.
     */
    protected function run(string $content, Dictionary $resources): void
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
                    $end = $this->endOfPicture($content, $position);
                    $this->showInlinePicture(substr($content, $position, min(self::MAX_ENTRIES, $end - $position)), $resources);
                    $position = $end;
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
    protected function spend(int $steps): void
    {
        $this->steps += $steps;
        if ($this->steps > self::MAX_STEPS || $this->bytes > self::MAX_BYTES) {
            throw new InvalidPdf('The pages of the PDF hold more than can be read.');
        }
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
     * The entry of a kind of resources that the operands name.
     *
     * @param list<mixed> $operands
     */
    protected function resource(Dictionary $resources, string $kind, array $operands): mixed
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
    protected function decode(Stream $stream): string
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
}
