<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

/**
 * A further net price of a line: an old or a new price (AAL, AAK) beside the one applied (EXTENDED since Factur-X
 * 1.10.0).
 *
 * Used as:
 *  - invoice.lines.additionalNetPrices (BT-146-00)
 *
 * Generated from resources/model/mapping.php - do not edit.
 */
final class NetPrice extends Element
{
    protected const OBJECTS = [
        'includedTax' => Tax::class,
    ];

    public function __construct(
        /** Net price (BT-146) */
        public string|int|float|null $amount = null,
        /** Price base quantity (BT-149) */
        public string|int|float|null $baseQuantity = null,
        /** Price base quantity unit (BT-150) */
        public ?string $baseUnit = null,
        /** Net price type (BT-X-618) */
        public ?string $typeCode = null,
        /** Net price including VAT (BT-X-619) */
        public string|int|float|null $amountIncludingVat = null,
        /** Included tax (BG-X-4) */
        public Tax $includedTax = new Tax(),
    ) {}
}
