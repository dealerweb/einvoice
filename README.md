# dealerweb/einvoice

[![CI](https://github.com/dealerweb/einvoice/actions/workflows/package.yml/badge.svg)](https://github.com/dealerweb/einvoice/actions/workflows/package.yml)
[![Latest version](https://img.shields.io/packagist/v/dealerweb/einvoice)](https://packagist.org/packages/dealerweb/einvoice)
[![PHP version](https://img.shields.io/packagist/dependency-v/dealerweb/einvoice/php)](https://packagist.org/packages/dealerweb/einvoice)
[![License](https://img.shields.io/packagist/l/dealerweb/einvoice)](https://github.com/dealerweb/einvoice/blob/main/LICENSE)

**E-invoicing in pure PHP** - validator, viewer and generator for the electronic invoices of EN 16931 (in Germany:
E-Rechnung): XRechnung, ZUGFeRD / Factur-X, Peppol BIS Billing 3.0 - in Italy with the rules of AgID -, RO e-Factura
of Romania, NLCIUS of the Netherlands and EXTENDED-CTC-FR of the French e-invoicing reform, in UBL and CII, as XML or as
ZUGFeRD / Factur-X PDF; FatturaPA, the format of the Italian SdI, is read and checked against its schema.
With the verdicts of the official validators - no Java, no XSLT processor.

- **Read** an XML invoice - also FatturaPA, also signed (.p7m) - or a ZUGFeRD / Factur-X PDF into one model, every
  field under a readable name: `$invoice->buyer->address->city`.
- **Check** it with the rules of its format, with the verdicts of the official validators - and whether the pages of a
  PDF show what its XML says.
- **Show** it as a readable PDF or HTML page in German, English, French, Dutch, Croatian, Romanian or Italian.
- **Create** the XML of XRechnung, ZUGFeRD / Factur-X, EN 16931, Peppol BIS, RO e-Factura, NLCIUS and
  EXTENDED-CTC-FR and the ZUGFeRD / Factur-X PDF (PDF/A-3), from your own PDF or without one - checked before it is
  returned.

Only the XML is the original invoice - anything rendered from it is a reading aid. The online demo
[www.dealerweb.de/einvoice](https://www.dealerweb.de/einvoice) checks an invoice - XML or ZUGFeRD / Factur-X PDF - with
this library and shows it as a readable page; the file is only checked, not stored.

## Formats

Every format is read, checked and shown; the last column writes it.

| Format | Syntax | Checked with | Written with |
|---|---|---|---|
| XRechnung 3.0, with its extension | CII, UBL | the rules of EN 16931 and of XRechnung, as the KoSIT validator applies them | `toXml(Profile::XRechnung)` |
| ZUGFeRD 2.x / Factur-X: MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED | CII, as XML or PDF | the rules of FeRD for the profile, of the release that applies on the day - EN 16931 in the XML of a PDF; as XML of its own it is checked as EN 16931 (next row) | `toPdf(Profile::En16931, pdf: $yourPdf)` |
| EN 16931 | UBL, CII | the rules of CEN, as the KoSIT validator applies them | `toXml(Profile::Core)` |
| Peppol BIS Billing 3.0 | UBL, CII | the rules of the release in force on the day - an own implementation with the verdicts of the official ones | `toXml(Profile::Peppol)` |
| Peppol BIS Billing 3.0 in Italy, with AgID's extension for FatturaPA | UBL | the rules of AgID, as its validation applies them: its versions of the rules of CEN and of Peppol, the Italian CIUS and the extension for FatturaPA | `toXml(Profile::PeppolIt)` |
| RO e-Factura of Romania (CIUS-RO) | UBL | the rules of the Romanian Ministry of Finance, as its validator applies them | `toXml(Profile::CiusRo)` |
| NLCIUS of the Netherlands (SI-UBL 2.0, NLCIUS-CII) | UBL, CII | the rules of the Nederlandse Peppol Autoriteit of the release in effect on the day | `toXml(Profile::NlCius)` |
| The French e-invoicing reform (EXTENDED-CTC-FR, the rules BR-FR) | UBL, CII | the rules of FNFE-MPE | `toXml(Profile::ExtendedCtcFr)` |
| Another specification of EN 16931 (Peppol BIS Self-Billing, another CIUS) | UBL, CII | the rules of CEN | - |
| FatturaPA of the Italian SdI: the ordinary invoice (FPA12, FPR12); the simplified one (FSM10) is checked only | FatturaPA, also signed (.p7m) | the schema of the Agenzia delle Entrate of the release the SdI takes on the day - not the checks of the SdI | - |

Every call, also of the other profiles of ZUGFeRD / Factur-X and of XRechnung in a PDF:
[Creating an invoice](guide/creating.md). An invoice read from FatturaPA has the fields of Peppol BIS in Italy and can
be written as that, with what Peppol asks for beyond FatturaPA: [Reading an invoice](guide/reading.md#fatturapa).

## Installation

```
composer require dealerweb/einvoice
```

PHP 8.2 or later with ext-dom, ext-libxml, ext-mbstring, ext-xmlreader and ext-zlib. Composer installs dompdf for the
PDF output; its CSS parser needs ext-iconv.

## Quick start

One class stands for the invoice, read or built: `Dealerweb\EInvoice\Invoice`.

```php
use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Render\HtmlRenderer;
use Dealerweb\EInvoice\Validation\Validator;

// read: XML of every format, or a ZUGFeRD / Factur-X PDF
$invoice = Invoice::fromFile('zugferd.pdf');
$invoice->number;                                 // "R-2026-0001"
$invoice->seller->name;                           // "Muster GmbH"
$invoice->totals->grossAmount;                    // "119.00"

// check: with the official rules of its format
$report = (new Validator())->validateFile('zugferd.pdf');
$report->isValid();                               // true
$report->scenario();                              // "ZUGFeRD / Factur-X EN 16931 (Factur-X 1.09.2)" - the release
                                                  // of the day: "(Factur-X 1.10.0)" from 2027-01-04

// compare: what the pages of the PDF do not show of the invoice - another amount, another account
$invoice->compareWithPdf(file_get_contents('zugferd.pdf'))->differences();   // [] - nothing is missing

// show: a readable page in de, en, fr, nl, hr, ro or it
$html = (new HtmlRenderer('de'))->render($invoice);

// create: built with the same names, written in the format its recipient needs
$invoice = new Invoice();
$invoice->number = 'R-2026-0001';
// ...
$xml = $invoice->toXml(Profile::XRechnung);
$yourPdf = file_get_contents('R-2026-0001.pdf');  // the invoice as your system prints it
$pdf = $invoice->toPdf(Profile::En16931, pdf: $yourPdf);   // ZUGFeRD / Factur-X: your PDF with the XML embedded
```

## Documentation

- [Reading an invoice](guide/reading.md) - XML and PDF, the model, what a document holds beyond it, attachments, the
  key facts for capturing it, the text of a PDF, FatturaPA.
- [Creating an invoice](guide/creating.md) - every format and its call, building the invoice, what is calculated,
  checked and added, the ZUGFeRD / Factur-X PDF, writing by the ids of the fields.
- [Checking an invoice](guide/checking.md) - which rules apply to which document, Peppol, Peppol in Italy, the
  French reform, RO e-Factura, NLCIUS and FatturaPA, the report, comparing the pages of a PDF with the invoice, how the
  verdicts are proven.
- [Showing an invoice](guide/showing.md) - the PDF and HTML page, the names of fields and codes in seven languages.
- [Errors](guide/errors.md) - what reading, writing and checking throw or report.
- [How it works](guide/how-it-works.md) - the official mapping and rules compiled to PHP, secure parsing, the PDF
  layer, the names of fields and codes.
- [`MODEL.md`](MODEL.md) - every property of the model with its field, its name and its profiles.
- [`examples/`](examples/) - a runnable script for every format and every task, with example files to read, check
  and convert.

## Not included

- **No full check of PDF/A-3:** of a ZUGFeRD / Factur-X PDF the validator checks the XML, how it is embedded and the
  rules of PDF/A-3 that PDFs break in practice - fonts that are not embedded, colours without a profile, scripts
  ([The PDF around the XML](guide/checking.md#the-pdf-around-the-xml)). Whether a PDF is PDF/A-3 says a PDF validator
  such as veraPDF. Nor does the package turn a PDF into PDF/A.
- **No own rules of other specifications:** another CIUS of EN 16931 (Peppol BIS Self-Billing, a national one) is
  checked against EN 16931 itself - the rules of XRechnung, Peppol, AgID for Peppol in Italy, the French reform,
  RO e-Factura and NLCIUS are included.
- **No checks of the SdI, no FatturaPA written:** FatturaPA is checked against its schema - the checks of the SdI are
  published as a table only, and some need the SdI's own data (whether a VAT number exists, whether a file was sent
  before). An invoice read from FatturaPA is written as Peppol BIS in Italy, not as FatturaPA.

## Versioning

The package follows [Semantic Versioning](https://semver.org/). Classes and methods marked `@internal` are not part of
the public API. Changes are listed in [`CHANGELOG.md`](CHANGELOG.md).

## Security

Please report vulnerabilities privately, see [`SECURITY.md`](SECURITY.md).

## License

MIT (see [`LICENSE`](LICENSE)) - free to use, provided as is, without any warranty or liability.

This software is an application of EN 16931-1:2017 and CEN/TS 16931-2:2017; names and identifiers of the business
terms are reproduced with the permission of CEN and DIN, the owners of the copyright.

Third-party material keeps its own license - see [`NOTICE`](NOTICE):

- what is compiled from the XRechnung visualization of KoSIT (`resources/compiled`, Apache License 2.0),
- the XML schemas of the FeRD release packages ZUGFeRD 2.5.2 and 2.6.0 and what is compiled from them
  (`resources/ferd`, `resources/compiled`: FeRD rights of use, schemas and rules Apache License 2.0),
- the validator configuration of KoSIT (`resources/kosit-validator`: its scenarios and the rules of XRechnung Apache
  License 2.0; the rules of EN 16931 of CEN, compiled into `resources/compiled/validation/en16931-*.php`, European
  Union Public Licence 1.2; the schemas of OASIS UBL 2.1 and UN/CEFACT CII D16B, unchanged with their notices),
- the rules of EN 16931 in the versions of the releases of Peppol BIS Billing 3.0 (`resources/peppol-en16931`,
  compiled into `resources/compiled/validation/peppol-en16931-*.php`, European Union Public Licence 1.2),
- the French rules of FNFE-MPE (`resources/france`, compiled into `resources/compiled/validation/france-*.php` and
  `extended-ctc-fr-*.php`: Apache License 2.0, the header of the Schematron files names the European Union Public
  Licence),
- the rules of RO e-Factura of the Romanian Ministry of Finance (`resources/romania`, compiled into
  `resources/compiled/validation/ro16931-ubl.php`, European Union Public Licence 1.2),
- the rules of NLCIUS of the Nederlandse Peppol Autoriteit (`resources/netherlands`, compiled into
  `resources/compiled/validation/nlcius-*.php`: MIT License, the rules of EN 16931 and of NLCIUS-CII in them European
  Union Public Licence 1.2),
- the rules of AgID for Peppol BIS Billing 3.0 in Italy (`resources/italy`, compiled into
  `resources/compiled/validation/agid-*.php`: its version of the rules of EN 16931 European Union Public Licence 1.2,
  the others the package's own implementation under the MIT License),
- the schemas of FatturaPA of the Agenzia delle Entrate (`resources/fatturapa`, open data under Art. 52(2) of the
  Codice dell'Amministrazione Digitale),
- the names of Unicode CLDR in the code lists and the categories, blocks and case variants of the Unicode Character
  Database for regular expressions (Unicode License V3), and the sRGB colour profile (`resources/icc`, CC0 1.0).

The PDF output uses dompdf (LGPL-2.1) and the libraries it needs (LGPL and MIT); Composer installs them as separate
packages, they are not part of this package.
