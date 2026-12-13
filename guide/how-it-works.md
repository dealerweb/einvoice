# How it works

[dealerweb/einvoice](../README.md) · [Reading](reading.md) · [Creating](creating.md) · [Checking](checking.md) ·
[Showing](showing.md) · [Errors](errors.md) · **How it works**

- **Reading:** the official mapping of the syntaxes to the semantic model of EN 16931, published by KoSIT as XSLT,
  runs compiled to PHP; for 295 invoices - the test suite and the visualization of KoSIT, the examples of every
  profile of two releases of FeRD, samples of Mustang and horstoeko/zugferd - it gives exactly the output of the
  stylesheets under Saxon. Two
  deviations are deliberate: an impossible date (30 February) is reported where Saxon aborts, and an indicator written
  as `1` or `0` counts like `true` and `false`, as the EN 16931 validation reads it. The model with readable names is
  read and written along trees of the syntaxes, built from the field list of the FeRD release and the XML schemas of
  UBL 2.1 and CII.
- **Nothing is lost silently:** what a document holds beyond the model is named (`unread()`); left out is only what
  carries no information (the currency of an amount that is the invoice currency, the provenance of a code).
- **Secure parsing:** no network access, documents with a DOCTYPE are rejected before parsing - in the encoding the
  document declares, so a DOCTYPE behind UTF-16 or UTF-7 is found as well -, elements nest at most 257 levels deep,
  names and attributes stay within the limits of the XML parser of Java, files are read from the file system only.
- **Validation:** the official Schematron stylesheets - EN 16931 of CEN, XRechnung of KoSIT, ZUGFeRD / Factur-X of
  FeRD, the French rules of FNFE-MPE, the rules of RO e-Factura and of NLCIUS - run compiled to PHP with the rules of
  evaluation of Saxon; libxml checks the schemas, with the verdict of Xerces where the two differ, the scenarios (which
  schema and rules apply to which document, message levels) are those of the KoSIT validator. Where an official rule is
  wrong, the validator is wrong with it: it gives the verdict of the official tools. The rules of Peppol BIS Billing
  3.0 are an own implementation with the verdicts of the official ones, for each release the package has, applied
  with the rules of EN 16931 in the version of that release. How this is proven:
  [Checking an invoice](checking.md#the-verdicts-of-the-official-tools).
- **The ZUGFeRD / Factur-X PDF** is written with an own PDF layer: it reads the structure of any PDF -
  cross-reference tables and streams, object streams, hybrid files, incremental updates, offsets that point to the
  wrong places - and writes the document anew in one revision.
- **The text of a PDF** is read by the same layer: a PDF knows no lines, it places words or single characters in any
  order. The operators of the pages, the encodings and the character maps of the fonts say which characters stand where
  - also of fonts that Ghostscript converted for PDF/A without a map to Unicode -, their places put them together to
  words, columns and lines. What a reader does not see (invisible text, text beside the page or under a picture of the
  whole page) is kept apart for the comparison with the invoice. How much is read of a file is limited: a few kilobytes can hold pages
  without end.
- **Names and code lists** are the package's own - names from the properties of its model, codes from the official
  code lists, Unicode CLDR and own translations: [Showing an invoice](showing.md#names-of-fields-and-codes). The
  layout of the PDF and HTML page: [Showing an invoice](showing.md#the-layout).
