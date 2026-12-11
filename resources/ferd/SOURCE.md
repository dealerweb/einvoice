# FeRD sources (ZUGFeRD 2.6.0 / Factur-X 1.10.0, ZUGFeRD 2.5.2 / Factur-X 1.09.2)

From the release packages of the Forum elektronische Rechnung Deutschland (FeRD), German edition. Download:
https://www.ferd-net.de/download-zugferd (registration and acceptance of the terms of use). Rights: see `NOTICE`.

| Release package | File | sha1 | Published | Applies |
|---|---|---|---|---|
| ZUGFeRD 2.6.0 / Factur-X 1.10.0 | `ZUGFeRD_2.6.0_DE.zip` | `b98df520841ee4fb7f74a489c46e3dd783413155` | 2026-12-02 | from 2027-01-04 |
| ZUGFeRD 2.5.2 / Factur-X 1.09.2 | `ZUGFeRD_2.5.2_DE.zip` | `ed0df56344f610b5d475c57975f90b155415082b` | 2026-08-04 | 2026-09-01 to 2027-01-03 |

An invoice is checked with the release that applies on the day of the check, or with the one given, and written in
the release of the day. The field list, the code lists and the element tree of the generator are built from the
newest release; the tree holds the profiles of the older one as parts of their own.

| File | Folder of the release package | Content | In the package |
|---|---|---|---|
| `1_FACTUR-X 1.10.0 - EN FR.xlsx` | `Dokumentation` | the field list: sheet "Factur-X CII D25A-1 EXTENDED" with id, XPath, data type and profiles of every element | compiled into `resources/compiled/facturx-fields.php` (ids, paths, data types and profiles - the names of the fields are the package's own) and `resources/compiled/cii-tree.php` (the element tree the generator writes along) |
| `2_EN16931 code lists values v18 - used from 2026-11-15 - Fx 1.10.0.xlsx` | `Dokumentation` | the EN 16931 code lists (European Commission, v18) with the lists of Factur-X: every code with its English name, per list version, changes and the business terms using it | compiled into `resources/compiled/codelists.php` |
| `7_ZUGFeRD_2.6.0_Technischer_Anhang_Profil_EXTENDED.pdf` | `Dokumentation` | the technical appendix of the EXTENDED profile | - |
| `Factur-X_<release>_<PROFILE>*.xsd` | `Schema`, `<n>_Factur-X_<release>_<PROFILE>` | the four XML schemas of each profile | `schema/<release>/<PROFILE>/`, unchanged |
| `FACTUR-X_<PROFILE>_codedb.xml` | `Schema`, `<n>_Factur-X_<release>_<PROFILE>/_XSLT_<PROFILE>` | the code lists the rules of the profile load | `schema/<release>/<PROFILE>/`, unchanged |
| `FACTUR-X_<PROFILE>.xslt` | `Schema`, `<n>_Factur-X_<release>_<PROFILE>/_XSLT_<PROFILE>` | the Schematron rules of the profile, compiled to XSLT | compiled into `resources/compiled/validation/facturx-<profile>-<release>.php` |

`<release>` stands for 1.10.0 (from ZUGFeRD 2.6.0) and 1.09.2 (from ZUGFeRD 2.5.2), `<PROFILE>` for MINIMUM, BASICWL,
BASIC, EN16931 and EXTENDED. All files are taken unchanged.

| File | sha1 |
|---|---|
| `1_FACTUR-X 1.10.0 - EN FR.xlsx` | `782edc22ebdd843d6c51910a6e9803bcccc88415` |
| `2_EN16931 code lists values v18 - used from 2026-11-15 - Fx 1.10.0.xlsx` | `820379479e00a487b2752035087e76b74ea35051` |
| `7_ZUGFeRD_2.6.0_Technischer_Anhang_Profil_EXTENDED.pdf` | `96f3394f0caeda7af6937820ee20a15cdfe79ab8` |

`resources/compiled/facturx-fields.php` records the sha1 of the workbook it was built from (key `source`).
