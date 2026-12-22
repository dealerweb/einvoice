<?php

declare(strict_types=1);

// An invoice of FatturaPA, the format of the Italian SdI, read and checked - also a signed file (.p7m), as the SdI
// delivers it. FatturaPA is no syntax of EN 16931: it is read as far as the syntax of AgID for Peppol BIS in Italy
// reaches, what has no field there - the data of the transmission - is named by unread(); it is checked against the
// schema of the Agenzia delle Entrate, not with the checks of the SdI. Then written as Peppol BIS in Italy, with what
// Peppol asks for beyond FatturaPA.
//
//     php examples/read/read-fatturapa.php                 reads input/fatturapa.xml
//     php examples/read/read-fatturapa.php invoice.xml     reads your file (also .xml.p7m)

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\Identifier;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Validation\Validator;

require __DIR__ . '/../bootstrap.php';

$file = fileArgument('fatturapa.xml');
$invoice = Invoice::fromFile($file);
$facts = $invoice->summary();

// The codes of FatturaPA become those of EN 16931 (TD01: 380); the document type of FatturaPA stays as well.
echo "Invoice {$facts->number} of {$facts->issueDate} ({$invoice->fatturaPaDocumentType}), due {$facts->dueDate}\n";
echo "From {$invoice->seller->name} (tax regime {$invoice->seller->taxRegime}) to {$invoice->buyer->name}\n";
foreach ($invoice->lines as $line) {
    echo "  {$line->id}  {$line->name}: {$line->quantity} {$line->unit} x {$line->netPrice} = {$line->netAmount}\n";
}
// FatturaPA carries the total of the document, the totals of EN 16931 are calculated
echo "Total {$facts->netAmount} + VAT {$facts->vatAmount} = {$facts->grossAmount} {$facts->currency}";
echo ", due {$facts->dueAmount}\n";
foreach ($invoice->unread() as $unread) {
    echo "Not read: $unread\n";
}

$report = (new Validator())->validateFile($file);
echo ($report->isValid() ? 'Valid' : 'Invalid') . ' by ' . $report->scenario() . "\n";

// Peppol needs an electronic address of the seller and the units as codes of UN/ECE Recommendation 20 - FatturaPA
// has no such address and the units as text.
$invoice->seller->electronicAddress = new Identifier('01234567897', '0210');
foreach ($invoice->lines as $line) {
    $line->unit = ['pezzi' => 'H87', 'ore' => 'HUR'][$line->unit] ?? $line->unit;
}
save('fatturapa-as-peppol-italy.xml', $invoice->toXml(Profile::PeppolIt));
