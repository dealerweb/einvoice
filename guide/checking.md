# Checking an invoice

[dealerweb/einvoice](../README.md) · [Reading](reading.md) · [Creating](creating.md) · **Checking** ·
[Showing](showing.md) · [Errors](errors.md) · [How it works](how-it-works.md)

```php
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Validation\Severity;
use Dealerweb\EInvoice\Validation\Validator;

$report = (new Validator())->validateFile('invoice.xml');   // or a ZUGFeRD / Factur-X PDF - the file tells which
$report = (new Validator())->validate($xml);                // XML - or the content of a PDF - as string
$report = (new Validator())->validate($xml, Profile::Core); // against a given profile instead of the one named in BT-24
$report = (new Validator(frenchRules: true))->validate($xml); // with the French rules BR-FR for every invoice (below)
$report = (new Validator(peppolRelease: '3.1.0'))->validate($xml); // Peppol BIS with a release given instead of the one in force (below)
$report = (new Validator(nlciusRelease: '2026-11-27'))->validate($xml); // NLCIUS likewise (below)
$report = (new Validator(facturXRelease: '1.10.0'))->validate($xml); // ZUGFeRD / Factur-X likewise (below)
$report = (new Validator(fatturaPaRelease: '1.2.4'))->validate($xml); // FatturaPA likewise (below)

$report->isValid();        // meets its profile - FatturaPA its schema: no message is an error (KoSIT's "accept")
$report->isEInvoice();     // valid and an invoice in the sense of EN 16931 - ZUGFeRD MINIMUM and BASIC WL are not
$report->profile();        // Profile::XRechnung, Profile::Extended, ... - null when no rules apply and for FatturaPA
$report->scenario();       // e.g. "EN16931 XRechnung (UBL Invoice)", "ZUGFeRD / Factur-X EXTENDED (Factur-X 1.10.0)"
$report->ruleSets();       // e.g. ["en16931-ubl", "xrechnung-ubl"] - empty when the schema already failed

foreach ($report->errors() as $message) {   // also warnings(), messages(Severity::Information), messages()
    $message->code;        // rule id ("BR-CO-10") - or SCHEMA, NOT_WELL_FORMED, NO_SCENARIO, PROCESSING_ERROR, ...
    $message->text;        // the text of the rule or of the error
    $message->source;      // "schema", "document", "pdf" or the rule set, e.g. "xrechnung-ubl"
    $message->location;    // XPath of the node a rule fired on
    $message->line;        // line of a schema error
}
$report->pdfWarnings();    // of a ZUGFeRD / Factur-X PDF: what is wrong with the PDF around the XML
$report->notes();          // e.g. that the own rules of another CIUS are not included, or what was checked of a PDF
$report->toArray();        // everything as nested arrays, e.g. for JSON
```

Of a ZUGFeRD / Factur-X PDF the XML it carries is checked (`validatePdf()`, or `validate()` and `validateFile()`,
which see that it is a PDF) - it decides whether the invoice is valid. What is wrong with the PDF around it comes as
warnings: [The PDF around the XML](#the-pdf-around-the-xml). A PDF that cannot be read or carries no invoice is reported
(`INVALID_PDF`, `NO_INVOICE`). Whether its pages show what the XML says: [The pages of a PDF](#the-pages-of-a-pdf).
A signed file (CAdES, `.p7m` - DER, BER or Base64), as the SdI delivers FatturaPA, is checked by the XML it carries,
not its signature - `notes()` says so.

## Which rules apply

The rules come from the specification identifier (BT-24):

| Document | Profile | Schema | Rules |
|---|---|---|---|
| XRechnung 3.0, its extension and CVD (UBL or CII) | `XRechnung` | UBL 2.1 / CII D16B | EN 16931 (CEN) and XRechnung (KoSIT), with the message levels of KoSIT's scenario |
| ZUGFeRD 2.x / Factur-X MINIMUM, BASIC WL, BASIC, EXTENDED (CII) | `Minimum` ... `Extended` | FeRD schema of the profile | FeRD rules of the profile - schema and rules of the release that applies on the day of the check, or of the one given ([below](#zugferd--factur-x)) |
| ZUGFeRD / Factur-X EN 16931: EN 16931 (`urn:cen.eu:en16931:2017`) in the XML of a ZUGFeRD / Factur-X PDF | `En16931` | FeRD schema EN16931 | FeRD rules EN16931, likewise |
| EN 16931 as XML of its own, UBL or CII | `Core` | UBL 2.1 / CII D16B | EN 16931 (CEN) |
| Peppol BIS Billing 3.0 (UBL or CII): every identifier that begins with the one of Peppol | `Peppol` | UBL 2.1 / CII D16B | the release of Peppol BIS Billing 3.0 in force on the day of the check, or the one given: the package's own implementation of its rules, with the rules of EN 16931 (CEN) in the version of the release ([below](#peppol-bis-billing-30)) |
| Peppol BIS Billing 3.0 in Italy (UBL): every identifier that begins with one of the two of AgID | `PeppolIt` | UBL 2.1 | the rules of AgID, as its validation 3.2.1 applies them: its versions of the rules of EN 16931 and of Peppol BIS Billing 3.0, the Italian CIUS and the extension for FatturaPA, whichever release of Peppol is in force ([below](#peppol-in-italy-agid)) |
| Factur-X EXTENDED-CTC-FR of the French e-invoicing reform (UBL or CII) | `ExtendedCtcFr` | UBL 2.1 / FeRD schema EXTENDED of Factur-X 1.09.2 | the rules of FNFE-MPE for the profile and the French rules BR-FR ([below](#the-french-e-invoicing-reform)) |
| RO e-Factura of Romania (CIUS-RO, UBL): every identifier that begins with the one of CIUS-RO | `CiusRo` | UBL 2.1 | the rules of CIUS-RO and of EN 16931 in the version of the Romanian Ministry of Finance and the check of the identifiers of seller and buyer, as its validator applies them ([below](#ro-e-factura-romania)) |
| NLCIUS of the Netherlands (UBL, SI-UBL 2.0): every identifier that begins with the one of NLCIUS, whitespace around it aside - with the rules of its extension G-account where it begins with the identifier of that | `NlCius` | UBL 2.1 | the rules of SI-UBL 2.0 (or G-account) of the Nederlandse Peppol Autoriteit with the rules of EN 16931 in their version, of the release in effect on the day of the check or the one given ([below](#nlcius-netherlands)) |
| NLCIUS of the Netherlands (CII, NLCIUS-CII): the identifier of NLCIUS or of its extension G-account, whitespace around it aside | `NlCius` | CII D16B | the rules of NLCIUS-CII of the Nederlandse Peppol Autoriteit with the rules of EN 16931 in their version, likewise |
| another specification based on EN 16931 (Peppol BIS Self-Billing, another CIUS, XRechnung 2.x) | `Core` | UBL 2.1 / CII D16B | EN 16931 (CEN) - the report notes that the own rules of the specification are not included |
| FatturaPA of the Italian SdI: the ordinary invoice (FPA12, FPR12), the simplified one (FSM10) | - | the schema of the Agenzia delle Entrate of the release the SdI takes on the day, or of the one given | none: not the checks of the SdI ([below](#fatturapa)) |
| anything else | - | - | none: rejected (`NO_SCENARIO`), as by the KoSIT validator |

Factur-X is the PDF with its XML (BR-HYBRID-01 of the Factur-X specification). An XML of its own with the plain
identifier of EN 16931 is therefore an invoice of EN 16931, checked like the KoSIT validator's scenario
"EN16931 (CII)"; the narrower rules of ZUGFeRD / Factur-X EN 16931 - the same identifier, but for example without the
VAT category B (split payment) - apply to the XML of a ZUGFeRD / Factur-X PDF, or with `Profile::En16931`.

A given profile decides instead - `Profile::Core` checks a CII document like the KoSIT validator's scenario
"EN16931 (CII)", `Profile::XRechnung`, `Profile::Peppol`, `Profile::PeppolIt` (UBL only), `Profile::CiusRo` (UBL
only), `Profile::NlCius` and `Profile::ExtendedCtcFr` a document with another identifier with the rules of the profile
and a note;
`Profile::Peppol` checks an invoice of Peppol in Italy with the rules of Peppol. The rules of NLCIUS refuse a UBL document
with another identifier for it (SI-V20-INV-R000) and check its rest only if the identifier names NLCIUS; with
`Profile::NlCius` a CII document with another identifier gets no scenario - beyond those of EN 16931, the rules of
NLCIUS-CII apply to their two identifiers only.

The levels follow KoSIT's report: flag or role `fatal`/`error` is an error, `warning`/`warn` a warning,
`information`/`info` an information, anything else an error. When the schema fails, the rules are not applied; a
rule set that cannot be applied to the document gives a `PROCESSING_ERROR` - both as in the KoSIT validator.

## ZUGFeRD / Factur-X

- **The release of the day:** the package carries the schemas and rules of two releases of FeRD and FNFE-MPE -
  ZUGFeRD 2.5.2 / Factur-X 1.09.2, which applies until 2027-01-03, and ZUGFeRD 2.6.0 / Factur-X 1.10.0, which
  applies from 2027-01-04, the day in the time zone of PHP. A document is checked with the release that applies on
  the day of the check, or with the one given, e.g. to try the coming one before it applies
  (`new Validator(facturXRelease: '1.10.0')`); the scenario names the release ("ZUGFeRD / Factur-X EXTENDED
  (Factur-X 1.10.0)"), the rule sets carry it (`facturx-extended-1.10.0`). The generator takes the same option, to
  write an invoice in the coming release ([Creating an invoice](creating.md#checked-and-added)). The identifiers
  (BT-24) are the same in both releases. EXTENDED-CTC-FR in CII keeps the schema of Factur-X 1.09.2
  ([below](#the-french-e-invoicing-reform)).
- **What 1.10.0 adds:** the EN 16931 code lists v18 in every profile; in EXTENDED an old and a new gross or net
  price beside the one applied (price types AAL and AAK, at most three prices of each kind), prices and amounts
  including VAT, the effective net price, several preceding invoices of a line. Its schemas no longer require the
  delivery (`ram:ApplicableHeaderTradeDelivery`) nor, in EXTENDED, the settlement of a line - they still take both,
  also empty - and limit a unit code to three characters in BASIC, EN 16931 and EXTENDED.
- **What 1.10.0 judges differently** - the same document may get another verdict from 2027-01-04 on:
  - An element or attribute outside the profile ("... is marked as not used in the given context") is a warning
    where it was an error: 11 such checks in MINIMUM, 59 in BASIC WL, 87 in BASIC, 194 in EN 16931 and 581 in
    EXTENDED (521 in 1.09.2). An invoice that carries one is valid, with the warning.
  - BR-CO-25 - a positive amount due needs a due date or payment terms - is a warning in EXTENDED, where it was an
    error; the rules of BASIC WL, BASIC and EN 16931, which did not have it, warn as well.
  - EXTENDED no longer has CII-SR-465 and CII-SR-466: a person and a department in the contacts of the seller or of
    the buyer pass. BASIC WL, BASIC and EN 16931 keep the two rules.
  - BR-50 and BR-61 apply to every credit transfer (payment means 30 and 58), also to one without an account - an
    error in every profile. In 1.09.2 they applied to an account given: BASIC WL, BASIC and EN 16931 refused a
    credit transfer without an account by CII-SR-470, EXTENDED, which has no such rule, accepted it.
  - The rules of the VAT categories of EXTENDED read the subtype of a line and count only the standard lines
    (BR-FXEXT-Z-01 and the rules of the other categories): an entry of the VAT breakdown for a category that only a
    group or information line has is an error in 1.10.0, where 1.09.2 asked for it - an invoice written before with
    such an entry is valid with `facturXRelease: '1.09.2'`.
  - BASIC no longer warns about an empty element (PEPPOL-EN16931-R008), such as the delivery of an invoice without
    delivery information; EN 16931 and EXTENDED still do.
- **The length of a unit code** is measured as the schema validator of Java measures it, in the code units of
  UTF-16: a character beyond the Basic Multilingual Plane (an emoji) counts as two, so two of them are longer than
  the three a unit code may have (also the units of weights, lengths and volumes in CII D16B).
- **Writing:** the generator writes ZUGFeRD / Factur-X in the release of the day as well, or in the one given
  ([Creating an invoice](creating.md#checked-and-added)).

## Peppol BIS Billing 3.0

- **An own implementation:** the rules of Peppol BIS Billing 3.0 are the package's own implementation of the
  specification, not the validation artefacts of OpenPeppol - with the rule identifiers, flags and verdicts of its
  releases 3.0.21 and 3.1.0, in UBL and in CII: in all unit tests and examples of each release (3.0.21: 707 in UBL,
  351 in CII; 3.1.0: 744 and 360) and in every document of the tests they find what the official rules of the release
  find, at the same nodes.
- **The release of the day:** a document is checked with the release in force on the day of the check, as in the
  Peppol network - 3.0.21 until 2027-02-21, 3.1.0 from 2027-02-22, the day in the time zone of PHP -, or with the
  release given, e.g. to try the coming one before it is mandatory (`new Validator(peppolRelease: '3.1.0')`); the
  scenario names the release ("Peppol BIS Billing 3.0 (UBL Invoice, release 3.1.0)").
- **With the rules of EN 16931 of the release,** compiled from its own files, as in the Peppol network: 3.0.21
  release 1.3.16 of CEN as CEN publishes it, 3.1.0 release 1.3.17 of CEN with the corrections of OpenPeppol. Every
  other document keeps release 1.3.16 as the KoSIT validator applies it - the two differ in one warning in CII: CEN
  defines the test of CII-SR-282 twice, the KoSIT validator checks whether there is a tax representative of the
  Buyer, CEN's own files whether the one of the Seller has an identifier. Like the official rules, the version of
  3.1.0 refuses the Greek prefix EL of a VAT identifier (BR-CO-09), which the rules of Peppol require for a Greek
  Seller (GR-R-003).
- **Every identifier that begins with the one of Peppol BIS Billing 3.0:** their rule PEPPOL-EN16931-R004 judges the
  rest as the Peppol network does - it accepts a specification of Peppol (`...billing:3.0#compliant#...`) and
  rejects a version appended (`...billing:3.0::2.1`): an appended version is no way past the rules of Peppol to those
  of EN 16931 alone.

## Peppol in Italy (AgID)

AgID, the Peppol Authority of Italy, checks an invoice or credit note of Peppol BIS Billing 3.0 in Italy with rules of
its own, for UBL. A document names them with its specification identifier - a Seller outside Italy with
`urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0#compliant#urn:www.agid.gov.it:trns:fattura:3`,
a Seller in Italy with `...billing:3.0#conformant#urn:www.agid.gov.it:trns:fattura:3` -; every identifier that begins
with one of them gets them, and so does `...trns:nota_credito:3.0` for `...trns:fattura:3`, which AgID's description
of the syntax of a credit note names (its examples do not).

- **As AgID's validation checks it:** with its version 3.2.1 of the rules of EN 16931 and of Peppol BIS Billing 3.0,
  the Italian CIUS (`BR-IT-*`) and the Italian extension for FatturaPA (`BR-IT-DE-*`), whichever release of Peppol is
  in force - AgID's version builds on release 3.0.21. The scenario is "Peppol BIS Billing 3.0 Italy (UBL Invoice,
  AgID 3.2.1)", the profile `PeppolIt`. In every document of the tests, in AgID's examples and in the unit tests and
  examples of release 3.0.21 of Peppol, each of the four parts finds what AgID's validation finds, at the same nodes.
- **AgID's versions of the rules of CEN and Peppol** take what an Italian invoice has and those rules refuse: more
  than one object identifier of a line (an invoice of several orders) and more than one VAT breakdown of the category
  "Exempt from VAT" are warnings, with `-NA` added to the identifier of the rule; the electronic address schemes 0202
  (certified email, PEC) and 0205 (recipient code of the SdI) are valid. They have older code lists - the electronic
  address scheme 0246 (GEBA) is not valid there - and parts of release 3.0.20 of Peppol;
  [resources/italy/SOURCE.md](../resources/italy/SOURCE.md) lists every change.
- **What the Italian rules check:** the characters and lengths of texts and identifiers (references in Basic Latin, at
  most 20 characters), the formats of amounts (two decimals) and of quantities and prices (two to eight), the address
  of a party in Italy with street, city, postcode and the code of an Italian province, the identifiers of Italian
  parties (codice fiscale, the codes of the SdI), payment instructions and payment terms, and the elements of the
  extension for FatturaPA. They apply to every document checked with them, whatever its Seller. As in AgID's
  validation, some never fire - the specification identifier itself is not checked; `SOURCE.md` names them.
- **A note with the subject code BAR** adds no French rules - AgID's validation has none -, only the option
  `frenchRules` does.
- **`Profile::Peppol`** checks an Italian invoice with the rules of Peppol of the release instead, and
  `toXml(Profile::Peppol)` writes the identifier of Peppol in place of AgID's; `toXml(Profile::PeppolIt)` writes an
  invoice of Peppol in Italy with AgID's extension for FatturaPA ([what the model writes](creating.md#what-some-formats-ask-for)).
  By the ids of the fields an identifier of AgID given to `Profile::Peppol` stays and is checked with the rules of
  AgID, as the validator does without a profile. A CII document with an identifier of AgID is checked with the rules
  of Peppol, with a note: AgID publishes no rules for CII; with `Profile::PeppolIt` it gets no scenario.
- Not included: the Italian CIUS of the Agenzia delle Entrate for invoices of EN 16931 sent to the SdI
  (`urn:fatturapa.gov.it:CIUS-IT`), checked against EN 16931 with a note. FatturaPA, the national format of the SdI,
  is no EN 16931: it is checked against its schema ([below](#fatturapa)).

## The French e-invoicing reform

The French e-invoicing reform (standard AFNOR XP Z12-012) has rules of its own, published by FNFE-MPE (release
1.4.0.04): the French rules BR-FR, checked after those of the profile - an invoice number of at most 35 characters,
the notes PMT, PMD and AAB, the SIREN of the seller and more -, and for the profile EXTENDED-CTC-FR rules that take
the place of those of EN 16931 or Factur-X EXTENDED. An invoice that declares the reform - the profile EXTENDED-CTC-FR,
or a note with the subject code BAR (in UBL `#BAR#` in its notes) - is checked with them, the scenario says so (e.g.
"EN16931 (UBL Invoice) + French rules BR-FR (FNFE-MPE 1.4.0.04)"). An invoice without such a note does not show
whether it falls under the reform - the standard itself says there is no simple rule -, so
`new Validator(frenchRules: true)` applies the French rules to every invoice, as a platform of the reform does.
`$invoice->toXml(Profile::ExtendedCtcFr)` writes an invoice of EXTENDED-CTC-FR, in CII or UBL;
`toXml($profile, frenchRules: true)` checks an invoice of another profile with the French rules as well
([Creating an invoice](creating.md)).

In CII the profile EXTENDED-CTC-FR is Factur-X 1.09.2, the release the rules of FNFE-MPE come with (their release
1.4.0.04 names no other): it is checked with the schema EXTENDED of 1.09.2 and written with its fields, whatever
the day and whatever `facturXRelease` - so it needs its delivery element, also empty, as before. That changes with
a release of FNFE-MPE for Factur-X 1.10.0. An invoice of EN 16931 or of a profile of ZUGFeRD / Factur-X that only
declares the reform (a note BAR, `frenchRules`) is checked in the release of the day or the one given, like any other.

## RO e-Factura (Romania)

RO e-Factura, the national system of electronic invoices of Romania, has rules of its own, published by the Romanian
Ministry of Finance for UBL (release 1.0.9): the national specification CIUS-RO and the rules of EN 16931 in the
version of the ministry. An invoice whose identifier begins with the one of CIUS-RO
(`urn:cen.eu:en16931:2017#compliant#urn:efactura.mfinante.ro:`) is checked with them and gets the answer of the
validator of the ministry (ROeFacturaValidator 1.3.0); the scenario says so ("CIUS-RO (UBL Invoice, RO e-Factura
1.0.9)"), and the rule BR-RO-001 judges the rest of the identifier: CIUS-RO 1.0.1.

- **Read as that validator reads it:** the file as UTF-8 text, whatever its XML declaration names - one it cannot
  read so is rejected (`ENCODING`: not UTF-8, a byte order mark, UTF-16) -, with the parser of Java, which reads a
  processing instruction whose target has a colon (the KoSIT validator refuses it).
- **Applied as ph-schematron applies the rules,** the Schematron processor of that validator: every rule to every
  element its context names, as ph-schematron reads the context, on the document without comments - so some rules of
  EN 16931 do not check the lines of a credit note, which their context names after those of an invoice. Every
  finding is an error, also a warning of the rules of EN 16931; a check that cannot be evaluated - an element
  repeated where the rule expects one - is left out, and the others go on.
- **The identifiers of seller and buyer,** only when the rules find nothing: checked by their check digits - the
  fiscal code of a company (CUI), the personal numeric code (CNP), the tax number of a foreigner (NIF) - in the file
  read again as that validator reads it for this check (without every XML declaration on one line); one finding is
  reported (`ERRIdentif`), the one of the buyer before the one of the seller. A party needs one of these codes, as
  VAT identifier (`RO` and the code) or legal registration identifier: a buyer abroad with its foreign VAT identifier
  alone is refused ("nu a fost identificat cui cumparator").
- **The messages are those of the ministry:** English for the rules of EN 16931, Romanian with an English translation
  for those of CIUS-RO, Romanian for the identifiers.
- A note with the subject code BAR adds no French rules - the validator of the ministry has none -, only
  `new Validator(frenchRules: true)` does. The ministry publishes no rules for CII: a CII invoice of RO e-Factura is
  checked against EN 16931, and the report notes that the own rules of its specification are not included.
  `$invoice->toXml(Profile::CiusRo)` writes an invoice of RO e-Factura ([Creating an invoice](creating.md)).

## NLCIUS (Netherlands)

NLCIUS, the Dutch specification of EN 16931 - in UBL called SI-UBL 2.0, in CII NLCIUS-CII -, has rules of its own,
published by the Nederlandse Peppol Autoriteit (NPa) with the rules of EN 16931 in the version they apply.

- **The release of the day:** each release is in effect from a day of its own - 2026-05-21 (SI-UBL 2.0.3.13,
  NLCIUS-CII 1.0.3.13, with release 1.3.16 of the rules of EN 16931) since 2026-08-17, 2026-11-27 (2.0.3.14 and
  1.0.3.14, with release 1.3.17) from 2027-02-22. A document is checked with the release in effect on the day of the
  check, the day in the time zone of PHP, or with the release given (`new Validator(nlciusRelease: '2026-11-27')`);
  the scenario names the version ("NLCIUS (UBL Invoice, SI-UBL 2.0.3.14)").
- **Which documents:** the identifier is read as the rules read it - whitespace around it does not matter. In UBL
  the rules apply to every identifier that begins with the one of NLCIUS
  (`urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0`) - they check no more of it, a version appended
  passes, and the rules themselves apply to every identifier that contains it -, the rules of its extension
  G-account, for an invoice paid in part to a G-account, to every one that begins with the identifier of G-account
  (`...nlcius:v1.0#conformant#urn:fdc:nen.nl:gaccount:v1.0`); in CII to these two identifiers alone, the ones the
  rules of NLCIUS-CII apply to - a CII document with another one is checked against EN 16931, with a note.
- **What NLCIUS asks for,** mostly of a seller in the Netherlands: its number of the Chamber of Commerce (KVK,
  scheme `0106`) or its organisation identification number (OIN, `0190`) as legal registration identifier, a buyer in
  the Netherlands as well; a buyer reference or an order reference; a means of payment where an amount is due, of
  the codes 30, 48, 49, 57, 58 and 59; the street, city and postcode of its address and of the address of a buyer or
  tax representative in the Netherlands; the type code 380, 381, 384 or 389, a corrected invoice (384) names the
  invoice it corrects, and a credit note (381) is a UBL CreditNote; of every seller, an order line reference only
  beside an order reference. The rules of NLCIUS-CII read three of these otherwise, as their official stylesheet
  does: they check the number of a seller only where the seller names a legal organisation (BR-NL-1), every buyer
  names its number, also one abroad (BR-NL-10), and the type code is one of the four whatever the country of the
  seller (BR-NL-7). Some fields of EN 16931 are not recommended and give a warning (a country subdivision, the name of
  the payment account, the reason code of an allowance or charge, a VAT currency, ...).
- **New in the release of 2026-11-27:** warnings on the format of the KVK number (8 digits), of the number of a
  branch in the register of the KVK (scheme `0217`, 12 digits), of the OIN (20 digits) and of the Dutch VAT
  identifier (`NL`, 9 digits, `B`, 2 digits); its version of the rules of EN 16931 - release 1.3.17 as CEN publishes
  it - refuses the Greek prefix EL of a VAT identifier (BR-CO-09) and in CII swaps the rules of IGIC and IPSI
  (BR-IG, BR-IP), as the official stylesheets do.
- **As in the official stylesheets,** some rules never fire, because a rule before them in the same pattern has
  their context: in UBL BR-NL-34 - a charge gets the warning of BR-NL-32 on the reason code of an allowance -, in CII
  BR-NL-9 (the invoice a corrected invoice refers to) and BR-NL-31 (the warning on the BIC of a SEPA payment). The
  rules of G-account check a UBL invoice, not a credit note; NLCIUS-CII has no rules of G-account.
- A note with the subject code BAR adds no French rules - the rules of NLCIUS have none -, only
  `new Validator(frenchRules: true)` does. `$invoice->toXml(Profile::NlCius)` writes an invoice of NLCIUS in UBL, with
  `Syntax::Cii` in CII ([Creating an invoice](creating.md)); the extension G-account is checked, not written - the
  model has no place for its fields (two payment instructions with their amounts).

## FatturaPA

FatturaPA, the format of the Sistema di Interscambio (SdI) of the Agenzia delle Entrate, is no syntax of EN 16931 -
every invoice between companies in Italy and to consumers goes through the SdI in it. The validator checks an ordinary
invoice (FPA12, FPR12) or a simplified one (FSM10) against the schema of the Agenzia delle Entrate:

- **The release of the day:** 1.2.3 until 2027-01-10, 1.2.4 - with the tax regime RF21 of the third sector - from
  2027-01-11, the day the SdI takes it from, in the time zone of PHP; or the one given
  (`new Validator(fatturaPaRelease: '1.2.4')`). The scenario names it ("FatturaPA 1.2.3 (fattura ordinaria)",
  "FatturaPA 1.0.2 (fattura semplificata)"), `schema()` the file.
- **Its schema, not the checks of the SdI:** the SdI checks codes, amounts and VAT numbers as well, partly with data
  only it has (whether a VAT number exists, whether the file was sent before); the Agenzia delle Entrate publishes
  them as a table, without a tool. `notes()` says so. `isValid()` is the verdict of the schema; there is no profile
  (`profile()` and `syntax()` are null), and FatturaPA is no invoice of EN 16931 (`isEInvoice()` is false).
- **A signed file** (CAdES, `.p7m`), as the SdI delivers one, is checked by the XML it carries; its signature is not.
- A profile of EN 16931 given (`validate($xml, Profile::En16931)`) gets no scenario (`NO_SCENARIO`).
- Reading it into the model: [FatturaPA](reading.md#fatturapa).

## The PDF around the XML

The PDF of a ZUGFeRD / Factur-X invoice has to be PDF/A-3 - or PDF/A-4f -, with the XML embedded and described in a set
way: the rules BR-HYBRID of the specification (Factur-X 1.10.0, annex 4.g). What a PDF breaks of them is in
`pdfWarnings()`:

```php
$report = (new Validator())->validatePdf($pdf);

$report->isValid();                                 // the invoice, which is the XML
foreach ($report->pdfWarnings() as $warning) {      // warnings() has them too
    $warning->code;                                 // "BR-HYBRID-02"
    $warning->text;                                 // "A font is not embedded: Helvetica (page 1) (ISO 19005-3, 6.2.11.4.1)."
}
```

- **They are warnings,** also where the specification calls the rule fatal: the XML is the invoice, and a PDF that is
  not quite PDF/A-3 does not make it invalid. Whoever wants to refuse such a PDF asks whether the list is empty.
- **PDF/A-3 (BR-HYBRID-02):** the rules that PDFs break in practice, each with the clause of ISO 19005-3 - fonts that
  are not embedded, colours without a colour profile or with one for other colours, pictures to be smoothed, scripts and
  other actions, forms, annotations, files embedded without their type, LZW, how the PDF names itself. veraPDF checks
  more: whether every letter is in the embedded font and as wide as the PDF says, for one. No warning therefore does not
  say that the PDF is PDF/A-3. A PDF/A-4f is recognized, its own rules are not checked.
- **What the metadata says (BR-HYBRID-03 to -10, -14, -15):** the extension schema of Factur-X with its namespace and
  prefix, the kind of document, the profile, the file name and the version - and whether the profile is that of the XML.
- **How the XML is embedded (BR-HYBRID-11 to -13, -16):** its name, its MIME type, that the document lists it and is
  associated with it, what it is to the PDF - `Data` for MINIMUM and BASIC WL, `Alternative` for an XRechnung and from a
  seller in Germany, otherwise also `Source` or `Data` -, and that there is only one.
- **A damaged PDF:** where a rule asks for something that cannot be read, it is passed over, and the first note says "as
  far as the PDF could be read" - also where the PDF holds more than is looked at. Only metadata that is no XML is a
  warning (BR-HYBRID-03). The invoice is checked all the same, as long as its own file and the lists of the embedded
  files are whole.
- **Your own PDF:** `toPdf()` writes the XML into the PDF you give it, whatever it is like. Check the result, and you
  know whether your PDF brought what PDF/A-3 asks of it.

Checked against veraPDF 1.30.2: 402 public PDFs and 126 made to break one rule each, or to look like it. It has the same
findings, but for scripts that only the names of a document list, which it passes over. Not looked for is what veraPDF
also checks: the ends of lines around streams and their lengths, further properties in the metadata, transparency without
a colour space, and how the fonts are made.

## The pages of a PDF

The invoice is the XML, but a person reads the pages of the PDF around it or sent along with it - and the two may
differ: by a mistake of the software that made them, or on purpose, with another account on the pages. No validator
sees that. `compareWithPdf()` looks on the pages for the values that make out the invoice:

```php
$invoice = Invoice::fromPdf($pdf);                  // or fromXml($xml), for the PDF sent along with it
$comparison = $invoice->compareWithPdf($pdf);

$comparison->matches();                             // the pages show every value looked for
foreach ($comparison->differences() as $value) {    // the values that are missing on them
    $value->label('de');                            // "Summen › Bruttobetrag"
    $value->value;                                  // "261.80"
    $value->instead;                                // of an account: the other ones the pages show
}
foreach ($comparison->values as $value) {           // every value looked for
    $value->outcome;                                // Outcome::Shown, Missing or Unclear
}
$comparison->toArray();                             // nested arrays, e.g. for JSON

$invoice->compareWithOcrText($text);                // with what your own text recognition (OCR) read from the pages
```

- **What is looked for:** the number (BT-1), the issue date (BT-2), the amounts without VAT, of the VAT and with VAT
  (BT-109, BT-110, BT-112; one of zero is left out) and the accounts to pay to (BT-84, where it is an IBAN) - in the
  notations in use: "1.234,56", "1,234.56", "1 234,56"; "11.12.2026", "11.12.26", "12/11/2026", "11 décembre 2026";
  "RE-2026/0815", "RE 2026 0815". A number or a date may go on in the next line. The amounts of each VAT rate stand for
  their sum, and an amount counts with or without its minus.
- **Missing:** the pages can be read, do not show the value and nothing that could be it. An account is missing only if
  the pages name another one that the invoice names nowhere; `instead` says which.
- **Unclear:** not found, but that says little -
  - a page is a picture, its text comes from a text recognition, which mistakes characters, or a font does not say what
    its characters are,
  - the pages show something like it: a letter O for a 0; a date in another notation or language ("11 grudnia 2026"),
    or its day, month and year close together in the cells of a table; an amount after a figure that may be its
    thousands ("1 234,56" for 234.56); a number that goes on ("RE-2026-100-K1" for RE-2026-100); a number of one or
    two characters,
  - a receipt leaves out the amount without VAT, or names the VAT rate alone in place of both amounts,
  - the pages name no account, as a letterhead that is a picture, or one that may be the buyer's (direct debit).
- **A hint for a person, no proof:** a PDF does not say what its texts mean. A value that is there may stand for
  something else (a date of delivery like the issue date, a small amount like that of a line), and what the pages say
  beyond these values is not compared. Invisible text, text beside the page and text under a picture of the whole page
  do not count as shown; white text, text under a drawn area and text of a layer switched off do.
- **Scans:** of a page that is a picture the text behind it is taken, if a text recognition wrote one - characters it
  often mistakes (O for 0, l for 1) count as right there, another digit never does. `compareWithOcrText()` does the same
  for the text of your own OCR, as the OCR writes it - an amount without its point or comma is not found. Nothing is ever
  missing there, so `differences()` is empty: ask `matches()`, and `values` for those that are unclear.
- It takes a few milliseconds for a page. An encrypted PDF is refused (`InvalidPdf`); of one whose pages hold more than
  can be read - drawings of many megabytes - the rest is unclear.

## The verdicts of the official tools

The rules are the official Schematron stylesheets - EN 16931 1.3.16 of CEN and XRechnung 3.0.2 of the KoSIT
validator configuration of 2026-08-31, EN 16931 1.3.16 of CEN and 1.3.17 with the corrections of OpenPeppol from the
releases 3.0.21 and 3.1.0 of Peppol BIS Billing 3.0, ZUGFeRD 2.5.2 / Factur-X 1.09.2 and ZUGFeRD 2.6.0 /
Factur-X 1.10.0 of FeRD, the French rules
1.4.0.04 of FNFE-MPE, the rules 1.0.9 of RO e-Factura of the Romanian Ministry of Finance, the rules of NLCIUS of the
releases of 2026-05-21 and 2026-11-27 of the Nederlandse Peppol Autoriteit with the rules of EN 16931 1.3.16 and
1.3.17 they bring, the version of the rules of EN 16931 of AgID's validation 3.2.1 for Peppol in Italy -, compiled
from Saxon's execution plan and executed with Saxon's rules of evaluation, down to its
errors and its comparisons of `-0` and `NaN`. The XML is read as the XML parser of Java reads it, the parser of the
official tools, and libxml checks the schemas with the verdict of Xerces where the two differ (decimals of more than
24 digits; the values of anyURI, date, time and dateTime; `xsi:type`; the locations of `xsi:schemaLocation`, which
libxml does not check; the length of a value with characters beyond the Basic Multilingual Plane, which Xerces
counts in the code units of UTF-16).

This is proven for 3,264 documents (the official samples, the unit tests of CEN, the test documents of the
Nederlandse Peppol Autoriteit and variants made to fire every rule): every finding equals Saxon's, every schema
verdict Xerces', every report the KoSIT validator's; the package's own rules of Peppol and of AgID give the findings
of the official rules of OpenPeppol and of AgID's validation; checked with the rules of RO e-Factura, each of the 1,056 UBL
documents among them gets the answer of the validator of the Romanian Ministry of Finance; the reading of XML and the
values of the schemas are held to the parser and the schema validator of Java (138 documents, each made for one of its
rules, 15,968 values and the lengths of 525 more).

Saxon evaluates a variable eagerly once it has needed its value twenty times - in earlier documents or earlier in the
same one - and may then stop at an error in a value the rule does not need; the validator evaluates it only when it
is needed, as Saxon does at first, and gives the findings. Two things depend on the server, as they do with the
official tools: a date without timezone is compared in the implicit timezone - Saxon takes the one of the JVM, the
validator the one of PHP (`date.timezone`) -, and where the regular expression library cannot follow, the rule set is
reported as not applied (`PROCESSING_ERROR`) instead of deciding the rule: a pattern beyond its limits (a count above
65535, groups nested deeper than 250 parentheses - a group around alternatives takes two -, a counted group too large
once it is copied for each repetition; no rule comes near), a long text in a repeated group with PHP's
`pcre.recursion_limit` of 100,000 (from about 33,000 characters for `^(a|b)*$`, from fewer the deeper capturing
groups nest), or a text a pattern backtracks over long with PHP's `pcre.backtrack_limit` of 1,000,000 - of the rules,
AgID's BR-IT-DC-203 on an address of about 30 characters in many short parts and BR-IT-DC-141 on about 1,400
characters with a line break; these values are invalid, the invoice is rejected either way. Higher limits in php.ini
move these bounds; PCRE then takes memory outside PHP's `memory_limit` (about 190 MB at 300,000 characters). A
regular expression is read and optimized as Saxon does it, with Saxon's own tables of Unicode, and matched by PCRE,
which follows XPath where Saxon's matcher departs from it in patterns no rule uses (going back into a repeated group,
for one); every regular expression of the rules gives Saxon's results on the values of the test documents (up to 300
characters) and on texts derived from them.
Where an official rule is wrong, the validator is wrong with it: it gives the verdict of the official tools.

A validation takes from a few to a few hundred milliseconds for usual invoices; large ones take about 3 ms per line
(1,000 lines of XRechnung about 3 s, 1,200 lines of ZUGFeRD EXTENDED about 6 s). The memory needed is about 40 to 60
times the size of the XML.
