<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * The part of the graphics state (ISO 32000-1, 8.4 and 9.3) that says where a text stands, in which font, and whether a
 * reader sees it.
 *
 * @internal
 */
final class TextState
{
    /** @var array{float, float, float, float, float, float} from the coordinates of the content to those of the page */
    public array $matrix = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    /** The dictionary of the font: a state saved is no reason to keep what was read of it (Fonts). */
    public ?Dictionary $font = null;

    public float $size = 0.0;

    public float $characterSpacing = 0.0;

    public float $wordSpacing = 0.0;

    /** The horizontal scaling, 1 for 100 per cent. */
    public float $scale = 1.0;

    public float $leading = 0.0;

    /** The text rendering mode: 3 and 7 show nothing. */
    public int $mode = 0;

    /** Whether what lies under a picture is seen through it. */
    public bool $isTranslucent = false;

    /**
     * Whether a text is not shown: that of a text recognition behind the picture of a scanned page.
     */
    public function isInvisible(): bool
    {
        return $this->mode === 3 || $this->mode === 7;
    }
}
