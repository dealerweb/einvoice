<?php

declare(strict_types=1);

// Whether the pages of a PDF show what the XML says: a ZUGFeRD / Factur-X PDF may show another amount or another
// account than the XML it carries, and the PDF sent along with an XRechnung may be that of another invoice. The number,
// the issue date, the amounts without VAT, of the VAT and with VAT and the account to pay to are looked for in the text
// of the pages - a hint for a person, no proof. A scan without a text behind its picture says nothing: "unclear".
//
//     php examples/check/compare-pdf-with-xml.php                            compares input/zugferd-en16931.pdf with its XML
//     php examples/check/compare-pdf-with-xml.php zugferd.pdf                compares your PDF with the XML in it
//     php examples/check/compare-pdf-with-xml.php invoice.pdf invoice.xml    compares your PDF with the XML beside it

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\PaymentMeans;

require __DIR__ . '/../bootstrap.php';

$pdf = contentOf(fileArgument('zugferd-en16931.pdf'));
$xml = $_SERVER['argv'][2] ?? null;
$invoice = is_string($xml) ? Invoice::fromFile($xml) : Invoice::fromPdf($pdf);

$comparison = $invoice->compareWithPdf($pdf);
echo $comparison->matches() ? "The pages show what the invoice says:\n" : "Not all the invoice says is on the pages:\n";
foreach ($comparison->values as $value) {
    echo "  {$value->label()} {$value->value}: {$value->outcome->value}\n";   // shown, missing or unclear
}

// The same pages with the XML of another invoice: differences() names what is missing - for an account with the ones
// the pages show instead.
$invoice->number = 'R-2026-0002';
$invoice->paymentMeans = [new PaymentMeans(accountId: 'DE89370400440532013000')];
echo "With another number and another account:\n";
foreach ($invoice->compareWithPdf($pdf)->differences() as $value) {
    echo "  {$value->label()} {$value->value} is missing" . ($value->instead === [] ? '' : ', the pages show ' . implode(', ', $value->instead)) . "\n";
}
