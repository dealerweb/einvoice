<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * The text of a PDF: all of it page by page, and divided into what a reader sees, what a text recognition (OCR) read
 * from the picture of a page, and what else is hidden. The divided text is there to look for something: after the lines
 * of a page it has the same words once more in the order they are drawn (PageText::sequence()).
 *
 * @internal
 */
final class DocumentText
{
    /** A page that shows more than text and fewer letters and digits than these is a picture - with a stamp on it. */
    private const FEW = 100;

    /** @var list<string> all the text of each page */
    public array $pages = [];

    /** The text a reader sees. */
    public string $shown = '';

    /** The text of pages that are pictures: what a text recognition read from them - right for the most part. */
    public string $recognized = '';

    /** Text that a reader does not see on pages with text of their own. */
    public string $hidden = '';

    /** Whether nothing else is to be read: no picture of a page without its text, no characters that cannot be read. */
    public bool $isComplete = true;

    /**
     * What a text recognition (OCR) elsewhere made of the pages.
     */
    public static function ofOcr(string $text): self
    {
        $document = new self();
        $document->recognized = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        $document->pages = explode("\f", $document->recognized);

        return $document;
    }

    /**
     * @param bool $isComplete whether the whole content of the page could be read
     */
    public function add(PageText $page, bool $isComplete): void
    {
        $shown = $page->text(false);
        $hidden = $page->text(true);
        $text = match (true) {
            $hidden === '' => $shown,
            $shown === '' => $hidden,
            default => $page->text(),
        };
        $this->pages[] = $text;

        $seen = self::count($shown);
        $behind = self::count($hidden);
        if (($page->hasDrawings() && $seen < self::FEW) || ($page->isScan() && $behind > $seen)) {
            $this->recognized .= $text === '' ? '' : implode("\n", [$text, $page->sequence(true), $page->sequence(false), '']);
            $isComplete = $isComplete && $behind > 0;
        } else {
            $this->shown .= implode("\n", [$shown, $page->sequence(false), '']);
            $this->hidden .= $hidden === '' ? '' : implode("\n", [$hidden, $page->sequence(true), '']);
        }
        // Characters that cannot be read: one that stands alone may be the sign of a list, but not one in a number.
        if (preg_match('/\x{FFFD}[\d\x{FFFD}]|\d\x{FFFD}/u', $shown) === 1) {
            $isComplete = false;
        }
        $this->isComplete = $this->isComplete && $isComplete;
    }

    /**
     * All the text: lines, columns divided by a tab, pages by a form feed.
     */
    public function text(): string
    {
        return implode("\f", $this->pages);
    }

    private static function count(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]/u', $text);
    }
}
