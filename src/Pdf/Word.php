<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * A word of a page, or a part of one, and where it stands (PageText).
 *
 * @internal
 */
final class Word
{
    /**
     * @param float $x the place of its first character on the page
     * @param int $direction that of its base line, in degrees
     * @param float $em the size of the font along the base line
     * @param float $height the size of the font across it
     * @param bool $isSpaced a space stands before it
     * @param bool $isHidden a reader does not see it
     */
    public function __construct(
        public readonly string $text,
        public readonly float $x,
        public readonly float $y,
        public readonly float $length,
        public readonly int $direction,
        public readonly float $em,
        public readonly float $height,
        public readonly bool $isSpaced,
        public bool $isHidden,
    ) {}
}
