# CLDR sources (49.0.0)

Display names of countries, currencies and languages in German, English, French and Dutch, taken unchanged
from release **49.0.0** of cldr-json (https://github.com/unicode-org/cldr-json, tag `49.0.0`, commit
`a4b67247b446fd51b475991017a2481911210c60`, published 2026-10-22), the JSON edition of the Unicode Common
Locale Data Repository (CLDR). License: Unicode License V3 (`LICENSE`, see `NOTICE`).

Why CLDR: the EN 16931 code lists name codes in English only, and for countries with the ISO short name
("United States of America (the)", "Korea (the Republic of)"). CLDR is the maintained source of display names
that operating systems and browsers use, in every language of the package ("United States", "Vereinigte Staaten",
"États-Unis", "Verenigde Staten"). The code lists `country`, `currency` and `language` take these names; codes CLDR
does not know keep the official English name (country 1A Kosovo, XI Northern Ireland, 66 collective language codes
such as `afa`, a few currencies) or have names of the package's own.

The names are compiled into `resources/compiled/codelists.php`; the files are not part of the package.

| File | Path in cldr-json | Used for | sha1 |
|---|---|---|---|
| `de/territories.json` | `cldr-json/cldr-localenames-full/main/de/territories.json` | country names | `3699c00e36b6def1e607e37cb4e01497b8a5079e` |
| `en/territories.json` | `cldr-json/cldr-localenames-full/main/en/territories.json` | country names | `955b7f013156a1502b822435e20c56d32acadb8b` |
| `fr/territories.json` | `cldr-json/cldr-localenames-full/main/fr/territories.json` | country names | `df68f56bd874facce46b7f32156d05db54536a8d` |
| `nl/territories.json` | `cldr-json/cldr-localenames-full/main/nl/territories.json` | country names | `8fef401409da345e640477aa7ba2c96ee8e7bf71` |
| `de/currencies.json` | `cldr-json/cldr-numbers-full/main/de/currencies.json` | currency names | `4a9552874c2688571274558737fec2642bb27797` |
| `en/currencies.json` | `cldr-json/cldr-numbers-full/main/en/currencies.json` | currency names | `910699263c2c22aa2cfa285b7ac222bb0ffe2553` |
| `fr/currencies.json` | `cldr-json/cldr-numbers-full/main/fr/currencies.json` | currency names | `f2b5b63dcc1c695aa41d5de9eae1bb2c12d4cc2c` |
| `nl/currencies.json` | `cldr-json/cldr-numbers-full/main/nl/currencies.json` | currency names | `3d00c270302ae3febd58396aabe8def446e64a9b` |
| `de/languages.json` | `cldr-json/cldr-localenames-full/main/de/languages.json` | language names | `6bcdedd5cf34a07cf13a7a5ae85aad313229dc19` |
| `en/languages.json` | `cldr-json/cldr-localenames-full/main/en/languages.json` | language names | `c87ab682f1567c95d52f0e940de608ae6df34f48` |
| `fr/languages.json` | `cldr-json/cldr-localenames-full/main/fr/languages.json` | language names | `eb72af69d4861403dc9f0eb4346dedde45715127` |
| `nl/languages.json` | `cldr-json/cldr-localenames-full/main/nl/languages.json` | language names | `520664579213df0f1395aa457baf4c443b8bcc2d` |
| `supplemental/aliases.json` | `cldr-json/cldr-core/supplemental/aliases.json` | ISO 639-2 codes CLDR does not use directly (`ger`, `deu` -> `de`) | `6514bcc6c508256162f12ac134a40b8953051a0c` |
| `LICENSE` | `LICENSE` | Unicode License V3 | `aeeef93ed46b57d858d6eefb5b9881c97a42de75` |
| `VERSION` | - | the release number, recorded in `resources/compiled/codelists.php` | - |
