<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\UnmappedValue;
use Dealerweb\EInvoice\Validation\Xerces;
use Dealerweb\EInvoice\Validation\XPath\Decimal;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reads an ordinary invoice of FatturaPA (FPA12, FPR12) - the format of the Italian SdI, no syntax of EN 16931 - into
 * the model as far as AgID's syntax for Peppol in Italy reaches: each value to the field of EN 16931 or of AgID's
 * extension (whose fields are those of FatturaPA, "IT-2.1.1.1") that this syntax gives it - so the invoice can be
 * written as Peppol BIS Billing 3.0 in Italy (Profile::PeppolIt). A code of FatturaPA becomes its code of EN 16931 as
 * the Agenzia delle Entrate maps it (Appendix 5 of its rules for European invoicing); what EN 16931 has no code for
 * stays as written: the type of the document (fatturaPaDocumentType), the nature of an amount without VAT before the
 * text of its exemption ("N2.2#...", as AgID writes it), the mode of payment as the text of the payment means, the type
 * of a line, its article codes and its other data as attributes of its item.
 *
 * FatturaPA carries no totals of EN 16931: they are calculated from the lines and the VAT summary
 * (Invoice::calculate()). What the buyer does not pay the seller - a withholding tax, the VAT of a split payment, a
 * discount of the total less a surcharge - is the amount paid (BT-113), as in AgID's examples; the amounts of the
 * payment are read where they say the amount due (BT-115).
 *
 * What AgID's syntax has no field for - the data of the transmission, the registers of the seller, a further detail of
 * the payment, a further invoice of the file - is named by unread() and shown with the invoice (unmapped()), with the
 * reason; so is the stamp duty, which AgID's syntax has as a charge that counts in the totals, FatturaPA does not.
 *
 * @internal used by Reader and Document
 */
final class FatturaPaReader
{
    /** Why a value is not read, where nothing else is said. */
    private const NO_FIELD = 'no field of the syntax of AgID';

    /**
     * The types of a document (TipoDocumento) and their invoice type code (BT-3), Appendix 5.4.
     *
     * @var array<string, string>
     */
    private const TYPES = [
        'TD01' => '380', 'TD02' => '386', 'TD03' => '386', 'TD04' => '381', 'TD05' => '383', 'TD06' => '380',
        'TD16' => '380', 'TD17' => '380', 'TD18' => '380', 'TD19' => '380', 'TD20' => '380', 'TD21' => '380',
        'TD22' => '380', 'TD23' => '380', 'TD24' => '380', 'TD25' => '380', 'TD26' => '380', 'TD27' => '380',
        'TD28' => '380', 'TD29' => '380',
    ];

    /**
     * The natures of an amount without VAT (Natura), their VAT category (BT-118, BT-151) and exemption reason code
     * (BT-121), Appendix 5.1.
     *
     * @var array<string, array{string, ?string}>
     */
    private const NATURES = [
        'N1' => ['Z', null],
        'N2.1' => ['E', 'VATEX-EU-132'], 'N2.2' => ['E', 'VATEX-EU-132'],
        'N3.1' => ['G', 'VATEX-EU-G'], 'N3.2' => ['K', 'VATEX-EU-IC'], 'N3.3' => ['G', 'VATEX-EU-G'],
        'N3.4' => ['G', 'VATEX-EU-G'], 'N3.5' => ['G', 'VATEX-EU-G'], 'N3.6' => ['K', 'VATEX-EU-IC'],
        'N4' => ['E', 'VATEX-EU-132'], 'N5' => ['E', 'VATEX-EU-132'],
        'N6.1' => ['AE', 'VATEX-EU-AE'], 'N6.2' => ['AE', 'VATEX-EU-AE'], 'N6.3' => ['AE', 'VATEX-EU-AE'],
        'N6.4' => ['AE', 'VATEX-EU-AE'], 'N6.5' => ['AE', 'VATEX-EU-AE'], 'N6.6' => ['AE', 'VATEX-EU-AE'],
        'N6.7' => ['AE', 'VATEX-EU-AE'], 'N6.8' => ['AE', 'VATEX-EU-AE'], 'N6.9' => ['AE', 'VATEX-EU-AE'],
        'N7' => ['K', 'VATEX-EU-151'],
    ];

    /**
     * The modes of payment (ModalitaPagamento) and the nearest payment means type code (BT-81) of UNTDID 4461; the mode
     * itself is the text of the payment means (BT-82).
     *
     * @var array<string, string>
     */
    private const PAYMENT_MEANS = [
        'MP01' => '10', 'MP02' => '20', 'MP03' => '23', 'MP04' => '10', 'MP05' => '58', 'MP06' => '60',
        'MP07' => 'ZZZ', 'MP08' => '48', 'MP09' => '49', 'MP10' => '49', 'MP11' => '49', 'MP12' => 'ZZZ',
        'MP13' => 'ZZZ', 'MP14' => 'ZZZ', 'MP15' => 'ZZZ', 'MP16' => '49', 'MP17' => '49', 'MP18' => '50',
        'MP19' => '59', 'MP20' => '59', 'MP21' => '59', 'MP22' => 'ZZZ', 'MP23' => '9',
    ];

    /**
     * The formats of an attachment (FormatoAttachment) and their MIME code: the six types of EN 16931 and a few more,
     * which EN 16931 does not allow (BR-CL-24).
     *
     * @var array<string, string>
     */
    private const FORMATS = [
        'PDF' => 'application/pdf', 'PNG' => 'image/png', 'JPG' => 'image/jpeg', 'JPEG' => 'image/jpeg',
        'CSV' => 'text/csv', 'XLSX' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ODS' => 'application/vnd.oasis.opendocument.spreadsheet',
        'TXT' => 'text/plain', 'XML' => 'application/xml', 'HTML' => 'text/html', 'HTM' => 'text/html',
        'P7M' => 'application/pkcs7-mime', 'ZIP' => 'application/zip',
    ];

    /**
     * The algorithms of compression of an attachment (AlgoritmoCompressione) and the MIME code of the file.
     *
     * @var array<string, string>
     */
    private const COMPRESSIONS = ['ZIP' => 'application/zip', 'RAR' => 'application/vnd.rar'];

    /** The MIME code of a file whose format names no known one. */
    private const ANY_FILE = 'application/octet-stream';

    /**
     * The elements of FatturaPA whose type is a decimal number, as its schema has them (1.2.3, 1.2.4).
     *
     * @var list<string>
     */
    private const DECIMALS = ['ImportoTotaleDocumento', 'Arrotondamento', 'ImportoRitenuta', 'AliquotaRitenuta', 'ImportoBollo', 'AlCassa',
        'ImportoContributoCassa', 'ImponibileCassa', 'AliquotaIVA', 'Percentuale', 'Importo', 'PesoLordo', 'PesoNetto', 'CapitaleSociale',
        'ImportoPagamento', 'ScontoPagamentoAnticipato', 'PenalitaPagamentiRitardati', 'Quantita', 'PrezzoUnitario', 'PrezzoTotale',
        'RiferimentoNumero', 'SpeseAccessorie', 'ImponibileImporto', 'Imposta'];

    /**
     * The elements of FatturaPA whose type is a date (xs:date), as its schema has them.
     *
     * @var list<string>
     */
    private const DATES = ['Data', 'DataDDT', 'DataInizioTrasporto', 'DataFatturaPrincipale', 'DataIscrizioneAlbo', 'DataRiferimentoTerminiPagamento',
        'DataScadenzaPagamento', 'DataLimitePagamentoAnticipato', 'DataDecorrenzaPenale', 'DataInizioPeriodo', 'DataFinePeriodo', 'RiferimentoData'];

    /**
     * The elements of FatturaPA whose type is a whole number (xs:integer) and that the reader takes as one.
     *
     * @var list<string>
     */
    private const INTEGERS = ['NumeroColli', 'GiorniTerminiPagamento', 'NumeroLinea', 'RiferimentoFase'];

    /** @var array<int, DOMNode> the nodes read into the model, by object id - holding a node keeps its id */
    private array $read = [];

    /** @var array<int, array{DOMNode, string}> why the values of a node and below it are not read */
    private array $skipped = [];

    /** @var array<string, true> the rates of a split payment (EsigibilitaIVA S), as decimal text */
    private array $split = [];

    /** Whether the VAT is due on payment (EsigibilitaIVA D): each entry with VAT that is no split payment says it. */
    private bool $deferred = false;

    /** @var list<?DOMElement> the amounts of the details of the payment (ImportoPagamento), read in complete() */
    private array $amounts = [];

    /** The total of the document (ImportoTotaleDocumento), read in complete(). */
    private ?DOMElement $total = null;

    /**
     * @var list<array{string|null, int}> the discounts and surcharges of the total in their order: list and position,
     *      no list for one whose amount is unknown
     */
    private array $totalChanges = [];

    /** @var list<string> the numbers of the lines (NumeroLinea) as delivered, by position - one not read included */
    private array $lineNumbers = [];

    /** @var list<UnmappedValue> */
    private array $unmapped = [];

    /** @var list<string> */
    private array $unread = [];

    /**
     * @throws UnsupportedDocument the document has no root element
     */
    public function read(DOMDocument $xml): Invoice
    {
        $this->read = $this->skipped = $this->split = $this->unmapped = $this->unread = $this->amounts = $this->totalChanges = $this->lineNumbers = [];
        $this->deferred = false;
        $this->total = null;
        $root = $xml->documentElement ?? throw new UnsupportedDocument('The document has no root element.');
        // The version of the format, as the version of a syntax, says nothing of the invoice; the format of the
        // transmission repeats it among the data of the transmission, which have no field.
        $this->attribute($root, 'versione');
        $header = self::element($root, 'FatturaElettronicaHeader');
        $bodies = self::elements($root, 'FatturaElettronicaBody');
        foreach (array_slice($bodies, 1) as $further) {
            $this->skip($further, 'a further invoice of the file, only the first is read');
        }
        $body = $bodies[0] ?? null;
        $general = self::element($body, 'DatiGenerali');
        $document = self::element($general, 'DatiGeneraliDocumento');
        $goods = self::element($body, 'DatiBeniServizi');

        $breakdown = $this->breakdown($goods);
        $lines = $this->lines($goods);
        $data = [
            ...$this->head($root, $document),
            ...$this->parties($header),
            'vatBreakdown' => $breakdown,
            'taxPointDateCode' => $this->deferred ? '432' : null,
            'deliveryTerms' => ['code' => $this->value($general, 'DatiTrasporto', 'TipoResa')],
            'mainInvoice' => [
                'id' => $this->value($general, 'FatturaPrincipale', 'NumeroFatturaPrincipale'),
                'date' => $this->date(self::leaf($general, 'FatturaPrincipale', 'DataFatturaPrincipale')),
            ],
            'attachments' => $this->attachments($body),
        ];
        $data['delivery'] = $this->delivery($general);
        $this->documents($general, $data, $lines);
        $this->despatchAdvices($general, $data, $lines);
        $this->payments($body, $data);
        $data['lines'] = $lines;

        $invoice = Invoice::fromArray(self::filled($data));
        $this->complete($invoice);
        $this->collect($root, '/' . $root->nodeName, [], null);

        return $invoice;
    }

    /**
     * What the model has no field for, by its path in the document: "/p:FatturaElettronica/... = 1234 - why".
     *
     * @return list<string>
     */
    public function unread(): array
    {
        return $this->unread;
    }

    /**
     * The same values to show with the invoice.
     *
     * @return list<UnmappedValue>
     */
    public function unmapped(): array
    {
        return $this->unmapped;
    }

    /**
     * Number, type, date, currency, the parts of the reason of the document as notes - FatturaPA divides a long reason
     * into parts of 200 characters, without saying whether a space is between them - and what the document says of its
     * amounts: withholding taxes, the contributions to a pension fund (a charge of the document, as AgID writes it),
     * discounts and surcharges of the total and the rounding. The total of the document is after them, as AgID's total
     * with VAT (BT-112) is before them: it is compared with the totals calculated (complete()).
     *
     * @return array<string, mixed>
     */
    private function head(DOMElement $root, ?DOMElement $document): array
    {
        $type = $this->value($document, 'TipoDocumento');
        $data = [
            'number' => $this->value($document, 'Numero'),
            'typeCode' => $type === null ? null : (self::TYPES[$type] ?? null),
            'issueDate' => $this->date(self::leaf($document, 'Data')),
            'currency' => $this->value($document, 'Divisa'),
            // A credit note says it by its type code: AgID's credit note has no type of FatturaPA.
            'fatturaPaDocumentType' => $type === 'TD04' ? null : $type,
            'issuingSystem' => $this->attribute($root, 'SistemaEmittente'),
            'article73' => $this->value($document, 'Art73'),
            'notes' => array_map(static fn(?string $text): array => ['text' => $text], array_map($this->take(...), self::elements($document, 'Causale'))),
            'withholdingTaxes' => [],
            'charges' => [],
            'grossTotalAllowances' => [],
            'grossTotalCharges' => [],
            'totals' => ['roundingAmount' => $this->value($document, 'Arrotondamento')],
        ];
        foreach (self::elements($document, 'DatiRitenuta') as $tax) {
            $data['withholdingTaxes'][] = [
                'typeCode' => $this->value($tax, 'TipoRitenuta'),
                'amount' => $this->value($tax, 'ImportoRitenuta'),
                'rate' => $this->value($tax, 'AliquotaRitenuta'),
                'paymentReasonCode' => $this->value($tax, 'CausalePagamento'),
            ];
        }
        $this->skip(self::element($document, 'DatiBollo'), "the stamp duty: AgID's syntax has it as a charge, which counts in the totals - FatturaPA does not count it");
        foreach (self::elements($document, 'DatiCassaPrevidenziale') as $fund) {
            $rate = $this->value($fund, 'AliquotaIVA');
            $nature = $this->value($fund, 'Natura');
            $data['charges'][] = [
                // AgID's reason: the type of the fund, whether it is withheld, the nature of an amount without VAT
                'reasonCode' => 'ZZZ',
                'reason' => implode('#', [$this->value($fund, 'TipoCassa'), $this->value($fund, 'Ritenuta'), $nature]),
                'percentage' => $this->value($fund, 'AlCassa'),
                'amount' => $this->value($fund, 'ImportoContributoCassa'),
                'baseAmount' => $this->value($fund, 'ImponibileCassa'),
                'vatCategory' => $this->category($rate, $nature),
                'vatRate' => $rate,
            ];
        }
        $this->total = self::leaf($document, 'ImportoTotaleDocumento');
        foreach (self::elements($document, 'ScontoMaggiorazione') as $entry) {
            $given = trim((string) self::leaf($entry, 'Percentuale')?->textContent) !== '' || trim((string) self::leaf($entry, 'Importo')?->textContent) !== '';
            $percentage = $this->value($entry, 'Percentuale');
            $amount = $this->value($entry, 'Importo');
            if ($percentage === null && $amount === null) {
                // its amount is unknown where it is given of the wrong kind: so are those of later percentages
                $this->skip($entry, $given ? 'a discount or surcharge of the total whose percentage and amount are not read' : 'a discount or surcharge of the total without a percentage or an amount');
                if ($given) {
                    $this->totalChanges[] = [null, 0];
                }
                continue;
            }
            $list = $this->value($entry, 'Tipo') === 'MG' ? 'grossTotalCharges' : 'grossTotalAllowances';
            $this->totalChanges[] = [$list, count($data[$list])];
            $data[$list][] = ['percentage' => $percentage, 'amount' => $amount];
        }

        return $data;
    }

    /**
     * The parties: seller, seller's tax representative, buyer with its permanent establishment and tax representative,
     * the third party or the issuer - and whose code tells where the SdI delivers the invoice, the buyer's electronic
     * address.
     *
     * @return array<string, mixed>
     */
    private function parties(?DOMElement $header): array
    {
        $seller = self::element($header, 'CedentePrestatore');
        $buyer = self::element($header, 'CessionarioCommittente');
        $representative = self::element($buyer, 'RappresentanteFiscale');
        $issuer = self::element($header, 'TerzoIntermediarioOSoggettoEmittente');
        $data = [
            'seller' => [
                ...$this->party(self::element($seller, 'DatiAnagrafici'), true),
                'taxRegime' => $this->value($seller, 'DatiAnagrafici', 'RegimeFiscale'),
                'address' => $this->address(self::element($seller, 'Sede')),
                'permanentEstablishment' => $this->address(self::element($seller, 'StabileOrganizzazione'), false),
                'contact' => [
                    'phone' => $this->value($seller, 'Contatti', 'Telefono'),
                    'email' => $this->value($seller, 'Contatti', 'Email'),
                ],
            ],
            // AgID's place of the seller's reference for the accounting of the administration
            'buyerAccountingReference' => $this->value($seller, 'RiferimentoAmministrazione'),
            'sellerTaxRepresentative' => $this->party(self::element(self::element($header, 'RappresentanteFiscale'), 'DatiAnagrafici'), false),
            'buyer' => [
                ...$this->party(self::element($buyer, 'DatiAnagrafici'), true),
                'address' => $this->address(self::element($buyer, 'Sede')),
                'permanentEstablishment' => $this->address(self::element($buyer, 'StabileOrganizzazione'), false),
                'electronicAddress' => $this->electronicAddress(self::element($header, 'DatiTrasmissione')),
            ],
            'buyerTaxRepresentative' => [
                'vatId' => $this->vatId(self::element($representative, 'IdFiscaleIVA')),
                'name' => $this->value($representative, 'Denominazione'),
                'person' => ['firstName' => $this->value($representative, 'Nome'), 'familyName' => $this->value($representative, 'Cognome')],
            ],
            'invoicer' => $this->party(self::element($issuer, 'DatiAnagrafici'), false, true),
            'issuerCode' => $this->value($header, 'SoggettoEmittente'),
        ];

        return $data;
    }

    /**
     * A party of its DatiAnagrafici: its VAT identifier, its name - the business name or the first name and the
     * surname of a natural person - and its tax code (codice fiscale, scheme 0210) and EORI code. The tax code is the
     * legal registration identifier of seller and buyer and an identifier of the others, as AgID places it.
     *
     * @param bool $legal whether the tax code is the legal registration identifier (seller, buyer)
     * @param bool $person whether the party has a person of its own (the names of a natural person are not its name)
     * @return array<string, mixed>
     */
    private function party(?DOMElement $master, bool $legal, bool $person = false): array
    {
        $registry = self::element($master, 'Anagrafica');
        $taxCode = $this->value($master, 'CodiceFiscale');
        $eori = $this->value($registry, 'CodEORI');
        $name = $this->value($registry, 'Denominazione');
        $data = [
            'vatId' => $this->vatId(self::element($master, 'IdFiscaleIVA')),
            'identifiers' => [],
        ];
        $firstName = self::leaf($registry, 'Nome');
        $familyName = self::leaf($registry, 'Cognome');
        if ($person) {
            $data['name'] = $name;
            $data['person'] = ['firstName' => $this->take($firstName), 'familyName' => $this->take($familyName)];
        } else {
            $data['name'] = $name ?? (trim($this->take($firstName) . ' ' . $this->take($familyName)) ?: null);
        }
        if ($taxCode !== null && $legal) {
            $data['legalRegistrationId'] = ['value' => $taxCode, 'scheme' => '0210'];
        } elseif ($taxCode !== null) {
            $data['identifiers'][] = ['value' => $taxCode, 'scheme' => '0210'];
        }
        if ($eori !== null) {
            // the prefix of AgID's syntax and of the rules of the Agenzia delle Entrate: EN 16931 has no scheme for it
            $data['identifiers'][] = ['value' => "EORI:$eori"];
        }

        return $data;
    }

    private function vatId(?DOMElement $id): ?string
    {
        $country = $this->value($id, 'IdPaese');
        $code = $this->value($id, 'IdCodice');

        return $country === null && $code === null ? null : $country . $code;
    }

    /**
     * An address (Sede, StabileOrganizzazione, IndirizzoResa); the house number is its second line where it has one,
     * otherwise it follows the street.
     *
     * @return array<string, ?string>
     */
    private function address(?DOMElement $address, bool $secondLine = true): array
    {
        $street = $this->value($address, 'Indirizzo');
        $number = $this->value($address, 'NumeroCivico');

        return [
            'line1' => $secondLine || $number === null ? $street : trim($street . ', ' . $number, ', '),
            'line2' => $secondLine ? $number : null,
            'postcode' => $this->value($address, 'CAP'),
            'city' => $this->value($address, 'Comune'),
            'subdivision' => $this->value($address, 'Provincia'),
            'country' => $this->value($address, 'Nazione'),
        ];
    }

    /**
     * Where the SdI delivers the invoice: the code of an office of a public administration (6 characters, scheme
     * 0201), the code of a recipient (7 characters, scheme 0205) or the certified mail (PEC, scheme 0202) where the
     * code says none: 0000000 for none, XXXXXXX for a buyer abroad.
     *
     * @return array<string, string>|null
     */
    private function electronicAddress(?DOMElement $transmission): ?array
    {
        $leaf = self::leaf($transmission, 'CodiceDestinatario');
        $code = trim((string) $leaf?->textContent);
        $mail = self::leaf($transmission, 'PECDestinatario');
        if ($code !== '' && ! in_array($code, ['0000000', 'XXXXXXX'], true)) {
            $this->take($leaf);
            $this->skip($mail, 'a second electronic address of the buyer');

            return ['value' => $code, 'scheme' => strlen($code) === 6 ? '0201' : '0205'];
        }
        $this->skip($leaf, 'no code of a recipient: 0000000 for none, XXXXXXX for a buyer abroad');
        $address = $this->take($mail);

        return $address === null ? null : ['value' => $address, 'scheme' => '0202'];
    }

    /**
     * The VAT summary: one entry for each rate or nature. Its chargeability says a split payment (S: category B) or a
     * deferred chargeability (D: the tax point date code 432, where every entry with VAT says it); an immediate one (I,
     * also where an entry with VAT says none) is what EN 16931 means without a code. The categories S and Z (N1) have
     * no exemption reason (BR-S-10, BR-Z-10): their legal reference is named by unread().
     *
     * @return list<array<string, mixed>>
     */
    private function breakdown(?DOMElement $goods): array
    {
        $breakdown = [];
        $codes = [];
        $kinds = [];
        foreach (self::elements($goods, 'DatiRiepilogo') as $summary) {
            $rate = $this->value($summary, 'AliquotaIVA');
            $nature = $this->value($summary, 'Natura');
            $chargeability = self::leaf($summary, 'EsigibilitaIVA');
            $code = trim((string) $chargeability?->textContent);
            $split = $nature === null && $code === 'S';
            if ($split && $rate !== null) {
                $this->split[self::decimal($rate)] = true;
            }
            if ($nature !== null) {
                // an amount without VAT has no VAT to be due: its chargeability says nothing, but a split payment
                if ($code === 'S') {
                    $this->skip($chargeability, 'a split payment of an amount without VAT');
                } else {
                    $this->take($chargeability);
                }
            } elseif ($chargeability !== null && $code !== '') {
                $codes[] = [$chargeability, $code];
                $kinds[] = $code;
            } else {
                $kinds[] = 'I';
            }
            $category = $nature === null ? ($split ? 'B' : 'S') : (self::NATURES[$nature][0] ?? null);
            $exempt = ! in_array($category, ['S', 'Z'], true);
            $referenceLeaf = self::leaf($summary, 'RiferimentoNormativo');
            $reference = $exempt ? $this->take($referenceLeaf) : null;
            if (! $exempt) {
                $this->skip($referenceLeaf, "a legal reference of the VAT category $category, which has no exemption reason");
            }
            $breakdown[] = [
                'category' => $category,
                'rate' => $rate,
                'taxableAmount' => $this->value($summary, 'ImponibileImporto'),
                'taxAmount' => $this->value($summary, 'Imposta'),
                'rounding' => $this->value($summary, 'Arrotondamento'),
                'exemptionReasonCode' => $nature === null || ! $exempt ? null : (self::NATURES[$nature][1] ?? null),
                'exemptionReason' => $nature === null || ! $exempt ? $reference : $nature . ($reference === null ? '' : "#$reference"),
            ];
        }
        $kinds = array_values(array_unique($kinds));
        $this->deferred = array_values(array_diff($kinds, ['S'])) === ['D'];
        foreach ($codes as [$chargeability, $code]) {
            if ($code === 'I' || $code === 'S' || ($code === 'D' && $this->deferred)) {
                $this->take($chargeability);
            } else {
                $this->skip($chargeability, 'a chargeability of a part of the VAT, EN 16931 has one tax point date code');
            }
        }

        return $breakdown;
    }

    /**
     * The lines, each with its price (price()). The type of the line, its article codes, whether it is withheld, its
     * nature and its other data are attributes of its item (BG-32), named by FatturaPA.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(?DOMElement $goods): array
    {
        $lines = [];
        foreach (self::elements($goods, 'DettaglioLinee') as $element) {
            $rate = $this->value($element, 'AliquotaIVA');
            $nature = self::leaf($element, 'Natura');
            $attributes = [];
            $type = $this->value($element, 'TipoCessionePrestazione');
            if ($type !== null) {
                $attributes[] = ['name' => 'TipoCessionePrestazione', 'value' => $type];
            }
            foreach (self::elements($element, 'CodiceArticolo') as $code) {
                $attributes[] = ['name' => $this->value($code, 'CodiceTipo'), 'value' => $this->value($code, 'CodiceValore')];
            }
            foreach (['Ritenuta', 'Natura'] as $name) {
                $value = $this->value($element, $name);
                if ($value !== null) {
                    $attributes[] = ['name' => $name, 'value' => $value];
                }
            }
            foreach (self::elements($element, 'AltriDatiGestionali') as $other) {
                $kind = self::leaf($other, 'TipoDato');
                foreach (['RiferimentoTesto', 'RiferimentoNumero', 'RiferimentoData'] as $name) {
                    $value = $this->value($other, $name);
                    if ($value !== null) {
                        $attributes[] = ['name' => trim((string) $kind?->textContent), 'value' => $value];
                        $this->take($kind);
                    }
                }
            }
            // a unit is the one of the quantity (BT-130 of BT-129): without a quantity it has no place
            $quantity = $this->value($element, 'Quantita');
            $unit = self::leaf($element, 'UnitaMisura');
            if ($quantity === null) {
                $this->skip($unit, 'a unit without a quantity of the line');
            }
            $lines[] = [
                'id' => $this->numberOfLine($element),
                'name' => $this->value($element, 'Descrizione'),
                'quantity' => $quantity,
                'unit' => $quantity === null ? null : $this->take($unit),
                'period' => [
                    'startDate' => $this->date(self::leaf($element, 'DataInizioPeriodo')),
                    'endDate' => $this->date(self::leaf($element, 'DataFinePeriodo')),
                ],
                ...$this->price($element),
                'netAmount' => $this->value($element, 'PrezzoTotale'),
                'vatCategory' => $this->category($rate, trim((string) $nature?->textContent) ?: null),
                'vatRate' => $rate,
                'buyerAccountingReference' => $this->value($element, 'RiferimentoAmministrazione'),
                'attributes' => $attributes,
                'objectIdentifier' => null,
                'additionalObjectIdentifiers' => [],
            ];
        }

        return $lines;
    }

    /**
     * The price of a line: its unit price is the gross price (BT-148), as AgID writes it (BR-IT-432). Its discounts
     * and surcharges - FatturaPA applies them to the unit price, one after the other - make the price discount (BT-147,
     * negative for a surcharge), the net price is what remains. A single one of an amount is the price discount as it
     * is; the entries of several or of a percentage are named by unread().
     *
     * @return array<string, ?string>
     */
    private function price(DOMElement $line): array
    {
        $unitPrice = $this->value($line, 'PrezzoUnitario');
        $entries = self::elements($line, 'ScontoMaggiorazione');
        $price = $unitPrice === null ? null : Decimal::parse($unitPrice);
        $asDelivered = ['grossPrice' => $unitPrice, 'netPrice' => $unitPrice];
        if ($entries === []) {
            return $asDelivered;
        }
        if ($price === null) {
            return $this->priceAsDelivered($entries, 'a discount or surcharge of a unit price that is not given');
        }
        $wrong = false;
        foreach ($entries as $entry) {
            foreach (['Importo', 'Percentuale'] as $name) {
                $leaf = self::leaf($entry, $name);
                if ($leaf !== null && trim($leaf->textContent) !== '' && ! $this->ofItsKind($leaf)) {
                    $wrong = true;
                }
            }
        }
        if ($wrong) {
            return $asDelivered + $this->priceAsDelivered($entries, 'a discount or surcharge of the unit price, one of which has a value of the wrong kind: the price is read as delivered');
        }
        $current = $price;
        foreach ($entries as $entry) {
            $amount = Decimal::parse(trim((string) self::leaf($entry, 'Importo')?->textContent));
            $rate = Decimal::parse(trim((string) self::leaf($entry, 'Percentuale')?->textContent));
            $amount ??= $rate === null ? null : $current->multiply($rate)->divide(Decimal::of('100'));
            if ($amount === null) {
                return $this->priceAsDelivered($entries, 'a discount or surcharge of the unit price, one of which has no percentage or amount: the price is read as delivered') + $asDelivered;
            }
            $current = trim((string) self::leaf($entry, 'Tipo')?->textContent) === 'MG' ? $current->add($amount) : $current->subtract($amount);
        }
        if (count($entries) === 1 && self::leaf($entries[0], 'Percentuale') === null) {
            $this->value($entries[0], 'Tipo');
            $this->value($entries[0], 'Importo');
        } else {
            foreach ($entries as $entry) {
                $this->skip($entry, 'the discounts and surcharges of the unit price make the price discount (BT-147)');
            }
        }

        return ['grossPrice' => $unitPrice, 'netPrice' => self::decimals($current), 'priceDiscount' => self::decimals($price->subtract($current))];
    }

    /**
     * Names the discounts and surcharges of a unit price that is read as delivered, without them.
     *
     * @param list<DOMElement> $entries
     * @return array{}
     */
    private function priceAsDelivered(array $entries, string $why): array
    {
        foreach ($entries as $entry) {
            $this->skip($entry, $why);
        }

        return [];
    }

    /**
     * The documents of the blocks of related documents. A block without line numbers is the invoice's: an order, a
     * contract, the receipt (each the first of its kind, a further one is a second value), the invoices it refers to
     * (BG-3), a convention an invoiced object (AgID's scheme AVV); what it says of a public procurement is the buyer
     * reference, the project and the tender (procurement()). A block with line numbers is of each of those lines: an
     * order the line's - a second order of a line is named by unread() -, a contract or convention an object identifier
     * of the line (AgID's schemes CT, AVV), as what it says of a public procurement (ON, AEP, AGB). A receipt and the
     * invoices a line refers to have no field of a line, nor has a block of lines the invoice does not have. A phase of
     * the work (DatiSAL) is an invoiced object (AOR).
     *
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $lines
     */
    private function documents(?DOMElement $general, array &$data, array &$lines): void
    {
        $index = $this->index();
        foreach (['DatiOrdineAcquisto', 'DatiContratto', 'DatiConvenzione', 'DatiRicezione', 'DatiFattureCollegate'] as $block) {
            foreach (self::elements($general, $block) as $element) {
                $numbers = self::elements($element, 'RiferimentoNumeroLinea');
                if ($numbers === []) {
                    $this->documentOfInvoice($block, $element, $data);
                    continue;
                }
                if ($block === 'DatiRicezione' || $block === 'DatiFattureCollegate') {
                    $this->skip($element, 'a document of lines, which the syntax of AgID has no field of a line for');
                    continue;
                }
                $positions = $this->positions($numbers, $index);
                $used = false;
                foreach ($positions as [$position, $number]) {
                    if ($this->documentOfLine($block, $element, $lines[$position])) {
                        $this->take($number);
                        $used = true;
                    } else {
                        $this->skip($number, 'a second order of the line: the line has one order (BT-132), its codes are object identifiers of the line');
                    }
                }
                if (! $used) {
                    $this->skip($element, $positions === [] ? 'a document of lines the invoice does not have' : 'a second order of its lines');
                }
            }
        }
        foreach (self::elements($general, 'DatiSAL') as $phase) {
            $this->invoicedObject(self::leaf($phase, 'RiferimentoFase'), 'AOR', $data);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function documentOfInvoice(string $block, DOMElement $element, array &$data): void
    {
        $id = self::leaf($element, 'IdDocumento');
        $date = self::leaf($element, 'Data');
        if ($block === 'DatiFattureCollegate') {
            $data['precedingInvoices'][] = ['number' => $this->take($id), 'date' => $this->date($date)];
        } elseif ($block === 'DatiConvenzione') {
            $this->invoicedObject($id, 'AVV', $data);
        } else {
            $field = ['DatiOrdineAcquisto' => 'purchaseOrder', 'DatiContratto' => 'contract'][$block] ?? 'receivingAdvice';
            $taken = $field === 'receivingAdvice' ? isset($data['delivery']['receivingAdvice']) : isset($data[$field]);
            if ($taken) {
                $this->skip($id, 'a second value');
                $this->skip($date, 'a second value');
            } else {
                // only the order has its date in the syntax of AgID
                $reference = ['number' => $this->take($id), 'date' => $field === 'purchaseOrder' ? $this->date($date) : null];
                if ($field === 'receivingAdvice') {
                    $data['delivery']['receivingAdvice'] = $reference;
                } else {
                    $data[$field] = $reference;
                }
            }
        }
        $this->procurement($element, $data);
    }

    /**
     * The document of a block for one of its lines - false for a second order of the line: the line has one order
     * (BT-132), the number of the second is left out, its codes of the order, project and tender are object
     * identifiers of the line all the same.
     *
     * @param array<string, mixed> $line
     */
    private function documentOfLine(string $block, DOMElement $element, array &$line): bool
    {
        $id = self::leaf($element, 'IdDocumento');
        $second = $block === 'DatiOrdineAcquisto' && isset($line['purchaseOrder']);
        if ($second) {
            // only the codes below
        } elseif ($block === 'DatiOrdineAcquisto') {
            $line['purchaseOrder'] = [
                'number' => $this->take($id),
                'date' => $this->date(self::leaf($element, 'Data')),
                'lineId' => $this->value($element, 'NumItem'),
            ];
        } else {
            self::object($line, $this->take($id), $block === 'DatiContratto' ? 'CT' : 'AVV');
        }
        foreach (['CodiceCommessaConvenzione' => 'ON', 'CodiceCUP' => 'AEP', 'CodiceCIG' => 'AGB'] as $name => $scheme) {
            self::object($line, $this->value($element, $name), $scheme);
        }

        return ! $second;
    }

    /**
     * What a block of the invoice says of a public procurement: the code of the order or convention is the buyer
     * reference (BT-10), the code of the project (CUP) the project (BT-11), the code of the tender (CIG) the tender
     * (BT-17) - another one is a second value.
     *
     * @param array<string, mixed> $data
     */
    private function procurement(DOMElement $block, array &$data): void
    {
        foreach (['CodiceCommessaConvenzione' => ['buyerReference', null], 'CodiceCUP' => ['project', 'id'], 'CodiceCIG' => ['tender', 'number']] as $name => [$field, $key]) {
            $leaf = self::leaf($block, $name);
            $value = trim((string) $leaf?->textContent);
            if ($value === '') {
                continue;
            }
            $current = $key === null ? ($data[$field] ?? null) : ($data[$field][$key] ?? null);
            if ($current === null) {
                $data[$field] = $key === null ? $value : [$key => $value];
            } elseif ($current !== $value) {
                $this->skip($leaf, 'a second value');
                continue;
            }
            $this->take($leaf);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function invoicedObject(?DOMElement $id, string $scheme, array &$data): void
    {
        if ($id !== null && trim($id->textContent) !== '' && ! $this->ofItsKind($id)) {
            return;
        }
        if (isset($data['invoicedObject'])) {
            $this->skip($id, 'a second value');

            return;
        }
        $number = $this->take($id);
        if ($number !== null) {
            $data['invoicedObject'] = ['number' => $number, 'scheme' => $scheme];
        }
    }

    /**
     * An object identifier of a line: the first is its identifier (BT-128), further ones follow - each once.
     *
     * @param array<string, mixed> $line
     */
    private static function object(array &$line, ?string $value, string $scheme): void
    {
        $object = ['value' => $value, 'scheme' => $scheme];
        if ($value === null || $line['objectIdentifier'] === $object || in_array($object, $line['additionalObjectIdentifiers'], true)) {
            return;
        }
        if ($line['objectIdentifier'] === null) {
            $line['objectIdentifier'] = $object;
        } else {
            $line['additionalObjectIdentifiers'][] = $object;
        }
    }

    /**
     * The lines a block names by their numbers: each position with the element that names it - the caller reads it. A
     * number of no line is named by unread().
     *
     * @param list<DOMElement> $numbers
     * @param array<string, int> $index
     * @return list<array{int, DOMElement}>
     */
    private function positions(array $numbers, array $index): array
    {
        $positions = [];
        foreach ($numbers as $number) {
            $position = $index[self::lineNumber($number->textContent)] ?? null;
            if ($position === null) {
                $this->skip($number, 'the number of a line the invoice does not have');
            } else {
                $positions[] = [$position, $number];
            }
        }

        return $positions;
    }

    /**
     * The positions of the lines by their numbers (NumeroLinea) as delivered - a block names a line by it, also where
     * it is not read as the identifier of the line.
     *
     * @return array<string, int>
     */
    private function index(): array
    {
        $index = [];
        foreach ($this->lineNumbers as $position => $number) {
            $index[self::lineNumber($number)] ??= $position;
        }

        return $index;
    }

    /**
     * The number of a line (NumeroLinea), its identifier (BT-126) where it is of its kind.
     */
    private function numberOfLine(DOMElement $line): ?string
    {
        $this->lineNumbers[] = trim((string) self::leaf($line, 'NumeroLinea')?->textContent);

        return $this->value($line, 'NumeroLinea');
    }

    /**
     * A line number as its schema reads it, an integer: without whitespace, sign and leading zeros ("01" is 1).
     */
    private static function lineNumber(string $text): string
    {
        $text = trim($text);

        return preg_match('/^\+?0*(\d+)$/D', $text, $match) === 1 ? $match[1] : $text;
    }

    /**
     * The despatch advices (DDT): the invoice's where a block names no line - the first, a further one is a second
     * value -, otherwise of each of its lines; one of lines the invoice does not have is named by unread().
     *
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $lines
     */
    private function despatchAdvices(?DOMElement $general, array &$data, array &$lines): void
    {
        $index = $this->index();
        foreach (self::elements($general, 'DatiDDT') as $advice) {
            $numbers = self::elements($advice, 'RiferimentoNumeroLinea');
            if ($numbers === [] && isset($data['delivery']['despatchAdvice'])) {
                $this->skip($advice, 'a second value');
                continue;
            }
            $positions = $numbers === [] ? [] : $this->positions($numbers, $index);
            if ($numbers !== [] && $positions === []) {
                $this->skip($advice, 'a despatch advice of lines the invoice does not have');
                continue;
            }
            $reference = ['number' => $this->value($advice, 'NumeroDDT'), 'date' => $this->date(self::leaf($advice, 'DataDDT'))];
            if ($numbers === []) {
                $data['delivery']['despatchAdvice'] = $reference;
                continue;
            }
            foreach ($positions as [$position, $number]) {
                $this->take($number);
                if (! isset($lines[$position]['despatchAdvice'])) {
                    $lines[$position]['despatchAdvice'] = $reference;
                } else {
                    $lines[$position]['additionalDespatchAdvices'][] = $reference;
                }
            }
        }
    }

    /**
     * The transport: carrier, means, reason, goods, weights, pickup and start, the address of delivery and the day of
     * delivery (BT-72) - its time has no field.
     *
     * @return array<string, mixed>
     */
    private function delivery(?DOMElement $general): array
    {
        $transport = self::element($general, 'DatiTrasporto');
        $carrier = self::element($transport, 'DatiAnagraficiVettore');
        $unit = self::leaf($transport, 'UnitaMisuraPeso');
        $gross = $this->value($transport, 'PesoLordo');
        $net = $this->value($transport, 'PesoNetto');
        if ($gross !== null || $net !== null) {
            $this->take($unit);
        } else {
            $this->skip($unit, 'a unit of weight without a weight');
        }
        [$pickupDate, $pickupTime] = $this->dateTime(self::leaf($transport, 'DataOraRitiro'));
        [$date, $time] = $this->dateTime(self::leaf($transport, 'DataOraConsegna'), false);

        return [
            'date' => $date,
            'carrier' => array_merge_recursive(
                $this->party($carrier, false, true),
                ['person' => ['drivingLicence' => $this->value($carrier, 'NumeroLicenzaGuida')]],
            ),
            'transportMeans' => $this->value($transport, 'MezzoTrasporto'),
            'transportReason' => $this->value($transport, 'CausaleTrasporto'),
            'packageCount' => $this->value($transport, 'NumeroColli'),
            'goodsDescription' => $this->value($transport, 'Descrizione'),
            'grossWeight' => $gross,
            'grossWeightUnit' => $gross === null ? null : trim((string) $unit?->textContent),
            'netWeight' => $net,
            'netWeightUnit' => $net === null ? null : trim((string) $unit?->textContent),
            'pickupDate' => $pickupDate,
            'pickupTime' => $pickupTime,
            'transportStartDate' => $this->date(self::leaf($transport, 'DataInizioTrasporto')),
            'shipTo' => ['address' => $this->address(self::element($transport, 'IndirizzoResa'))],
        ];
    }

    /**
     * The payment: each detail is a payment means (BT-81 nearest to its mode; the same means once). UBL has one text of
     * the payment means (UBL-SR-46): the mode of the first detail is the text of the first means, another mode of a
     * further detail is named by unread(). The first detail is the invoice's term: its due date (BT-9), its condition
     * (TP01 installments, TP02 complete, TP03 advance) with its days as the payment terms (BT-20, "TP02#60" as AgID
     * writes it), its early payment discount and late payment penalty, its payment code and its payee where it is not
     * the seller; further details have no field in the syntax of AgID. Their amounts are read in complete().
     *
     * @param array<string, mixed> $data
     */
    private function payments(?DOMElement $body, array &$data): void
    {
        $details = [];
        foreach (self::elements($body, 'DatiPagamento') as $payment) {
            foreach (self::elements($payment, 'DettaglioPagamento') as $detail) {
                $details[] = [self::leaf($payment, 'CondizioniPagamento'), $detail];
            }
        }
        $means = [];
        $known = [];
        $first = null;
        foreach ($details as $position => [$condition, $detail]) {
            $modeLeaf = self::leaf($detail, 'ModalitaPagamento');
            $mode = trim((string) $modeLeaf?->textContent);
            $entry = [
                'typeCode' => $mode === '' ? null : (self::PAYMENT_MEANS[$mode] ?? 'ZZZ'),
                'accountId' => $this->value($detail, 'IBAN'),
                'bic' => $this->value($detail, 'BIC'),
            ];
            if (! in_array([$mode, $entry], $known, true)) {
                $known[] = [$mode, $entry];
                $means[] = $entry;
            }
            $first ??= $mode;
            if ($mode === $first) {
                $this->take($modeLeaf);
            } else {
                $this->skip($modeLeaf, 'the mode of a further payment means: UBL has one text of the payment means (UBL-SR-46)');
            }
            $this->amounts[] = self::leaf($detail, 'ImportoPagamento');
            if ($position > 0) {
                $this->skip($detail, 'a further detail of the payment, which the syntax of AgID has no field for');
                if ($condition !== $details[$position - 1][0]) {
                    $this->skip($condition, 'a further detail of the payment, which the syntax of AgID has no field for');
                }
                continue;
            }
            $terms = $this->take($condition);
            $days = $this->value($detail, 'GiorniTerminiPagamento');
            $data['paymentTerms'] = $days === null ? $terms : "$terms#$days";
            $data['dueDate'] = $this->date(self::leaf($detail, 'DataScadenzaPagamento'));
            $data['earlyPaymentDiscount'] = [
                'amount' => $this->value($detail, 'ScontoPagamentoAnticipato'),
                'endDate' => $this->date(self::leaf($detail, 'DataLimitePagamentoAnticipato')),
            ];
            $data['latePaymentPenalty'] = [
                'amount' => $this->value($detail, 'PenalitaPagamentiRitardati'),
                'startDate' => $this->date(self::leaf($detail, 'DataDecorrenzaPenale')),
            ];
            // a payee of EN 16931 is another than the seller (UBL-SR-19), with a name (BR-17)
            $payee = self::leaf($detail, 'Beneficiario');
            $name = trim((string) $payee?->textContent);
            if (Rules::sameText($name, $data['seller']['name'] ?? null)) {
                $this->take($payee);
            } elseif ($name !== '') {
                $taxCode = $this->value($detail, 'CFQuietanzante');
                $data['payee'] = [
                    'name' => $this->take($payee),
                    'legalRegistrationId' => $taxCode === null ? null : ['value' => $taxCode, 'scheme' => '0210'],
                ];
            }
            $data['paymentReference'] = $this->value($detail, 'CodicePagamento');
        }
        if ($means !== [] && $first !== '') {
            $means[0]['text'] = $first;
        }
        $data['paymentMeans'] = $means;
    }

    /**
     * The attachments: name, description and content, the MIME code of the format or the compression - of a format
     * without a known one application/octet-stream, the format then named by unread().
     *
     * @return list<array<string, ?string>>
     */
    private function attachments(?DOMElement $body): array
    {
        $attachments = [];
        foreach (self::elements($body, 'Allegati') as $attachment) {
            $name = $this->value($attachment, 'NomeAttachment');
            $format = self::leaf($attachment, 'FormatoAttachment');
            $compression = self::leaf($attachment, 'AlgoritmoCompressione');
            if ($compression !== null) {
                $mime = self::COMPRESSIONS[strtoupper(trim($compression->textContent))] ?? self::ANY_FILE;
                if ($mime === self::ANY_FILE) {
                    $this->skip($compression, 'a compression without a known MIME code: the file is ' . self::ANY_FILE);
                } else {
                    $this->take($compression);
                }
                $this->skip($format, "the format of the compressed file, which is $mime");
            } else {
                $mime = self::FORMATS[strtoupper(trim((string) $format?->textContent))] ?? self::ANY_FILE;
                if ($mime === self::ANY_FILE) {
                    $this->skip($format, 'a format without a known MIME code: the file is ' . self::ANY_FILE);
                } else {
                    $this->take($format);
                }
            }
            $attachments[] = [
                'id' => $name,
                'filename' => $name,
                'description' => $this->value($attachment, 'DescrizioneAttachment'),
                'base64' => $this->value($attachment, 'Attachment'),
                'mimeCode' => $mime,
            ];
        }

        return $attachments;
    }

    /**
     * The totals FatturaPA does not carry: the total with VAT (BT-112) of the lines and the VAT summary, the amount
     * paid (BT-113) what the buyer does not pay the seller - its withholding taxes, the VAT of a split payment and the
     * discounts of the total less its surcharges, as in AgID's examples -, the amount due (BT-115) what remains. A
     * discount or surcharge of the total given as a percentage is of the total before it, one after the other. The
     * total of the document is read where it is the total with VAT after its discounts and surcharges, with or without
     * the rounding; the amounts of the payment where they say the amount due - the amount of one detail, or of each
     * where they are alternatives of a complete payment. Installments that together make it and other amounts are
     * named by unread().
     */
    private function complete(Invoice $invoice): void
    {
        $withheld = Decimal::of('0');
        foreach ($invoice->withholdingTaxes as $tax) {
            $withheld = $withheld->add(Decimal::parse((string) $tax->amount) ?? Decimal::of('0'));
        }
        if ($invoice->withholdingTaxes !== []) {
            $invoice->totals->withholdingTaxAmount = self::amount($withheld);
        }
        $invoice->calculate();
        $gross = Decimal::parse((string) $invoice->totals->grossAmount);
        // the discounts and surcharges of the total: their amounts, those of a percentage of the total before them
        $after = $gross;
        foreach ($this->totalChanges as [$list, $position]) {
            if ($list === null) {
                $after = null;
                continue;
            }
            $change = $list === 'grossTotalCharges' ? ($invoice->grossTotalCharges[$position] ?? null) : ($invoice->grossTotalAllowances[$position] ?? null);
            $amount = Decimal::parse((string) $change?->amount);
            $rate = Decimal::parse((string) $change?->percentage);
            if ($change !== null && $amount === null && $rate !== null && $after !== null) {
                $amount = Decimal::parse(self::amount($after->multiply($rate)->divide(Decimal::of('100'))));
                $change->amount = self::amount($amount ?? Decimal::of('0'));
            }
            $after = $amount === null ? null : ($list === 'grossTotalCharges' ? $after?->add($amount) : $after?->subtract($amount));
        }
        $paid = $withheld;
        foreach ($invoice->vatBreakdown as $entry) {
            if ($entry->category === 'B') {
                $paid = $paid->add(Decimal::parse((string) $entry->taxAmount) ?? Decimal::of('0'));
            }
        }
        foreach ($invoice->grossTotalAllowances as $allowance) {
            $paid = $paid->add(Decimal::parse((string) $allowance->amount) ?? Decimal::of('0'));
        }
        foreach ($invoice->grossTotalCharges as $charge) {
            $paid = $paid->subtract(Decimal::parse((string) $charge->amount) ?? Decimal::of('0'));
        }
        if (! $paid->isZero()) {
            $invoice->totals->paidAmount = self::amount($paid);
            $invoice->totals->dueAmount = null;
            $invoice->calculate();
        }

        $total = Decimal::parse(trim((string) $this->total?->textContent));
        if ($this->total !== null && ! $this->ofItsKind($this->total)) {
            // named as no decimal number
        } elseif ($after === null) {
            $this->skip($this->total, 'the total of the document: the total with VAT (BT-112) cannot be calculated');
        } elseif ($total !== null && ($total->compare($after) === 0
            || $total->compare($after->add(Decimal::parse((string) $invoice->totals->roundingAmount) ?? Decimal::of('0'))) === 0)) {
            $this->take($this->total);
        } else {
            $this->skip($this->total, 'a total other than the total with VAT (BT-112) of the lines and the VAT summary, after the discounts and surcharges of the total');
        }

        $due = Decimal::parse((string) $invoice->totals->dueAmount);
        $amounts = array_values(array_filter($this->amounts, fn(?DOMElement $amount): bool => $amount !== null && $this->ofItsKind($amount)));
        $numbers = array_map(static fn(DOMElement $amount): ?Decimal => Decimal::parse(trim($amount->textContent)), $amounts);
        $readable = $due !== null && ! in_array(null, $numbers, true);
        $each = $readable && array_filter($numbers, static fn(?Decimal $number): bool => $number?->compare($due) !== 0) === [];
        $sum = Decimal::of('0');
        foreach ($numbers as $number) {
            $sum = $number === null ? $sum : $sum->add($number);
        }
        $installments = $readable && count($amounts) > 1 && $sum->compare($due) === 0;
        foreach ($amounts as $amount) {
            if ($each) {
                $this->take($amount);
            } else {
                $this->skip($amount, $installments ? 'an installment: the installments together are the amount due (BT-115)' : 'an amount to pay other than the amount due (BT-115) of the totals');
            }
        }
    }

    /**
     * The values of the document that are not read, with their path: what is below a skipped node for its reason.
     *
     * @param list<string> $names
     */
    private function collect(DOMElement $element, string $path, array $names, ?string $why): void
    {
        $why = ($this->skipped[spl_object_id($element)][1] ?? null) ?? $why;
        foreach ($element->attributes as $attribute) {
            if (isset($this->read[spl_object_id($attribute)]) || Rules::isNoise($attribute, [])) {
                continue;
            }
            $this->note("$path/@{$attribute->nodeName}", trim($attribute->value), [...$names, $attribute->localName ?? $attribute->nodeName], $why);
        }
        $counts = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $counts[$child->nodeName] = ($counts[$child->nodeName] ?? 0) + 1;
            }
        }
        $positions = [];
        $leaf = $counts === [];
        foreach ($element->childNodes as $child) {
            // a signature of the file (XAdES) is no value of the invoice
            if (! $child instanceof DOMElement || $child->namespaceURI === 'http://www.w3.org/2000/09/xmldsig#') {
                continue;
            }
            $position = $positions[$child->nodeName] = ($positions[$child->nodeName] ?? 0) + 1;
            // the name with its position where it repeats: the label tells the installments or the lines apart
            $name = ($child->localName ?? $child->nodeName) . ($counts[$child->nodeName] > 1 ? " $position" : '');
            $this->collect($child, "$path/{$child->nodeName}[$position]", [...$names, $name], $why);
        }
        if ($leaf && ! isset($this->read[spl_object_id($element)]) && trim($element->textContent) !== '') {
            $this->note($path, trim($element->textContent), $names, ($this->skipped[spl_object_id($element)][1] ?? null) ?? $why);
        }
    }

    /**
     * @param list<string> $names
     */
    private function note(string $path, string $value, array $names, ?string $why): void
    {
        $this->unmapped[] = new UnmappedValue($path, $value, $names);
        $this->unread[] = "$path = " . Rules::excerpt($value) . ' - ' . ($why ?? self::NO_FIELD);
    }

    /**
     * The VAT category of an amount: of its nature where it has none (Appendix 5.1), otherwise S - B where its rate is
     * one of a split payment.
     */
    private function category(?string $rate, ?string $nature): ?string
    {
        if ($nature !== null) {
            return self::NATURES[$nature][0] ?? null;
        }
        $number = $rate === null ? null : Decimal::parse($rate);
        if ($number === null || $number->isZero()) {
            return null;
        }

        return isset($this->split[self::decimal($rate)]) ? 'B' : 'S';
    }

    /**
     * A date (xs:date): its calendar day, as KoSIT reads one of UBL - a time zone says nothing of the day the invoice
     * names.
     */
    private function date(?DOMElement $leaf): ?string
    {
        $value = $this->take($leaf);

        return $value !== null && preg_match('/^(\d{4}-\d{2}-\d{2})(?:Z|[+-]\d{2}:\d{2})$/D', $value, $match) === 1 ? $match[1] : $value;
    }

    /**
     * The day and the time of a date and time (xs:dateTime) - for a field without time the day only, a time named as
     * not read.
     *
     * @return array{?string, ?string}
     */
    private function dateTime(?DOMElement $leaf, bool $withTime = true): array
    {
        $value = trim((string) $leaf?->textContent);
        if ($value === '') {
            return [null, null];
        }
        if (! Xerces::dateTime($value) || ! preg_match('/^(\d{4}-\d{2}-\d{2})T(.+)$/D', $value, $match)) {
            $this->skip($leaf, 'no date and time, not read');

            return [null, null];
        }
        $time = $match[2];
        if ($withTime || preg_match('/^00:00:00(\.0+)?(Z|[+-]00:00)?$/', $time)) {
            $this->take($leaf);
        } else {
            $this->skip($leaf, 'the day is the delivery date (BT-72), its time has no field');
        }

        return [$match[1], $withTime ? $time : null];
    }

    /**
     * A decimal number as text without trailing zeros, to compare rates.
     */
    private static function decimal(string $number): string
    {
        return Decimal::parse($number)?->toString() ?? $number;
    }

    /**
     * A price with at least two decimals, as FatturaPA writes them.
     */
    private static function decimals(Decimal $value): string
    {
        [$integer, $fraction] = explode('.', $value->toString() . '.');

        return $integer . '.' . str_pad($fraction, 2, '0');
    }

    private static function amount(Decimal $value): string
    {
        $negative = $value->compare(Decimal::of('0')) < 0;
        $rounded = $value->abs()->round(2);
        [$integer, $fraction] = explode('.', $rounded->toString() . '.');
        $text = $integer . '.' . str_pad($fraction, 2, '0');

        return $negative && ! $rounded->isZero() ? "-$text" : $text;
    }

    /**
     * The array without what is not given (null, '', empty arrays), lists renumbered.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function filled(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::filled($value);
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $result[$key] = $value;
        }

        return array_is_list($data) ? array_values($result) : $result;
    }

    /**
     * The first child element of a name - below the root the elements of FatturaPA have no namespace.
     */
    private static function element(?DOMElement $parent, string $name): ?DOMElement
    {
        if ($parent === null) {
            return null;
        }
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return list<DOMElement>
     */
    private static function elements(?DOMElement $parent, string $name): array
    {
        if ($parent === null) {
            return [];
        }
        $elements = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                $elements[] = $child;
            }
        }

        return $elements;
    }

    /**
     * The element at a path of names below an element.
     */
    private static function leaf(?DOMElement $parent, string ...$names): ?DOMElement
    {
        $element = $parent;
        foreach ($names as $name) {
            $element = self::element($element, $name);
        }

        return $element;
    }

    /**
     * The text of an element, read into the model - null where the element is missing or empty.
     */
    private function take(?DOMElement $element): ?string
    {
        if ($element === null) {
            return null;
        }
        $value = trim($element->textContent);
        if ($value !== '' && ! $this->ofItsKind($element)) {
            return null;
        }
        $this->read[spl_object_id($element)] = $element;

        return $value === '' ? null : $value;
    }

    /**
     * Whether the text of an element is of the kind its type in FatturaPA's schema has - a decimal number, a whole
     * number, a date the model holds (YYYY-MM-DD, a time zone after it) -, by its form, not its facets. One that is not
     * is no value: not read, it is named by unread() and shown with the invoice (the model is what the renderers show
     * of FatturaPA, a value of the wrong kind in it would fail the preview). Written, the invoice is without it: the
     * validator names it where it is required, unread() always.
     */
    private function ofItsKind(DOMElement $element): bool
    {
        $value = trim($element->textContent);
        [$kind, $fits] = match (true) {
            in_array($element->localName, self::DECIMALS, true) => ['decimal number', preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $value) === 1],
            in_array($element->localName, self::INTEGERS, true) => ['whole number', preg_match('/^[+-]?\d+$/D', $value) === 1],
            in_array($element->localName, self::DATES, true) => ['date (YYYY-MM-DD)', Xerces::date($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:Z|[+-]\d{2}:\d{2})?$/D', $value) === 1],
            default => [null, true],
        };
        if (! $fits) {
            $this->skip($element, "no $kind, not read");
        }

        return $fits;
    }

    private function value(?DOMElement $parent, string ...$names): ?string
    {
        return $this->take(self::leaf($parent, ...$names));
    }

    private function attribute(DOMElement $element, string $name): ?string
    {
        $attribute = $element->getAttributeNode($name);
        if (! $attribute instanceof DOMAttr) {
            return null;
        }
        $this->read[spl_object_id($attribute)] = $attribute;
        $value = trim($attribute->value);

        return $value === '' ? null : $value;
    }

    /**
     * Names why the values of a node and below it are not read.
     */
    private function skip(?DOMNode $node, string $why): void
    {
        if ($node !== null) {
            $this->skipped[spl_object_id($node)] = [$node, $why];
        }
    }
}
