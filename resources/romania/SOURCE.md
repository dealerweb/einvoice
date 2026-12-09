# The rules of RO e-Factura (Romanian Ministry of Finance)

RO e-Factura is the national system of electronic invoices of Romania. Its rules - the national specification
CIUS-RO and the rules of EN 16931 of CEN/TC 434 in the version of the Ministry of Finance, for UBL Invoice and
CreditNote - are published by the ministry as Schematron on the page "Informații tehnice" of RO e-Factura,
https://mfinante.gov.ro/ro/web/efactura/informatii-tehnice: release **1.0.9**, valid since 2024-06-05,
https://mfinante.gov.ro/static/10/eFactura/ro16931-ubl-1.0.9.zip (sha1 `5d9e3850c6849f0ffca46dd0b97973a9646bac21`).
Licence: European Union Public Licence 1.2 (`LICENSE-EUPL-1.2`), as the header of the files says. The ministry
publishes no rules for CII.

| File of the archive (`ro16931-ubl-1.0.9/`) | sha1 |
|---|---|
| `EN16931-CIUS_RO-UBL-validation.sch` | `a2c06ed5dec80b791577c66572e0d95eaa42b7b7` |
| `UBL/EN16931-UBL-model.sch` | `20bdf2a7767970e548f07e07a0687f51a2285910` |
| `UBL/EN16931-UBL-syntax.sch` | `4152a5786c91e30311069d87a98aa30cd72bdd2f` |
| `abstract/EN16931-model.sch` | `83d3155c3c5424b0fcb4dd7ba6a3fc7b12416b04` |
| `abstract/EN16931-syntax.sch` | `c880c46dd568eef4310395a11b2f0ad704aad9d3` |
| `cius-ro/RO16931-rules.sch` | `6cd4a86aec2a116eb22f9070f9391fbf2a85afa2` |
| `codelist/EN16931-UBL-codes.sch` | `4b60fc48e9c6bd921c2c141fba9fcbcfe7bf3687` |

All taken unchanged but for the line endings of `cius-ro/RO16931-rules.sch`, CRLF to LF as in the other files (then
sha1 `c67187c22837313e5a5c91441ccb0aa31bca45d2`); the folder `preprocessed` of the archive, with older versions, is
not taken. SchXslt 1.10.1 compiles `EN16931-CIUS_RO-UBL-validation.sch` with the files it includes to XSLT - each
rule in a pattern of its own and each context as ph-schematron, the Schematron processor of the validator of the
ministry, reads it -, and that is compiled into `resources/compiled/validation/ro16931-ubl.php`; the package
contains this, not the files themselves.

The validator of the ministry, ROeFacturaValidator 1.3.0 of 2024-12-12,
https://mfinante.gov.ro/static/10/eFactura/roefacturavalidator_12122024.zip (sha1
`47bfa6f95dcc90d93e33ca96cd6445333c87723d`), brings the same files. The package applies them as that validator does:
to a UBL invoice whose specification identifier (BT-24) begins with
`urn:cen.eu:en16931:2017#compliant#urn:efactura.mfinante.ro:` - its rule BR-RO-001 judges the rest -, to the file
read as UTF-8 text, without comments, every rule to every element its context names, every finding an error, check
by check: a check that cannot be evaluated is left out and the others go on.

## The identifier check

`ro-identifiers.sch` is the package's own implementation (MIT License, the `LICENSE` of the package) of the check of
the identifiers of seller and buyer that the validator of the ministry runs after the rules, when they find nothing:
the fiscal code of a company (CUI), the personal numeric code (CNP) and the tax number of a foreigner (NIF), with
the messages of the validator, reading digits as Java does (the decimal digits of every script of the Basic
Multilingual Plane). SchXslt 1.10.1 compiles it to XSLT, and that is compiled into
`resources/compiled/validation/ro-identifiers.php`.
