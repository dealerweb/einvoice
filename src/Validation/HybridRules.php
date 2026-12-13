<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

use Dealerweb\EInvoice\Exception\InvalidXml;
use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use Dealerweb\EInvoice\Generation\HybridPdf;
use Dealerweb\EInvoice\Generation\InvoiceFile;
use Dealerweb\EInvoice\Pdf\ArchiveRules;
use Dealerweb\EInvoice\Pdf\Document;
use Dealerweb\EInvoice\Pdf\XmpMetadata;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\Specification;
use Dealerweb\EInvoice\Standard;
use Dealerweb\EInvoice\Xml;
use DOMXPath;

/**
 * The rules of ZUGFeRD / Factur-X for the PDF around the XML (specification Factur-X 1.10.0, annex 4.g, BR-HYBRID-02 to
 * BR-HYBRID-16): that it is PDF/A-3 (as far as ArchiveRules tells), what its metadata says about the invoice, and how
 * the XML is embedded. BR-HYBRID-17 and -18 - the pages show what the XML says - are Invoice::compareWithPdf().
 *
 * Every finding is a warning, whatever the specification calls it: the invoice is the XML, and what is valid is
 * decided there.
 *
 * @internal
 */
final class HybridRules
{
    private const FACTUR_X = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';

    /** The namespaces of the conventions before Factur-X, with the names of the formats - and their own name of the file. */
    private const OUTDATED = [
        'urn:zugferd:pdfa:CrossIndustryDocument:invoice:1p0#' => 'ZUGFeRD 2.0',
        'urn:zugferd:pdfa:CrossIndustryDocument:invoice:2p0#' => 'ZUGFeRD 2.0',
        'urn:ferd:pdfa:CrossIndustryDocument:invoice:1p0#' => 'ZUGFeRD 1.0',
    ];

    private const PROPERTIES = ['DocumentType', 'DocumentFileName', 'Version', 'ConformanceLevel'];

    /** The values of fx:ConformanceLevel and fx:Version (code lists HybridConformanceType and HybridDocumentVersion). */
    private const LEVELS = ['MINIMUM', 'BASIC WL', 'BASIC', 'EN 16931', 'EXTENDED', 'XRECHNUNG'];

    private const VERSIONS = ['1.0', '1p0', '2p0', '2p1', '2p2'];

    /** @var list<Message> */
    private array $messages = [];

    private function __construct(private readonly Document $document) {}

    /**
     * @param non-empty-list<InvoiceFile> $files the invoice files of the PDF, the one that was read first
     * @return array{messages: list<Message>, isComplete: bool} isComplete: all of the PDF could be read
     */
    public static function check(string $pdf, Document $document, array $files, string $xml, Specification $specification): array
    {
        $rules = new self($document);
        $catalog = HybridPdf::catalog($document);
        $file = $files[0];
        $metadata = XmpMetadata::of($document, $catalog);

        $isComplete = true;
        if ($metadata?->value(XmpMetadata::PDFA, 'part') === '4') {
            // PDF/A-4f is allowed as well: its rules are others, of PDF 2.0.
            if ($metadata->value(XmpMetadata::PDFA, 'conformance') !== 'F') {
                $rules->add('02', 'The PDF calls itself PDF/A-4, but not PDF/A-4f, the only one that may carry an invoice.');
            }
        } else {
            $archive = new ArchiveRules($document, $catalog, $pdf, $metadata, $file->specification);
            $isComplete = $archive->isComplete;
            foreach ($archive->violations as $violation) {
                $rules->add('02', $violation);
            }
        }
        if ($metadata === null || ! $metadata->isUnread) {
            $rules->checkMetadata($metadata, $file, self::level($specification));
        }
        $rules->checkEmbedding($files, $xml, $specification);

        return ['messages' => $rules->messages, 'isComplete' => $isComplete];
    }

    /**
     * @param string|null $level the profile of the XML as the metadata names it, null for one it has no name for
     */
    private function checkMetadata(?XmpMetadata $metadata, InvoiceFile $file, ?string $level): void
    {
        $namespaces = $metadata === null ? [] : [...$metadata->namespacesOf('DocumentFileName'), ...$metadata->namespacesOf('ConformanceLevel')];
        if ($metadata === null || $namespaces === []) {
            $this->add('03', $metadata?->problem !== null
                ? "The XMP metadata of the PDF cannot be read: {$metadata->problem}"
                : 'The XMP metadata says nothing about the invoice in the PDF: its file name, version and profile (fx:DocumentFileName, fx:Version, fx:ConformanceLevel) are missing.');
            $this->checkName($file, $level === 'XRECHNUNG');

            return;
        }
        if (! in_array(self::FACTUR_X, $namespaces, true)) {
            $namespace = $namespaces[0];
            $outdated = self::OUTDATED[$namespace] ?? null;
            $this->add('04', 'The XMP metadata about the invoice is ' . ($outdated === null ? '' : "that of $outdated, ") . 'in the namespace "' . Rules::excerpt($namespace, 200) . '" instead of "' . self::FACTUR_X . '".');
            if ($outdated === null || strtolower($file->name) !== 'zugferd-invoice.xml') {
                $this->checkName($file, $level === 'XRECHNUNG');
            }

            return;
        }

        $schema = $metadata->schema(self::FACTUR_X);
        $missing = array_diff(self::PROPERTIES, $schema['properties'] ?? []);
        if ($schema === null) {
            $this->add('03', 'The XMP metadata does not declare the extension schema of Factur-X, which PDF/A asks for.');
        } elseif ($missing !== []) {
            $this->add('03', 'The extension schema of Factur-X in the XMP metadata does not declare fx:' . implode(', fx:', $missing) . '.');
        }
        $prefixes = [$schema['prefix'] ?? 'fx', ...array_map(static fn(string $name): string => $metadata->prefix(self::FACTUR_X, $name) ?? 'fx', self::PROPERTIES)];
        $other = array_values(array_diff($prefixes, ['fx']))[0] ?? null;
        if ($other !== null) {
            $this->add('05', 'The XMP metadata about the invoice has the prefix "' . Rules::excerpt($other) . '" instead of "fx".');
        }

        $type = $metadata->value(self::FACTUR_X, 'DocumentType');
        if ($type !== 'INVOICE') {
            $this->add('06', 'fx:DocumentType ' . self::found($type) . ', for an invoice it is "INVOICE".');
        }
        $named = $metadata->value(self::FACTUR_X, 'ConformanceLevel');
        $isKnown = in_array($named, self::LEVELS, true);
        if (! $isKnown) {
            $this->add('07', 'fx:ConformanceLevel ' . self::found($named) . ', none of ' . implode(', ', self::LEVELS) . '.');
        }
        $fileName = $metadata->value(self::FACTUR_X, 'DocumentFileName');
        $isXRechnung = ($isKnown ? $named : $level) === 'XRECHNUNG';
        $expected = $isXRechnung ? 'xrechnung.xml' : 'factur-x.xml';
        if (! in_array($fileName, ['factur-x.xml', 'xrechnung.xml'], true)) {
            $this->add('08', 'fx:DocumentFileName ' . self::found($fileName) . ", the file of the invoice is named \"$expected\".");
        }
        $version = $metadata->value(self::FACTUR_X, 'Version');
        if (! in_array($version, self::VERSIONS, true) && ! ($isXRechnung && preg_match('/^\d+\.\d+$/', (string) $version) === 1)) {
            $this->add('09', 'fx:Version ' . self::found($version) . ', none of ' . implode(', ', self::VERSIONS) . '.');
        } elseif (! $isXRechnung && $version !== '1.0') {
            $this->add('10', 'fx:Version ' . self::found($version) . ', the one of Factur-X is "1.0".');
        }
        $this->checkName($file, $isXRechnung);
        if ($fileName !== null && $fileName !== $file->name) {
            $this->add('14', 'fx:DocumentFileName ' . self::found($fileName) . ', the file is named "' . Rules::excerpt($file->name) . '".');
        }
        if ($isKnown && $level !== null && $named !== $level) {
            $this->add('15', 'fx:ConformanceLevel ' . self::found($named) . ", the profile of the XML is \"$level\".");
        }
    }

    private function checkName(InvoiceFile $file, bool $isXRechnung): void
    {
        $expected = $isXRechnung ? 'xrechnung.xml' : 'factur-x.xml';
        if ($file->name !== $expected) {
            $this->add('13', 'The file of the invoice is named "' . Rules::excerpt($file->name) . "\", for the profile it is \"$expected\".");
        }
    }

    /**
     * @param non-empty-list<InvoiceFile> $files
     */
    private function checkEmbedding(array $files, string $xml, Specification $specification): void
    {
        $file = $files[0];
        $level = self::level($specification);
        $relationship = $this->document->name($file->specification, 'AFRelationship');
        [$allowed, $for] = match (true) {
            $level === 'MINIMUM' || $level === 'BASIC WL' => [['Data'], 'this profile'],
            $level === 'XRECHNUNG' => [['Alternative'], 'this profile'],
            self::isSellerInGermany($xml) => [['Alternative'], 'this profile and a seller in Germany'],
            default => [['Alternative', 'Source', 'Data'], 'this profile'],
        };
        if (! in_array($relationship, $allowed, true)) {
            $this->add('11', 'The relationship of the XML to the PDF (AFRelationship) ' . self::found($relationship) . ", for $for it is \"" . implode('" or "', $allowed) . '".');
        }
        if (! $file->isNamed) {
            $this->add('12', 'The XML is not among the embedded files of the document (Names, EmbeddedFiles).');
        }
        if (! $file->isAssociated) {
            $this->add('12', 'The XML is not associated with the document (AF).');
        }
        $type = $this->document->name($file->stream->dictionary, 'Subtype');
        if (! in_array($type, ['text/xml', 'application/xml'], true)) {
            $this->add('12', 'The MIME type of the XML ' . self::found($type) . ', it is "text/xml" or "application/xml".');
        }
        if (count($files) > 1) {
            $this->add('16', 'The PDF carries ' . count($files) . ' invoice files, it may have one: ' . implode(', ', array_map(static fn(InvoiceFile $file): string => '"' . Rules::excerpt($file->name) . '"', array_slice($files, 0, 5))) . '.');
        }
    }

    /**
     * The profile of the XML as fx:ConformanceLevel names it, null for one it has no name for.
     */
    private static function level(Specification $specification): ?string
    {
        return match ($specification->standard) {
            Standard::FacturX => in_array($specification->profile, self::LEVELS, true) ? $specification->profile : null,
            Standard::En16931 => 'EN 16931',
            Standard::XRechnung => 'XRECHNUNG',
            default => null,
        };
    }

    private static function isSellerInGermany(string $xml): bool
    {
        try {
            $document = Xml::load($xml);
        } catch (InvalidXml|UnsupportedDocument) {
            // The validator reads some files in another way than their declaration says (RO e-Factura).
            return false;
        }
        $country = (new DOMXPath($document))->evaluate('string(//*[local-name() = "SellerTradeParty"]/*[local-name() = "PostalTradeAddress"]/*[local-name() = "CountryID"])');

        return is_string($country) && trim($country) === 'DE';
    }

    private static function found(?string $value): string
    {
        return $value === null ? 'is missing' : 'is "' . Rules::excerpt($value) . '"';
    }

    private function add(string $rule, string $text): void
    {
        // Names of a PDF are bytes, the report is text.
        $this->messages[] = new Message(Severity::Warning, Message::SOURCE_PDF, "BR-HYBRID-$rule", mb_scrub($text, 'UTF-8'));
    }
}
