<?php

// Texts of the rendered invoice (HtmlRenderer, PdfRenderer) in Italian. Own wording, MIT.
// Placeholders in braces are replaced by Texts::get(). Names of codes come from the code lists, names of fields
// without an own text from Labels (fields-it.php).
// The document is a letter from the issuer to the addressee: "Vostro", "Vs." refers to the addressee.
//
// The terms are those of fields-it.php: the VAT law for what it requires on an invoice (partita IVA, quantità,
// aliquota, sconto), Directive 2006/112/EC for the mention "autofatturazione" (codelists-it.php), the banks for the
// SEPA direct debit (riferimento unico del mandato, identificativo del creditore), the Agenzia delle Entrate and
// AgID for every other field (fattura and nota di credito, fornitore and cliente, beneficiario, maggiorazione,
// documento di trasporto, modalità and termini di pagamento). The print forms of Italian invoices where a label has
// little space or the field has a longer name: N., Codice, Descrizione, Quantità, Prezzo unit., IVA and Importo in
// the columns of the lines; in the information block N. documento, Rif. cliente (the field: Riferimento del
// cliente), Codice cliente and Codice fornitore for the identifiers of the buyer and the seller, Vs. partita IVA and
// Vs. codice fiscale, DDT for the Documento di trasporto; next to the parties P. IVA (Partita IVA), N. di
// registrazione (Identificativo di registrazione legale); Totale IVA esclusa, Totale IVA inclusa and Totale da
// pagare below the lines (Importo totale IVA esclusa, Importo totale IVA inclusa, Importo da pagare); Scadenza for
// the due date; Causale for the remittance information (the field: Codice pagamento) - the line a transfer has for
// it; RUM for the mandate reference; Allegati for the supporting documents, as FatturaPA heads them. A period of one
// day is the "Data di effettuazione", as the VAT law speaks of the day a supply is made (art. 72: "data in cui è
// effettuata la cessione di beni o la prestazione di servizi"). The item number of the buyer is "Vs. codice
// articolo", "Codice articolo del cliente" where the customer issues the document itself (autofatturazione: the
// addressee is the supplier).
//
// lines.per_case and payment.period_case are empty: Italian declines no unit (units-it.php).

return [
    'title.invoice' => 'Fattura',
    'title.credit_note' => 'Nota di credito',
    'title.number' => '{title} n. {number}',

    'banner.test' => 'Documento di prova - non è una fattura valida',
    'banner.booking_aid' => 'Supporto contabile (profilo {profile}): il documento non contiene righe di fattura e in Germania non è una fattura elettronica valida.',
    'badge.credit_note' => 'Nota di credito',
    'badge.self_billed' => 'autofatturazione',
    'label.colon' => '{label}:',
    'label.semicolon' => '; ',
    'hint.no_preceding' => 'La fattura originaria non è indicata nei dati strutturati.',

    'section.seller' => 'Fornitore',
    'section.buyer' => 'Cliente',
    'section.invoicee' => 'Destinatario fattura',
    'section.payee' => 'Beneficiario',
    'section.tax_representative' => 'Rappresentante fiscale del fornitore',
    'section.delivery' => 'Consegna',
    'section.deliver_to' => 'Indirizzo di consegna',
    'section.contact' => 'Il Vostro contatto',
    'section.document_allowances' => 'Sconti e maggiorazioni sul documento',
    'section.vat' => 'IVA',
    'section.payment' => 'Pagamento',
    'section.notes' => 'Note',
    'section.attachments' => 'Allegati',
    'section.third_party' => 'Importi riscossi per conto di terzi',
    'section.further' => 'Ulteriori informazioni',

    'info.date' => 'Data',
    'info.number' => 'N. documento',
    'info.customer_number' => 'Codice cliente',
    'info.supplier_number' => 'Codice fornitore',
    'info.vat_id' => 'Vs. partita IVA',
    'info.tax_number' => 'Vs. codice fiscale',

    'field.preceding' => 'Si riferisce a',
    'field.delivery_date' => 'Data di consegna',
    'field.period' => 'Periodo di fatturazione',
    'field.service_date' => 'Data di effettuazione',
    'field.tax_point' => 'Esigibilità dell’IVA',
    'field.buyer_reference' => 'Rif. cliente',
    'field.order' => 'Ordine di acquisto',
    'field.sales_order' => 'Ordine di vendita',
    'field.contract' => 'Contratto',
    'field.project' => 'Progetto',
    'field.tender' => 'Gara o lotto',
    'field.receiving_advice' => 'Avviso di ricezione',
    'field.despatch_advice' => 'DDT',
    'field.delivery_note' => 'Bolla di consegna',
    'field.object' => 'Oggetto fatturato',
    'field.accounting' => 'Riferimento contabile',
    'field.vat_currency' => 'Valuta dell’IVA',

    'value.dated' => '{value} del {date}',
    'value.period' => '{from} - {to}',
    'value.period_from' => 'dal {from}',
    'value.period_to' => 'fino al {to}',

    'party.vat_id' => 'P. IVA',
    'party.tax_number' => 'Codice fiscale',
    'party.registration' => 'N. di registrazione',
    'party.identifier' => 'Identificativo',
    'party.electronic_address' => 'Indirizzo elettronico',
    'party.contact' => 'Contatto',
    'party.email' => 'E-mail',
    'party.legal' => 'Informazioni legali',
    'party.location' => 'Luogo di consegna',

    'lines.pos' => 'N.',
    'lines.article' => 'Codice',
    'lines.description' => 'Descrizione',
    'lines.quantity' => 'Quantità',
    'lines.unit_price' => 'Prezzo unit.',
    'lines.vat' => 'IVA',
    'lines.amount' => 'Importo',
    'lines.per' => 'per {quantity}',
    'lines.per_case' => '',
    'lines.item_seller_id' => 'Codice articolo',
    'lines.item_buyer_id' => 'Vs. codice articolo',
    'lines.customer_item_id' => 'Codice articolo del cliente',
    'lines.item_standard_id' => 'Identificativo standard',
    'lines.order_line' => 'Riga d’ordine',
    'lines.period' => 'Periodo',
    'lines.object' => 'Oggetto fatturato',
    'lines.accounting' => 'Riferimento contabile',
    'lines.classification' => 'Classificazione',
    'lines.origin' => 'Paese di origine',
    'lines.gross_price' => 'Prezzo lordo',
    'lines.price_discount' => 'Sconto sul prezzo',
    'lines.allowance' => 'Sconto',
    'lines.charge' => 'Maggiorazione',
    'lines.percent_of' => '{percent} su {base}',
    'lines.included' => 'Contiene',
    'lines.information' => 'solo a titolo informativo',
    'lines.sub_hint' => 'Le sottorighe rientrate sono comprese nell’importo della riga che le precede.',
    'lines.none' => 'La fattura non contiene righe.',

    'ac.allowance' => 'Sconto',
    'ac.charge' => 'Maggiorazione',
    'ac.reason' => 'Motivo',
    'ac.base' => 'Importo base',
    'ac.percent' => 'Percentuale',
    'ac.vat' => 'IVA',
    'ac.amount' => 'Importo',

    'totals.lines' => 'Somma degli importi di riga',
    'totals.allowances' => 'Sconti',
    'totals.charges' => 'Maggiorazioni',
    'totals.net' => 'Totale IVA esclusa',
    'totals.vat_label' => 'IVA {rate}',
    'totals.vat_base' => '{label} su {base}',
    'totals.vat' => 'Totale IVA',
    'totals.vat_accounting' => 'IVA in {currency}',
    'totals.gross' => 'Totale IVA inclusa',
    'totals.paid' => 'Importo pagato',
    'totals.rounding' => 'Arrotondamento',
    'totals.due' => 'Totale da pagare',

    'payment.due_date' => 'Scadenza',
    'payment.iban' => 'IBAN',
    'payment.account' => 'Conto',
    'payment.bic' => 'BIC',
    'payment.account_name' => 'Intestatario del conto',
    'payment.remittance' => 'Causale',
    'payment.card' => 'Carta',
    'payment.card_holder' => 'Titolare della carta',
    'payment.mandate' => 'Rif. mandato (RUM)',
    'payment.creditor_id' => 'Identificativo del creditore',
    'payment.debited_account' => 'Conto di addebito',
    'payment.terms' => 'Termini di pagamento',
    'payment.discount' => 'Sconto per pagamento anticipato',
    'payment.discount_text' => 'Sconto {percent} per pagamento entro {period}',
    'payment.discount_only' => 'Sconto {percent} per pagamento anticipato',
    'payment.discount_period' => 'Sconto per pagamento entro {period}',
    'payment.discount_base' => 'importo base {amount}',
    'payment.discount_amount' => 'sconto {amount}',
    'payment.net_text' => 'Pagabile entro {period} senza sconto',
    'payment.late_text' => 'Ritardo di pagamento: {percent} dopo {period}',
    'payment.late_percent' => 'Ritardo di pagamento: {percent}',
    'payment.late_period' => 'Ritardo di pagamento dopo {period}',
    'payment.late' => 'Ritardo di pagamento',
    'payment.late_amount' => 'penalità {amount}',
    'payment.period_case' => '',

    'attachments.reference' => 'Riferimento',
    'attachments.description' => 'Descrizione',
    'attachments.file' => 'File',
    'attachments.location' => 'Collegamento esterno',

    'third_party.type' => 'Tipo',
    'third_party.description' => 'Descrizione',
    'third_party.amount' => 'Importo',

    'footer.reading_aid' => 'Questa rappresentazione è un ausilio alla lettura. Fa fede soltanto la fattura elettronica (XML).',
    'footer.format' => 'Formato: {specification}, sintassi {syntax}.',
    'footer.standard' => 'Applicazione di EN 16931-1:2017 e CEN/TS 16931-2:2017; riproduzione con il permesso di CEN e DIN.',
    'footer.page' => 'Pagina {page} di {pages}',
];
