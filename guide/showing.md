# Showing an invoice

[dealerweb/einvoice](../README.md) · [Reading](reading.md) · [Creating](creating.md) · [Checking](checking.md) ·
**Showing** · [Errors](errors.md) · [How it works](how-it-works.md)

The viewer of the package: every invoice it reads - XRechnung, ZUGFeRD / Factur-X, Peppol BIS, RO e-Factura, NLCIUS,
in UBL or CII, and FatturaPA - becomes a readable page in the layout of a German business invoice, in German, English,
French, Dutch, Croatian or Romanian. A unit takes the form of its number in the language ("1 Stunde", "3 Stunden";
Croatian "21 komad", "3 komada"; Romanian "3 bucăți", "20 de bucăți").

```php
use Dealerweb\EInvoice\Render\HtmlRenderer;
use Dealerweb\EInvoice\Render\PdfRenderer;

$html = (new HtmlRenderer('de'))->render($invoice);   // one self-contained HTML page - de, en, fr, nl, hr, ro, it
$pdf = (new PdfRenderer('de'))->render($invoice);     // the same layout as A4 PDF (dompdf), to read
```

A read invoice is shown as delivered, with everything its document holds - also what the model has no place for; an
invoice built or changed is shown as the model holds it, without a value no syntax takes together with the others.
Only the XML is the invoice, a rendering is a reading aid:
to send an invoice as PDF, write it with `toPdf()` - a ZUGFeRD / Factur-X PDF carries the XML
([Creating an invoice](creating.md#the-zugferd--factur-x-pdf)).

## The layout

- The issuer in the letterhead, the addressee with an information block beside it (title, date, number, key
  references, customer number, VAT identifier), further references and parties as rows, the lines with their
  sub-lines, totals with the VAT per rate, payment, notes, attachments, and the legal data of the issuer in the
  footer of every page, with page numbers.
- Self-billing swaps the roles; an invoicee of ZUGFeRD EXTENDED becomes the addressee.
- Every value is shown: information beyond EN 16931 at its place (cash discount terms, delivery note, test indicator,
  sub-lines, logistics charges, ...), the rest under "Further information" (by the block or group it belongs to, what
  belongs to neither first) - only what merely repeats is left out (a period of one day that is the delivery date, a
  list price equal to the net price, allowances of zero, a contact point that is the company name, ...).
- A line with several prices (ZUGFeRD / Factur-X EXTENDED from 1.10.0 on) shows in its price column the net price
  it applies with the price basis of that price, and each other price below the item by its type - "Old price
  5,500.00 per 100 units", "Gross price (Old price) 6,000.00 per 100 units" - with its own base quantity, discounts
  and charges.
- An invoice read from FatturaPA is shown as the model holds it, as Peppol BIS in Italy; what the model has no field for
  comes under "Further information" by the last three names of its elements, a repeated one with its position
  ("Dettaglio Pagamento 2"), and the closing notice names the format ("Format: FPR12, syntax FatturaPA.").
- The fields only UBL has a place for in the profile an invoice names - AgID's extension for FatturaPA in Peppol BIS in
  Italy (the tax regime, a withholding tax, the carrier ...) and those of EXTENDED-CTC-FR in UBL - come under "Further
  information" by their names in the language ("Withholding tax › Rate"), with a number where there are several
  ("Withholding tax 2 › Rate"), their codes as delivered (`RF01`). The fixed values of their places (the URI of an
  extension) are left out, unless the document has another value there.
- Each document ends with the notice that only the XML is binding and the CEN/DIN notice.

## Names of fields and codes

```php
use Dealerweb\EInvoice\CodeList;
use Dealerweb\EInvoice\CodeLists;
use Dealerweb\EInvoice\Labels;

Labels::name('BT-1', 'fr');       // "Numéro de facture" - names in de, en, fr, nl, hr, ro, it
Labels::name('BT-X-202', 'de');   // "Lieferung › Lieferschein › Nummer": the properties of the model that lead to it

CodeLists::name(CodeList::PaymentMeans, '58', 'de');   // "SEPA-Überweisung" - codes in de, en, fr, nl, hr, ro, it
CodeLists::name(CodeList::Unit, '2I', 'de', fallback: false);   // null - no German name (English otherwise)
CodeLists::nameForField('BT-81', '58', 'en');         // the code list found through the business term
CodeLists::forField('BT-151');                         // [CodeList::TaxScheme, CodeList::VatCategory]
CodeLists::property(CodeList::DocumentType, '381', 'interpretation');   // "Credit Note"
```

- **Names in German, English, French, Dutch, Croatian, Romanian and Italian** for every EN 16931 business term, every
  ZUGFeRD / Factur-X EXTENDED element and every field of AgID's extension for FatturaPA - the package's own: the chain
  of the properties of the model that lead to the field ("Position › Verkäufer › Registernummer"), in a view without
  what the view already says ("Verkäufer › Registernummer" in the block of a line).
- **Code lists:** every code of the 32 EN 16931 code lists (v18, including the lists of ZUGFeRD / Factur-X
  EXTENDED) with its official English name, further columns (e.g. which document types count as credit note) and the
  business terms using the list. Country, currency and language names in every language come from Unicode CLDR.
  There is no official German, French, Dutch, Croatian, Romanian or Italian edition: the names of the codes that occur on
  invoices are own translations (complete for the small lists, the common part of the large ones); rarer codes keep
  their English name.

Scripts that show an invoice and list names and codes: [`examples/show/`](../examples/show/),
[`examples/more/`](../examples/more/).
