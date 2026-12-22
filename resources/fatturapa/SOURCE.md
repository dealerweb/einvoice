# FatturaPA (Agenzia delle Entrate)

FatturaPA is the format of the Sistema di Interscambio (SdI) of the Agenzia delle Entrate: every invoice between
companies in Italy and to consumers goes through the SdI in it. It is no syntax of EN 16931. Its schemas are published
at https://www.fatturapa.gov.it/it/norme-e-regole/documentazione-fattura-elettronica/formato-fatturapa/ (files below
https://www.fatturapa.gov.it/export/documenti/fatturapa/), each release with the day the SdI takes it from:

| Release | From | Ordinary invoice | Simplified invoice | Format specification |
|---|---|---|---|---|
| `1.2.3` | 2025-04-01 | `1.2.3/Schema_VFPR12_v1.2.3.xsd` | `1.2.3/Schema_VFSM10v_1.0.2.xsd` (1.0.2) | V1.4 (folder `v1.4`) |
| `1.2.4` | 2027-01-11 | `1.2.4/Schema_VFPR12_v1.2.4.xsd` | `1.2.4/Schema_VFSM10_v1.0.3.xsd` (1.0.3) | V1.5 (folder `v1.5`), technical specifications 1.10 of 2026-11-20 |

The schemas as published, with LF instead of CRLF, otherwise unchanged (sha256 of the files as published):

| File | sha256 |
|---|---|
| `Schema_VFPR12_v1.2.3.xsd` | `152944f6eef9f5d69ef6e955ee173b32142b00a8c1c5222fc97dfab5910e8a8c` |
| `Schema_VFSM10v_1.0.2.xsd` | `1640503a126507a4834ad730eb0b5d570585f964e52f1088ffc67cc4bfe095f9` |
| `Schema_VFPR12_v1.2.4.xsd` | `0b238434b0ad24c4cfc543afd6d1adcabc5978cdeab0b4235b0bc72f748e7b31` |
| `Schema_VFSM10_v1.0.3.xsd` | `1935e450005087ea69dc20abe5200db7f9c2cbbb59985aae8f7552b5036f3f8c` |

The schema of an invoice to a public administration (`Schema_VFPA12_...`) is byte for byte the one of the others
(`Schema_VFPR12_...`). The schemas import the schema of XML signatures from the W3C; the package reads the copy of
UBL 2.1 in `resources/kosit-validator/resources/ubl/2.1/xsd/common/UBL-xmldsig-core-schema-2.1.xsd` instead.

The Agenzia delle Entrate publishes the files without a licence. Under Italian law, data and documents a public
administration publishes without a licence are open data (Art. 52(2) of the Codice dell'Amministrazione Digitale,
D.Lgs. 82/2005).
