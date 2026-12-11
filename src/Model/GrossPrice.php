<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

/**
 * A further gross price of a line: an old or a new price (AAL, AAK) beside the one applied (EXTENDED since Factur-X
 * 1.10.0).
 *
 * Used as:
 *  - invoice.lines.additionalGrossPrices (BT-148-00)
 *
 * Generated from resources/model/mapping.php - do not edit.
 */
final class GrossPrice extends Element
{
    protected const LISTS = [
        'priceDiscounts' => AllowanceCharge::class,
        'priceCharges' => AllowanceCharge::class,
    ];

    /**
     * @param list<AllowanceCharge> $priceDiscounts Price discount (BT-147-00)
     * @param list<AllowanceCharge> $priceCharges Price charge (BT-X-302-00)
     */
    public function __construct(
        /** Gross price (BT-148) */
        public string|int|float|null $amount = null,
        /** Gross price base quantity (BT-149-1) */
        public string|int|float|null $baseQuantity = null,
        /** Gross price base quantity unit (BT-150-1) */
        public ?string $baseUnit = null,
        /** Gross price type (BT-X-617) */
        public ?string $typeCode = null,
        /** Gross price including VAT (BT-X-621) */
        public string|int|float|null $amountIncludingVat = null,
        public array $priceDiscounts = [],
        public array $priceCharges = [],
    ) {}
}
