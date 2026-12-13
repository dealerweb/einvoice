<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

/**
 * What looking for a value of the invoice on the pages of a PDF came to.
 */
enum Outcome: string
{
    /** The pages show the value. */
    case Shown = 'shown';

    /** The pages can be read and show neither the value nor what could be it: the PDF and the invoice differ. */
    case Missing = 'missing';

    /**
     * Not found, but that says little: a page is a picture or its text comes from a text recognition, the pages show
     * something like it (a letter O for a 0, a date in an unknown notation, a longer number), the value is too short to be
     * told from other figures, it follows from others the pages show, or the pages name no account at all.
     */
    case Unclear = 'unclear';
}
