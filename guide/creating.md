# Creating an invoice

[dealerweb/einvoice](../README.md) · [Reading](reading.md) · **Creating** · [Checking](checking.md) ·
[Showing](showing.md) · [Errors](errors.md) · [How it works](how-it-works.md)

The invoice is built once, with the names of the model, and written in the format its recipient needs - each format
has a script of its own in [`examples/create/`](../examples/create/) (NLCIUS in CII: the call in `nlcius.php`).

## Formats

| Format | Call |
|---|---|
| XRechnung - the format of German public buyers (their Leitweg-ID in `buyerReference`) | `$invoice->toXml(Profile::XRechnung)` |
| XRechnung in UBL | `$invoice->toXml(Profile::XRechnung, Syntax::UblInvoice)` |
| ZUGFeRD / Factur-X PDF from your own PDF - the invoice as your system prints it, with the XML embedded | `$invoice->toPdf(Profile::En16931, pdf: $yourPdf)` |
| ZUGFeRD / Factur-X PDF without a PDF of your own - the package renders the invoice (`de`, `en`, `fr`, `nl`, `hr` or `ro`) | `$invoice->toPdf(Profile::En16931, 'de')` |
| ZUGFeRD / Factur-X as XML alone | `$invoice->toXml(Profile::En16931)` |
| ZUGFeRD / Factur-X EXTENDED - more fields (profile X in [`MODEL.md`](../MODEL.md)) | `Profile::Extended` in the three calls above |
| ZUGFeRD / Factur-X BASIC - fewer fields (profile B in [`MODEL.md`](../MODEL.md)) | `Profile::Basic` in the three calls above |
| XRechnung in a PDF (the ZUGFeRD / Factur-X profile XRECHNUNG) | `$invoice->toPdf(Profile::XRechnung, pdf: $yourPdf)` |
| EN 16931 without a national specification, in UBL (in CII it is ZUGFeRD / Factur-X EN 16931) | `$invoice->toXml(Profile::Core)` |
| Peppol BIS Billing 3.0 in UBL - with electronic addresses of Peppol ([example](../examples/create/peppol-ubl.php)) | `$invoice->toXml(Profile::Peppol)` |
| Peppol BIS Billing 3.0 in CII | `$invoice->toXml(Profile::Peppol, Syntax::Cii)` |
| Peppol BIS Billing 3.0 in Italy, in UBL - with AgID's extension for FatturaPA: the document type, the tax regime, withholding taxes ([example](../examples/create/peppol-italy.php)) | `$invoice->toXml(Profile::PeppolIt)` |
| RO e-Factura of Romania (CIUS-RO), in UBL only - with the county of a Romanian address and the fiscal codes of seller and buyer ([example](../examples/create/ro-efactura.php)) | `$invoice->toXml(Profile::CiusRo)` |
| NLCIUS of the Netherlands in UBL (SI-UBL 2.0) - with the numbers of the Chamber of Commerce (KVK) of seller and buyer ([example](../examples/create/nlcius.php)) | `$invoice->toXml(Profile::NlCius)` |
| NLCIUS of the Netherlands in CII (NLCIUS-CII) | `$invoice->toXml(Profile::NlCius, Syntax::Cii)` |
| EXTENDED-CTC-FR of the French e-invoicing reform in CII - with the framework of invoicing, the SIREN of the seller and the notes the reform asks for ([example](../examples/create/extended-ctc-fr.php)) | `$invoice->toXml(Profile::ExtendedCtcFr)` |
| EXTENDED-CTC-FR in UBL | `$invoice->toXml(Profile::ExtendedCtcFr, Syntax::UblInvoice)` |
| Another profile for the French reform (EN 16931, ZUGFeRD / Factur-X), checked with the French rules BR-FR as well - as an invoice with a note of the subject code BAR is anyway | `$invoice->toXml(Profile::Core, frenchRules: true)` |

Each call writes only what its profile holds: nothing is left out silently, a value the profile has no place for stops
it with the path of the value and the profiles that have it
(`seller.contact.name (BT-41) is not a part of the profile BASIC. It is in EN16931, EXTENDED, XRECHNUNG, PEPPOL and EXTENDED-CTC-FR.`).
And each call checks the invoice by the official rules of its profile and throws `InvalidInvoice` instead of returning
an invalid document ([Errors](errors.md)). A credit note is the same invoice with a credit note type code
(`InvoiceTypeCode::CREDIT_NOTE`, 381), written in UBL as UBL CreditNote. MINIMUM and BASIC WL (`Profile::Minimum`,
`Profile::BasicWl`) hold no invoice lines: booking aids, which in Germany count as no e-invoice since 2025 (FeRD).

## Building the invoice

```php
use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Attachment;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Model\Line;
use Dealerweb\EInvoice\Model\PaymentMeans;
use Dealerweb\EInvoice\Model\PaymentMeansCode;
use Dealerweb\EInvoice\Model\UnitCode;
use Dealerweb\EInvoice\Model\VatCategoryCode;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Syntax;

$invoice = new Invoice();
$invoice->number = 'R-2026-0001';
$invoice->typeCode = '380';                        // or InvoiceTypeCode::COMMERCIAL_INVOICE
$invoice->issueDate = '2026-09-26';                // or a DateTimeInterface
$invoice->currency = 'EUR';
$invoice->businessProcess = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';
$invoice->buyerReference = '04011000-12345-34';    // the Leitweg-ID of a German public buyer
$invoice->paymentTerms = 'Payable within 14 days.';
$invoice->seller->name = 'Muster GmbH';
$invoice->seller->vatId = 'DE123456789';
$invoice->seller->electronicAddress = new Identifier('invoice@muster.example', 'EM');
$invoice->seller->address->line1 = 'Hauptstrasse 1';
$invoice->seller->address->postcode = '08523';
$invoice->seller->address->city = 'Plauen';
$invoice->seller->address->country = 'DE';
$invoice->seller->contact->name = 'Max Muster';
$invoice->seller->contact->phone = '+49 3741 123456';
$invoice->seller->contact->email = 'max@muster.example';
$invoice->buyer->name = 'Stadt Beispielhausen';
$invoice->buyer->electronicAddress = new Identifier('inbox@beispielhausen.example', 'EM');
$invoice->buyer->address->postcode = '12345';
$invoice->buyer->address->city = 'Beispielhausen';
$invoice->buyer->address->country = 'DE';
$invoice->paymentMeans[] = new PaymentMeans(typeCode: PaymentMeansCode::SEPA_CREDIT_TRANSFER, accountId: 'DE02120300000000202051');
$invoice->lines[] = new Line(id: '1', name: 'Screw set', quantity: 2, unit: UnitCode::PIECE, netPrice: '50.00',
    vatCategory: VatCategoryCode::STANDARD_RATE, vatRate: 19);
$invoice->attachments[] = Attachment::fromFile('Aufmass.pdf');   // a supporting document: name, type, content

$xml = $invoice->toXml(Profile::XRechnung);        // CII; the totals and the VAT breakdown are calculated
$xml = $invoice->toXml(Profile::XRechnung, Syntax::UblInvoice);   // the same invoice in UBL
$pdf = $invoice->toPdf(Profile::En16931, pdf: file_get_contents('R-2026-0001.pdf'));   // your PDF, the XML in it
$pdf = $invoice->toPdf(Profile::En16931, 'de');    // without a PDF of your own: rendered in German, the XML in it

// Peppol takes electronic addresses with a scheme of Peppol - no e-mail address (EM):
$invoice->seller->electronicAddress = new Identifier('DE123456789', '9930');        // the German VAT identifier
$invoice->buyer->electronicAddress = new Identifier('04011000-12345-34', '0204');   // the Leitweg-ID
$xml = $invoice->toXml(Profile::Peppol);           // Peppol BIS Billing 3.0 in UBL

$invoice = Invoice::fromArray([                    // the same as array, with the same names
    'number' => 'R-2026-0001',
    'purchaseOrder' => 'PO-4711',                  // an object with one main value may be given as that value
    'seller' => ['name' => 'Muster GmbH', 'address' => ['city' => 'Plauen', 'country' => 'DE']],
    'lines' => [['id' => '1', 'name' => 'Screw set', 'quantity' => 2, 'unit' => 'H87', 'netPrice' => '50.00']],
    // ...
]);
```

- **Values** are plain: amounts, quantities and percentages as string or number (`'19.00'`, `19` - a text with a
  point and without thousands separators, `'1,5'` is refused), dates as `YYYY-MM-DD` or `DateTimeInterface` (a date
  with time and zone, `2026-09-01T14:30+02:00`, where EXTENDED allows one), yes/no as bool, codes and other texts as
  strings (a whole number given to `fromArray()` is its digits: `'id' => 1`) - classes of constants name the common
  codes (`InvoiceTypeCode`, `VatCategoryCode`, `PaymentMeansCode`, `UnitCode`, `ElectronicAddressScheme`,
  `TextSubjectCode`, `AllowanceReasonCode`, `ChargeReasonCode`, `VatExemptionReasonCode`).
- **Objects and lists:** every object is there from the start (`$invoice->delivery->shipTo->address`), every list
  starts empty. An identifier with its scheme is an `Identifier` (a GlobalID in CII), a reference to another document a
  `DocumentReference` (`$invoice->purchaseOrder->number`, in EXTENDED with its date), a supporting document an
  `Attachment` - `Attachment::fromFile()` takes name, type and content from a file (and the name as its reference,
  which EN 16931 asks for).
- **Once in EN 16931, repeated in EXTENDED:** the property holds the first, a list `additional...` the others - the
  contacts of a party (`contact`, `additionalContacts`), the payment terms (`dueDate`, `paymentTerms` and the others of
  the invoice, then `additionalPaymentTerms`), accounting references, tenders, invoiced objects, and the notes, price
  discounts, VAT and object identifiers of a line. A contact names a person (`name`) or a department (`department`),
  not both: in CII the rules of XRechnung and of ZUGFeRD / Factur-X EN 16931 refuse the two together (CII-SR-465,
  CII-SR-466), those of EXTENDED - also where two contacts give them - in Factur-X 1.09.2 (until 2027-01-03, or
  given; 1.10.0 has no such rule for EXTENDED); those of EN 16931 on its own, Peppol, NLCIUS and EXTENDED-CTC-FR
  warn. UBL writes a department as the name. A list says how many it may hold beside the first:
  `seller.additionalContacts: none in the profile EN16931 beside the first (seller.contact), 1 given.`
- **Calculated** where not given: the amount of an allowance or charge from its percentage, the net amount of a line,
  the price discount of a line from its gross and net price (or the gross price from the discount) where both are for
  the same quantity and of the same type - where only one of them gives a base quantity, they count as the same -
  and the price has no further discount or charge and no percentage or base amount of its discount, the VAT breakdown
  per category and rate, the totals and the amount due (`$invoice->calculate()`; `toXml()` and `toPdf()` do it with a
  copy - the invoice stays as built). Given values stay, the validator checks them. Decimals are exact, amounts
  rounded to two decimals half away from zero. Only the lines without a subtype or of the subtype `DETAIL` (BT-X-8)
  count: a group line sums lines of its own, an information line counts for nothing. Written in EXTENDED in Factur-X
  1.09.2 (until 2027-01-03, or given), a VAT category only such lines have gets an entry of nothing in the VAT
  breakdown, as its rules ask (for B, Split payment, they ask for none and take one); written in EXTENDED in Factur-X
  1.10.0 (from 2027-01-04, or given) and in EXTENDED-CTC-FR, such an entry is left out, a given one as well, as their
  rules ask; `calculate()` adds none. A given entry without amounts of a category and rate only such lines have gets
  amounts of nothing where the calculation is complete (in EXTENDED in 1.10.0 and in EXTENDED-CTC-FR one of a category
  nothing that counts has is left out). In EXTENDED the logistics service charges count as charges of the document (one
  without its amount or VAT category is left to the validator); a further VAT of a line (`additionalTaxes`) counts
  with the net amount of the line in the entry of its category and rate that the rest of the invoice or the breakdown
  given has, and in one of its own where these have none of its category - one without a category in none. The rules
  of FeRD also count a line or a logistics service charge in an entry where one of its VATs has the category and
  another the rate; where that makes a difference, they refuse the invoice (BR-FXEXT-S08b). A VAT breakdown given
  gets the entries of what counts that it lacks where the invoice has lines and the calculation is complete - for a
  further VAT only as said. An entry calculated takes the text and the code of its exemption reason together, from
  the first of its items that gives one. With the several prices of a line of Factur-X 1.10.0 the net amount follows
  from the price applied, the first net price without a type - `netPrice` or, where that is an old or a new price
  (`netPriceTypeCode` AAL, AAK), the first of `additionalNetPrices` without one; the gross price of the line
  (`grossPrice`) without a base quantity of its own takes that of the net price of its type.

## What some formats ask for

Beyond EN 16931 (which rules check them, and how: [Checking an invoice](checking.md)):

- **Peppol BIS Billing 3.0:** seller and buyer name an electronic address (PEPPOL-EN16931-R020, R010) with a scheme
  of Peppol (EAS), no e-mail address - the German VAT identifier (`9930`) or the Leitweg-ID (`0204`), for example -,
  and the invoice names a buyer reference or an order reference (R003), between German parties the buyer reference
  (DE-R-015).
- **Peppol in Italy:** `Profile::PeppolIt` writes the specification identifier of AgID - the one of a seller in Italy
  (`...billing:3.0#conformant#urn:www.agid.gov.it:trns:fattura:3`, AgID's extension for FatturaPA applies) where the
  seller's country is `IT`, else `...billing:3.0#compliant#...`, unless the invoice names an identifier of AgID (one
  that begins with one of them, or with `...trns:nota_credito:3.0` for `...trns:fattura:3`) - and checks the invoice
  with the rules of AgID. The Italian CIUS asks beyond Peppol: texts and references in Basic Latin, amounts with two
  decimals, quantities and prices with two to eight, the address of a party in Italy with its province, among others
  ([Peppol in Italy](checking.md#peppol-in-italy-agid)); a party in Italy names its tax code (codice fiscale, scheme
  `0210`), the issue date of a despatch advice reference is asked for (BR-IT-DE-016), the line of a despatch advice
  of a line is `NA` (BR-IT-DE-040, written where none is given). The
  extension for FatturaPA has properties of its own ([`MODEL.md`](../MODEL.md), the letter I in the column UBL): the
  system that issued the invoice (`issuingSystem`), the document type of FatturaPA (`fatturaPaDocumentType`, TD01 an
  invoice; a credit note has none), the tax regime of the seller (`seller->taxRegime`), at most two
  withholding taxes (`withholdingTaxes[]`: the amount of each from its taxable amount and rate and their total are
  calculated; AgID's examples give the total as paid amount, `totals->paidAmount`, as the buyer pays it to the tax
  office), the third party that issues the invoice for the seller (`issuerCode`, `invoicer`), the carrier and the
  transport (`delivery->carrier`, `delivery->grossWeight` ...), the permanent establishment of a party in Italy, any
  number of object identifiers and despatch advices of a line, among others. A main invoice (`mainInvoice`) needs the
  document itself or where it is found (BR-IT-360) and a preceding invoice beside it (BR-55). AgID's validation warns
  of every extension of UBL and of several elements of the extension (UBL-CR-*); the invoice stays valid.
- **RO e-Factura:** an address in Romania names its county (ISO 3166-2:RO, `RO-CJ` for Cluj; in Bucharest `RO-B` and
  the sector as city, `SECTOR1` to `SECTOR6`), a delivery address - also one abroad - its street, city and
  subdivision, and an invoice in another currency than RON names RON as VAT currency with the VAT amount in it
  (`vatCurrency`, `totals->vatAmountInVatCurrency`). Seller and buyer are identified by a Romanian code whose check
  digits are right - the fiscal code of a company (CUI), a personal numeric code (CNP) or the tax number of a
  foreigner (NIF) - as VAT identifier (`RO` and the CUI) or legal registration identifier: a buyer abroad with its
  foreign VAT identifier alone is refused.
- **NLCIUS** asks most of a seller in the Netherlands: its number of the Chamber of Commerce (KVK, scheme `0106`) or
  its organisation identification number (OIN, `0190`) as legal registration identifier, a buyer reference or an
  order reference, a means of payment where an amount is due - of the codes 30, 48, 49, 57, 58 and 59 -, the street,
  postcode and city of its address and of the address of a buyer or tax representative in the Netherlands, the type
  380, 381, 384 or 389; a buyer in the Netherlands names its KVK or OIN as well. NLCIUS-CII reads three of these
  otherwise, as its official stylesheet does: it checks the number of the seller only where the seller names a legal
  organisation (BR-NL-1), every buyer names its number, also one abroad (BR-NL-10), and every invoice has one of these
  types, whatever the country of its seller (BR-NL-7).
- **The French e-invoicing reform** asks, among others, for an invoice number of at most 35 characters (BR-FR-01),
  the notes on the recovery costs, the late payment penalties and the early payment discount or its absence (subject
  codes `PMT`, `PMD` and `AAB`, BR-FR-05), a framework of invoicing as business process (BT-23: `B1` goods, `S1`
  services, `M1` both ..., BR-FR-08), the SIREN of the seller as legal registration identifier (scheme `0002`,
  BR-FR-10) and an electronic address of the buyer (BR-FR-12). EXTENDED-CTC-FR has the fields of Factur-X EXTENDED
  that Annex A of the standard XP Z12-012 lists (profile F in [`MODEL.md`](../MODEL.md)), in UBL at the places the
  annex gives them; the total with VAT of a line has none in UBL yet.

## Checked and added

- **Checked:** the invoice written is checked by the validator in its profile - one that does not meet it is not
  returned (`InvalidInvoice`, see [Errors](errors.md)); ZUGFeRD / Factur-X, Peppol BIS Billing 3.0 and NLCIUS with
  the rules of the release of the day or, for ZUGFeRD / Factur-X, of the one given - written in that release as well:
  a field new in Factur-X 1.10.0 is refused in 1.09.2, with the day it applies from (`lines.0.netPriceTypeCode
  (BT-X-618) is not a part of the profile EXTENDED. It is in EXTENDED from Factur-X 1.10.0 on, which applies from
  2027-01-04.`; [`MODEL.md`](../MODEL.md) marks these fields `X*`) -, CIUS-RO as the validator of the Romanian
  Ministry of Finance checks it, EXTENDED-CTC-FR - and an invoice of another profile given `frenchRules: true` -
  with the French rules BR-FR ([Checking an invoice](checking.md)); in CII EXTENDED-CTC-FR is Factur-X 1.09.2 on
  any day, the release its rules come with. ZUGFeRD / Factur-X EN 16931 has to pass as well the scenario EN16931
  (CII) of the KoSIT validator - the CII schema D16B and the rules of CEN -, with which a recipient may check its
  XML on its own; the report of a refusal there says so.
  Before that, an unknown property, a value of the wrong kind (a number that is no decimal, an item of a list that is
  no object of its class - also in a list filled by assignment), a field outside the profile, more items than the
  profile allows, a field the syntax has no place for (the sub lines of the XRechnung extension in CII, the
  extensions of ZUGFeRD / Factur-X in UBL), two values for one element (the reason code of an allowance or charge and
  the code of a tax other than VAT, BT-105 and BT-177, which CII and UBL hold in one element) stop it with the path of
  the value
  (`seller.roleCode (BT-X-543) is not a part of the profile XRECHNUNG. It is in EXTENDED.`,
  `lines.0.typeCode has no place in UBL.`,
  `lines.0: array is no Line - give an object of the model, or build the invoice with fromArray().`).
  [`MODEL.md`](../MODEL.md) lists for each property its profiles in CII and in UBL.
- **A release of ZUGFeRD / Factur-X given:** to try the coming release and its fields before it applies, give it -
  `$invoice->toXml(Profile::Extended, facturXRelease: '1.10.0')` writes and checks the invoice in Factur-X 1.10.0
  whatever the day, as `toPdf()` and `new Generator(..., facturXRelease: '1.10.0')` do; `'1.09.2'` writes the
  older release after the day. EXTENDED-CTC-FR stays in the release its rules come with.
- **Warnings do not stop it:** a warning of the rules leaves the invoice valid - `Validator` lists them
  (`warnings()`). Without any delivery information (the delivery date BT-72, a ship-to party) the delivery element
  stays empty: the schemas of CII D16B and of Factur-X 1.09.2 require it, and it is written with Factur-X 1.10.0 as
  well, whose schema no longer does - the invoice meets the schema of both releases, also for a recipient who
  still checks with the older one. The rules of ZUGFeRD / Factur-X EN 16931 and EXTENDED warn about an empty
  element (PEPPOL-EN16931-R008; those of BASIC in Factur-X 1.09.2 only, 1.10.0 has no such rule for it), those of
  NLCIUS-CII as well (empty-element-check) - `$invoice->delivery->date` avoids it.
- **Added when written:** the specification identifier (BT-24) of the profile unless the invoice gives one (the
  extension of XRechnung, an identifier of AgID for Peppol in Italy; the identifier of another profile of the package,
  as a read invoice has it, is replaced, an identifier of AgID as well),
  the business process of Peppol (`urn:fdc:peppol.eu:2017:poacc:billing:01:1.0`) unless given, what the specification
  fixes (the indicator of allowances and charges, the scheme `VA` or `FC` of a tax registration, the tax type `VAT`,
  the date format `102`, the currency of the VAT total), the empty containers the schema requires - for ZUGFeRD /
  Factur-X those of both releases - and the order of the schema. An identifier with a scheme becomes a GlobalID, an
  account number that is no IBAN a ProprietaryID. In UBL: the tax scheme `VAT` (`FC` for the tax number), the
  currency of every amount, the document type code `130` of an invoiced object, the order reference `NA` beside a
  sales order reference and the card network `NA` - which UBL requires and EN 16931 has no field for -, in
  EXTENDED-CTC-FR the order line `NA` beside a line of a sales order, the specification identifier of the XRechnung
  extension for an XRechnung with content of the extension (sub lines, third party payments).
- **UBL in its own way:** the subject code of a note is written as `#AAI#text` - in the form of the codes of UNTDID
  4451, a capital letter and two capital letters or digits (`AAI`, `GS7`); another would be read back as part of the
  text and is refused; a credit note has its due date in its payment means (UBL 2.1 CreditNote has no due date of its
  own) and its project reference as a document reference of type `50`; the department of a contact becomes its name
  where no person is named (a department next to a person has no place); the gross price shares the base quantity of
  the net price (a different one has no place). In EXTENDED-CTC-FR, as Annex A of XP Z12-012 places them: the subject
  code of a line note as `#AAI#text`, the seller of a line as the manufacturer of its item, the parent line of a line
  as a billing reference to the invoice itself, the VAT point date code of a line in the period of the line - which
  then needs its start or end date (BR-CO-20); what EXTENDED repeats and UBL has once (a second contact, further
  payment terms) has no place.

## Profiles and syntaxes

The second argument of `toXml()` chooses the syntax, where a profile has both:

| Profile | CII | UBL |
|---|---|---|
| `Minimum`, `BasicWl`, `Basic`, `En16931`, `Extended` | ZUGFeRD / Factur-X, the schema of FeRD for the profile in the release of the day or the one given | `En16931` only: EN 16931 in UBL |
| `XRechnung` | the CII schema D16B of the KoSIT validator (unless `syntax` is given) | UBL 2.1, with the extension (sub lines, third party payments) |
| `Core` | EN 16931 in CII, as `En16931` | UBL 2.1 (unless `syntax` is given) |
| `Peppol` | the CII schema D16B of the KoSIT validator (if `syntax` is given) | UBL 2.1 (unless `syntax` is given) |
| `CiusRo` | none: the rules of RO e-Factura are published for UBL only | UBL 2.1, the fields of EN 16931 |
| `NlCius` | the CII schema D16B of the KoSIT validator (if `syntax` is given) | UBL 2.1 (unless `syntax` is given), the fields of EN 16931 |
| `PeppolIt` | none: the rules of AgID are published for UBL only | UBL 2.1, the fields of Peppol and of AgID's extension for FatturaPA |
| `ExtendedCtcFr` | the schema of FeRD for EXTENDED of Factur-X 1.09.2, the fields of EXTENDED-CTC-FR (unless `syntax` is given) | UBL 2.1, the places of Annex A of XP Z12-012 (if `syntax` is given) |

EN 16931 itself is the same invoice in both syntaxes: `En16931` is the name of its profile in ZUGFeRD / Factur-X,
`Core` the name the validator gives the rules of CEN alone - either writes it, in the syntax given. In UBL a credit
note (type code 381 and the other credit note codes of EN 16931) is a UBL CreditNote, any other invoice a UBL
Invoice - `Syntax::UblInvoice` and `Syntax::UblCreditNote` both mean UBL. `toPdf()` writes CII, the syntax of a
ZUGFeRD / Factur-X PDF.

## The ZUGFeRD / Factur-X PDF

`toPdf()` writes the PDF of the invoice with its XML embedded, a PDF/A-3. The PDF is yours - the invoice as your
system prints it, given with `pdf:` -, or, where you have none, the invoice rendered by the package in the language
given (the layout of `PdfRenderer`, see [Showing an invoice](showing.md)):

- The XML is embedded as the specification asks (Factur-X 1.10.0 / ZUGFeRD 2.6.0, chapter 6): as `factur-x.xml`
  (`xrechnung.xml` in the profile XRechnung), associated with the document as `Alternative` (`Data` for MINIMUM and
  BASIC WL, whose XML holds less than the PDF shows), with the XMP metadata of PDF/A-3 and the extension schema of
  Factur-X (version 1.0, in the profile XRechnung the version of the XRechnung, 3.0). An invoice file the PDF carries
  already is replaced, other attachments stay.
- The PDF is written anew in one revision and gets what PDF/A asks of the file: the binary comment after the header,
  an output intent with an sRGB profile, the resources of each page in its own dictionary, the document information in
  agreement with the XMP metadata, a file identifier. What PDF/A asks of the content - fonts embedded, no JavaScript,
  transparency only with its colour space - your own PDF has to meet: the package does not turn a PDF into PDF/A, which
  takes a program such as Ghostscript. `(new Validator())->validatePdf($written)->pdfWarnings()` names what it broke
  ([The PDF around the XML](checking.md#the-pdf-around-the-xml)). It keeps the conformance level it declares
  (PDF/A-3b otherwise). The rendered invoice is PDF/A-3u as long as its text stays within the characters of the font
  DejaVu Sans (Latin, Greek, Cyrillic): Chinese, Japanese or Korean characters and emoji it cannot show, and the PDF
  then misses PDF/A.
- What your PDF shows and what the XML says come from two places of your system. `$invoice->compareWithPdf($pdf)`
  says whether the pages show the number, the date, the amounts and the account of the invoice
  ([The pages of a PDF](checking.md#the-pages-of-a-pdf)).
- Encrypted and signed PDFs are refused - writing the invoice into a signed PDF would break the signature. Peppol BIS
  Billing 3.0, NLCIUS and EXTENDED-CTC-FR are XML only, RO e-Factura is UBL.

Checked with veraPDF (PDF/A) and Mustang (PDF/A and the embedded invoice): the invoice of every profile in every
language and the 65 PDFs of the examples of ZUGFeRD 2.6.0 with their XML written into them pass both.

## By the ids of the fields

The Factur-X field list, in UBL the business terms of EN 16931 and the XRechnung extension: an invoice is written by
the ids of its fields with `Generation\Generator`, which also writes without the validator.

```php
use Dealerweb\EInvoice\Generation\Generator;
use Dealerweb\EInvoice\Profile;

$xml = (new Generator(Profile::XRechnung))->xml([
    'BT-1' => 'R-2026-0001',                   // keys: the ids of the Factur-X field list
    'BT-2' => '2026-09-26',                    // dates as YYYY-MM-DD, YYYYMMDD or DateTimeInterface
    'BT-3' => '380',
    'BT-5' => 'EUR',
    'BT-10' => '04011000-12345-34',
    'BT-20' => 'Payable within 14 days.',
    'BT-23' => 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0',
    'BG-4' => [                                // seller
        'BT-27' => 'Muster GmbH',
        'BT-31' => 'DE123456789',              // its scheme VA is set by the generator
        'BT-34' => ['value' => 'invoice@muster.example', 'BT-34-1' => 'EM'],   // a value with an attribute
        'BG-5' => ['BT-35' => 'Hauptstrasse 1', 'BT-37' => 'Plauen', 'BT-38' => '08523', 'BT-40' => 'DE'],
        'BG-6' => ['BT-41' => 'Max Muster', 'BT-42' => '+49 3741 123456', 'BT-43' => 'max@muster.example'],
    ],
    'BG-7' => [                                // buyer
        'BT-44' => 'Stadt Beispielhausen',
        'BT-49' => ['value' => 'inbox@beispielhausen.example', 'BT-49-1' => 'EM'],
        'BG-8' => ['BT-50' => 'Rathausplatz 1', 'BT-52' => 'Beispielhausen', 'BT-53' => '12345', 'BT-55' => 'DE'],
    ],
    'BG-16' => ['BT-81' => '58', 'BG-17' => ['BT-84' => 'DE02120300000000202051']],
    'BG-22' => ['BT-106' => '100.00', 'BT-109' => '100.00', 'BT-110' => '19.00', 'BT-112' => '119.00', 'BT-115' => '119.00'],
    'BG-23' => [['BT-116' => '100.00', 'BT-117' => '19.00', 'BT-118' => 'S', 'BT-119' => '19']],
    'BG-25' => [                               // one array per line
        ['BT-126' => '1', 'BT-129' => '2', 'BT-130' => 'H87', 'BT-131' => '100.00',
            'BG-29' => ['BT-146' => '50.00'], 'BG-30' => ['BT-151' => 'S', 'BT-152' => '19'], 'BG-31' => ['BT-153' => 'Screw set']],
    ],
]);

$xml = (new Generator(Profile::Extended, validate: false))->xml($invoice);   // the model, without the validator
$pdf = (new Generator(Profile::En16931))->pdf($xml, null, 'de');              // a PDF of XML written before
```

- **Fields** are the ids of the Factur-X field list, whose names `Labels::name()` gives: the business terms and groups
  of EN 16931, the extensions of Factur-X (`BT-X-...`, `BG-X-...`), the attributes of an element (its id with `-1` for
  the scheme or MIME code, `-2` for the scheme version or file name) and, to group several instances, the ids of
  elements without a business term of their own (`BT-17-00`: one additional document). A group may be left out where
  the field says it all (`BT-27` at the top is the seller's name); the invoicing period `BG-14` may stand at the top or
  in the delivery information `BG-13`, as EN 16931-1 has it. A list gives several instances: invoice lines, VAT
  breakdowns, credit transfer accounts (each account gets payment means of its own).
- **Values** are written as given: amounts and quantities as strings (`'19.00'`, with a point and without thousands
  separators), a bool for an indicator, an int as it is, a float with at most ten decimals. `null` and `''` are no
  value. Nothing is calculated: the totals and the VAT breakdown are given.

## Proven

Every CII example of FeRD and KoSIT read and written again is the same document; every example, UBL or CII, written
as CII has the same content; the valid ones stay valid, except seven EXTENDED examples whose totals rely on EXTENDED
content (sub invoice lines, logistics charges). Every UBL example of KoSIT and Mustang read and written again as UBL
is the same model, and a valid one stays valid. Every CII example of EN 16931 content written as UBL, and every UBL
example written as CII, gives the semantic model of KoSIT of the original, and a valid one stays valid in the other
syntax - except what the other syntax has no place for, which stops the generator with a message: in UBL a department
next to the person of a contact, a second buyer identifier, the VAT exemption reason of a line; in CII the sub lines
of the XRechnung extension, the type of a third party payment, a second preceding invoice in XRechnung and in
EN 16931 (the CII schema D16B, with which the KoSIT validator checks both, holds one). A small invoice takes about
1 ms, 20 ms with the validator; the second check of ZUGFeRD / Factur-X EN 16931 adds about half of that.
