<?php

declare(strict_types=1);

// Peppol BIS Billing 3.0 in Italy: an invoice between two companies in Italy as AgID, the Peppol authority of Italy,
// specifies it - Peppol BIS Billing 3.0 with the Italian CIUS and AgID's extension for FatturaPA, the format of the
// Italian exchange system SdI -, in UBL, checked as AgID's validation checks it. The identifier names a seller in Italy
// (its country IT), so the extension applies: here the document type of FatturaPA (TD01 an invoice), the tax regime
// of the seller (RF01 the ordinary one) and a withholding tax (RT02 of a company, 20 % of the taxable amount, given as
// paid as AgID's examples give it: the buyer pays it to the tax office). Parties in Italy are identified by their VAT
// identifier and their tax code (codice fiscale, scheme 0210), the buyer reached by its recipient code of the SdI
// (0205); quantities and prices have two decimals, a line its gross price. AgID's own validation warns of every
// extension and of the withholding tax, it takes them.
//
//     php examples/create/peppol-italy.php             writes output/peppol-italy.xml

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Model\WithholdingTax;
use Dealerweb\EInvoice\Profile;

require __DIR__ . '/../bootstrap.php';

/** @var Invoice $invoice */
$invoice = require __DIR__ . '/../sample-invoice.php';
$invoice->buyerReference = null;                                    // the Leitweg-ID is German
$invoice->purchaseOrder->number = 'ORD-2026-17';                    // Peppol asks for an order or a buyer reference
$invoice->paymentTerms = 'TP02';                                    // FatturaPA: payment in full
$invoice->fatturaPaDocumentType = 'TD01';                           // FatturaPA: an invoice

$invoice->seller->name = 'Esempio S.r.l.';
$invoice->seller->vatId = 'IT01234567897';
$invoice->seller->taxRegime = 'RF01';                               // the ordinary tax regime
$invoice->seller->legalRegistrationId = new Identifier('01234567897', '0210');   // the tax code
$invoice->seller->electronicAddress = new Identifier('01234567897', '0210');
$invoice->seller->address->line1 = 'Via Roma 1';
$invoice->seller->address->postcode = '20121';
$invoice->seller->address->city = 'Milano';
$invoice->seller->address->subdivision = 'MI';                     // the province
$invoice->seller->address->country = 'IT';
$invoice->seller->contact->name = 'Mario Bianchi';
$invoice->seller->contact->phone = '0212345678';
$invoice->seller->contact->email = 'mario@esempio.example';

$invoice->buyer->name = 'Cliente S.p.A.';
$invoice->buyer->vatId = 'IT09876543217';
$invoice->buyer->legalRegistrationId = new Identifier('09876543217', '0210');
$invoice->buyer->electronicAddress = new Identifier('ABC1234', '0205');          // the recipient code of the SdI
$invoice->buyer->address->line1 = 'Via del Corso 2';
$invoice->buyer->address->postcode = '00186';
$invoice->buyer->address->city = 'Roma';
$invoice->buyer->address->subdivision = 'RM';
$invoice->buyer->address->country = 'IT';

$invoice->paymentMeans[0]->accountId = 'IT60X0542811101000000123456';
foreach ($invoice->lines as $line) {
    $line->quantity = number_format((float) $line->quantity, 2, '.', '');
    $line->grossPrice = $line->netPrice;                            // no discount on the price
    $line->vatRate = 22;                                            // the standard rate of Italy
}

$invoice->withholdingTaxes[] = new WithholdingTax(
    typeCode: 'RT02',                                               // of a company
    rate: '20.00',
    taxableAmount: '220.00',
    paymentReasonCode: 'A',                                         // the reason of the payment, as in the form CU
);
$invoice->totals->paidAmount = '44.00';                             // the amount withheld

save('peppol-italy.xml', $invoice->toXml(Profile::PeppolIt));
