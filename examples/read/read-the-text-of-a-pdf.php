<?php

declare(strict_types=1);

// The text on the pages of a PDF - any PDF, with an invoice in it or not, e.g. to search one that came without XML:
// the lines as a reader sees them, the columns of a line divided by a tab, the pages by a form feed. The picture of a
// scanned page has no text, unless a text recognition (OCR) wrote it behind the picture.
//
//     php examples/read/read-the-text-of-a-pdf.php                reads input/invoice.pdf
//     php examples/read/read-the-text-of-a-pdf.php letter.pdf     reads your PDF

use Dealerweb\EInvoice\Invoice;

require __DIR__ . '/../bootstrap.php';

$text = Invoice::textFromPdf(contentOf(fileArgument('invoice.pdf')));

foreach (explode("\f", $text) as $index => $page) {
    echo 'Page ' . ($index + 1) . ":\n";
    foreach (explode("\n", $page) as $line) {
        echo '  ' . implode(' | ', explode("\t", $line)) . "\n";
    }
}
