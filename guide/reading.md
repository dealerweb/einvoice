# Reading an invoice

[dealerweb/einvoice](../README.md) · **Reading** · [Creating](creating.md) · [Checking](checking.md) ·
[Showing](showing.md) · [Errors](errors.md) · [How it works](how-it-works.md)

An invoice is read from XML - XRechnung, ZUGFeRD / Factur-X, Peppol BIS, RO e-Factura, NLCIUS or any other EN 16931
invoice, in UBL or CII, and FatturaPA ([below](#fatturapa)) - or from a ZUGFeRD / Factur-X PDF, into one model: the
class `Invoice`, every field under a readable name ([`MODEL.md`](../MODEL.md)).

```php
use Dealerweb\EInvoice\Invoice;

$invoice = Invoice::fromFile('invoice.xml');      // XML or ZUGFeRD / Factur-X PDF - the file tells which
$invoice = Invoice::fromXml($xml);                // from a string (a PDF given here is read as a PDF)
$invoice = Invoice::fromPdf($pdf);                // from the content of a ZUGFeRD / Factur-X PDF
$xml = Invoice::xmlFromPdf($pdf);                 // the XML such a PDF carries, byte for byte as embedded
$text = Invoice::textFromPdf($pdf);               // the text on the pages of a PDF - of any PDF

$invoice->number;                                 // BT-1: "R-2026-0001" - MODEL.md names every property
$invoice->issueDate;                              // "2026-09-26"
$invoice->buyer->address->city;                   // objects are always there - no check for null
foreach ($invoice->lines as $line) {
    $line->name;                                  // "Screw set"
    $line->quantity;                              // "2"
    $line->netAmount;                             // "100.00"
}
$invoice->isCreditNote();                         // a credit note code (381, 396, ...) or a UBL CreditNote
$invoice->isSelfBilled();                         // issued by the buyer (self-billing, "Gutschrift" in German tax law)
$invoice->unread();                               // what the document holds and the model has no place for, by its path
$invoice->toArray();                              // everything given, with the names of the model (also JSON)

foreach ($invoice->attachments as $attachment) {  // BG-24 supporting documents
    $attachment->filename;                        // as delivered, e.g. "Aufmass.pdf"
    $attachment->content();                       // the file - null where it only names an address (never opened)
    $attachment->saveTo('/tmp');                  // writes it under safeFilename() and never overwrites a file
}

$summary = $invoice->summary();                   // the key facts for capturing it as a document
$summary->dueDate;                                // the earliest due date (cash discount, instalments)
$summary->subject;                                // the first line, its description where the name is an article number
$summary->toArray();                              // nested arrays, e.g. for JSON
```

- **Complete:** every field of EN 16931, of the XRechnung extension, of ZUGFeRD / Factur-X EXTENDED and of AgID's
  extension for FatturaPA (Peppol in Italy, read from an invoice that names an identifier of AgID) has its property
  ([`MODEL.md`](../MODEL.md)). What a document holds beyond them - an element outside the syntax, a second
  value of a field the model has once, an indicator that is none (`yes` for true or false) - is named by `unread()`
  instead of being dropped; what carries no information is left out (the currency of an amount that is the invoice
  currency, the provenance of a code). Every example of FeRD and KoSIT, CII or UBL, is read completely and written
  back with the same content (two CII examples whose issue date is none aside).
- **As delivered:** amounts, quantities and percentages are the decimal text of the document, never float; a date is
  `YYYY-MM-DD` (with time and zone where EXTENDED has one); yes/no is a bool; a file is its base64 text
  (`$attachment->base64`, `content()` decodes it). A value is the same in both syntaxes: the VAT point date code is
  the one of EN 16931 (UNTDID 2005: 3, 35, 432 - CII writes and reads its own list, 5, 29, 72), the subject code of a
  note a property of its own (UBL writes "#AAI#text").
- **From a PDF:** a ZUGFeRD / Factur-X PDF carries the invoice as an embedded XML file - `factur-x.xml`,
  `zugferd-invoice.xml` or `xrechnung.xml`. That file is the invoice and is read; the pages show it to a person.
  `Invoice::xmlFromPdf()` gives the file itself, byte for byte as the sender embedded it - the original to store.
- **Signed:** a signed file (CAdES, `.p7m` - DER, BER or Base64), as the SdI delivers FatturaPA, is read by the XML
  it carries; its signature is not checked.
- **The text of a PDF:** `Invoice::textFromPdf()` gives the text on the pages of any PDF, with an invoice in it or
  not - to search it, or to capture one that came without XML: the lines as a reader sees them, the columns of a line
  divided by a tab, the pages by a form feed. Reading an invoice does not need it. The picture of a scanned page has no
  text, unless a text recognition (OCR) wrote it behind the picture; a character the PDF does not name reads as U+FFFD.
  Whether the pages show what the invoice says: [The pages of a PDF](checking.md#the-pages-of-a-pdf).
- **Reading does not validate:** an invoice is read as far as its elements can be mapped; missing mandatory fields do
  not stop the reading - check it with `Validator` where that matters ([Checking an invoice](checking.md)).

What reading throws: [Errors](errors.md). Scripts that read every example file, a ZUGFeRD / Factur-X PDF and the
attachments of an invoice: [`examples/read/`](../examples/read/), [`examples/attachments/`](../examples/attachments/).

## FatturaPA

FatturaPA is the format of the Sistema di Interscambio (SdI) of the Agenzia delle Entrate: every invoice between
companies in Italy and to consumers goes through the SdI in it. It is no syntax of EN 16931. An ordinary invoice (FPA12,
FPR12) is read into the model as far as AgID's syntax for Peppol BIS in Italy reaches: each value to the field that
syntax gives it - one of EN 16931 or of AgID's extension for FatturaPA, whose fields are those of FatturaPA. So it is
shown like any other invoice and can be written as Peppol in Italy (`$invoice->toXml(Profile::PeppolIt)`) where it has
what Peppol and AgID ask for beyond FatturaPA - an electronic address of the seller, the units as codes of UN/ECE
Recommendation 20 where FatturaPA has text, a quantity in each line, prices that are not negative, a reference of the
buyer or an order and more; the validator names what is missing ([example](../examples/read/read-fatturapa.php)).

- **Codes** become those of EN 16931 as the Agenzia delle Entrate maps them (Appendix 5 of its rules for European
  invoicing): the document type the invoice type code (TD04 a credit note 381, TD02 and TD03 an advance payment 386,
  TD05 a debit note 383, the others an invoice 380 - `fatturaPaDocumentType` keeps it, except in a credit note), the
  nature of an amount without VAT the VAT category and the exemption reason code (the exemption reason is
  "N2.2#text", as AgID writes it; N1 is the category Z, which has no exemption reason, nor has S), the chargeability of
  the VAT the category B (split payment) or the VAT point date code 432 (deferred, where every entry with VAT says it),
  the mode of payment the payment means nearest to it (MP05 a credit transfer, 58 - the mode of the first is the text
  of the means), the condition of payment with its days the payment terms ("TP02#60", as AgID writes it). The tax code
  (codice fiscale) is the legal registration identifier with the scheme 0210, the code of the recipient or the
  certified mail (PEC) the electronic address of the buyer. An attachment has the MIME code of its format, or of its
  compression where it is compressed (`application/octet-stream` where it names none known; EN 16931 allows six
  types, BR-CL-24). A date the model has a field for is its calendar day, a time zone after it is left out, as KoSIT
  reads a date of UBL. A line has one order: where a block of orders is a second one for a line, `unread()` names the
  number of that line in the block, and the codes of the order, project and tender of the block are object
  identifiers of the line all the same. A unit without a quantity of its line is named by `unread()`, and so is a
  value of the wrong kind - a date, decimal or whole number that is none by its form (its facets, such as the least
  date or the number of decimals, are the validator's): it is not read, the renderers show it under "Further
  information". Written, the invoice is without it - where it is required the validator names what is missing, where
  not only `unread()` does (a discount of the total of the wrong kind changes the amount due).
- **The totals are calculated** from the lines and the VAT summary - FatturaPA carries the total of the document, not
  the totals of EN 16931. What the buyer does not pay the seller - a withholding tax, the VAT of a split payment, a
  discount of the total less a surcharge - is the amount paid (BT-113), as in AgID's examples; a discount or surcharge
  of the total as a percentage is of the total before it, in the order of the invoice, starting from the total with VAT
  (BT-112); after one whose amount is not read, it has none. The total of the document and the amounts to pay are
  compared with the totals: the amounts of several details are the amount due together (installments) or each
  (alternatives of a complete payment); where they say something else, `unread()` names them.
- **What AgID's syntax has no field for** - the data of the transmission, the registers of the seller, a further detail
  of the payment, the discounts of a price given as a percentage or several (they make its price discount) - is named by
  `unread()` with the reason and shown with the invoice by the last three names of its path, a repeated one with its
  position. So is the stamp duty: AgID's syntax has it as a charge, which counts in the totals - FatturaPA does not
  count it.
- **A simplified invoice** (FSM10) is not read (`UnsupportedDocument`): it has no lines of EN 16931; the validator
  checks it. Of a file with several invoices (a lot) the first is read, `unread()` names the others.
- **Checked** against the schema of the Agenzia delle Entrate: [FatturaPA](checking.md#fatturapa).
