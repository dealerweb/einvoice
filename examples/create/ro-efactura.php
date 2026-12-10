<?php

declare(strict_types=1);

// RO e-Factura, the system of electronic invoices of Romania: an invoice of its national specification CIUS-RO, in
// UBL - the syntax its rules are published for -, checked as the validator of the Romanian Ministry of Finance checks
// it. Beyond EN 16931 an address in Romania names its county (ISO 3166-2:RO, RO-CJ for Cluj; in Bucharest RO-B and the
// sector as city, SECTOR1 to SECTOR6), a delivery address - also one abroad - its street, city and subdivision, and an
// invoice in another currency than RON names RON as VAT currency with the VAT amount in it (vatCurrency,
// totals->vatAmountInVatCurrency). Seller and buyer are identified by a Romanian code whose check digits are right -
// the fiscal code of a company (CUI, placeholders here), a personal numeric code (CNP) or the tax number of a
// foreigner (NIF, 13 digits, 9 first) - as VAT identifier ("RO" and the CUI) or legal registration identifier: a buyer
// abroad with its foreign VAT identifier alone is refused.
//
//     php examples/create/ro-efactura.php              writes output/ro-efactura.xml

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Model\PaymentMeansCode;
use Dealerweb\EInvoice\Profile;

require __DIR__ . '/../bootstrap.php';

/** @var Invoice $invoice */
$invoice = require __DIR__ . '/../sample-invoice.php';
$invoice->currency = 'RON';
$invoice->buyerReference = null;                                    // the Leitweg-ID is German
$invoice->businessProcess = null;

$invoice->seller->name = 'Exemplu SRL';
$invoice->seller->vatId = 'RO123456789';                           // RO and the CUI
$invoice->seller->electronicAddress = new Identifier('facturi@exemplu.example', 'EM');
$invoice->seller->address->line1 = 'Strada Exemplului 1';
$invoice->seller->address->postcode = '010011';
$invoice->seller->address->city = 'SECTOR1';                       // Bucharest: the sector
$invoice->seller->address->subdivision = 'RO-B';                  // the county: Bucharest
$invoice->seller->address->country = 'RO';
$invoice->seller->contact->name = 'Ion Popescu';
$invoice->seller->contact->phone = '+40 21 123 4567';
$invoice->seller->contact->email = 'ion@exemplu.example';

$invoice->buyer->name = 'Client SRL';
$invoice->buyer->vatId = 'RO987654328';
$invoice->buyer->electronicAddress = new Identifier('facturi@client.example', 'EM');
$invoice->buyer->address->line1 = 'Strada Clientului 2';
$invoice->buyer->address->postcode = '400001';
$invoice->buyer->address->city = 'Cluj-Napoca';
$invoice->buyer->address->subdivision = 'RO-CJ';                  // the county: Cluj
$invoice->buyer->address->country = 'RO';

$invoice->paymentMeans[0]->typeCode = PaymentMeansCode::CREDIT_TRANSFER;  // 30: a transfer in RON is no SEPA
$invoice->paymentMeans[0]->accountId = 'RO49AAAA1B31007593840000';
foreach ($invoice->lines as $line) {
    $line->vatRate = 21;                                            // the standard rate of Romania
}

save('ro-efactura.xml', $invoice->toXml(Profile::CiusRo));
