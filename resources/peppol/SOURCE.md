# The rules of Peppol BIS Billing 3.0 (own implementation)

`<release>/peppol-ubl.sch` (UBL Invoice and CreditNote) and `<release>/peppol-cii.sch` (UN/CEFACT CII D16B) hold the
rules of a release of Peppol BIS Billing 3.0 of OpenPeppol as this package implements them: written for the package
(MIT License, like the rest of it), not taken from the validation artefacts of OpenPeppol. Every rule carries the
identifier the specification gives it (`PEPPOL-EN16931-R001`, `DE-R-003`, ...) and comes to the same verdict with the
same flag (fatal or warning) at the same node as the official rules of the release, from
https://github.com/OpenPEPPOL/peppol-bis-invoice-3 - in all unit tests and examples of the release. The arrangement of
the rules, their helper functions and their messages are the package's own.

| Release | Mandatory from | Official rules | Unit tests and examples |
|---|---|---|---|
| `3.0.21` | 2026-08-17 | tag `3.0.21`, with the hotfix of 2026-10-28 | 707 in UBL, 351 in CII |
| `3.1.0` | 2027-02-22 | tag `3.1.0` | 744 in UBL, 360 in CII |

| File | Content |
|---|---|
| `<release>/peppol-ubl.sch`, `<release>/peppol-cii.sch` | the rules as Schematron - the source |
| `<release>/peppol-ubl.xsl`, `<release>/peppol-cii.xsl` | compiled from them by SchXslt 1.10.1, the compiler of the stylesheets of CEN and KoSIT |

The package contains what is compiled from them: `resources/compiled/validation/peppol-ubl-<release>.php` and
`peppol-cii-<release>.php`, the rule sets the validator applies after the rules of EN 16931 to a document whose
specification identifier begins with the one of Peppol BIS Billing 3.0 (or with `Profile::Peppol`) - those of the
release in force on the day of the check, or of the release given (`new Validator(peppolRelease: '3.1.0')`).

The rules of EN 16931 are those the release brings with it, compiled from its own files
(`resources/peppol-en16931/SOURCE.md`): release 3.0.21 those of release 1.3.16 of CEN, release 3.1.0 those of release
1.3.17 of CEN with the changes of OpenPeppol. Where a rule of a release does not do what its text says, the package's
rule does what the release's does - the verdicts are the point: in CII the rule of the type code
(P0100) is written for `ram:ExchangedDocument`, which CII does not have, and never applies; DK-R-007 looks for the
mandate reference below the payment means.
