<?php

declare(strict_types=1);

// NLCIUS, the Dutch specification of EN 16931: an invoice in UBL (SI-UBL 2.0) - in CII (NLCIUS-CII) with
// toXml(Profile::NlCius, Syntax::Cii) -, checked against the rules of the Nederlandse Peppol Autoriteit of the release
// in effect on the day. Beyond EN 16931 a seller in the Netherlands names its number of the Chamber of Commerce (KVK,
// scheme 0106) or its organisation identification number (OIN, 0190) as legal registration identifier, the invoice a
// buyer reference or an order reference, an address in the Netherlands its street, postcode and city, the invoice a
// means of payment of the codes 30, 48, 49, 57, 58 or 59 and the type 380, 381, 384 or 389; a buyer in the
// Netherlands names its KVK or OIN as well. In CII the number of the seller is checked only where the seller names
// one (BR-NL-1), every buyer names its number, also one abroad (BR-NL-10), and every invoice has one of these types,
// whatever the country of its seller (BR-NL-7). Dutch numbers in their format - KVK 8 digits, the number of a branch in
// its register (0217) 12, OIN 20, the VAT identifier NL, 9 digits, B and 2 digits - from the release of 2026-11-27 on
// (warnings). Some fields of EN 16931 are not recommended and give a warning: a country subdivision, the name of the
// payment account, a reason code of an allowance or charge, a VAT currency.
//
//     php examples/create/nlcius.php              writes output/nlcius.xml

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Profile;

require __DIR__ . '/../bootstrap.php';

/** @var Invoice $invoice */
$invoice = require __DIR__ . '/../sample-invoice.php';
$invoice->buyerReference = 'INK-2026-0042';                         // the buyer's reference (or an order reference)
$invoice->businessProcess = null;                                   // NLCIUS-CII warns of it (BR-NL-23)

$invoice->seller->name = 'Voorbeeld B.V.';
$invoice->seller->vatId = 'NL123456789B01';
$invoice->seller->legalRegistrationId = new Identifier('12345678', '0106');    // 0106: KVK, the Chamber of Commerce
$invoice->seller->electronicAddress = new Identifier('12345678', '0106');
$invoice->seller->address->line1 = 'Voorbeeldstraat 1';
$invoice->seller->address->postcode = '1012 AB';
$invoice->seller->address->city = 'Amsterdam';
$invoice->seller->address->country = 'NL';
$invoice->seller->contact->name = 'Jan de Vries';
$invoice->seller->contact->phone = '+31 20 123 4567';
$invoice->seller->contact->email = 'jan@voorbeeld.example';

$invoice->buyer->name = 'Klant B.V.';
$invoice->buyer->vatId = 'NL987654321B01';
$invoice->buyer->legalRegistrationId = new Identifier('87654321', '0106');
$invoice->buyer->electronicAddress = new Identifier('87654321', '0106');
$invoice->buyer->address->line1 = 'Klantweg 2';
$invoice->buyer->address->postcode = '3011 AA';
$invoice->buyer->address->city = 'Rotterdam';
$invoice->buyer->address->country = 'NL';

$invoice->paymentMeans[0]->accountId = 'NL91ABNA0417164300';       // SEPA credit transfer (58)
foreach ($invoice->lines as $line) {
    $line->vatRate = 21;                                            // the standard rate of the Netherlands
}

save('nlcius.xml', $invoice->toXml(Profile::NlCius));
