# Changelog

All notable changes to this package are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Classes and methods marked `@internal` are not
part of the public API and may change in any release.

## [Unreleased]

## [1.13.0] - 2026-12-22

### Added

- The rules of AgID for Peppol BIS Billing 3.0 in Italy, for UBL: an invoice or credit note whose specification
  identifier begins with one of the two of AgID (`...billing:3.0#compliant#urn:www.agid.gov.it:trns:fattura:3`, a
  Seller in Italy `...billing:3.0#conformant#...`; for a credit note AgID's description of the syntax names
  `...trns:nota_credito:3.0`, which counts as well) is checked as AgID's validation 3.2.1 checks it - with its versions
  of the rules of EN 16931 and of Peppol BIS Billing 3.0, the Italian CIUS (`BR-IT-*`) and the Italian extension for
  FatturaPA (`BR-IT-DE-*`), whichever release of Peppol is in force. Scenario "Peppol BIS Billing 3.0 Italy (UBL
  Invoice, AgID 3.2.1)", profile `PeppolIt`, rule sets `agid-en16931-ubl`, `agid-peppol-ubl`, `agid-cius-ubl` and
  `agid-extension-ubl` ([Peppol in Italy (AgID)](guide/checking.md#peppol-in-italy-agid)).
- Peppol in Italy written: `Profile::PeppolIt` (`PEPPOL-IT`, "Peppol BIS Billing 3.0 Italy (AgID)") writes a UBL
  Invoice or CreditNote with the identifier of AgID - the one of a seller in Italy, where AgID's extension for
  FatturaPA applies, if the seller's country is `IT` -, checked with the rules of AgID; CII and a PDF are refused
  ("... is written in UBL only."). The model has AgID's extension for FatturaPA: `issuingSystem`, `issuerCode`,
  `fatturaPaDocumentType` (in an invoice; AgID's credit note has none), `article73`, `withholdingTaxes[]`
  (`WithholdingTax`) with `totals->withholdingTaxAmount`, `grossTotalAllowances[]`, `grossTotalCharges[]`,
  `mainInvoice`, `vatBreakdown[]->rounding`, of a party `taxRegime`, `permanentEstablishment` and `person` (`Person`),
  the carrier and the transport of `delivery`, the last day of an early payment discount and the first of a late
  payment penalty, `additionalDespatchAdvices[]` of a line; and in UBL the fields of EXTENDED that
  AgID's extension has as well - the date of an order and of a despatch advice, the invoicer, the delivery terms, the
  order of a line, any number of object identifiers of a line ([`MODEL.md`](MODEL.md), letter I). They are read from
  an invoice that names an identifier of AgID; every example of AgID is read completely, written again valid and read
  back the same. `calculate()` calculates the amount of a withholding tax from its taxable amount and rate, and their
  total. Example `examples/create/peppol-italy.php`.
- FatturaPA, the format of the Italian SdI, checked: an ordinary invoice (FPA12, FPR12) or a simplified one (FSM10)
  against the schema of the Agenzia delle Entrate of the release the SdI takes on the day - 1.2.3 until 2027-01-10,
  1.2.4 from 2027-01-11 - or of the one given (`new Validator(fatturaPaRelease: '1.2.4')`); not with the checks of the
  SdI, which need its data. Scenario "FatturaPA 1.2.3 (fattura ordinaria)", no profile, `isEInvoice()` false;
  `isValid()` is the verdict of the schema ([FatturaPA](guide/checking.md#fatturapa)).
- FatturaPA read: `Invoice::fromXml()` and `fromFile()` read an ordinary invoice into the model as far as AgID's
  syntax for Peppol in Italy reaches - its codes as the Agenzia delle Entrate maps them to those of EN 16931, the
  totals calculated and the total and the amounts to pay of the document compared with them, what has no field named
  by `unread()` and shown with the invoice. It can be written as `Profile::PeppolIt` where it has what Peppol and AgID
  ask for beyond FatturaPA - an electronic address of the seller, the units as codes, a quantity in each line and
  more; the validator names what is missing. A value of the wrong kind (a date or number that is none by its form) is
  not read, `unread()` names it. A simplified invoice is not read (`UnsupportedDocument`), of a file with
  several invoices the first ([FatturaPA](guide/reading.md#fatturapa)). Example `examples/read/read-fatturapa.php`.
- A signed file (CAdES, `.p7m` - DER, BER or Base64), as the SdI delivers FatturaPA, is read and checked by the XML
  it carries, FatturaPA or an invoice of EN 16931; its signature is not checked.
- Italian as seventh language: the names of the fields and of the code values (`Labels`, `CodeLists`), the PDF and the
  HTML page (`new PdfRenderer('it')`), with the terms of the Italian VAT law, of FatturaPA and of AgID's Italian
  documentation of Peppol BIS Billing 3.0.
- The fields only UBL has a place for have names in every language: AgID's extension for FatturaPA
  (`Labels::name('IT-1.2.1.8', 'de')` gives "Verkäufer › Steuerregime"; the ids are those of [`MODEL.md`](MODEL.md)).
- Regular expressions are read and optimized as Saxon reads and optimizes them, their classes from Saxon's own tables
  of Unicode - as the rules of AgID need (`\p{IsBasicLatin}`, `\w`). For the rule sets of 1.12.0 nothing changes:
  none of their patterns uses a class that changed, and all give the same results as before.

### Changed

- An invoice in UBL with an identifier of AgID was checked with the rules of Peppol BIS Billing 3.0 of the release in
  force; now with those of AgID. They accept what an Italian invoice has and Peppol refuses - more than one object
  identifier of a line, more than one VAT breakdown of the category "Exempt from VAT", the electronic address schemes
  0202 (certified email) and 0205 (recipient code of the SdI) -, refuse what the Italian CIUS does not allow and, being
  older versions of the rules of Peppol and of CEN, refuse some of what the release in force accepts: the business
  processes `urn:peppol:bis:billing_with_response` and those of France (PEPPOL-EN16931-R007), the electronic address
  scheme 0246 (GEBA, BR-CL-25), the currency XCG (BR-CL-03 to BR-CL-05). A note with the subject code BAR adds no French
  rules to it - AgID's validation has none -, only the option `frenchRules` does. `Profile::Peppol` checks it with the
  rules of Peppol, as before; a CII document with an identifier of AgID is checked with the rules of Peppol as before,
  now with a note.
- An identifier of AgID in the model is replaced by the identifier of the profile written, as the identifier of every
  profile of the package; until now `Profile::Peppol`, `Profile::Core` and the profiles of ZUGFeRD / Factur-X kept it -
  `Profile::Peppol` then checked with the rules of Peppol, which wrote an invoice the Italian CIUS refuses and refused
  one with the recipient code of the SdI -, `Profile::XRechnung`, `Profile::CiusRo`, `Profile::NlCius` and
  `Profile::ExtendedCtcFr` refused it. For Peppol in Italy `Profile::PeppolIt`, which keeps it. The `Generator` with
  the ids of the fields and an identifier of AgID given to `Profile::Peppol` keeps it and checks with the rules of
  AgID, as the validator does without a profile.
- A value at a property its place does not have - a class of the model serves several places: the tax regime is the
  seller's, a buyer has none - is refused when written, with its path (`buyer.taxRegime is no field of buyer - MODEL.md
  lists the properties of each place.`), also in an object copied from another place (`$invoice->payee = clone
  $invoice->seller` with the seller's tax number: set only what the place has); until now it was left out without a
  word. A read invoice has no such value; the renderers show a built invoice without it.
- The renderers show a built invoice that no syntax takes as a whole - values for different syntaxes, a value of a
  document type, profile or place without a field for it, a value of the wrong kind - in the syntax of their preview
  that leaves out the fewest values, without them - at most thirty, with more they fail as before; until now they
  failed, with the message of CII. Writing refuses such a value by its path.
- The renderers show the fields of EXTENDED-CTC-FR in UBL under "Further information" by their names in the language
  ("Seller › Name"), as in CII - until now by their elements of UBL ("Manufacturer Party › Party Legal Entity ›
  Registration Name") -, dates as dates, and leave out the fixed values of their places; another value than the fixed
  one stays, by its elements.
- A further despatch advice of a line in a UBL invoice of EXTENDED-CTC-FR is read into
  `lines[]->additionalDespatchAdvices[]`; until now `unread()` named it, and its line identifier went to the first
  despatch advice. EXTENDED-CTC-FR writes one (Annex A of XP Z12-012), Peppol in Italy any number.

### Fixed

- The renderers listed the invoiced object of a UBL invoice (a document reference with the type code 130) among the
  attachments as well, as an empty row - KoSIT's model has it as a supporting document too; now it is shown once, as
  the object in the head, as in CII.
- Under "Further information" the values that belong to no block and no named group could follow a block and look
  like values of it (an order date of the invoice under the last line, the totals of a UBL invoice under its VAT);
  they now stand first, right below the heading.
- A unit given without its quantity (or another value of an attribute without the value it belongs to) is named by
  the path of its own line - until now by the path of the first line that has such a value
  (`lines.0.unit (BT-130) goes with a value of lines.0.quantity`, where the fourth line lacked the quantity).

## [1.12.0] - 2026-12-13

### Added

- The validator checks the PDF around the XML of a ZUGFeRD / Factur-X invoice: how the XML is embedded and what the
  metadata says about it (BR-HYBRID-03 to -16 of the specification), and the rules of PDF/A-3 that PDFs break in practice
  (BR-HYBRID-02) - fonts that are not embedded, colours without a colour profile, pictures, scripts, forms, annotations,
  embedded files. `Report::pdfWarnings()` has what it found. Whether a PDF is PDF/A-3 still says a PDF validator such as
  veraPDF ([The PDF around the XML](guide/checking.md#the-pdf-around-the-xml)).
- An example: `examples/check/check-the-pdf-around-the-xml.php`.

### Changed

- The report on a PDF may have more `warnings()` than before, those on the PDF itself (source `pdf`); they do not count
  for `isValid()`. Its first note says what was checked of the PDF in other words.

### Fixed

- The invoice of a PDF is found where another embedded file is damaged, and where the embedded files list its name
  without a file but the document is associated with it.

## [1.11.0] - 2026-12-13

### Added

- `Invoice::compareWithPdf()` compares the invoice with the pages of a PDF - the one that carries its XML or one sent
  along with it: whether they show its number, its issue date, its amounts without VAT, of the VAT and with VAT and the
  account to pay to. `differences()` names what is missing, for an account also the ones the pages show instead;
  `matches()` says whether everything is there. A value that cannot be told - on a scan, in the text of a text
  recognition - is unclear, not missing. `Invoice::compareWithOcrText()` does the same with the text of your own OCR
  ([The pages of a PDF](guide/checking.md#the-pages-of-a-pdf)).
- `Invoice::textFromPdf()` gives the text on the pages of any PDF, line by line, the columns of a line divided by a tab,
  the pages by a form feed - also of fonts that Ghostscript converted for PDF/A without a map to Unicode.
- Two examples: `examples/check/compare-pdf-with-xml.php` and `examples/read/read-the-text-of-a-pdf.php`.

### Changed

- The embedded invoice of a PDF is read as well where its stream is compressed or encoded with LZWDecode,
  ASCII85Decode, ASCIIHexDecode or RunLengthDecode ("The PDF uses the filter ..., which cannot be read." before).
- A PDF made to exhaust the memory is refused earlier (`InvalidPdf`): one object with more than a million values, or a
  stream whose filters expand the data again and again.

## [1.10.1] - 2026-12-11

### Fixed

- With OPcache, a check of an invoice could fail in an application that turns warnings into exceptions, as
  frameworks do: the optimizer of OPcache warned while compiling `Validation\Xerces` ("Narrowing occurred during
  type inference", PHP 8.2 to 8.6; since 1.10.0) - at the first check after PHP started and, with the JIT, also at
  later ones. The method it could not follow is split in two, what it does is unchanged.

## [1.10.0] - 2026-12-11

### Added

- ZUGFeRD 2.6.0 / Factur-X 1.10.0 of FeRD and FNFE-MPE, which applies from 2027-01-04: the package carries the
  schemas and rules of this release and of ZUGFeRD 2.5.2 / Factur-X 1.09.2, which applies until then. The validator
  checks ZUGFeRD / Factur-X with the release that applies on the day of the check (in the time zone of PHP), or with
  the one given (`new Validator(facturXRelease: '1.10.0')`); the scenario names it ("ZUGFeRD / Factur-X EXTENDED
  (Factur-X 1.10.0)"). The generator writes ZUGFeRD / Factur-X in the release of the day: a field new in 1.10.0 is
  refused before that day, with the day it applies from ("lines.0.netPriceTypeCode (BT-X-618) is not a part of the
  profile EXTENDED. It is in EXTENDED from Factur-X 1.10.0 on, which applies from 2027-01-04."; `MODEL.md` marks
  these fields `X*`) - also a field whose element the schema of 1.09.2 has already, as the code list of the type of
  an item attribute. An invoice without such a field is written the same before and after that day, with the
  elements Factur-X 1.09.2 requires and 1.10.0 no longer does - the delivery of an invoice, also empty, and in
  EXTENDED the settlement of a line -, so that it meets the schema of both releases, also for a recipient who still
  checks with the older one; only the VAT breakdown of EXTENDED may differ, and where the rules of the two releases
  judge differently, those of the day decide (both under "Changed"). The release can be given instead of the day,
  to try the coming one before it applies: `$invoice->toXml(Profile::Extended, facturXRelease: '1.10.0')`, likewise
  `toPdf()` and `new Generator(..., facturXRelease: '1.10.0')`, write and check an invoice in Factur-X 1.10.0 with
  its fields, `'1.09.2'` in the older release after the day.
- EXTENDED-CTC-FR in CII stays Factur-X 1.09.2, the release the rules of FNFE-MPE come with (1.4.0.04): it is checked
  with the schema EXTENDED of 1.09.2 and written with its fields, on any day and whatever `facturXRelease` asks for -
  until a release of FNFE-MPE names Factur-X 1.10.0.
- The fields new in EXTENDED of Factur-X 1.10.0, in the model: an old and a new price beside the one applied - the
  type of the gross and of the net price of a line (`grossPriceTypeCode`, `netPriceTypeCode`: AAL old, AAK new) and
  up to two more of each (`additionalGrossPrices` of the new class `Model\GrossPrice`, `additionalNetPrices` of
  `Model\NetPrice`) -, prices and amounts including VAT (`grossPriceIncludingVat`, `priceDiscountIncludingVat`,
  `netPriceIncludingVat` of a line, `amountIncludingVat` of an allowance or charge and of a logistics service charge,
  `taxableAmountIncludingVat` of the VAT breakdown), the effective net price of a line (`effectiveNetPrice` with its
  base quantity and unit), more preceding invoices of a line (`additionalPrecedingInvoices`) and the code list of the
  type of an item attribute (`typeCodeList`). The net amount of a line is calculated with the net price it applies,
  the first one without a type - `netPrice` or one of `additionalNetPrices` (BR-FXEXT-CO-32); a gross price without a
  base quantity of its own, of the line and each further one, takes that of the net price of its type, and without a
  unit of its own the unit of that net price where it gives one - not the unit of a price of another type.
- The rendering shows the several prices of a line each by itself: in the price column the net price the line
  applies with the price basis of that price, every other price below the item by its type, in the language of the
  rendering ("Old price 5,500.00 per 100 units", "Gross price (Old price) 6,000.00 per 100 units"), with its own
  base quantity, discounts and charges.
- The EN 16931 code lists v18 (valid from 2026-11-15, from the release package of ZUGFeRD 2.6.0): ICD 0249 to 0251,
  EAS 9960, the 18 Spanish exemption reasons VATEX-ES-*, and the price types of Factur-X 1.10.0
  (`CodeList::PriceType`: AAK new price, AAL old price). The exemption reasons and the price types have names in
  every language of the package, the four new identifier schemes their English names (of ICD and EAS only the
  common codes have names of the package's own). VATEX-ES-N1 names article 14 of the Spanish VAT law in every
  language but English, as the Spanish order of these codes does; the English name of the code lists says article
  15, a definition.

### Changed

- The keys of the rule sets of ZUGFeRD / Factur-X name their release: `facturx-extended-1.09.2` and
  `facturx-extended-1.10.0` instead of `facturx-extended` (`Report::ruleSets()`, `Message::$source`,
  `Report::toArray()`), and so on for each profile; the scenario names the release of the day.
- From 2027-01-04 the rules of Factur-X 1.10.0 judge some documents differently than those of 1.09.2
  (`guide/checking.md` lists it): an element or attribute outside the profile is a warning where it was an error
  (the checks "... is marked as not used in the given context": 11 in MINIMUM, 59 in BASIC WL, 87 in BASIC, 194 in
  EN 16931, 581 in EXTENDED) - an invoice with one is valid, with the warning, and is written -; BR-CO-25 (a due
  date or payment terms for an amount due) is a warning, it was an error in EXTENDED; EXTENDED no longer has
  CII-SR-465 and CII-SR-466 (a person and a department in the contacts of a party); BR-50 and BR-61 refuse a credit
  transfer without an account in every profile, also in EXTENDED, which accepted it; BASIC no longer warns about an
  empty element (PEPPOL-EN16931-R008).
- Written in Factur-X 1.10.0 (from 2027-01-04, or given), the VAT breakdown of EXTENDED has no entry of nothing for a
  category that only a group or information line has, and a given one is left out - the rules of 1.10.0 refuse it
  (BR-FXEXT-Z-01 and the rules of the other categories), those of 1.09.2 asked for it. An invoice written before
  with such an entry fails the rules of 1.10.0: check it with `facturXRelease: '1.09.2'`.
- A list with more items than the profile takes is refused with the number of its own items, as `MODEL.md` counts
  them - beside the first, where single properties are that: "seller.additionalContacts: none in the profile EN16931
  beside the first (seller.contact), 1 given." (was "at most 1 in the profile EN16931, 2 given."),
  "lines.0.additionalNetPrices: at most 2 in the profile EXTENDED beside the first (lines.0.netPrice), 3 given."
  `MODEL.md` gives these lists with the number of items they hold (`additionalGrossPrices[]` 0..2).
- The Romanian names of the gross price and of the net price of a line, now groups of up to three prices: "Preț brut"
  and "Preț unitar" (were "Prețul brut" and "Prețul unitar").
- A French name of a code with a colon has a non-breaking space before it, as the French texts of the rendering: the
  payment means 98 ("Japon : ...") and the Spanish exemption reasons.
- `Model\AllowanceCharge` has the property `amountIncludingVat` as the last parameter of its constructor, after
  `taxTypeCode`; the other classes of the model take their new properties at the end of their constructors as well.

### Fixed

- The XMP metadata of a ZUGFeRD / Factur-X PDF in the profile XRECHNUNG names the version of the XRechnung
  (`fx:Version` 3.0), as the specification asks and the examples of FeRD write it - it named 1.0, the convention of
  the profiles of Factur-X (since 1.0.0).
- The XML schemas measure the length of a value as the schema validator of Java (Xerces) does, in the code units of
  UTF-16, where libxml counts characters: a character beyond the Basic Multilingual Plane (an emoji) counts as two.
  That concerns the unit codes the schemas hold to three characters - in CII D16B the units of weights, lengths and
  volumes, in Factur-X 1.10.0 every unit code of BASIC, EN 16931 and EXTENDED: one of two such characters is a
  schema error, as with the KoSIT validator - an XRechnung in CII with such a unit of weight was valid (since
  1.0.0).
- The discount of the price of a line is calculated from a gross and a net price of the same quantity only: 6,000.00
  per 100 and 500.00 per 10 gave a discount of 5,500.00, written and shown (since 1.0.0); now none is calculated.
  Where only one of the two prices gives a base quantity, they count as the same, as before. A discount of a gross
  price for another quantity than the net price gives no gross price then: in CII the schema refuses the price
  without its amount (`ram:ChargeAmount`), in UBL the second base quantity has no place.
- An empty entry of the further discounts or the charges of the price of a line (an empty `AllowanceCharge`, `[[]]`
  or `[null]` in `fromArray()`) kept the discount or the gross price from being calculated (since 1.0.0): the invoice
  was written without it, or it failed - a discount without its gross price the schema in CII, a gross price without
  its discount the schema in UBL and the rule PEPPOL-EN16931-R046 in XRechnung in CII. It counts for nothing now, as
  it is not written: such an invoice comes out with its discount or gross price.
- `MODEL.md` and the notes of the model say where a person and a department in the contacts of a party are refused
  (XRechnung, ZUGFeRD / Factur-X EN 16931, EXTENDED in Factur-X 1.09.2) and where the rules only warn (EN 16931 on its
  own, Peppol, NLCIUS, EXTENDED-CTC-FR) - they named Peppol alone.

## [1.9.0] - 2026-12-11

### Added

- `Profile::ExtendedCtcFr`, the profile EXTENDED-CTC-FR of the French e-invoicing reform (standard AFNOR XP Z12-012):
  `$invoice->toXml(Profile::ExtendedCtcFr)` writes an invoice or credit note of the profile in CII, with
  `Syntax::UblInvoice` in UBL, checked with the rules of FNFE-MPE for the profile and the French rules BR-FR. In CII
  the profile has the fields of Factur-X EXTENDED that Annex A of the standard (version 1.4) lists - those of the
  column EXTENDED-CTC-FR of the field list of Factur-X that the annex lists as well and some the annex adds, such as
  the dates of the order, contract and despatch references and the exchange rate to the VAT currency -, in UBL the
  places the annex gives
  them: the invoicer and the invoicee, the agents of seller and buyer (`salesAgent`, `buyerAgent`), the payer of a
  direct debit, the seller of a line as the manufacturer of its item, the parent line of a line as a billing
  reference to the invoice itself, the subject code of a line note (`#AAI#text`), more invoiced object identifiers and
  line notes. The total with VAT of a line has no place in UBL yet (the annex: a later version). XML only: a PDF is
  refused. The example
  `examples/create/extended-ctc-fr.php` shows what the reform asks for beyond EN 16931: the framework of invoicing,
  the notes on recovery costs, late payment penalties and early payment discount, the SIREN of the seller, an
  electronic address of the buyer.
- `frenchRules: true` for `toXml()`, `toPdf()` and `Generator`: the invoice written is checked with the French rules
  BR-FR as well, as `new Validator(frenchRules: true)` checks it - for an invoice of the French reform in another
  profile that gives no note with the subject code BAR.
- A UBL invoice that names EXTENDED-CTC-FR is read completely: the places of UBL that only the profile has are read
  from such an invoice. In any other UBL invoice these elements stay in `unread()`, as before - but for a second value
  of a field EN 16931 has once (under Changed).

### Changed

- `Report::profile()` of an invoice of EXTENDED-CTC-FR is `Profile::ExtendedCtcFr` (was `Profile::Extended` in CII,
  `Profile::Core` in UBL). `Validator::validate($xml, Profile::ExtendedCtcFr)` checks a document with another
  identifier with the rules of the profile and a note.
- The specification identifier of EXTENDED-CTC-FR, given to another profile, is replaced by the identifier of that
  profile, like the identifiers of the other profiles of the package. Until 1.8.0 `Profile::XRechnung`,
  `Profile::Peppol`, `Profile::CiusRo` and `Profile::NlCius` refused it; `Profile::Core` kept it in UBL and checked the
  invoice against EN 16931 and the French rules BR-FR; in CII `Profile::Core` and the profiles of ZUGFeRD / Factur-X
  kept it, and the rules of FeRD, which take the identifiers of their profile only, refused the invoice.
- The messages of the writer name EXTENDED-CTC-FR among the profiles that have a field
  (`... It is in EN16931, EXTENDED, XRECHNUNG, PEPPOL and EXTENDED-CTC-FR.`). A value that has a place in UBL in
  EXTENDED-CTC-FR only is refused in another profile as not a part of it
  (`lines.0.vatExemptionReason (BT-X-96) is not a part of the profile CORE. It is in EXTENDED-CTC-FR.`), a second
  invoiced object identifier or line note as one more than the profile allows
  (`lines.0.additionalNotes: at most 1 in the profile CORE, 2 given.`) - until 1.8.0 both were
  "... has no place in UBL.".
- A second value of a field that EN 16931 has once and EXTENDED-CTC-FR repeats in UBL - an invoiced object identifier
  (BT-18), an identifier of the buyer or the payee (BT-46, BT-60), an object identifier or a note of a line (BT-128,
  BT-127) - is read into its list from any UBL invoice (`additionalInvoicedObjects`, `buyer->identifiers`,
  `payee->identifiers`, `additionalObjectIdentifiers` and `additionalNotes` of the line), as from CII; until 1.8.0 it
  stayed in `unread()`. Such an invoice breaks a rule of EN 16931 in UBL (UBL-SR-04, UBL-SR-16, UBL-SR-20, UBL-SR-52,
  UBL-SR-34); written in a profile that has the field once, it is refused
  (`buyer.identifiers: at most 1 in the profile CORE, 2 given.`), where 1.8.0 wrote the first value - with the scheme
  of the second where only the second gave one (under Fixed).
- A UBL invoice of EXTENDED-CTC-FR, read with this version, has its French data in the model: written in a profile
  without them, it is refused with the first value that has no place there
  (`lines.0.vatExemptionReason (BT-X-96) is not a part of the profile CORE. It is in EXTENDED-CTC-FR.`), where 1.8.0
  left the data in `unread()` and wrote the rest; written as EXTENDED-CTC-FR, or as EXTENDED in CII, it keeps them.

### Fixed

- `calculate()` and the writer count only the lines without a subtype or of the subtype `DETAIL` (BT-X-8) towards the
  sum of the line net amounts and the taxable amounts of the VAT breakdown, as the rules of Factur-X EXTENDED and
  EXTENDED-CTC-FR count them (BR-FXEXT-CO-10, BR-FREXT-CO-10): a group line (`GROUP`) sums lines of its own, an
  information line (`INFORMATION`) counts for nothing. Written in EXTENDED, a VAT category only such lines have gets
  an entry of nothing in the VAT breakdown, with the exemption reason of the first of them that gives one, as the
  rules of FeRD ask (BR-FXEXT-S-01 and its siblings of the other categories read every line; for B, Split payment,
  they ask for none and take one); written in EXTENDED-CTC-FR, such an entry is left out, a given one as well (an
  invoice read from EXTENDED), as the rules of FNFE-MPE ask (BR-FREXT-S-01 and its siblings); `calculate()` adds
  none. A given entry without its amounts of a category and rate only such lines have gets amounts of nothing, where
  the calculation is complete. Until 1.8.0 such lines were counted with their amounts - an invoice with a group line
  of an amount whose totals were left to the calculation was refused (BR-FXEXT-CO-10, BR-FXEXT-S08b).
- `calculate()` and the writer count the logistics service charges of EXTENDED (`logisticsServiceCharges`, BG-X-42)
  as charges of the document - in the sum of charges (BT-108), the total without VAT and the VAT breakdown, as the
  rules of FeRD do (BR-FXEXT-CO-12, BR-FXEXT-CO-13, BR-FXEXT-S08b); one without its amount or VAT category is left to
  the validator, which names what it lacks. A further VAT of a line (`additionalTaxes`, EXTENDED) counts with the net
  amount of the line in the entry of its category and rate that the rest of the invoice or the breakdown given has
  (BR-FXEXT-S08b reads a line at each of its VAT), and in an entry of its own where these have none of its category
  (BR-FXEXT-Z-01 and its siblings) - in no new entry of another rate of a category they have, whatever the order of
  the lines; one without a category (EXTENDED has the category of a line tax 0..1) is in no entry. The rules of FeRD
  also count a line or a logistics service charge in an entry where one of its VATs has the category and another the
  rate (BR-FXEXT-S08b); where that makes a difference, they refuse the invoice. Until 1.8.0 both were left out: an
  invoice with them whose totals were left to the calculation was refused where the rules count them, and the VAT
  breakdown and totals of one the rules accepted without them can now differ. A breakdown given that lacks the
  category and rate of a logistics service charge, or the category of a further VAT (in an invoice the rules accept,
  only B, Split payment, for which no rule asks for an entry), gets an entry for it where the calculation is
  complete, as for a line or a charge; where the totals are given too and that entry carries VAT, the validator
  names the difference (BR-CO-14) - 1.8.0 wrote such an invoice as it was read.
- An entry of the VAT breakdown that `calculate()` and the writer make takes the text and the code of its exemption
  reason (BT-120, BT-121) together, from the first of its items that gives one; a VAT of a line or a tax of a
  logistics service charge repeated with the same category and rate gives its reason where the first gives none.
  Until 1.8.0 each came from the first item that gave it: an entry could pair the text of one line with the code of
  another.
- A subject code of a note that does not have the form of the codes of UNTDID 4451 - a capital letter and two
  capital letters or digits (`AAI`, `GS7`) - is refused when an invoice is written in UBL: UBL holds the code in the
  text of the note (`#AAI#text`), and only such a code is read back as a code - until 1.8.0 another became part of
  the text. `GS7` is read back and shown as the code of its note; until 1.8.0 it stayed part of the text. In CII the
  code has an element of its own. In an invoice of EXTENDED-CTC-FR read from UBL, the display shows a code that a
  line note gives in its text (`#AAI#text`) by its name, read as the model reads it; until 1.8.0 it showed the text
  as it is. In every other invoice, and in a built one, such a text stays text.
- MODEL.md names no profile in CII for the type of a third party payment and EXTENDED only for its amount and
  description: the XRechnung extension has them in UBL only. Until 1.8.0 it named XRechnung in CII as well.
- A second value of a field that EN 16931 has once, read from a UBL invoice into `unread()`, keeps its attributes: a
  scheme given to the second value only goes to `unread()` with it. Until 1.8.0 it became the scheme of the first
  value (the legal registration identifiers of seller and buyer, BT-30 and BT-47, the identifier of the delivery
  location, BT-71, and the identifiers of buyer and payee, BT-46 and BT-60, which are read into their lists now).
- The validator is faster on large invoices, with no more memory: below an element with many children - the lines
  of an invoice - the elements of a name are looked up once. The French rules BR-FR in UBL ask every line for an
  element of the invoice - 4,000 lines took 21 s, now 1.8 s.

## [1.8.0] - 2026-12-10

### Added

- NLCIUS, the Dutch specification of EN 16931: the validator checks with the rules of the Nederlandse Peppol
  Autoriteit - SI-UBL 2.0 and its extension G-account in UBL, NLCIUS-CII in CII, each with the rules of EN 16931 in
  the version it applies - a UBL invoice or credit note whose specification identifier begins with the one of NLCIUS
  (with the rules of G-account where it begins with the identifier of G-account) and a CII invoice with one of these
  two identifiers, the identifier read as these rules read it: whitespace around it does not matter. The package has
  the releases 2026-05-21 (in effect since 2026-08-17, with the rules of EN 16931 1.3.16) and 2026-11-27 (in effect
  from 2027-02-22, with 1.3.17) and checks with the one in effect on the day of the check, or with the one given:
  `new Validator(nlciusRelease: '2026-11-27')`. The scenario names the version ("NLCIUS (UBL Invoice, SI-UBL
  2.0.3.14)"). A note with the subject code BAR adds no French rules to an invoice of NLCIUS - the rules of NLCIUS have
  none -, only `frenchRules: true` does, as with RO e-Factura.
- `Profile::NlCius`: `$invoice->toXml(Profile::NlCius)` writes an invoice or credit note of NLCIUS in UBL, with
  `Syntax::Cii` in CII, in the fields of EN 16931, checked with these rules; a PDF and the extension G-account, whose
  fields the model does not have, are refused. `Validator::validate($xml, Profile::NlCius)` checks a UBL document with
  another identifier with the rules of NLCIUS and a note - they refuse it for its identifier (SI-V20-INV-R000) and
  check its rest only if the identifier names NLCIUS -; a CII document with another identifier gets no scenario:
  beyond those of EN 16931, the rules of NLCIUS-CII apply to their two identifiers only. The example
  `examples/create/nlcius.php` shows what NLCIUS asks for beyond EN 16931: the numbers of the Chamber of Commerce (KVK)
  of seller and buyer, a buyer or order reference, the street, city and postcode of a Dutch address, a means of
  payment of the codes 30, 48, 49, 57, 58 or 59.

### Changed

- The specification identifier of NLCIUS, given to another profile, is replaced by the identifier of that profile,
  like the identifiers of the other profiles of the package. Until 1.7.0 `Profile::XRechnung`, `Profile::Peppol` and
  `Profile::CiusRo` refused it; `Profile::Core` kept it in UBL and checked the invoice against EN 16931 alone; in CII
  `Profile::Core` and the profiles of ZUGFeRD / Factur-X kept it, and the rules of FeRD, which take the identifiers of
  their profile only, refused the invoice.
- The documentation: the README is a short overview - what the package does, the formats with their calls, a quick
  start -, the details are on pages of their own in `guide/`: reading, creating, checking and showing an invoice, the
  errors and how it works. The description of the package names RO e-Factura and NLCIUS.

## [1.7.0] - 2026-12-10

### Added

- `Profile::CiusRo`: an invoice or credit note of RO e-Factura, the system of electronic invoices of Romania, written
  in UBL with the identifier of CIUS-RO 1.0.1 (`$invoice->toXml(Profile::CiusRo)`) and checked as the validator of
  the Romanian Ministry of Finance checks it - the rules of CIUS-RO and of EN 16931 in the version of the ministry,
  then the fiscal codes of seller and buyer by their check digits. In the fields of EN 16931; CII and PDF are
  refused, as the ministry publishes no rules for them. `Validator::validate($xml, Profile::CiusRo)` checks a UBL
  document with these rules, one with another identifier with a note. The example `examples/create/ro-efactura.php`
  shows what RO e-Factura asks for beyond EN 16931: the county of an address in Romania, the sector of Bucharest as
  city, fiscal codes whose check digits are right.

### Changed

- The report of an invoice of RO e-Factura names the profile CIUS-RO (`Report::profile()` is `Profile::CiusRo`, was
  `Profile::Core`).
- A message of the generator about a field outside the profile or too many items names the profile written, for
  CIUS-RO "CIUS-RO".
- The specification identifier of CIUS-RO 1.0.1, given to another profile, is replaced by the identifier of that
  profile, like the identifiers of the other profiles of the package - so a read invoice of RO e-Factura can be
  written as XRechnung, Peppol or ZUGFeRD / Factur-X. With `Profile::Core` 1.6.1 kept it and checked the invoice
  against EN 16931 alone; an invoice of RO e-Factura is written with `Profile::CiusRo`.
- The message about a specification identifier a profile does not take (XRechnung, Peppol, CIUS-RO) quotes the
  identifier given whole, where its version differs, and says that without it the generator writes the profile's own.

## [1.6.1] - 2026-12-10

### Fixed

- XML is read as the XML parser of Java reads it, the parser of the KoSIT validator and of the validator of RO
  e-Factura - where libxml reads otherwise, the package read a document those refuse, or refused one they read:
  XML 1.1 with its line ends (NEL, U+2028) and its rules for control characters; a version other than 1.0 and 1.1 is
  refused, as Java does not read it; a name in XML 1.0 is one of XML 1.0 before its fifth edition (U+1F600, for
  example, only in XML 1.1); the rules of namespaces - a prefix not declared, `xml` or `xmlns` bound wrongly, an
  attribute twice in one namespace, in XML 1.0 a prefix declared empty -; Java's limits - a name, the target of a
  processing instruction or the URI of a namespace of more than 1,000 characters, more than 10,000 attributes and
  namespace declarations on one element -; an encoding whose name Java does not know. Such a document is an
  `InvalidXml` when read and `NOT_WELL_FORMED` when checked. As before, a DOCTYPE is refused and elements nest at most
  257 levels deep; a character reference to a control character below U+0020 (`&#x1;`), which XML 1.1 allows, is not
  read.
- The schemas judge values as Xerces does, the schema validator of the official tools, where libxml judges otherwise:
  anyURI (libxml refused `http://x:1a/` and accepted `http://`), date, time and dateTime (a year as far as a Java int
  goes), an `xsi:type` with whitespace around its name, and the locations of `xsi:schemaLocation` and
  `xsi:noNamespaceSchemaLocation`, which libxml does not check.
- A processing instruction whose target has a colon is refused (`NOT_WELL_FORMED`), as by the KoSIT validator, whose
  Saxon refuses it when it builds the tree - except for RO e-Factura, whose validator reads it.
- RO e-Factura: the identifiers of seller and buyer are checked in the file read again as the validator of the
  ministry reads it for that check - without every XML declaration on one line, so that one over two lines names the
  encoding; where that validator cannot read the file so, it checks no identifier, the package checks those of the
  file as read before. A file that is no well-formed XML in any reading is rejected with `ENCODING` where the
  validator of the ministry meets that first: a file that is not UTF-8, a byte order mark, UTF-16.

## [1.6.0] - 2026-12-09

### Added

- The rules of RO e-Factura, the national system of electronic invoices of Romania: a UBL invoice whose specification
  identifier begins with the one of CIUS-RO (`urn:cen.eu:en16931:2017#compliant#urn:efactura.mfinante.ro:`) is
  checked with the rules of the national specification CIUS-RO and of EN 16931 in the version of the Romanian Ministry
  of Finance (release 1.0.9) - before, against EN 16931 alone, with a note -, as the validator of the ministry
  (ROeFacturaValidator 1.3.0) checks it: the file is read as UTF-8 text, whatever its XML declaration names - also one
  that is no well-formed XML as declared, such as a declaration of UTF-16 without a byte order mark -, and one it
  cannot read so is rejected with the new code `Message::ENCODING`; the rules apply as ph-schematron, the Schematron
  processor of that validator, applies them: every rule to every element its context names, as ph-schematron reads
  the context, on the document without comments; every finding is an error, also a warning of the rules of EN 16931;
  a check that cannot be evaluated is left out and the others go on; only when the rules find nothing, the
  identifiers of seller and buyer are checked - the fiscal code of a company (CUI), the personal numeric code (CNP),
  the tax number of a foreigner (NIF) -, in an implementation of the package (code `ERRIdentif`). A note with the
  subject code BAR adds no French rules to such an invoice, as the validator of the ministry has none; only
  `new Validator(frenchRules: true)` does. The scenario is "CIUS-RO (UBL Invoice, RO e-Factura 1.0.9)" or "CIUS-RO
  (UBL CreditNote, RO e-Factura 1.0.9)", the rule sets `ro16931-ubl` and `ro-identifiers` (`Report::ruleSets()`,
  `Message::$source`). The ministry publishes no rules for CII: a CII invoice of RO e-Factura is checked against
  EN 16931 with a note, as before. Proven against Saxon and against the validator of the ministry, which applies its
  rules to every file: for each of the 917 UBL documents of the tests the package gives its answer.
- Romanian (`ro`) as sixth language: the names of every field (`Labels::name('BT-1', 'ro')` gives "Numărul
  facturii") and of the code values - every code named in French, countries, currencies and languages from Unicode
  CLDR -, and the rendering in Romanian (`new HtmlRenderer('ro')`, `new PdfRenderer('ro')`,
  `$invoice->toPdf($profile, 'ro')`) with Romanian numbers and dates: 1.234,50, 19 %, 15.11.2024, and a unit in the
  form of its number ("1 bucată", "3 bucăți", "20 de bucăți"). The terms are those of the Codul fiscal for what an
  invoice must state (document type 389 "Factură (autofactură)", AE "Taxare inversă"), of the banks for the SEPA
  direct debit and of the rules of CIUS-RO and the application of ANAF for every other field and code.

### Fixed

- Dutch: the column head of the unit price is "Prijs", as invoices print it; "Eenheidsprijs" was wider than its column
  and ran up to the head of the quantity.
- A further value of a cash discount or late payment term of ZUGFeRD EXTENDED, such as its reference date, begins with
  a small letter in the brackets of the term ("reference date 30 Jun 2026") in English, French, Dutch and Croatian;
  German keeps the capital of its nouns.

## [1.5.0] - 2026-12-09

### Added

- Croatian (`hr`) as fifth language: the names of every field (`Labels::name('BT-1', 'hr')` gives "Broj računa") and
  of the code values - every code named in French, countries, currencies and languages from Unicode CLDR -, and the
  rendering in Croatian (`new HtmlRenderer('hr')`, `new PdfRenderer('hr')`, `$invoice->toPdf($profile, 'hr')`) with
  Croatian numbers and dates: 1.234,50, 19 %, 15. 11. 2024. The terms are those of the Croatian specification of
  EN 16931 (Specifikacija osnovne uporabe eRačuna s proširenjima), of the Porezna uprava and of the banks.

### Changed

- The names of fields and codes in German, English and French follow one rule, as those in Dutch and Croatian: the
  words of the tax law for what an invoice must state, the words of the banks for the SEPA direct debit, and the
  national guide to EN 16931 for every other field and code - in German XRechnung (KoSIT) and the technical appendix
  of ZUGFeRD, in English the names of EN 16931-1 and of Factur-X, in French those of Factur-X and of the standard
  XP Z12-012. Many names change, among them German "Ausstellungsdatum", "Steuersatz", "Kontaktstelle",
  "Abrechnungsdatum der Umsatzsteuer", "Fälliger Betrag" and the VAT category AE "Steuerschuldnerschaft des
  Leistungsempfängers"; English "Invoice issue date", "VAT point date", "Payment due date", "Remittance information",
  "Supporting document", "Deliver to"; French "Montant HT", "Courriel", "Référence unique de mandat (RUM)", document
  type 389 "Facture (autofacturation)". `Labels::name()` and `CodeLists::name()` return the new names; identifiers and
  codes stay as they are.
- The names of the document types 82, 204 and 420 carry no explanation in brackets any more: the rendering showed it
  as a mark below the heading.
- The address scheme 0246 (ICD and EAS) has its proper name in every language: "German Electronic Business Address
  (GEBA)".
- The exemption reasons VATEX-EU-F, -I and -J are named in German, French, Dutch and Croatian by the mention the
  margin scheme requires on an invoice, the scheme their descriptions name: "Gebrauchtgegenstände/Sonderregelung",
  "Régime particulier - Biens d’occasion", "Bijzondere regeling - gebruikte goederen", "Posebni postupak
  oporezivanja marže - rabljena dobra" and so on. Their English names, which speak of an intra-Community acquisition,
  stay as the code list has them. Dutch VATEX-EU-D reads as the Belastingdienst writes it: "Bijzondere regeling
  reisbureaus".
- The rendering uses the same terms, with the short forms invoices print where the space is narrow (French "P.U. HT",
  "Montant HT"), and:
  - marks a document the customer issues (self-billing) below its heading in every language ("Self-billing",
    "Autofacturation"), also where the name of its code does not say it; the buyer's item number is then the
    customer's ("Buyer's item no.", "Kunden-Art.-Nr.") instead of "your";
  - shows a late payment penalty, written into the payment terms like the cash discount of an XRechnung (`#VERZUG#`),
    with the payment terms, its amount as a penalty ("Verzugszuschlag", "pénalité"), no longer as a payment discount;
  - joins a label and its value with the colon of the language: French puts a no-break space before it and before a
    semicolon, and writes the apostrophe ’;
  - calls the row of the delivery party "Deliver to" ("Lieferanschrift", "Livré à") and its values under further
    information "Delivery";
  - says on a booking aid (MINIMUM, BASIC WL) that it is no valid e-invoice in Germany;
  - leaves out a reason of exemption that only repeats the name of the VAT category ("O: Nicht steuerbar").
- The rendering writes a unit after a number in the form that number takes in the language, by the plural rules and
  the unit forms of Unicode CLDR: "1 Stunde", "3 Stunden", "20 pieces", "1,5 heure", "1 stuk" and "3 stuks", Croatian
  "21 komad", "3 komada", "5 komada"; in German and Croatian in the case of its sentence ("innerhalb von 2 Monaten",
  "u roku od 1 mjeseca", "za 21 bocu"). Units CLDR does not name have forms of the package ("20 Flaschen",
  "4 cartons"). `CodeLists::name()` keeps giving the name of a unit in the singular; the names of a few units change
  with the forms: French "kilovarheure (kvarh)" in one word, Dutch "stukweek", "meterweek" and "vierkantemeterweek".

### Fixed

- The name of an attribute of an element that two fields share follows its own field: the scheme of the seller's tax
  number (BT-32-0) was named as that of the VAT identifier, the currency of the VAT total in accounting currency
  (BT-111-0) as that of the VAT total - ten attributes in all.
- VATEX-FR-AE is the French reverse charge (2 of article 283 of the CGI), not an exemption (German, Dutch).
- A cash discount or a late payment penalty of ZUGFeRD EXTENDED is rendered with the parts it has - each of them is
  optional: a penalty without a period or without a percentage and a discount without a percentage read as a sentence
  in every language ("Verzug: 5 %", "Escompte pour paiement sous 14 jours"), no longer as "Verzug: 5 % nach" with
  nothing after it or "d’escompte pour paiement sous 14 jours". Their further values, such as the reference date,
  stand without the name of the term ("Bezugsdatum" instead of "Skonto › Bezugsdatum").

## [1.4.0] - 2026-12-08

### Added

- Dutch (`nl`) as fourth language: the names of every field (`Labels::name('BT-1', 'nl')` gives "Factuurnummer") and
  of the code values - the same codes as in French, countries, currencies and languages from Unicode CLDR -, and the
  rendering in Dutch (`new HtmlRenderer('nl')`, `new PdfRenderer('nl')`, `$invoice->toPdf($profile, 'nl')`) with
  Dutch numbers and dates: 1.234,50, 19%, 15-11-2024. The terms are those of the Dutch usage guide of EN 16931, of
  the Belastingdienst and of the banks. `Labels::LANGUAGES` lists the languages of the package.

## [1.3.0] - 2026-12-08

### Added

- Two releases of Peppol BIS Billing 3.0: the validator checks a document of Peppol with the rules of the release in
  force on the day of the check, as the Peppol network does - release 3.0.21 until 2027-02-21, release 3.1.0 from
  2027-02-22, the day in the time zone of PHP -, or with the release given: `new Validator(peppolRelease: '3.1.0')`
  checks against the coming release before it is mandatory. Until 2027-02-21 a check by date finds what 1.2.3 finds,
  apart from one warning in CII (see Fixed). Writing an invoice of Peppol checks it with the release in force as well.
- Release 3.1.0 of the rules of Peppol BIS Billing 3.0 (published 2026-11-23, mandatory from 2027-02-22). In UBL,
  elements that EN 16931 has exactly once - the parties, their legal entities, addresses and electronic addresses,
  the specification identifier, the type code, the currency and more - have to be there exactly once wherever their
  group is (PEPPOL-EN16931-R141 to R276, errors). A GLN (scheme 0088) has thirteen digits
  (PEPPOL-COMMON-R040) and a Belgian enterprise number (0208) begins with 0 or 1 (R043); new warnings check Belgian
  (R062) and Luxembourg VAT identifiers (R058), the Luxembourg register number of a legal person (0240, R059) and, in
  UBL between Slovak parties, the reference of a corrected invoice and the addresses (SK-R-001 to SK-R-007); the
  Dutch identifiers (PEPPOL-COMMON-R054 to R057) and the external document location between German parties
  (DE-R-T02) are errors instead of warnings; the invoice type code 389 passes PEPPOL-EN16931-P0100 - P0112 still
  allows it between German parties only; the fourth segment of a Greek invoice number is no longer checked
  (GR-R-001-5), and the standard Swedish VAT rates are required between Swedish parties only (SE-R-006). In UBL the
  country of a party comes from its first VAT identifier. In CII the rules read the VAT identifiers with the scheme
  `VA`, as CII writes them - the country of the Seller comes from them, and the Norwegian and Swedish rules on them
  apply -, the rules of the identifier schemes leave the global identifiers of the place delivered to and of an item
  alone, between Danish parties the legal registration identifier of the Buyer has to have the scheme 0184 (CVR
  number, DK-R-017), and DK-R-003 is an error as in UBL. In all 744 unit tests and examples of the release in UBL, 360
  in CII and in every document of the tests the package's rules of the release find what the official rules find -
  those of release 3.0.21 do the same in all 707 and 351 of their release and in every document of the tests.
- A document of Peppol BIS Billing 3.0 is checked against the rules of EN 16931 in the version its release brings
  with it, compiled from the release's own files (European Union Public Licence 1.2; releases and files in
  `resources/peppol-en16931/SOURCE.md`): with release 3.0.21 release 1.3.16 of CEN as CEN publishes it, with release
  3.1.0 release 1.3.17 with the corrections of OpenPeppol. Every other document keeps release 1.3.16 as the KoSIT
  validator applies it. With release 3.1.0 the rules of the VAT categories IGIC and IPSI are named BR-IG and BR-IP
  instead of BR-AF and BR-AG (as before, in CII a rate of 0 % for IGIC is refused, in UBL it is accepted); new rules
  check that a party has at most one legal entity and that a financial institution branch and a payee account have
  exactly one identifier (UBL-SR-57 to UBL-SR-59), that an invoice has at most one payment card account, payment
  mandate and mandate reference (CII-SR-495 to CII-SR-497) and that an attachment has its MIME code and file name
  (CII-DT-105, CII-DT-106); the code lists and the other rules are those of 1.3.17. The Greek prefix EL of a VAT
  identifier is refused (BR-CO-09) while the rules of Peppol require it for a Greek Seller (GR-R-003) - as with the
  official rules of the release, an invoice of a Greek Seller with a VAT identifier fails one of the two.

### Changed

- The scenarios of Peppol BIS Billing 3.0 name their release ("Peppol BIS Billing 3.0 (UBL Invoice, release
  3.0.21)"), and so do the keys of their rule sets in `Report::ruleSets()`, `Message::$source` and
  `Report::toArray()`: `peppol-en16931-ubl-3.0.21` and `peppol-ubl-3.0.21` for release 3.0.21,
  `peppol-en16931-ubl-3.1.0` and `peppol-ubl-3.1.0` for release 3.1.0, in CII the same with `cii` - before
  `en16931-ubl` and `peppol-ubl`.
- With release 3.0.21 the messages of the rules of EN 16931 for a document of Peppol BIS Billing 3.0 give the test
  (`Message::$test`) as the files of the release write it: in five checks (BR-31 in UBL; BR-CO-12, BR-CO-14, BR-CO-15
  and CII-DT-015 in CII) without the spaces at its start or end that it has in the KoSIT validator.
- Tested on PHP 8.6 as well: all tests and the comparison with the official validators pass without any message of
  PHP, and the check of the package on GitHub covers PHP 8.6.

### Fixed

- A document of Peppol BIS Billing 3.0 in CII: CII-SR-282, a warning, checks as in release 3.0.21 of Peppol whether
  the tax representative of the Seller has an identifier - before, with the rules of EN 16931 of the KoSIT
  validator, whether there is a tax representative of the Buyer. CEN defines the test of the rule twice; its own
  files, which release 3.0.21 of Peppol brings, have the second, the KoSIT validator the first, which stays for every
  other document.

## [1.2.3] - 2026-10-30

### Changed

- The rules of Peppol BIS Billing 3.0 follow its release 3.0.21 (mandatory since 2026-08-17, with the hotfix of
  2026-10-28): a specification identifier with a version appended (`...billing:3.0::2.1`) is an error
  (PEPPOL-EN16931-R004); the business process is `urn:fdc:peppol.eu:2017:poacc:billing:01:1.0`, the new
  `urn:peppol:bis:billing_with_response` or, in UBL, one of the two temporary processes of France - other numbers of
  the form `billing:NN:1.0` are no longer accepted (R007, P0100, P0101); the Danish rules PEPPOL-COMMON-R052, R053,
  DK-R-003 and DK-R-017 are errors instead of warnings; new warnings check Dutch identifiers (PEPPOL-COMMON-R054 to
  R057) and, between German parties, that an external document is given as an absolute URL (DE-R-T02); the invoice
  type code 389 is allowed only between German parties, 384 also between Slovak ones (P0112); the codes of the
  electronic address schemes and of the currencies are those of the release - an empty scheme is no longer accepted.
  Between German parties codes are compared without surrounding blanks, the e-mail address of the Seller's contact
  may hold any character but needs exactly one @, no blank and a dot in its domain, and a cash discount (`#SKONTO#`)
  has to be a line of its own. In all 707 unit tests and examples of the release in UBL, 351 in CII and in every
  document of the tests the package's rules find what the official rules find; the rules of EN 16931 they are
  applied with are the same as those the release brings (1.3.16 of CEN).
- An invoice whose specification identifier (BT-24) begins with the one of Peppol BIS Billing 3.0 is checked as
  Peppol BIS Billing 3.0 - before, only the exact identifier was, any other went to EN 16931 alone with a note. The
  rules of Peppol judge the rest of the identifier as the Peppol network does (PEPPOL-EN16931-R004): a specification
  of Peppol (`...billing:3.0#compliant#...`) is accepted, a version appended (`...billing:3.0::2.1`) is an error and
  no longer a way past the rules of Peppol. An identifier with whitespace around it still matches no rules, and a
  given profile still decides instead (`Profile::Core` for EN 16931 alone).

## [1.2.2] - 2026-10-27

### Fixed

- A date of UBL with a time zone (`2026-10-15+02:00`, `2026-10-15Z`; xsd:date allows it) is read as its calendar
  day, as KoSIT reads it. It was kept as text, named in `unread()` and missing in `summary()`.

## [1.2.1] - 2026-10-25

### Changed

- The names of countries, currencies and languages come from Unicode CLDR 49.0.0 (was 48.2.2). Three English
  country names change: HM "Heard Island & McDonald Islands", SH "St. Helena, Ascension & Tristan da Cunha", TF
  "French Southern and Antarctic Lands".

## [1.2.0] - 2026-10-13

### Added

- The rules of the French e-invoicing reform (standard AFNOR XP Z12-012), published by FNFE-MPE (release 1.4.0.04):
  the French rules BR-FR for UBL and CII, checked after the rules of the profile for an invoice that declares the
  reform - a note with the subject code BAR, the profile EXTENDED-CTC-FR - and for every invoice with
  `new Validator(frenchRules: true)`. The scenario names them ("EN16931 (UBL Invoice) + French rules BR-FR (FNFE-MPE
  1.4.0.04)"), `Report::ruleSets()` lists `france-ubl` or `france-cii`. Proven against Saxon like the other rule sets;
  the examples of FNFE-MPE pass.

### Changed

- An invoice of the profile EXTENDED-CTC-FR is checked with the rules of FNFE-MPE for that profile (scenario
  "EXTENDED-CTC-FR (UBL Invoice)", "... (CII)") in place of those of EN 16931 or ZUGFeRD / Factur-X EXTENDED, which
  rejected the examples of FNFE-MPE; the note that it was checked only in part is gone.
- The generator writes ZUGFeRD / Factur-X EN 16931 only when it also passes the scenario EN16931 (CII) of the KoSIT
  validator - the CII schema D16B and the rules of CEN -, with which a recipient may check the XML on its own;
  otherwise `InvalidInvoice`, its report noting why. A second preceding invoice reference (BG-3) is therefore refused
  in EN 16931 as in XRechnung (`precedingInvoices: at most 1 in the profile EN16931, 2 given.`): the schema of FeRD
  holds any number, D16B one.

## [1.1.2] - 2026-10-13

### Fixed

- A CII invoice as XML of its own with the plain EN 16931 identifier (`urn:cen.eu:en16931:2017`) is checked as
  EN 16931, like the KoSIT validator's scenario "EN16931 (CII)": `Profile::Core`, the rules of CEN, the schema of
  CII D16B. It was checked with the narrower rules of ZUGFeRD / Factur-X EN 16931, which rejected, for example, the
  VAT category B (split payment) that EN 16931 allows. Factur-X is the PDF with its XML: the XML of a ZUGFeRD /
  Factur-X PDF keeps the rules of FeRD, as does `Profile::En16931` given to the validator. With whitespace around the
  identifier such an XML matches no scenario (`NO_SCENARIO`), as in UBL and in the KoSIT validator.

## [1.1.1] - 2026-10-01

### Changed

- A written ZUGFeRD / Factur-X PDF names this package with its version as creator and producer (document
  information and XMP, e.g. "DealerWeb E-Invoice 1.1.1"), also where the given PDF names another program - the
  package writes the final file. The rendered reading PDF names it as creator, too.

## [1.1.0] - 2026-09-27

### Added

- `Invoice::xmlFromPdf()`: the XML a ZUGFeRD / Factur-X PDF carries, byte for byte as the sender embedded it - the
  original of an invoice received as PDF, to store next to it.

## [1.0.0] - 2026-09-27

First public release.

### Added

- One class for the invoice, `Invoice`: every field of EN 16931, of the XRechnung extension and of ZUGFeRD / Factur-X
  EXTENDED as a property with a readable name, the parts of the invoice as classes in `Model` - as objects or as
  arrays with the same names (`fromArray()`, `toArray()`), with constants for the common codes. `MODEL.md` lists every
  name with its field and its profiles in CII and in UBL.
- Reading of EN 16931 invoices and credit notes - XRechnung 1.2 to 3.0 (including extension and CVD), ZUGFeRD 2.0,
  ZUGFeRD / Factur-X MINIMUM to EXTENDED and EXTENDED-CTC-FR, Peppol BIS - as XML in UBL and UN/CEFACT CII or from a
  ZUGFeRD / Factur-X PDF (`Invoice::fromFile()`, `fromXml()`, `fromPdf()`): every example of FeRD and KoSIT is read
  completely and written back with the same content. What a document holds and the model has no place for is named
  instead of dropped (`Invoice::unread()`). A value is the same in both syntaxes (the VAT point date code of EN 16931,
  the subject code of a note as a property of its own).
- Credit notes and self-billing recognized (`Invoice::isCreditNote()`, `isSelfBilled()`), the key facts for capturing
  an invoice as a document (`Invoice::summary()`) and the declared specification with standard, profile and version
  (`Specification`).
- The supporting documents (BG-24, `Model\Attachment`): the attached file decoded (`content()`), a safe file name and
  saving that never overwrites a file (`saveTo()`), a file attached by its path (`Attachment::fromFile()`); addresses
  of external documents are passed on, never opened.
- Names of all business terms and of every ZUGFeRD / Factur-X EXTENDED element in German, English and French - the
  package's own, the chain of the properties of the model that lead to a field (`Labels`); a rendered invoice leaves
  out what its block already says.
- The 31 EN 16931 code lists with the names of their codes in German, English and French (`CodeLists`).
- Rendering as PDF (dompdf) or HTML page in German, English and French (`PdfRenderer`, `HtmlRenderer`): a read invoice
  as delivered, with every value beyond EN 16931 at its place, one built or changed as the model holds it. Its base is
  the official KoSIT mapping, compiled from its XSLT stylesheets and executed in PHP: for 227 test invoices the output
  is identical to the one of the original stylesheets. Two deliberate deviations: an impossible date is reported
  instead of stopping the run, and indicators written as `1`/`0` count like `true`/`false`.
- Validation with the verdict of the official tools (`Validator`, `Report`, `Profile`): the XML schemas and the
  Schematron rules of EN 16931 (CEN), XRechnung (KoSIT) and the ZUGFeRD / Factur-X profiles MINIMUM to EXTENDED
  (FeRD), chosen by the specification identifier or given as profile and applied like the KoSIT validator does
  (scenarios, message levels, rules only after a valid schema). The official Schematron stylesheets are compiled from
  Saxon's execution plan and executed in PHP: for 2,802 documents every finding equals Saxon's, every schema verdict
  Xerces' and every report the one of the KoSIT validator 1.6.3. The time grows linearly with the lines of an invoice.
  Peppol BIS Billing 3.0 in UBL and CII (also as `Profile::Peppol`) is checked against EN 16931 and the rules of
  Peppol - the package's own implementation with the rule identifiers, flags and verdicts of the official rules of
  OpenPeppol (`resources/peppol/SOURCE.md`): in every unit test and example of release 3.0.20 and in every document of
  the tests both find the same. Of a ZUGFeRD / Factur-X PDF the XML it carries is checked (`validatePdf()`, and
  `validate()` and `validateFile()`, which see that it is a PDF).
- Writing (`Invoice::toXml()`): CII of ZUGFeRD / Factur-X MINIMUM to EXTENDED, XRechnung and Peppol BIS Billing 3.0, UBL
  invoices and credit notes of EN 16931, XRechnung with its extension (sub lines, third party payments) and Peppol BIS
  Billing 3.0 - in the order of the schema with what the specification fixes, checked by the validator before it is
  returned (`InvalidInvoice`). Totals and the VAT breakdown are calculated where they are not given
  (`Invoice::calculate()`), and a message names the path of a value that has no place and the profiles that have it. EN
  16931 itself is written in either syntax, whether named `Profile::En16931` or `Profile::Core`; a credit note code
  gives a UBL CreditNote. What UBL requires beyond EN 16931 is added (tax scheme, currency of every amount, `NA` where
  UBL asks for a value EN 16931 has none for). Every CII example of FeRD and KoSIT read and written again is the same
  document; every CII example of EN 16931 content written as UBL, and every UBL example written as CII, has the same
  content, and a valid one stays valid. `Profile::identifier()` gives the specification identifier of a profile.
- ZUGFeRD / Factur-X PDF (`Invoice::toPdf()`): the XML embedded in a PDF/A-3 as the specification asks - in a PDF of
  your own, the invoice as your system prints it, which is written anew as PDF/A asks of the file, or, without one,
  in the invoice rendered by the package (PDF/A-3u).
  Checked with veraPDF and Mustang for every profile and the PDFs of the FeRD examples. `InvalidPdf` for a PDF that
  cannot take the invoice (damaged, encrypted, signed).
- Writing by the ids of the Factur-X field list and without the validator (`Generation\Generator`).
- Runnable examples (`examples/`): a script for every format - XRechnung in CII, UBL and with its extension,
  ZUGFeRD / Factur-X MINIMUM to EXTENDED as XML and in your own PDF, EN 16931 in UBL, credit notes, Peppol BIS - and
  for reading, checking, converting, showing, attachments, names and errors, with example files of every format.

[Unreleased]: https://github.com/dealerweb/einvoice/compare/v1.13.0...HEAD
[1.13.0]: https://github.com/dealerweb/einvoice/compare/v1.12.0...v1.13.0
[1.12.0]: https://github.com/dealerweb/einvoice/compare/v1.11.0...v1.12.0
[1.11.0]: https://github.com/dealerweb/einvoice/compare/v1.10.1...v1.11.0
[1.10.1]: https://github.com/dealerweb/einvoice/compare/v1.10.0...v1.10.1
[1.10.0]: https://github.com/dealerweb/einvoice/compare/v1.9.0...v1.10.0
[1.9.0]: https://github.com/dealerweb/einvoice/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/dealerweb/einvoice/compare/v1.7.0...v1.8.0
[1.7.0]: https://github.com/dealerweb/einvoice/compare/v1.6.1...v1.7.0
[1.6.1]: https://github.com/dealerweb/einvoice/compare/v1.6.0...v1.6.1
[1.6.0]: https://github.com/dealerweb/einvoice/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/dealerweb/einvoice/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/dealerweb/einvoice/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/dealerweb/einvoice/compare/v1.2.3...v1.3.0
[1.2.3]: https://github.com/dealerweb/einvoice/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/dealerweb/einvoice/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/dealerweb/einvoice/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/dealerweb/einvoice/compare/v1.1.2...v1.2.0
[1.1.2]: https://github.com/dealerweb/einvoice/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/dealerweb/einvoice/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/dealerweb/einvoice/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/dealerweb/einvoice/releases/tag/v1.0.0
