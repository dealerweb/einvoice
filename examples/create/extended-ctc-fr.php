<?php

declare(strict_types=1);

// EXTENDED-CTC-FR, the profile of the French e-invoicing reform (standard XP Z12-012 of AFNOR): an invoice in CII - the
// syntax of Factur-X - and in UBL (toXml(Profile::ExtendedCtcFr, Syntax::UblInvoice)), checked against the rules of
// FNFE-MPE for the profile and the French rules BR-FR. Beyond EN 16931 a French invoice names its framework of
// invoicing as business process (BT-23: B1 goods, S1 services, M1 both ...), carries the notes on the recovery costs
// (subject code PMT), the late payment penalties (PMD) and the early payment discount or its absence (AAB), names the
// SIREN of the seller as legal registration identifier (scheme 0002) and an electronic address of the buyer; its
// number has at most 35 characters. The profile has the fields of Factur-X EXTENDED that Annex A of the standard
// lists, in UBL at the places the annex gives them - the total with VAT of a line has none there yet. XML only: the
// PDF of the reform carries Factur-X.
//
//     php examples/create/extended-ctc-fr.php     writes output/extended-ctc-fr-cii.xml and extended-ctc-fr-ubl.xml

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Model\Note;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Syntax;

require __DIR__ . '/../bootstrap.php';

/** @var Invoice $invoice */
$invoice = require __DIR__ . '/../sample-invoice.php';
$invoice->buyerReference = null;
$invoice->businessProcess = 'M1';                                   // the framework of invoicing: goods and services
$invoice->paymentTerms = 'Paiement à 30 jours.';
$invoice->notes[] = new Note(subjectCode: 'PMT', text: 'Indemnité forfaitaire pour frais de recouvrement : 40 €.');
$invoice->notes[] = new Note(subjectCode: 'PMD', text: 'Pénalités de retard : trois fois le taux d’intérêt légal.');
$invoice->notes[] = new Note(subjectCode: 'AAB', text: 'Pas d’escompte pour paiement anticipé.');

$invoice->seller->name = 'Exemple SARL';
$invoice->seller->vatId = 'FR37200000008';
$invoice->seller->legalRegistrationId = new Identifier('200000008', '0002');  // 0002: the SIREN
$invoice->seller->electronicAddress = new Identifier('200000008', '0225');    // 0225: an address of the reform
$invoice->seller->address->line1 = '1 rue de l’Exemple';
$invoice->seller->address->postcode = '75001';
$invoice->seller->address->city = 'Paris';
$invoice->seller->address->country = 'FR';
$invoice->seller->contact->name = 'Marie Dupont';
$invoice->seller->contact->phone = '+33 1 23 45 67 89';
$invoice->seller->contact->email = 'marie@exemple.example';

$invoice->buyer->name = 'Client SAS';
$invoice->buyer->vatId = 'FR88100000009';
$invoice->buyer->legalRegistrationId = new Identifier('100000009', '0002');
$invoice->buyer->electronicAddress = new Identifier('100000009', '0225');      // required (BR-FR-12)
$invoice->buyer->address->line1 = '2 avenue du Client';
$invoice->buyer->address->postcode = '69001';
$invoice->buyer->address->city = 'Lyon';
$invoice->buyer->address->country = 'FR';

$invoice->paymentMeans[0]->accountId = 'FR7630006000011234567890189';  // SEPA credit transfer (58)
foreach ($invoice->lines as $line) {
    $line->vatRate = 20;                                            // the standard rate of France
}

save('extended-ctc-fr-cii.xml', $invoice->toXml(Profile::ExtendedCtcFr));
save('extended-ctc-fr-ubl.xml', $invoice->toXml(Profile::ExtendedCtcFr, Syntax::UblInvoice));
