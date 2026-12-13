<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * The words of a page with their places, put together to the lines a reader sees: words on one base line from left to
 * right, the lines from top to bottom. A PDF knows no lines - it places words, parts of words or single characters, in
 * any order.
 *
 * Between two words stands a space, or a tab where the gap is that of a column; parts of a word without a gap are put
 * together, and so are the letters of a text set wide ("T o t a l"). Text in another direction (written upwards at the edge of a page) follows the text of the main direction.
 *
 * @internal
 */
final class PageText
{
    /** A gap this wide is a space, as a part of the size of the font. */
    public const SPACE = 0.12;

    /** A gap this wide divides columns. */
    private const COLUMN = 1.0;

    /**
     * Single characters in a row, as many as these or more and half of them letters or digits, with a gap up to this
     * between them are a text set wide.
     */
    private const WIDE_LETTERS = 5;

    private const WIDE_GAP = 0.7;

    /** Base lines this far apart, as a part of the size of the font, are one line. */
    private const LINE = 0.35;

    /** Lines this many degrees askew still run across or along the page: a page scanned so. */
    private const SKEW = 5;

    /** Pictures on this part of the page are the page itself - a scan. */
    private const SCAN = 0.5;

    /** A picture on this part of the page hides what was drawn before it. */
    private const COVER = 0.9;

    /** Pictures on less of the page than this, and fewer drawings than these, are a logo and the lines of a table. */
    private const LOGO = 0.1;

    private const FEW_DRAWINGS = 300;

    /** More words than these - each may be one character - are no page but an attack on the memory. */
    private const MAX_WORDS = 100000;

    private readonly float $area;

    /** @var list<Word> */
    private array $words = [];

    /** How many of the words a picture over the whole page has covered. */
    private int $covered = 0;

    /** The area of the pictures on the page. */
    private float $pictures = 0.0;

    /** How much is drawn that is neither text nor a picture. */
    private int $drawings = 0;

    public function __construct(private readonly float $left, private readonly float $bottom, private readonly float $right, private readonly float $top)
    {
        $this->area = ($right - $left) * ($top - $bottom);
    }

    /**
     * A word that starts at a place of the page and runs to another one. What lies beside the page is not seen.
     *
     * @param array{float, float} $start
     * @param array{float, float} $end
     * @param float $em the size of the font along the base line
     * @param float $height the size of the font across it
     * @throws InvalidPdf the page holds more words than can be read
     */
    public function word(string $text, array $start, array $end, float $em, float $height, bool $space, bool $hidden): void
    {
        $length = hypot($end[0] - $start[0], $end[1] - $start[1]);
        // No numbers of a page: coordinates beyond all bounds.
        if (! is_finite($start[0] + $start[1] + $length + $em + $height)) {
            return;
        }
        if (count($this->words) >= self::MAX_WORDS) {
            throw new InvalidPdf('A page of the PDF holds more than can be read.');
        }
        $direction = $length > 0 ? (int) round(rad2deg(atan2($end[1] - $start[1], $end[0] - $start[0]))) : 0;
        $beside = max($start[0], $end[0]) < $this->left || min($start[0], $end[0]) > $this->right
            || max($start[1], $end[1]) < $this->bottom || min($start[1], $end[1]) > $this->top;
        $this->words[] = new Word($text, $start[0], $start[1], $length, ($direction + 360) % 360, $em, $height, $space, $hidden || $beside);
    }

    /**
     * A picture of the area given; one that lets nothing through hides the words it covers.
     */
    public function picture(float $area, bool $isOpaque): void
    {
        $this->pictures += is_finite($area) ? $area : 0.0;
        if ($isOpaque && $area >= self::COVER * $this->area) {
            for ($count = count($this->words); $this->covered < $count; $this->covered++) {
                $this->words[$this->covered]->isHidden = true;
            }
        }
    }

    public function drawing(): void
    {
        $this->drawings++;
    }

    /**
     * Whether pictures cover so much of the page that it is a scan, not a page with a logo.
     */
    public function isScan(): bool
    {
        return $this->area > 0 && $this->pictures >= self::SCAN * $this->area;
    }

    /**
     * Whether the page shows so much besides its text that there may be text in it: in a picture, or drawn as lines.
     */
    public function hasDrawings(): bool
    {
        return $this->pictures >= self::LOGO * $this->area || $this->drawings >= self::FEW_DRAWINGS;
    }

    /**
     * The lines of the page: of all its words, or only of those a reader sees (false) or does not see (true).
     */
    public function text(?bool $hidden = null): string
    {
        $directions = [];
        foreach ($this->words as $word) {
            if ($hidden === null || $word->isHidden === $hidden) {
                $directions[$word->direction][] = $word;
            }
        }
        $groups = [];
        foreach ($directions as $direction => $words) {
            // Lines a little askew are read among those that run straight.
            $straight = (int) round($direction / 90) * 90;
            $reading = abs($direction - $straight) <= self::SKEW ? $straight % 360 : $direction;
            foreach (self::lines($words, $direction) as [$text, $x, $y]) {
                $groups[$reading][] = [$text, self::turned($x, $y, $reading)[1]];
            }
        }
        uasort($groups, static fn(array $a, array $b): int => count($b) <=> count($a));
        $lines = [];
        foreach ($groups as $group) {
            usort($group, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
            $lines = [...$lines, ...array_column($group, 0)];
        }

        return implode("\n", $lines);
    }

    /**
     * The words a reader sees (false) or does not see (true) in the order they are drawn: what goes on in the next line
     * of its column is in one piece there, divided by a line feed, where the lines of the page have the text of the
     * other columns in between.
     */
    public function sequence(bool $hidden): string
    {
        $text = '';
        $words = [];
        $gaps = [];
        $previous = null;
        foreach ($this->words as $word) {
            if ($word->isHidden !== $hidden) {
                continue;
            }
            $gap = INF;
            if ($previous !== null) {
                [$x, $y] = self::turned($word->x - $previous->x, $word->y - $previous->y, $previous->direction);
                $gap = self::gap($x - $previous->length, $word, $previous);
                $gap = abs($y) > self::LINE * min($word->height, $previous->height) || $gap < -0.5 ? INF : $gap;
            }
            if ($gap === INF) {
                // What is drawn next stands in another line, or further to the left.
                $text .= self::join($words, $gaps, "\n") . "\n";
                [$words, $gaps] = [[], []];
            }
            $words[] = $word;
            $gaps[] = $gap;
            $previous = $word;
        }

        return ltrim($text . self::join($words, $gaps, "\n"), "\n");
    }

    /**
     * Puts the words of a line together. Letters set wide have the same gap between all of them, and a larger one
     * between two words: there the gap counts that is left without it.
     *
     * @param list<Word> $words
     * @param list<float> $gaps the gap before each word, as a part of the size of the font; that of the first one is none
     * @param string $column what divides columns
     */
    private static function join(array $words, array $gaps, string $column): string
    {
        $count = count($words);
        $text = '';
        $wide = 0.0;
        $end = 0;
        foreach ($words as $index => $word) {
            if ($index >= $end) {
                // As far as single letters go on from here.
                $least = INF;
                $letters = 0;
                for ($end = $index; $end < $count && mb_strlen($words[$end]->text, 'UTF-8') === 1; $end++) {
                    $least = $end > $index && ! $words[$end]->isSpaced ? min($least, $gaps[$end]) : $least;
                    $letters += preg_match('/[\p{L}\p{N}]/u', $words[$end]->text) === 1 ? 2 : 0;
                }
                $isWide = $end - $index >= self::WIDE_LETTERS && $letters >= $end - $index && $least >= self::SPACE && $least <= self::WIDE_GAP;
                $wide = $isWide ? $least : 0.0;
                $end = max($end, $index + 1);
                $gap = $gaps[$index];
            } else {
                $gap = $gaps[$index] - $wide;
            }
            $text .= match (true) {
                $index === 0 => '',
                $gap >= self::COLUMN => $column,
                // Text over other text: not one word.
                $gap >= self::SPACE, $gap < -0.5, $word->isSpaced => ' ',
                default => '',
            };
            $text .= $word->text;
        }

        return $text;
    }

    /**
     * The gap between two words as a part of the size of the smaller font.
     */
    private static function gap(float $length, Word $word, Word $previous): float
    {
        $em = min($word->em, $previous->em);

        return $em > 0 ? $length / $em : ($length > 0 ? self::COLUMN : 0.0);
    }

    /**
     * The lines of words of one direction: the text of each and where its first word starts.
     *
     * @param non-empty-list<Word> $words
     * @return list<array{string, float, float}>
     */
    private static function lines(array $words, int $direction): array
    {
        $along = [];
        $across = [];
        foreach ($words as $index => $word) {
            [$along[$index], $across[$index]] = self::turned($word->x, $word->y, $direction);
        }
        arsort($across);

        $lines = [];
        $line = [];
        $top = 0.0;
        $height = 0.0;
        foreach ($across as $index => $y) {
            if ($line !== [] && $top - $y > self::LINE * min($height, $words[$index]->height)) {
                $lines[] = self::line($words, $line);
                $line = [];
            }
            if ($line === []) {
                $top = $y;
                $height = $words[$index]->height;
            }
            $line[$index] = $along[$index];
        }
        $lines[] = self::line($words, $line);

        return array_values(array_filter($lines, static fn(array $line): bool => $line[0] !== ''));
    }

    /**
     * @param list<Word> $words
     * @param array<int, float> $places those of the words of the line along its base line, by their indexes
     * @return array{string, float, float} the text of the line and where its first word starts
     */
    private static function line(array $words, array $places): array
    {
        asort($places);
        $first = $words[array_key_first($places) ?? 0];
        $line = [];
        $gaps = [];
        $start = 0.0;
        $end = 0.0;
        $previous = null;
        foreach ($places as $index => $x) {
            $word = $words[$index];
            if ($previous !== null) {
                // Drawn again in the same place, a little aside: that makes letters bold.
                if ($word->text === $previous->text && $x - $start < 0.5 * $previous->length) {
                    continue;
                }
            }
            $line[] = $word;
            $gaps[] = $previous === null ? 0.0 : self::gap($x - $end, $word, $previous);
            $start = $x;
            $end = $previous === null ? $x + $word->length : max($end, $x + $word->length);
            $previous = $word;
        }

        return [trim(self::join($line, $gaps, "\t")), $first->x, $first->y];
    }

    /**
     * A place of the page as seen when reading in a direction: how far along the lines and how high.
     *
     * @return array{float, float}
     */
    private static function turned(float $x, float $y, int $direction): array
    {
        [$cosine, $sine] = [cos(deg2rad($direction)), sin(deg2rad($direction))];

        return [$x * $cosine + $y * $sine, $y * $cosine - $x * $sine];
    }
}
