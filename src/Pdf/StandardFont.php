<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * The widths of the characters in the fonts every PDF reader has (ISO 32000-1, 9.6.2.2): a PDF may use them without
 * naming their widths, which tell where a word ends. A font of another name without widths gets those of the one it
 * resembles.
 *
 * @internal
 */
final class StandardFont
{
    /** The widths of the characters of ASCII (0x20 to 0x7E) in thousandths of the size of the font. */
    private const WIDTHS = [
        'Helvetica' => '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 '
            . '278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 '
            . '667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 '
            . '556 333 500 278 556 500 722 500 500 500 334 260 334 584',
        'Helvetica-Bold' => '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 '
            . '333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 '
            . '667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 '
            . '611 389 556 333 611 556 778 556 556 500 389 280 389 584',
        'Times-Roman' => '250 333 408 500 500 833 778 180 333 333 500 564 250 333 250 278 500 500 500 500 500 500 500 500 500 500 278 '
            . '278 564 564 564 444 921 722 667 667 722 611 556 722 722 333 389 722 611 889 722 722 556 722 667 556 611 722 '
            . '722 944 722 722 611 333 278 333 469 500 333 444 500 444 500 444 333 500 500 278 278 500 278 778 500 500 500 '
            . '500 333 389 278 500 500 722 500 500 444 480 200 480 541',
        'Times-Bold' => '250 333 555 500 500 1000 833 278 333 333 500 570 250 333 250 278 500 500 500 500 500 500 500 500 500 500 333 '
            . '333 570 570 570 500 930 722 667 722 722 667 611 778 778 389 500 778 667 944 722 778 611 778 722 556 667 722 '
            . '722 1000 722 722 667 333 278 333 581 500 333 500 556 444 556 444 333 500 556 278 333 556 278 833 556 500 556 '
            . '556 444 389 333 556 500 722 500 500 444 394 220 394 520',
    ];

    /** The width of a character beyond ASCII: that of most small letters. */
    private const OTHER = ['Helvetica' => 556, 'Helvetica-Bold' => 611, 'Times-Roman' => 500, 'Times-Bold' => 500];

    /** @var array<int, int> the widths of the characters of ASCII by their codes */
    private readonly array $widths;

    private readonly int $other;

    /**
     * @param string $name that of the font in the PDF, such as "Helvetica-Bold" or "ABCDEF+ArialMT"
     */
    public function __construct(string $name)
    {
        $name = strtolower(preg_replace('/^[A-Z]{6}\+/', '', $name) ?? $name);
        if (preg_match('/courier|mono|consol|typewriter/', $name) === 1) {
            $this->widths = [];
            $this->other = 600;

            return;
        }
        $isBold = preg_match('/bold|black|heavy/', $name) === 1;
        $font = preg_match('/times|roman|georgia|garamond|palatino|bookman|schoolbook|(?<!sans)serif/', $name) === 1
            ? ($isBold ? 'Times-Bold' : 'Times-Roman')
            : ($isBold ? 'Helvetica-Bold' : 'Helvetica');

        $widths = [];
        foreach (explode(' ', self::WIDTHS[$font]) as $index => $width) {
            $widths[0x20 + $index] = (int) $width;
        }
        $this->widths = $widths;
        $this->other = self::OTHER[$font];
    }

    /**
     * The width of what a code shows: a character, or several as one glyph.
     */
    public function width(string $characters): float
    {
        return strlen($characters) === 1 ? $this->widths[ord($characters)] ?? $this->other : $this->other;
    }
}
