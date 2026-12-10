# The rules of NLCIUS (Nederlandse Peppol Autoriteit)

NLCIUS is the Dutch specification of EN 16931 of the Standaardisatieplatform e-factureren, specification identifier
`urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0`: in UBL called SI-UBL 2.0, in CII NLCIUS-CII, with
the extension G-account (`urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0#conformant#urn:fdc:nen.nl:gaccount:v1.0`)
for the payment of a part of an invoice to a G-account. The Nederlandse Peppol Autoriteit (NPa) publishes its rules
as Schematron and as XSLT compiled from it, each with the rules of EN 16931 of CEN/TC 434 in the version it applies,
at https://github.com/peppolautoriteit-nl/validation. Each release is in effect from a day of its own, as its notes
on GitHub say:

| Release (tag) | Commit | In effect from | SI-UBL 2.0 | G-account | NLCIUS-CII | Rules of CEN/TC 434 |
|---|---|---|---|---|---|---|
| `2026-05-21` | `0561da39740b6e753ba3d3dd12b87c3df3bb562f` | 2026-08-17 | 2.0.3.13 | 1.0.2.13 | 1.0.3.13 | 1.3.16 |
| `2026-11-27` | `3e61a0b7ff89142e0844a5a1e6bb312b8c0dab15` | 2027-02-22 | 2.0.3.14 | 1.0.2.14 | 1.0.3.14 | 1.3.17 |

Of each release, from the archive of its tag (sha1 `29b6d3fd20ffc5ac42e1d922cf8b668a4d3b95e4` for 2026-05-21,
`5c85e1bbaab4d474f00e1313bd835493100606bc` for 2026-11-27), the three stylesheets of its folder `xsl`, unchanged:

| File | sha1 in 2026-05-21 | sha1 in 2026-11-27 |
|---|---|---|
| `si-ubl-2.0.xsl` | `18a41d35a0dad8d4073c6246ef269aa9a61ba0f4` | `d0dee802828f8db5329c9f6f5ea70e64239514c6` |
| `si-ubl-2.0-ext-gaccount.xsl` | `5ec7d4e375e2064bddf21f46c94f8d9568e2ccdd` | `3189239c89cfe367674bad08fd6c79f6162bac25` |
| `nlcius-cii-1.0.xsl` | `72b61b98741115fb9637ad513d2a701fd67ae1c5` | `cb33176e7ac9c40b58e8995c60176bfa448e9d8c` |

They are compiled into `resources/compiled/validation/nlcius-ubl-<release>.php`, `nlcius-gaccount-<release>.php` and
`nlcius-cii-<release>.php`; the package contains these, not the stylesheets. The stylesheets of release 2026-11-27
name the versions of the release before in their title; compiled anew from the Schematron of the release, they
differ in nothing else.

Licences: the repository of the NPa is under the MIT License (`LICENSE`, Copyright (c) 2017 Stichting
Simplerinvoicing). The rules of EN 16931 of CEN/TC 434 in the stylesheets and the rules of NLCIUS-CII carry the header
"Licensed under European Union Public Licence (EUPL) version 1.2" (`LICENSE-EUPL-1.2`); beside its copy of the rules
of CEN/TC 434 the repository has the text of the Apache License 2.0 (`LICENSE-CenPC434.txt`, as there). The rules of
SI-UBL 2.0 and of G-account carry no header of their own.

The package applies them as the stylesheets do: to a UBL invoice or credit note whose specification identifier
begins with the one of NLCIUS - the rules of SI-UBL 2.0 apply to every identifier that contains it -, the rules of
G-account where it begins with the identifier of G-account; to a CII invoice with one of these two identifiers,
those the rules of NLCIUS-CII apply to - the identifier read as the rules read it, whitespace around it aside. Without
a release given it takes the one in effect on the day of the check.
