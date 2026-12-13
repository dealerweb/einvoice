<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Generation;

use Dealerweb\EInvoice\Pdf\Dictionary;
use Dealerweb\EInvoice\Pdf\Stream;

/**
 * The XML of an invoice as a PDF carries it.
 *
 * @internal
 */
final class InvoiceFile
{
    /** Whether the embedded files of the document list it. */
    public bool $isNamed = false;

    /** Whether it is associated with the document (AF). */
    public bool $isAssociated = false;

    /**
     * @param string $kind factur-x.xml, xrechnung.xml or zugferd-invoice.xml, in lower case
     * @param string $name its name as the PDF writes it
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $name,
        public readonly Dictionary $specification,
        public readonly Stream $stream,
    ) {}
}
