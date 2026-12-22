# The rules of AgID for Peppol BIS Billing 3.0 in Italy

AgID (Agenzia per l'Italia Digitale), the Peppol Authority of Italy, publishes the rules with which it checks an
invoice or credit note of Peppol BIS Billing 3.0 in Italy, for UBL only - its Italian page names the specification
"Peppol BIS Fatturazione 3.0.21.2(IT)" (https://peppol-docs.agid.gov.it/docs/my_index_fatt.jsp), its English page
still "Peppol BIS Billing 3.0.21.1(IT)" (https://peppol-docs.agid.gov.it/docs/my_index_fatt-ENG.jsp, both on
2026-12-19). A document names them with one of two
specification identifiers (BT-24), a Seller outside Italy the first, a Seller in Italy the second:

    urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0#compliant#urn:www.agid.gov.it:trns:fattura:3
    urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0#conformant#urn:www.agid.gov.it:trns:fattura:3

AgID's description of the syntax of a credit note names `...trns:nota_credito:3.0` instead of `...trns:fattura:3.0`
(https://peppol-docs.agid.gov.it/docs/xml/ENG/peppol-bis-invoice-3/agid-ubl-creditnote.html), AgID's examples of credit
notes `...trns:fattura:3`; both count.

AgID's validation checks such a document, pattern by pattern, with its version of the rules of EN 16931 of CEN/TC 434,
its version of the rules of Peppol BIS Billing 3.0 of OpenPeppol, the Italian CIUS (`BR-IT-*`) and the Italian
extension for FatturaPA (`BR-IT-DE-*`). The package checks with these four parts, whichever release of Peppol is in
force: AgID's version 3.2.1 builds on release 3.0.21. A dynamic error in one part ends AgID's stylesheet with all four;
the package reports it for the rule set of the part.

AgID publishes them at https://peppol-docs.agid.gov.it/docs/attachments/, without dates, and has changed version 3.2.1
under the same number. The package took them on 2026-12-19:

| File | Last changed | sha1 |
|---|---|---|
| `AGID-PEPPOL-Validator-Billing-3.2.1.zip` (the stylesheets of the validation) | 2026-12-16 | `ed910b8289c58ffc64fe0a495c700f8c6ef89d5e` |
| `AGID-PEPPOL-Schematron-Billing-3.2.1.zip` (the Schematron they are compiled from) | 2026-12-16 | `5e466f9b99d36ae6bae3ec07b826c6c0afc9c07b` |

| Rule set | Source | Licence |
|---|---|---|
| `agid-en16931-ubl` | AgID's version of the rules of CEN/TC 434: the stylesheet `xsl/PEPPOL/3.0/CEN/CEN-EN16931-UBL.xsl` of the validation package (sha1 `520babe0c99e3e03f300b10446cd27124d9736b6`), unchanged, compiled from `peppolbis-en16931-ubl-3.0-invoice/Schematron/*/CEN` of the Schematron package | European Union Public Licence 1.2 (`LICENSE-EUPL-1.2`), as the header of AgID's Schematron says |
| `agid-peppol-ubl` | the package's own implementation of AgID's version of the rules of OpenPeppol | MIT License, the package's |
| `agid-cius-ubl`, `agid-extension-ubl` | the package's own implementation of the Italian CIUS and of the extension: AgID's contexts in AgID's order - within a pattern only the first rule whose context a node matches checks it - with the same tests, the messages its own | MIT License, the package's |

The package contains what is compiled from them, `resources/compiled/validation/agid-*.php`, and AgID's stylesheet of
its version of the rules of CEN, `agid-3.2.1/CEN-EN16931-UBL.xsl` (unchanged): the source the European Union Public
Licence asks for, which AgID's page may no longer have once AgID changes the file under the same number.

## AgID's version of the rules of CEN/TC 434

Against release 1.3.16 of CEN, which release 3.0.21 of Peppol applies:

- warnings with `-NA` added to the identifier: `UBL-SR-52` (more than one Invoice line object identifier), `BR-E-01`
  and `BR-E-08` (the VAT breakdown of the category "Exempt from VAT"), rules of CEN, and `UBL-CR-001`, `UBL-CR-018`,
  `UBL-CR-047`, `UBL-CR-052`, `UBL-CR-170`, `UBL-CR-195`, `UBL-CR-513`, `UBL-CR-528` and `UBL-CR-529`, warnings of CEN
  already;
- `BR-CO-26` takes a Seller identifier with the scheme `SEPA` as well;
- code lists of an earlier release: the currencies with ANG and BGN and without XCG (`BR-CL-03` to `BR-CL-05`), the
  identifier schemes of ISO/IEC 6523 without 0245 to 0248 (`BR-CL-10`, `BR-CL-11`, `BR-CL-21`, `BR-CL-26`), the
  electronic address schemes without 0242, 0245, 0246 (GEBA) and 0248 (`BR-CL-25`);
- without `UBL-SR-56`.

## AgID's version of the rules of OpenPeppol

Against release 3.0.21:

- as in release 3.0.20: the business process of BT-23 (any number NN of `urn:fdc:peppol.eu:2017:poacc:billing:NN:1.0`),
  the type codes of `PEPPOL-EN16931-P0112` (326 and 384 between German parties only) and the German rules (codes
  without normalize-space - the type code of `DE-R-026` and the payment means codes of the contexts of `DE-R-019`,
  `DE-R-020` and `DE-R-024-1`/`-2` compared as numbers, the others as written -, the earlier patterns of `DE-R-018` and
  `DE-R-028`, no `DE-R-T02`);
- warnings with `-NA` added: `PEPPOL-EN16931-R100`, `DK-R-003`, `DK-R-010`, `DK-R-011`, `DK-R-017` and every Swedish
  and Greek rule;
- the electronic address schemes 0202 (certified email, PEC) and 0205 (recipient code of the SdI, CODDEST);
- the formats of the Dutch identifiers are checked before those of the schemes 0208, 0201, 0210, 9907, 0211, 0007 and
  0151, and `PEPPOL-COMMON-R056-2` takes the VAT identifier as written: a Dutch VAT identifier with the scheme 0208,
  0201, 0210, 0211, 0007 or 0151 gets `PEPPOL-COMMON-R056-2` instead of the check of its scheme (the one of 9907 checks
  an electronic address only);
- the rule of `DE-R-002` has the context of the rule before it: `DE-R-002` never fires.

AgID's package is not of one mind about the business process of BT-23: the stylesheet of the part alone
(`OPENPEPPOL/PEPPOL-EN16931-UBL.xsl`) reads it as release 3.0.21 does (`01`, `02`, the processes of France), the
stylesheet with all rules - AgID's validation, which the package follows - as release 3.0.20 (any number NN): there
`urn:peppol:bis:billing_with_response` and the processes of France are refused (`PEPPOL-EN16931-R007`),
`urn:fdc:peppol.eu:2017:poacc:billing:05:1.0` is accepted.

## What the Italian rules check

They apply to every document checked with them, whatever its identifier or Seller, and some check more than their
message names: `BR-IT-081` every note, `BR-IT-DC-161` every telephone and fax number. Some never fire, in AgID's
validation neither: `BR-IT-001` and `BR-IT-DC-002` (behind the rule of the Invoice, `BR-IT-260`, in the same pattern -
the specification identifier is not checked), `BR-IT-DC-110A` (its context names `PartyLegalEntity` without its
namespace), `BR-IT-521` (`PartyIdentification` of `AccountingCustomerParty`, which UBL does not have), `BR-IT-DE-020`
and `BR-IT-DE-045` (`cbc:Cityname`, which UBL does not have: always true), `BR-IT-DE-035` (`cac:Despatch` of the
Invoice, which UBL does not have) and `BR-IT-DE-052` (`cbc:LineID` of a line, which UBL does not have: always true).
