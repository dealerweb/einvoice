<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

/**
 * A natural person by name (Peppol in Italy) - of the carrier also the number of the driving licence.
 *
 * Used as:
 *  - invoice.delivery.carrier.person
 *  - invoice.buyerTaxRepresentative.person
 *  - invoice.invoicer.person
 *
 * Generated from resources/model/mapping.php - do not edit.
 */
final class Person extends Element
{
    public function __construct(
        /** First name */
        public ?string $firstName = null,
        /** Family name */
        public ?string $familyName = null,
        /** Number of the driving licence (of the carrier) */
        public ?string $drivingLicence = null,
    ) {}
}
