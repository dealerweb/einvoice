# Errors

[dealerweb/einvoice](../README.md) · [Reading](reading.md) · [Creating](creating.md) · [Checking](checking.md) ·
[Showing](showing.md) · **Errors** · [How it works](how-it-works.md)

## Reading

Reading - `Invoice::fromFile()`, `fromXml()`, `fromPdf()`, `xmlFromPdf()` and `textFromPdf()` - throws a subclass of
`Dealerweb\EInvoice\Exception\EInvoiceException`:

- `InvalidXml` - the file cannot be read, or the document is empty, is not well-formed XML as the XML parser of Java
  reads it (XML 1.0 or 1.1, names of at most 1,000 characters, at most 10,000 attributes on an element) or nests its
  elements deeper than 257 levels (`documentLine` names the line where the parser stopped, where it is known), or a
  signed file (`.p7m`) is damaged or carries no content,
- `UnsupportedDocument` - the document is no invoice in a supported syntax (an order, a ZUGFeRD 1.0 invoice, a
  simplified invoice of FatturaPA, ...), declares a DOCTYPE, or is a PDF that carries no invoice,
- `InvalidPdf` - the PDF is damaged beyond repair or encrypted (or what `fromPdf()` got is no PDF); for
  `textFromPdf()` also when its pages hold more than can be read - millions of characters, or pages built to waste time.

Reading does not throw for content the model has no place for, it names it in `unread()`. Pages of a PDF that cannot be
read - a picture, a font that does not say what its characters are - are no error of `textFromPdf()` either: their text
is missing, or U+FFFD.

## Writing

Writing - `toXml()`, `toPdf()`, `Generator::xml()` and `Generator::pdf()` - throws an `InvalidArgumentException` for
a value that has no place in the profile or is of the wrong kind, and the message names it by its path in the model
(`lines.0.quantity: "1,5" is no decimal number - write it like 1234.56, with a point and without thousands
separators.`, `seller.additionalContacts: none in the profile EN16931 beside the first (seller.contact), 1 given.`,
`buyer.taxRegime is no field of buyer - MODEL.md lists the properties of each place.` - a class of the model serves
several places, and an object copied from one place to another may hold what the other does not have)
or by its field id (`BT-2: "26.09.2026" is no date (YYYY-MM-DD).`); a field or an item that the profile takes with
a later release of ZUGFeRD / Factur-X only is refused with the day that release applies from (`... is not a part of
the profile EXTENDED. It is in EXTENDED from Factur-X 1.10.0 on, which applies from 2027-01-04.`);
`InvalidInvoice` (same base class as above) when the validator rejects the invoice - `report()` holds the report;
`InvalidPdf` for your own PDF when it is no PDF, is damaged beyond repair, encrypted or signed.
`Invoice::fromArray()` names an unknown property by its path (`Unknown property buyer.adress.`). A syntax or a PDF
the profile does not write is an `InvalidArgumentException` as well
(`CIUS-RO (RO e-Factura) is written in UBL only.`, `ZUGFeRD / Factur-X MINIMUM is written in CII only.`,
`A ZUGFeRD / Factur-X PDF holds ZUGFeRD / Factur-X or XRechnung - Peppol BIS Billing 3.0 is XML only.`).

`Attachment::content()`, `saveTo()` and `fromFile()` throw `InvalidAttachment` (same base class) when an attached
file is no valid base64, there is none to save, or a file cannot be read or is of a type EN 16931 does not allow.

## Checking and showing

`Validator::validate()` does not throw for a bad document, it reports it: `NOT_WELL_FORMED` (also a damaged signed
file), `DOCTYPE` (refused, as by reading), `NO_INVOICE`, `INVALID_PDF`. `Validator::validateFile()` throws
`InvalidXml` when the file cannot be read. A schema of the package that cannot be read is a `RuntimeException` - an
installation problem, not an error of the invoice.

`compareWithPdf()` throws `InvalidPdf` where the PDF cannot be opened; what it cannot read of its pages is no error, the
values are unclear then. It and `compareWithOcrText()` throw an `InvalidArgumentException` when a list of the invoice holds
an item of the wrong kind.

The validator throws an `InvalidArgumentException` for a release of Peppol BIS Billing 3.0, of NLCIUS, of
ZUGFeRD / Factur-X or of FatturaPA it does not have (the message names those it has), the renderers for a language
the package does not have (`Labels::LANGUAGES`) and for a built or changed invoice with more than thirty values no
syntax of their preview takes (the message of the writer names the first).

## Files

Files are read from a path or a `file://` URL; stream wrappers (`http://`, `data:`, `php://filter`, ...) are refused,
reading never reaches the network.
