<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

/**
 * A withholding tax (Peppol in Italy: DatiRitenuta of FatturaPA in AgID's extension) - its type, rate and amount.
 *
 * Used as:
 *  - invoice.withholdingTaxes (IT-2.1.1.5)
 *
 * Generated from resources/model/mapping.php - do not edit.
 */
final class WithholdingTax extends Element
{
    public function __construct(
        /** Type of the withholding (code of FatturaPA TipoRitenuta, e.g. RT01 of a natural person) (IT-2.1.1.5.1) */
        public ?string $typeCode = null,
        /** Rate in percent (IT-2.1.1.5.3) */
        public string|int|float|null $rate = null,
        /** Amount the rate applies to (IT-2.1.1.5-1) */
        public string|int|float|null $taxableAmount = null,
        /** Amount withheld (IT-2.1.1.5.2) */
        public string|int|float|null $amount = null,
        /** Reason of the payment (code of FatturaPA CausalePagamento, as in the form CU) (IT-2.1.1.5.4) */
        public ?string $paymentReasonCode = null,
    ) {}
}
