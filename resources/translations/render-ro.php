<?php

// Texts of the rendered invoice (HtmlRenderer, PdfRenderer) in Romanian. Own wording, MIT.
// Placeholders in braces are replaced by Texts::get(). Names of codes come from the code lists,
// names of fields without an own text from Labels (fields-ro.php).
// The document is a letter from the issuer to the addressee: "dvs." (dumneavoastră) refers to the addressee.
// The terms are those of fields-ro.php: the Codul fiscal for what it requires on an invoice (cod de înregistrare în
// scopuri de TVA, cantitate, preț unitar, reducere, data livrării, the mention "autofactură"), the banks for the SEPA
// direct debit (referința unică a mandatului, identificatorul creditorului), the CIUS-RO rules and ANAF's application
// for every other field (factură and notă de creditare, vânzător and cumpărător, beneficiar, comentarii, termeni de
// plată, taxă suplimentară, documente justificative, aviz de expediție, aviz de recepție, dispoziție de vânzare). The
// print forms of Romanian invoices where a label has little space or the field has a longer name: Nr. crt., Cod,
// Denumire, Cantitate, Preț unitar and Valoare in the columns of the lines; in the information block Nr. document,
// Referință client (the field: Referința cumpărătorului), Cod client and Cod furnizor for the identifiers of the buyer
// and the seller, "Codul dvs. de TVA" and "Codul dvs. fiscal"; Moneda TVA below it (the field: Moneda de contabilizare
// a TVA); next to the parties Cod TVA and Cod fiscal (Codul de înregistrare în scopuri de TVA, Identificatorul de
// înregistrare fiscală), Nr. de înregistrare (Identificatorul de înregistrare legală), Informații juridice, E-mail;
// Total fără TVA, Total cu TVA and Total de plată below the lines (Valoarea totală fără TVA, Valoarea totală cu TVA,
// Suma de plată); Titularul contului for the name of the payment account, as in the other languages; Beneficiarul
// plății for the payee next to the buyer (the beneficiar of the Codul fiscal is the customer); Detalii plată for the
// remittance information (the field: Avizul de plată); the page as the Romanian SEPA mandate of the European Central
// Bank counts it ("Pagina 1 din 2"). A period of one day is the "Data livrării/prestării", as the Codul fiscal names it
// (art. 319 alin. (20) lit. c: "data la care au fost livrate bunurile/prestate serviciile"). The item number of the
// buyer is "Codul dvs. de articol", "Cod articol al cumpărătorului" where the cumpărător issues the document itself
// (autofactură: the addressee is the vânzător).
//
// lines.per_case and payment.period_case are empty: Romanian has no grammatical case for the unit after a number in
// "pentru {quantity}" and "în termen de {period}" (units-ro.php).

return [
    'title.invoice' => 'Factură',
    'title.credit_note' => 'Notă de creditare',
    'title.number' => '{title} nr. {number}',

    'banner.test' => 'Document de test - nu este o factură valabilă',
    'banner.booking_aid' => 'Ajutor pentru contabilizare (profilul {profile}): documentul nu conține linii de factură și nu este o factură electronică valabilă în Germania.',
    'badge.credit_note' => 'Notă de creditare',
    'badge.self_billed' => 'autofactură',
    'label.colon' => '{label}:',
    'label.semicolon' => '; ',
    'hint.no_preceding' => 'Factura inițială nu este indicată în datele structurate.',

    'section.seller' => 'Vânzător',
    'section.buyer' => 'Cumpărător',
    'section.invoicee' => 'Destinatarul facturii',
    'section.payee' => 'Beneficiarul plății',
    'section.tax_representative' => 'Reprezentantul fiscal al vânzătorului',
    'section.delivery' => 'Livrare',
    'section.deliver_to' => 'Adresa de livrare',
    'section.contact' => 'Persoana dvs. de contact',
    'section.document_allowances' => 'Reduceri și taxe suplimentare la nivelul documentului',
    'section.vat' => 'TVA',
    'section.payment' => 'Plată',
    'section.notes' => 'Comentarii',
    'section.attachments' => 'Documente justificative',
    'section.third_party' => 'Plăți pentru terți',
    'section.further' => 'Alte informații',

    'info.date' => 'Data',
    'info.number' => 'Nr. document',
    'info.customer_number' => 'Cod client',
    'info.supplier_number' => 'Cod furnizor',
    'info.vat_id' => 'Codul dvs. de TVA',
    'info.tax_number' => 'Codul dvs. fiscal',

    'field.preceding' => 'Se referă la',
    'field.delivery_date' => 'Data livrării',
    'field.period' => 'Perioada de facturare',
    'field.service_date' => 'Data livrării/prestării',
    'field.tax_point' => 'Data exigibilității TVA',
    'field.buyer_reference' => 'Referință client',
    'field.order' => 'Comandă',
    'field.sales_order' => 'Dispoziție de vânzare',
    'field.contract' => 'Contract',
    'field.project' => 'Proiect',
    'field.tender' => 'Cerere de ofertă sau lot',
    'field.receiving_advice' => 'Aviz de recepție',
    'field.despatch_advice' => 'Aviz de expediție',
    'field.delivery_note' => 'Aviz de însoțire a mărfii',
    'field.object' => 'Obiect facturat',
    'field.accounting' => 'Referința contabilă',
    'field.vat_currency' => 'Moneda TVA',

    'value.dated' => '{value} din {date}',
    'value.period' => '{from} - {to}',
    'value.period_from' => 'de la {from}',
    'value.period_to' => 'până la {to}',

    'party.vat_id' => 'Cod TVA',
    'party.tax_number' => 'Cod fiscal',
    'party.registration' => 'Nr. de înregistrare',
    'party.identifier' => 'Identificator',
    'party.electronic_address' => 'Adresă electronică',
    'party.contact' => 'Persoană de contact',
    'party.email' => 'E-mail',
    'party.legal' => 'Informații juridice',
    'party.location' => 'Locul livrării',

    'lines.pos' => 'Nr. crt.',
    'lines.article' => 'Cod',
    'lines.description' => 'Denumire',
    'lines.quantity' => 'Cantitate',
    'lines.unit_price' => 'Preț unitar',
    'lines.vat' => 'TVA',
    'lines.amount' => 'Valoare',
    'lines.per' => 'pentru {quantity}',
    'lines.per_case' => '',
    'lines.item_seller_id' => 'Cod articol',
    'lines.item_buyer_id' => 'Codul dvs. de articol',
    'lines.customer_item_id' => 'Cod articol al cumpărătorului',
    'lines.item_standard_id' => 'Identificator standard',
    'lines.order_line' => 'Linia comenzii',
    'lines.period' => 'Perioada',
    'lines.object' => 'Obiect',
    'lines.accounting' => 'Referința contabilă',
    'lines.classification' => 'Clasificare',
    'lines.origin' => 'Țara de origine',
    'lines.gross_price' => 'Preț brut',
    'lines.price_discount' => 'Reducere de preț',
    'lines.allowance' => 'Reducere',
    'lines.charge' => 'Taxă suplimentară',
    'lines.percent_of' => '{percent} din {base}',
    'lines.included' => 'Conține',
    'lines.information' => 'doar pentru informare',
    'lines.sub_hint' => 'Liniile subordonate, aliniate mai la dreapta, sunt incluse în valoarea liniei de deasupra lor.',
    'lines.none' => 'Factura nu conține linii.',

    'ac.allowance' => 'Reducere',
    'ac.charge' => 'Taxă suplimentară',
    'ac.reason' => 'Motiv',
    'ac.base' => 'Valoare de bază',
    'ac.percent' => 'Procentaj',
    'ac.vat' => 'TVA',
    'ac.amount' => 'Valoare',

    'totals.lines' => 'Suma valorilor nete ale liniilor',
    'totals.allowances' => 'Reduceri',
    'totals.charges' => 'Taxe suplimentare',
    'totals.net' => 'Total fără TVA',
    'totals.vat_label' => 'TVA {rate}',
    'totals.vat_base' => '{label} din {base}',
    'totals.vat' => 'Total TVA',
    'totals.vat_accounting' => 'TVA în {currency}',
    'totals.gross' => 'Total cu TVA',
    'totals.paid' => 'Suma plătită',
    'totals.rounding' => 'Rotunjire',
    'totals.due' => 'Total de plată',

    'payment.due_date' => 'Data scadenței',
    'payment.iban' => 'IBAN',
    'payment.account' => 'Cont',
    'payment.bic' => 'BIC',
    'payment.account_name' => 'Titularul contului',
    'payment.remittance' => 'Detalii plată',
    'payment.card' => 'Card',
    'payment.card_holder' => 'Deținătorul cardului',
    'payment.mandate' => 'Referința unică a mandatului',
    'payment.creditor_id' => 'Identificatorul creditorului',
    'payment.debited_account' => 'Contul debitat',
    'payment.terms' => 'Termeni de plată',
    'payment.discount' => 'Scont',
    'payment.discount_text' => 'Scont de {percent} la plata în termen de {period}',
    'payment.discount_only' => 'Scont de {percent}',
    'payment.discount_period' => 'Scont la plata în termen de {period}',
    'payment.discount_base' => 'valoare de bază {amount}',
    'payment.discount_amount' => 'scont {amount}',
    'payment.net_text' => 'Plătibil în termen de {period}, fără scont',
    'payment.late_text' => 'Întârziere la plată: {percent} după {period}',
    'payment.late_percent' => 'Întârziere la plată: {percent}',
    'payment.late_period' => 'Întârziere la plată după {period}',
    'payment.late' => 'Întârziere la plată',
    'payment.late_amount' => 'penalitate {amount}',
    'payment.period_case' => '',

    'attachments.reference' => 'Referință',
    'attachments.description' => 'Descriere',
    'attachments.file' => 'Fișier',
    'attachments.location' => 'Localizare externă',

    'third_party.type' => 'Tip',
    'third_party.description' => 'Descriere',
    'third_party.amount' => 'Valoare',

    'footer.reading_aid' => 'Această reprezentare este un ajutor la citire. Numai factura electronică (XML) are valoare juridică.',
    'footer.format' => 'Format: {specification}, sintaxa {syntax}.',
    'footer.standard' => 'Aplicare a EN 16931-1:2017 și CEN/TS 16931-2:2017; reprodus cu permisiunea CEN și DIN.',
    'footer.page' => 'Pagina {page} din {pages}',
];
