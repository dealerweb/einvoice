<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * What a content paints with at a place (ISO 32000-1, 8.4): the font, how texts are shown, and whether a colour was set.
 *
 * @internal
 */
final class PaintState
{
    /** Whether filling still uses the colour every page starts with, the black of DeviceGray. */
    public bool $fillsBlack = true;

    /** The same for lines. */
    public bool $strokesBlack = true;

    public ?Dictionary $font = null;

    /** How texts are shown: filled (0), as lines (1), both (2), not at all (3), and the same as a path to clip to (4 to 7). */
    public int $mode = 0;

    /**
     * Two states with the same key paint the same.
     */
    public function key(): string
    {
        return (int) $this->fillsBlack . '|' . (int) $this->strokesBlack . '|' . $this->mode . '|' . ($this->font === null ? '' : spl_object_id($this->font));
    }
}
