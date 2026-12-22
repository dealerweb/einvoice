# CLDR sources (49.0.0)

Display names of countries, currencies and languages, the plural rules and the forms of units after a number in
German, English, French, Dutch, Croatian, Romanian and Italian, taken unchanged from release **49.0.0** of cldr-json (https://github.com/unicode-org/cldr-json, tag `49.0.0`, commit
`a4b67247b446fd51b475991017a2481911210c60`, published 2026-10-22), the JSON edition of the Unicode Common
Locale Data Repository (CLDR). License: Unicode License V3 (`LICENSE`, see `NOTICE`).

Why CLDR: the EN 16931 code lists name codes in English only, and for countries with the ISO short name
("United States of America (the)", "Korea (the Republic of)"). CLDR is the maintained source of display names
that operating systems and browsers use, in every language of the package ("United States", "Vereinigte Staaten",
"États-Unis", "Verenigde Staten", "Sjedinjene Američke Države", "Statele Unite ale Americii", "Stati Uniti"). The code lists `country`, `currency` and `language`
take these names; codes CLDR does not know keep the official English name (country 1A Kosovo, XI Northern Ireland,
66 collective language codes such as `afa`, a few currencies) or have names of the package's own.

The code lists name a unit in the singular ("Stunde", "sat"); after a number it takes the form of the number
("3 Stunden"; Croatian "21 sat", "3 sata", "5 sati"). CLDR has the plural rules of every language and the long forms
of common units with their grammatical cases; English takes those of `en-GB`, which spells them like the names of
UN/ECE (metre, litre, tonne). Units CLDR does not name have forms of the package's own, and so has the Romanian
kilowatt hour: CLDR 49 writes its form for one without the number ("kilowatt-oră").

The names are compiled into `resources/compiled/codelists.php`, the plural rules and the forms of units into
`resources/compiled/units.php`; the files are not part of the package.

| File | Path in cldr-json | Used for | sha1 |
|---|---|---|---|
| `de/territories.json` | `cldr-json/cldr-localenames-full/main/de/territories.json` | country names | `3699c00e36b6def1e607e37cb4e01497b8a5079e` |
| `en/territories.json` | `cldr-json/cldr-localenames-full/main/en/territories.json` | country names | `955b7f013156a1502b822435e20c56d32acadb8b` |
| `fr/territories.json` | `cldr-json/cldr-localenames-full/main/fr/territories.json` | country names | `df68f56bd874facce46b7f32156d05db54536a8d` |
| `nl/territories.json` | `cldr-json/cldr-localenames-full/main/nl/territories.json` | country names | `8fef401409da345e640477aa7ba2c96ee8e7bf71` |
| `hr/territories.json` | `cldr-json/cldr-localenames-full/main/hr/territories.json` | country names | `08af5d860184e48f1d70dbcb24f60422b639acde` |
| `ro/territories.json` | `cldr-json/cldr-localenames-full/main/ro/territories.json` | country names | `6652128913a61ea1c4a157fcfea1ed2b58a66eef` |
| `it/territories.json` | `cldr-json/cldr-localenames-full/main/it/territories.json` | country names | `ad616336ae68f1f0f1ea2886f9bfce8dd56a3612` |
| `de/currencies.json` | `cldr-json/cldr-numbers-full/main/de/currencies.json` | currency names | `4a9552874c2688571274558737fec2642bb27797` |
| `en/currencies.json` | `cldr-json/cldr-numbers-full/main/en/currencies.json` | currency names | `910699263c2c22aa2cfa285b7ac222bb0ffe2553` |
| `fr/currencies.json` | `cldr-json/cldr-numbers-full/main/fr/currencies.json` | currency names | `f2b5b63dcc1c695aa41d5de9eae1bb2c12d4cc2c` |
| `nl/currencies.json` | `cldr-json/cldr-numbers-full/main/nl/currencies.json` | currency names | `3d00c270302ae3febd58396aabe8def446e64a9b` |
| `hr/currencies.json` | `cldr-json/cldr-numbers-full/main/hr/currencies.json` | currency names | `31f09328afa3a97e88e33fe6094e33f57e2f4aca` |
| `ro/currencies.json` | `cldr-json/cldr-numbers-full/main/ro/currencies.json` | currency names | `d8f3bc4de3960d6095e78de6a9cec110cd049ffe` |
| `it/currencies.json` | `cldr-json/cldr-numbers-full/main/it/currencies.json` | currency names | `bc35a2f9e6dc9b658015f8181d0e63f2c661b527` |
| `de/languages.json` | `cldr-json/cldr-localenames-full/main/de/languages.json` | language names | `6bcdedd5cf34a07cf13a7a5ae85aad313229dc19` |
| `en/languages.json` | `cldr-json/cldr-localenames-full/main/en/languages.json` | language names | `c87ab682f1567c95d52f0e940de608ae6df34f48` |
| `fr/languages.json` | `cldr-json/cldr-localenames-full/main/fr/languages.json` | language names | `eb72af69d4861403dc9f0eb4346dedde45715127` |
| `nl/languages.json` | `cldr-json/cldr-localenames-full/main/nl/languages.json` | language names | `520664579213df0f1395aa457baf4c443b8bcc2d` |
| `hr/languages.json` | `cldr-json/cldr-localenames-full/main/hr/languages.json` | language names | `5da74ba2ed3aa396d5369c606c443d2d0e8c21e9` |
| `ro/languages.json` | `cldr-json/cldr-localenames-full/main/ro/languages.json` | language names | `2ea15ec14e2edc3e5dc59ca2f7972498f2bc5273` |
| `it/languages.json` | `cldr-json/cldr-localenames-full/main/it/languages.json` | language names | `104e69fbb436ff214be93257203c5de22e157f9e` |
| `de/units.json` | `cldr-json/cldr-units-full/main/de/units.json` | forms of units | `95ba19b6fa19892719cb7294c90b597065f44d1d` |
| `en-GB/units.json` | `cldr-json/cldr-units-full/main/en-GB/units.json` | forms of units (British spelling) | `65aa8dbe5e25a043683ee4a285adcaf55a1ca397` |
| `fr/units.json` | `cldr-json/cldr-units-full/main/fr/units.json` | forms of units | `fcd415e17fdfcfe976148f8b09dbdeb247406b6b` |
| `nl/units.json` | `cldr-json/cldr-units-full/main/nl/units.json` | forms of units | `d41d7e25fbd226f0cea1e02f78fa85dd5ccc0bae` |
| `hr/units.json` | `cldr-json/cldr-units-full/main/hr/units.json` | forms of units | `27e4c57a1ba00caaf94cf1dd90ff6af91039cfbf` |
| `ro/units.json` | `cldr-json/cldr-units-full/main/ro/units.json` | forms of units | `9faac680202ca79d2d8087c89267fc3c37221bc6` |
| `it/units.json` | `cldr-json/cldr-units-full/main/it/units.json` | forms of units | `bbc8f9c26000c21036485dcccb3badecb411f2e3` |
| `supplemental/plurals.json` | `cldr-json/cldr-core/supplemental/plurals.json` | plural rules of every language (cardinal numbers) | `1c5b53d96d901a73fbe6c62871924401d1e05e52` |
| `supplemental/aliases.json` | `cldr-json/cldr-core/supplemental/aliases.json` | ISO 639-2 codes CLDR does not use directly (`ger`, `deu` -> `de`) | `6514bcc6c508256162f12ac134a40b8953051a0c` |
| `LICENSE` | `LICENSE` | Unicode License V3 | `aeeef93ed46b57d858d6eefb5b9881c97a42de75` |
| `VERSION` | - | the release number, recorded in `resources/compiled/codelists.php` and `units.php` | - |
