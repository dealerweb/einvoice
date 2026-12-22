<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

use DateTimeInterface;

/**
 * Where and when the goods and services were delivered.
 *
 * Used as:
 *  - invoice.delivery
 *
 * Generated from resources/model/mapping.php - do not edit.
 */
final class Delivery extends Element
{
    protected const OBJECTS = [
        'shipTo' => Party::class,
        'despatchAdvice' => DocumentReference::class,
        'receivingAdvice' => DocumentReference::class,
        'deliveryNote' => DocumentReference::class,
        'ultimateShipTo' => Party::class,
        'shipFrom' => Party::class,
        'carrier' => Party::class,
    ];

    protected const LISTS = [
        'transportModeCodes' => null,
    ];

    /**
     * @param list<string> $transportModeCodes Transport mode (BT-X-152)
     */
    public function __construct(
        /** Date (BT-72) */
        public string|DateTimeInterface|null $date = null,
        /** Deliver to (BG-13) */
        public Party $shipTo = new Party(),
        /** Despatch advice (BT-16) */
        public DocumentReference $despatchAdvice = new DocumentReference(),
        /** Receiving advice (BT-15) */
        public DocumentReference $receivingAdvice = new DocumentReference(),
        /** Delivery note (BT-X-202) */
        public DocumentReference $deliveryNote = new DocumentReference(),
        public array $transportModeCodes = [],
        /** Ultimate ship-to party (BG-X-27) */
        public Party $ultimateShipTo = new Party(),
        /** Ship-from party (BG-X-30) */
        public Party $shipFrom = new Party(),
        /** Carrier (Peppol in Italy) */
        public Party $carrier = new Party(),
        /** Reason of the transport (Peppol in Italy) (IT-2.1.9.3) */
        public ?string $transportReason = null,
        /** Day the goods are picked up (Peppol in Italy) (IT-2.1.9.9) */
        public string|DateTimeInterface|null $pickupDate = null,
        /** Time the goods are picked up, hh:mm:ss (Peppol in Italy) (IT-2.1.9.9-1) */
        public ?string $pickupTime = null,
        /** Day the transport starts (Peppol in Italy) (IT-2.1.9.10) */
        public string|DateTimeInterface|null $transportStartDate = null,
        /** Identifier of the shipment (Peppol in Italy) - UBL asks for one, NA where none is given (IT-2.1.9-0) */
        public ?string $shipmentId = null,
        /** Gross weight of the goods (Peppol in Italy) (IT-2.1.9.7) */
        public string|int|float|null $grossWeight = null,
        /** Unit of the gross weight (code, e.g. KGM) (IT-2.1.9.7-1) */
        public ?string $grossWeightUnit = null,
        /** Net weight of the goods (Peppol in Italy) (IT-2.1.9.8) */
        public string|int|float|null $netWeight = null,
        /** Unit of the net weight (code, e.g. KGM) (IT-2.1.9.8-1) */
        public ?string $netWeightUnit = null,
        /** Number of packages (Peppol in Italy) (IT-2.1.9.4) */
        public string|int|float|null $packageCount = null,
        /** Unit of the packages (code) (IT-2.1.9.4-1) */
        public ?string $packageCountUnit = null,
        /** Description of the goods transported (Peppol in Italy) (IT-2.1.9.5) */
        public ?string $goodsDescription = null,
        /** Means of transport (Peppol in Italy) (IT-2.1.9.2) */
        public ?string $transportMeans = null,
    ) {}
}
