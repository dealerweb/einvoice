# Reading an invoice

[dealerweb/einvoice](../README.md) · **Reading** · [Creating](creating.md) · [Checking](checking.md) ·
[Showing](showing.md) · [Errors](errors.md) · [How it works](how-it-works.md)

An invoice is read from XML - XRechnung, ZUGFeRD / Factur-X, Peppol BIS, RO e-Factura, NLCIUS or any other EN 16931
invoice, in UBL or CII - or from a ZUGFeRD / Factur-X PDF, into one model: the class `Invoice`, every field under a
readable name ([`MODEL.md`](../MODEL.md)).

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

- **Complete:** every field of EN 16931, of the XRechnung extension and of ZUGFeRD / Factur-X EXTENDED has its
  property ([`MODEL.md`](../MODEL.md)). What a document holds beyond them - an element outside the syntax, a second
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
- **The text of a PDF:** `Invoice::textFromPdf()` gives the text on the pages of any PDF, with an invoice in it or
  not - to search it, or to capture one that came without XML: the lines as a reader sees them, the columns of a line
  divided by a tab, the pages by a form feed. Reading an invoice does not need it. The picture of a scanned page has no
  text, unless a text recognition (OCR) wrote it behind the picture; a character the PDF does not name reads as U+FFFD.
  Whether the pages show what the invoice says: [The pages of a PDF](checking.md#the-pages-of-a-pdf).
- **Reading does not validate:** an invoice is read as far as its elements can be mapped; missing mandatory fields do
  not stop the reading - check it with `Validator` where that matters ([Checking an invoice](checking.md)).

What reading throws: [Errors](errors.md). Scripts that read every example file, a ZUGFeRD / Factur-X PDF and the
attachments of an invoice: [`examples/read/`](../examples/read/), [`examples/attachments/`](../examples/attachments/).
