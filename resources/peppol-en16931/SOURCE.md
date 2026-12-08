# The rules of EN 16931 in the versions of Peppol BIS Billing 3.0 (CEN/TC 434)

A release of Peppol BIS Billing 3.0 brings the rules of EN 16931 it applies, as Schematron in its folder `rules/sch`.
The validator applies those of a release, compiled from these files, when it checks a document whose specification
identifier begins with the one of Peppol BIS Billing 3.0, or with `Profile::Peppol`, with that release - together
with the package's rules of Peppol of the release (`resources/peppol`), in place of the rules of EN 16931 it applies
to every other document (release 1.3.16 of CEN, from the configuration of KoSIT in `resources/kosit-validator`).

Taken unchanged (line endings LF) from the releases of Peppol BIS Billing 3.0 of OpenPeppol,
https://github.com/OpenPEPPOL/peppol-bis-invoice-3, the source archive of the tag: the rules of EN 16931 of the
validation artefacts of CEN/TC 434 (https://github.com/ConnectingEurope/eInvoicing-EN16931) in the version of the
release. Licence: European Union Public Licence 1.2 (`LICENSE-EUPL-1.2`), as the header of the files says. The
package contains what is compiled from them, not the files themselves.

| Release | Tag, commit | Source archive of the tag (sha1) | The rules of EN 16931 |
|---|---|---|---|
| 3.0.21 | `3.0.21` (with the hotfix of 2026-10-28), `5df0eff7c8efafd7c79c0dacce55082d175db759` | `d938bdf63f2152ff5106c426f70ff45bb8ae02bc` | release 1.3.16 of CEN, as CEN publishes it |
| 3.1.0 | `3.1.0`, `35f81dfd97a01043af84e4c546686fd6ff824877` | `4208c2e9ad3ab278b89ce970b203bb967c8af767` | release 1.3.17 of CEN with the changes of OpenPeppol below |

| File of the release | sha1 | In the package |
|---|---|---|
| 3.0.21: `rules/sch/CEN-EN16931-UBL.sch` | `c872498e28cb41174d278983df7fa9a52fef93fc` | compiled into `resources/compiled/validation/peppol-en16931-ubl-3.0.21.php` |
| 3.0.21: `rules/sch/CEN-EN16931-CII.sch` | `e4476f9a4525aef2614b98b3460fb63e54be906d` | compiled into `resources/compiled/validation/peppol-en16931-cii-3.0.21.php` |
| 3.1.0: `rules/sch/CEN-EN16931-UBL.sch` | `ef2437be23fba9d40a5d9054ff8d765856ffaf5d` | compiled into `resources/compiled/validation/peppol-en16931-ubl-3.1.0.php` |
| 3.1.0: `rules/sch/CEN-EN16931-CII.sch` | `a572a9782e0c9afd14b0898d6648b173c992b7dc` | compiled into `resources/compiled/validation/peppol-en16931-cii-3.1.0.php` |

SchXslt 1.10.1, the compiler of the stylesheets of CEN and KoSIT, compiles them to XSLT first.

Release 3.0.21 brings the files of release 1.3.16 as CEN publishes them, one per syntax. They check what the
configuration of KoSIT checks, but for one warning in CII: CEN defines the test of `CII-SR-282`
("BuyerTaxRepresentativeTradeParty should not be present") twice - CEN's own files have the second,
`not(ram:SellerTaxRepresentativeTradeParty/ram:ID)`, the stylesheet of KoSIT the first,
`not(ram:BuyerTaxRepresentativeTradeParty)`. Release 3.1.0 has the second as well.

What OpenPeppol changed in release 3.1.0 against release 1.3.17 of CEN is all in CII - in UBL only the messages of
`UBL-SR-25` and `UBL-SR-59` differ:

- the identifiers of the rules of the VAT categories IGIC (`L`) and IPSI (`M`), which CEN had swapped: `BR-IG-*` are
  those of IGIC and `BR-IP-*` those of IPSI, as in UBL. The tests stayed as they were: in CII a rate of 0 % for IGIC
  is refused (`BR-IG-05` to `BR-IG-07`), in UBL it is accepted.
- `CII-SR-035` (`ram:DescriptionCode`) and `CII-SR-221` (`ram:IncludedSubordinateTradeLineItem`) check the invoice
  line, where these elements are, instead of its line document; and the warnings on the notes of a line
  (`CII-SR-039` to `CII-SR-044`) apply - in CEN's version a second rule with the same context hides them.

The compiled rule sets keep the licence of their source, the European Union Public Licence 1.2, and name source and
licence in their first line.
