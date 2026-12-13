<?php

declare(strict_types=1);

// What is wrong with the PDF of a ZUGFeRD / Factur-X invoice: it has to be PDF/A-3, with the XML embedded and described
// in a set way. The invoice is the XML, so this does not make it invalid - the findings are warnings. No finding does
// not say that the PDF is PDF/A-3: that takes a PDF validator such as veraPDF, which checks more.
//
// Check like this what toPdf() made of a PDF of your own: the package writes the XML into it, but does not turn it into
// PDF/A - fonts that are not embedded stay so.
//
//     php examples/check/check-the-pdf-around-the-xml.php                checks input/zugferd-en16931.pdf
//     php examples/check/check-the-pdf-around-the-xml.php zugferd.pdf    checks your PDF

use Dealerweb\EInvoice\Validation\Report;
use Dealerweb\EInvoice\Validation\Validator;

require __DIR__ . '/../bootstrap.php';

function tell(Report $report): void
{
    echo $report->isValid() ? 'the invoice is valid' : 'the invoice is not valid';
    echo $report->pdfWarnings() === [] ? "\n" : ", its PDF is not as it should be:\n";
    foreach ($report->pdfWarnings() as $warning) {
        echo "  {$warning->code}: {$warning->text}\n";
    }
}

$validator = new Validator();
$pdf = contentOf(fileArgument('zugferd-en16931.pdf'));
$report = $validator->validatePdf($pdf);
if ($report->syntax() === null) {
    // No PDF, one that cannot be read, or one without an invoice: there is nothing around it to check.
    exit($report->errors()[0]->text . "\n");
}
echo $report->pdfWarnings() === [] ? 'Nothing found: ' : 'Found: ';
tell($report);

// The same PDF, its colour profile declared for printing instead of PDF/A: nothing says any more what its colours look like.
echo 'A PDF without its colour profile: ';
tell($validator->validatePdf(str_replace('/GTS_PDFA1', '/GTS_PDFX1', $pdf)));
