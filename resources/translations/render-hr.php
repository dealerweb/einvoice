<?php

// Texts of the rendered invoice (HtmlRenderer, PdfRenderer) in Croatian. Own wording, MIT.
// Placeholders in braces are replaced by Texts::get(). Names of codes come from the code lists,
// names of fields without an own text from Labels (fields-hr.php).
// The document is a letter from the issuer to the addressee: "Vaš" refers to the addressee.
// The terms are those of fields-hr.php: the Porezna uprava for what it requires on an invoice (PDV identifikacijski
// broj, količina, datum isporuke), the banks for the SEPA direct debit (identifikator suglasnosti, identifikator
// primatelja), the Croatian specification of EN 16931 (Specifikacija osnovne uporabe eRačuna s proširenjima) for every
// other field (račun and odobrenje, prodavatelj and kupac, napomene, uvjeti plaćanja, popust and trošak, popratni
// dokumenti, otpremnica, primka, nalog za isporuku, mjesto troška); references by the name of their document as in the
// names of the fields (Narudžbenica, Ugovor, Otpremnica). Short forms of the names of the fields where a label has
// little space: R. br. (redni broj), Šifra and Jed. cijena in the columns of the lines; in the information block "Vaš
// PDV ID broj" (the Porezna uprava's short form), "Vaš porezni broj", "Referenca kupca" (as FINA's specification of
// 2020 names BT-10: "Referenca na kupca") and, as in the other languages, Broj kupca and Broj dobavljača for the
// identifiers of the buyer and the seller; below it Javno nadmetanje, Valuta PDV-a and Datum obveze PDV-a (the fields:
// Javno nadmetanje ili grupa/lot, Valuta obračunatog PDV-a, Datum nastanka obveze PDV-a); next to the parties Porezni
// broj, Registarski broj, Pravni podaci and E-pošta (Identifikator porezne registracije, Identifikator pravne
// registracije, Dodatni pravni podaci, Adresa e-pošte); Vlasnik računa for the name of the payment account, as in
// English and German; Objekt for the identifier of the object of a line. "Poziv na broj" for the remittance
// information, which the specification fills with the model and reference number of a Croatian payment (HRxx). A period
// of one day is the obračunsko razdoblje of that day: the datum isporuke is the delivery date, which can stand next to
// it. The item number of the buyer is "Vaša šifra", "Šifra kupca" where the kupac issues the document itself
// (samoizdavanje računa: the addressee is the prodavatelj).
//
// lines.per_case and payment.period_case name the grammatical case of the unit after a number in "za {quantity}"
// (accusative: "za 21 bocu") and after "u roku od" and "nakon" (genitive: "u roku od 1 dana", "u roku od 30 dana"), as
// CLDR names the cases (units-hr.php).

return [
    'title.invoice' => 'Račun',
    'title.credit_note' => 'Odobrenje',
    'title.number' => '{title} br. {number}',

    'banner.test' => 'Testni dokument - nije valjan račun',
    'banner.booking_aid' => 'Pomoć pri knjiženju (profil {profile}): dokument ne sadrži stavke računa i u Njemačkoj nije valjan e-račun.',
    'badge.credit_note' => 'Odobrenje',
    'badge.self_billed' => 'samoizdavanje računa',
    'label.colon' => '{label}:',
    'label.semicolon' => '; ',
    'hint.no_preceding' => 'Izvorni račun nije naveden u strukturiranim podacima.',

    'section.seller' => 'Prodavatelj',
    'section.buyer' => 'Kupac',
    'section.invoicee' => 'Primatelj računa',
    'section.payee' => 'Primatelj plaćanja',
    'section.tax_representative' => 'Porezni zastupnik prodavatelja',
    'section.delivery' => 'Isporuka',
    'section.deliver_to' => 'Adresa isporuke',
    'section.contact' => 'Vaša kontaktna osoba',
    'section.document_allowances' => 'Popusti i troškovi na razini dokumenta',
    'section.vat' => 'PDV',
    'section.payment' => 'Plaćanje',
    'section.notes' => 'Napomene',
    'section.attachments' => 'Popratni dokumenti',
    'section.third_party' => 'Plaćanja za treće strane',
    'section.further' => 'Ostali podaci',

    'info.date' => 'Datum',
    'info.number' => 'Broj dokumenta',
    'info.customer_number' => 'Broj kupca',
    'info.supplier_number' => 'Broj dobavljača',
    'info.vat_id' => 'Vaš PDV ID broj',
    'info.tax_number' => 'Vaš porezni broj',

    'field.preceding' => 'Odnosi se na',
    'field.delivery_date' => 'Datum isporuke',
    'field.period' => 'Obračunsko razdoblje',
    'field.service_date' => 'Obračunsko razdoblje',
    'field.tax_point' => 'Datum obveze PDV-a',
    'field.buyer_reference' => 'Referenca kupca',
    'field.order' => 'Narudžbenica',
    'field.sales_order' => 'Nalog za isporuku',
    'field.contract' => 'Ugovor',
    'field.project' => 'Projekt',
    'field.tender' => 'Javno nadmetanje',
    'field.receiving_advice' => 'Primka',
    'field.despatch_advice' => 'Otpremnica',
    'field.delivery_note' => 'Dostavnica',
    'field.object' => 'Fakturirani objekt',
    'field.accounting' => 'Mjesto troška',
    'field.vat_currency' => 'Valuta PDV-a',

    'value.dated' => '{value} od {date}',
    'value.period' => 'od {from} do {to}',
    'value.period_from' => 'od {from}',
    'value.period_to' => 'do {to}',

    'party.vat_id' => 'PDV identifikacijski broj',
    'party.tax_number' => 'Porezni broj',
    'party.registration' => 'Registarski broj',
    'party.identifier' => 'Identifikator',
    'party.electronic_address' => 'Elektronička adresa',
    'party.contact' => 'Kontaktna osoba',
    'party.email' => 'E-pošta',
    'party.legal' => 'Pravni podaci',
    'party.location' => 'Lokacija isporuke',

    'lines.pos' => 'R. br.',
    'lines.article' => 'Šifra',
    'lines.description' => 'Naziv',
    'lines.quantity' => 'Količina',
    'lines.unit_price' => 'Jed. cijena',
    'lines.vat' => 'PDV',
    'lines.amount' => 'Iznos',
    'lines.per' => 'za {quantity}',
    'lines.per_case' => 'accusative',
    'lines.item_seller_id' => 'Šifra',
    'lines.item_buyer_id' => 'Vaša šifra',
    'lines.customer_item_id' => 'Šifra kupca',
    'lines.item_standard_id' => 'Standardni identifikator',
    'lines.order_line' => 'Stavka narudžbenice',
    'lines.period' => 'Razdoblje',
    'lines.object' => 'Objekt',
    'lines.accounting' => 'Mjesto troška',
    'lines.classification' => 'Klasifikacija',
    'lines.origin' => 'Zemlja podrijetla',
    'lines.gross_price' => 'Bruto cijena',
    'lines.price_discount' => 'Popust na cijenu',
    'lines.allowance' => 'Popust',
    'lines.charge' => 'Trošak',
    'lines.percent_of' => '{percent} od {base}',
    'lines.included' => 'Sadrži',
    'lines.information' => 'samo za informaciju',
    'lines.sub_hint' => 'Uvučene podstavke uključene su u iznos nadređene stavke.',
    'lines.none' => 'Račun ne sadrži stavke.',

    'ac.allowance' => 'Popust',
    'ac.charge' => 'Trošak',
    'ac.reason' => 'Razlog',
    'ac.base' => 'Osnovica',
    'ac.percent' => 'Postotak',
    'ac.vat' => 'PDV',
    'ac.amount' => 'Iznos',

    'totals.lines' => 'Zbroj neto iznosa stavki',
    'totals.allowances' => 'Popusti',
    'totals.charges' => 'Troškovi',
    'totals.net' => 'Ukupno bez PDV-a',
    'totals.vat_label' => 'PDV {rate}',
    'totals.vat_base' => '{label} na {base}',
    'totals.vat' => 'Ukupno PDV',
    'totals.vat_accounting' => 'PDV u {currency}',
    'totals.gross' => 'Ukupno s PDV-om',
    'totals.paid' => 'Plaćeno unaprijed',
    'totals.rounding' => 'Zaokruživanje',
    'totals.due' => 'Za plaćanje',

    'payment.due_date' => 'Datum dospijeća',
    'payment.iban' => 'IBAN',
    'payment.account' => 'Račun za plaćanje',
    'payment.bic' => 'BIC',
    'payment.account_name' => 'Vlasnik računa',
    'payment.remittance' => 'Poziv na broj',
    'payment.card' => 'Platna kartica',
    'payment.card_holder' => 'Vlasnik kartice',
    'payment.mandate' => 'Identifikator suglasnosti',
    'payment.creditor_id' => 'Identifikator primatelja',
    'payment.debited_account' => 'Račun za terećenje',
    'payment.terms' => 'Uvjeti plaćanja',
    'payment.discount' => 'Popust za prijevremeno plaćanje',
    'payment.discount_text' => '{percent} popusta za plaćanje u roku od {period}',
    'payment.discount_only' => '{percent} popusta za prijevremeno plaćanje',
    'payment.discount_period' => 'Popust za plaćanje u roku od {period}',
    'payment.discount_base' => 'osnovica {amount}',
    'payment.discount_amount' => 'popust {amount}',
    'payment.net_text' => 'Plativo u roku od {period} bez odbitka',
    'payment.late_text' => 'Zakašnjelo plaćanje: {percent} nakon {period}',
    'payment.late_percent' => 'Zakašnjelo plaćanje: {percent}',
    'payment.late_period' => 'Zakašnjelo plaćanje nakon {period}',
    'payment.late' => 'Zakašnjelo plaćanje',
    'payment.late_amount' => 'kazna {amount}',
    'payment.period_case' => 'genitive',

    'attachments.reference' => 'Identifikator',
    'attachments.description' => 'Opis',
    'attachments.file' => 'Priloženi dokument',
    'attachments.location' => 'Vanjska lokacija',

    'third_party.type' => 'Tip',
    'third_party.description' => 'Opis',
    'third_party.amount' => 'Iznos',

    'footer.reading_aid' => 'Ovaj prikaz služi kao pomoć pri čitanju. Mjerodavan je samo elektronički račun (XML).',
    'footer.format' => 'Format: {specification}, sintaksa {syntax}.',
    'footer.standard' => 'Primjena EN 16931-1:2017 i CEN/TS 16931-2:2017; reprodukcija uz dopuštenje CEN-a i DIN-a.',
    'footer.page' => 'Stranica {page} od {pages}',
];
