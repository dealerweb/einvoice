<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

use Dealerweb\EInvoice\Exception\InvalidPdf;
use Dealerweb\EInvoice\Exception\InvalidXml;
use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use Dealerweb\EInvoice\FatturaPa;
use Dealerweb\EInvoice\Generation\HybridPdf;
use Dealerweb\EInvoice\Pdf\Filter;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\SignedFile;
use Dealerweb\EInvoice\Specification;
use Dealerweb\EInvoice\Syntax;
use Dealerweb\EInvoice\Validation\Schematron\Engine;
use Dealerweb\EInvoice\Validation\XPath\DynamicError;
use Dealerweb\EInvoice\Xml;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use DOMXPath;
use InvalidArgumentException;
use LibXMLError;
use RuntimeException;

/**
 * Checks whether an electronic invoice is valid in its profile - its XML, or the XML a ZUGFeRD / Factur-X PDF carries -
 * with the official schemas and rules, evaluated in PHP as the official tools evaluate them: the KoSIT validator
 * (configuration XRechnung 3.0.2 with the CEN rules of EN 16931) for XRechnung and EN 16931, the rules of FeRD for
 * ZUGFeRD / Factur-X, for Peppol BIS Billing 3.0 the rules of EN 16931 in the version of its release and the rules of
 * Peppol in an implementation of the package - those of the release in force on the day of the check, or of the one
 * asked for -, for RO e-Factura (CIUS-RO, UBL) the rules of the Romanian Ministry of Finance as its validator applies
 * them, with its identifier check in an implementation of the package, for NLCIUS (SI-UBL 2.0 and NLCIUS-CII) the
 * rules of the Nederlandse Peppol Autoriteit with those of EN 16931 in its version - those of the release in effect on
 * the day of the check, or of the one asked for.
 *
 *  1. The XML: well-formed, no DOCTYPE, a UBL Invoice, UBL CreditNote or CII document - or FatturaPA, the format of
 *     the Italian SdI, which is no syntax of EN 16931 and is checked against its schema only (fatturaPa()). A signed
 *     file (CAdES, .p7m) is checked by the XML it carries, not by its signature.
 *  2. The profile: as given, or from the specification identifier (BT-24) - see Scenario::select().
 *  3. The XML schema of the profile. If it finds errors, the rules are not applied (as in KoSIT's validator).
 *  4. The rule sets (Schematron) of the profile - for an invoice of the French e-invoicing reform followed by the
 *     French rules BR-FR of FNFE-MPE (see Scenario::select() and the option frenchRules). The level of a finding comes
 *     from its flag or role as in KoSIT's
 *     report ("fatal"/"error" error, "warning"/"warn" warning, "information"/"info" information, else error), the
 *     custom levels of the KoSIT scenario override it.
 *
 * RO e-Factura as the validator of the ministry (ROeFacturaValidator 1.3.0): the file must be UTF-8 text without a byte
 * order mark (ENCODING), whatever its XML declaration names - also a file that is no well-formed XML as its declaration
 * names it, but is one as UTF-8 text; its rules apply as ph-schematron applies them in its pure mode: every rule of a
 * pattern checks its nodes, each context as it reads it, on the document without comments, which its parser leaves
 * out, every finding is an error, and a check that cannot be evaluated is left out while the others go on (where Saxon
 * stops the rule set); the check of the identifiers of seller and buyer (CUI, CNP, NIF) follows only when the rules
 * find nothing, on the file as the ministry reads it again for this check: without every XML declaration on one line.
 *
 * The XML is read as the parser of Java (Xerces in the JDK, which the official validators use) reads it (Xml::load());
 * the schema check of libxml gives the verdicts of Xerces where the two read values of a type differently (anyURI,
 * dates, decimals of many digits, the locations of schemas, xsi:type, the length of a text with characters beyond the
 * Basic Multilingual Plane - see schemaMessages()).
 *
 * The document is valid when no message is an error - KoSIT's "accept".
 */
final class Validator
{
    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    private const EXT = 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2';

    private const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private const UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

    /** The attributes of type anyURI in the schemas of UBL and CII D16B. */
    private const URI_ATTRIBUTES = ['uri', 'listURI', 'listSchemeURI', 'schemeURI', 'schemeDataURI'];

    /** @var array<string, Engine> compiled rule sets, loaded once per process */
    private static array $engines = [];

    /**
     * @param bool $frenchRules check every invoice with the French rules BR-FR as well, as a platform of the French
     *                          e-invoicing reform does - without it only an invoice that declares the reform (profile
     *                          EXTENDED-CTC-FR, a note with the subject code BAR) gets them
     * @param string|null $peppolRelease the release of Peppol BIS Billing 3.0 to check Peppol invoices against, e.g.
     *                                   "3.1.0" to try a coming release before it is mandatory - by default the one
     *                                   in force on the day of the check (in the time zone of PHP), as in the Peppol
     *                                   network: each release is mandatory from a day of its own
     * @param string|null $nlciusRelease the release of the rules of NLCIUS of the Nederlandse Peppol Autoriteit to
     *                                   check Dutch invoices against, e.g. "2026-11-27" to try a coming release before
     *                                   it is in effect - by default the one in effect on the day of the check (in the
     *                                   time zone of PHP)
     * @param string|null $facturXRelease the release of ZUGFeRD / Factur-X, by its version of Factur-X, to check
     *                                    invoices of its profiles against (schema and rules), e.g. "1.10.0" (ZUGFeRD
     *                                    2.6.0) to try a coming release before it applies - by default the one that
     *                                    applies on the day of the check (in the time zone of PHP)
     * @param string|null $fatturaPaRelease the release of FatturaPA, by the version of the schema of the ordinary
     *                                      invoice, to check FatturaPA against, e.g. "1.2.4" to try a coming release
     *                                      before the SdI takes it - by default the one it takes on the day of the
     *                                      check (in the time zone of PHP)
     *
     * @throws InvalidArgumentException a release the package does not have
     */
    public function __construct(private readonly bool $frenchRules = false, private readonly ?string $peppolRelease = null, private readonly ?string $nlciusRelease = null, private readonly ?string $facturXRelease = null, private readonly ?string $fatturaPaRelease = null)
    {
        self::knownRelease(Scenario::PEPPOL, $peppolRelease, 'Peppol BIS Billing 3.0', 'mandatory');
        self::knownRelease(Scenario::NETHERLANDS, $nlciusRelease, 'the rules of NLCIUS', 'in effect');
        self::knownRelease(Scenario::FERD, $facturXRelease, 'ZUGFeRD / Factur-X', 'applying');
        if ($fatturaPaRelease !== null && ! isset(FatturaPa::RELEASES[$fatturaPaRelease])) {
            $known = array_map(static fn(string $name, array $data): string => "$name (taken from {$data['from']})", array_keys(FatturaPa::RELEASES), FatturaPa::RELEASES);

            throw new InvalidArgumentException('The package has no release "' . Rules::excerpt($fatturaPaRelease) . '" of FatturaPA, it has ' . implode(' and ', $known) . '.');
        }
    }

    /**
     * @param string $rules what the releases are of, for the message
     * @param string $applies how a release applies from its day, for the message
     *
     * @throws InvalidArgumentException a release the package does not have
     */
    private static function knownRelease(string $family, ?string $release, string $rules, string $applies): void
    {
        $releases = Scenario::releases($family);
        if ($release !== null && ! isset($releases[$release])) {
            $known = array_map(static fn(string $name, string $from): string => "$name ($applies from $from)", array_keys($releases), $releases);

            throw new InvalidArgumentException('The package has no release "' . Rules::excerpt($release) . "\" of $rules, it has " . implode(' and ', $known) . '.');
        }
    }

    /**
     * Validates an invoice: its XML - or a ZUGFeRD / Factur-X PDF, whose XML is checked (see validatePdf()).
     *
     * @param Profile|null $profile the profile to check against; null: the one the document names (BT-24)
     */
    public function validate(string $xml, ?Profile $profile = null): Report
    {
        return match (true) {
            HybridPdf::isPdf($xml) => $this->validatePdf($xml, $profile),
            SignedFile::isSigned($xml) => $this->validateSigned($xml, $profile),
            default => $this->validateXml($xml, $profile, false),
        };
    }

    /**
     * Validates an invoice file: its XML, or a ZUGFeRD / Factur-X PDF (see validatePdf()). A path or a file:// URL, no
     * stream wrapper (http, data, php://filter): the validator does not reach the network.
     *
     * @throws InvalidXml the file cannot be read
     */
    public function validateFile(string $path, ?Profile $profile = null): Report
    {
        return $this->validate(Xml::readFile($path), $profile);
    }

    /**
     * Validates the invoice a ZUGFeRD / Factur-X PDF carries: the XML embedded in it (factur-x.xml, xrechnung.xml or
     * zugferd-invoice.xml), as validate() checks XML - but with the plain EN 16931 identifier as the profile
     * ZUGFeRD / Factur-X EN 16931, which it names in such a PDF (Scenario::select()). What is wrong with the PDF around
     * it - the rules of PDF/A-3 that PDFs break in practice, how the XML is embedded (BR-HYBRID-02 to -16) - comes as
     * warnings (Report::pdfWarnings()): the XML decides what is valid. Whether the PDF is PDF/A-3 says a PDF validator
     * such as veraPDF, which checks more; the notes of the report say so. A PDF that cannot be read (INVALID_PDF) or
     * carries no invoice (NO_INVOICE) is reported, not thrown.
     *
     * @param Profile|null $profile the profile to check against; null: the one the XML names (BT-24)
     */
    public function validatePdf(string $pdf, ?Profile $profile = null): Report
    {
        try {
            $document = HybridPdf::open($pdf);
            $files = HybridPdf::invoiceFiles($document);
            $xml = Filter::decode($files[0]->stream, Filter::LIMIT, $document->resolve(...));
        } catch (InvalidPdf $e) {
            return self::rejected(Message::INVALID_PDF, $e->getMessage());
        } catch (UnsupportedDocument $e) {
            return self::rejected(Message::NO_INVOICE, $e->getMessage());
        }

        $report = $this->validateXml($xml, $profile, true);
        $specification = $report->specification();
        try {
            $result = $specification === null ? null : HybridRules::check($pdf, $document, $files, $xml, $specification);
        } catch (InvalidPdf) {
            // The PDF is damaged somewhere else than where the invoice is.
            $result = null;
        }

        return $result === null
            ? $report->withNote('The XML the PDF carries was checked, not the PDF itself.')
            : $report->withNote('The XML the PDF carries was checked, how it is embedded, and whether the PDF breaks one of the rules of PDF/A-3 that '
                . 'PDFs break in practice' . ($result['isComplete'] ? '' : ', as far as the PDF could be read') . '. Whether it is PDF/A-3 says a PDF validator such as veraPDF.', $result['messages']);
    }

    /**
     * A signed file (CAdES, .p7m, as FatturaPA signs a file): the XML it carries is checked, not its signature.
     */
    private function validateSigned(string $signed, ?Profile $profile): Report
    {
        try {
            $xml = SignedFile::content($signed);
        } catch (InvalidXml $e) {
            return self::rejected(Message::NOT_WELL_FORMED, $e->getMessage());
        }

        return $this->validateXml($xml, $profile, false)->withNote('The XML the signed file (.p7m) carries was checked, not its signature.');
    }

    /**
     * FatturaPA, the format of the Italian SdI: checked against the schema of the Agenzia delle Entrate of the release
     * the SdI takes on the day of the check, or of the one asked for - not with the checks of the SdI. It is no syntax
     * of EN 16931: with a profile given there is no scenario.
     */
    private function fatturaPa(DOMDocument $document, string $kind, ?Profile $profile): Report
    {
        if ($profile !== null) {
            return new Report(null, null, null, null, null, [], [
                new Message(Severity::Error, Message::SOURCE_DOCUMENT, Message::NO_SCENARIO, "The document is FatturaPA, the format of the Italian SdI, which is no syntax of EN 16931 - it is checked without a profile, not as {$profile->label()}."),
            ]);
        }
        $release = $this->fatturaPaRelease ?? FatturaPa::releaseOn(Clock::today());
        [$version, $schema, $label] = $kind === 'ordinary'
            ? [$release, FatturaPa::RELEASES[$release]['ordinary'], 'fattura ordinaria']
            : [...FatturaPa::RELEASES[$release]['simplified'], 'fattura semplificata'];

        return new Report(null, "FatturaPA $version ($label)", null, null, basename($schema), [], self::schemaMessages($document, $schema, FatturaPa::SIGNATURE_SCHEMA), [
            'FatturaPA is the format of the Italian SdI, not one of EN 16931: the document was checked against the schema of the Agenzia delle Entrate, not with the checks of the SdI.',
        ]);
    }

    /**
     * The checks of the XML (see the class): the file of a PDF is XML here, whatever it holds.
     *
     * @param bool $hybrid the XML comes from a ZUGFeRD / Factur-X PDF
     * @param Scenario|null $forced the scenario to check in, whatever the document names - for the tests
     */
    private function validateXml(string $xml, ?Profile $profile, bool $hybrid, ?Scenario $forced = null): Report
    {
        $notWellFormed = null;
        try {
            $document = Xml::load($xml, LIBXML_NOCDATA);
        } catch (InvalidXml $e) {
            // RO e-Factura reads the file as UTF-8 text, whatever its XML declaration names: a file that is no
            // well-formed XML as declared may be one so - checked if its scenario is one of RO e-Factura (a file that is
            // no UTF-8 it cannot read; its bytes that are not are replaced here only to find the scenario)
            $notWellFormed = self::rejected(Message::NOT_WELL_FORMED, $e->getMessage(), $e->documentLine);
            try {
                $document = Xml::load(Xml::declaredUtf8(mb_scrub($xml, 'UTF-8')), LIBXML_NOCDATA);
            } catch (InvalidXml $asUtf8) {
                return $this->unreadable($xml, $asUtf8->documentLine, $notWellFormed, $profile, $hybrid, $forced);
            } catch (UnsupportedDocument) {
                return $notWellFormed;
            }
        } catch (UnsupportedDocument $e) {
            return self::rejected(Message::DOCTYPE, $e->getMessage());
        }

        $kind = FatturaPa::kind($document);
        if ($kind !== null) {
            return $notWellFormed ?? $this->fatturaPa($document, $kind, $profile);
        }
        try {
            $syntax = Syntax::detect($document);
        } catch (UnsupportedDocument $e) {
            return $notWellFormed ?? self::rejected(Message::NO_INVOICE, $e->getMessage());
        }

        $identifier = self::identifier($document, $syntax);
        $specification = Specification::parse($identifier);
        $scenario = $forced ?? $this->scenario($document, $syntax, $specification, $profile, $identifier, $hybrid);
        if (is_string($scenario)) {
            return $notWellFormed ?? new Report(null, null, $syntax, $specification, null, [], [
                new Message(Severity::Error, Message::SOURCE_DOCUMENT, Message::NO_SCENARIO, $scenario),
            ]);
        }
        if ($notWellFormed !== null && ! $scenario->utf8WithoutBom) {
            return $notWellFormed;
        }
        if (! $scenario->colonInPiTargets) {
            $instruction = self::piTargetWithColon($document);
            if ($instruction !== null) {
                return self::rejected(Message::NOT_WELL_FORMED, 'The document is not well-formed XML: the target of the processing instruction "' . Rules::excerpt($instruction->target) . '" has a colon, which namespaces forbid.', $instruction->getLineNo() > 0 ? $instruction->getLineNo() : null);
            }
        }

        return self::check($scenario, $xml, $document, $syntax, $specification);
    }

    /**
     * A processing instruction whose target has a colon - Saxon, which builds the tree of KoSIT's validator, refuses
     * it; the parser of Java reads it.
     */
    private static function piTargetWithColon(DOMDocument $document): ?DOMProcessingInstruction
    {
        $instructions = (new DOMXPath($document))->query('//processing-instruction()');
        foreach ($instructions === false ? [] : $instructions as $instruction) {
            if ($instruction instanceof DOMProcessingInstruction && str_contains($instruction->target, ':')) {
                return $instruction;
            }
        }

        return null;
    }

    private function scenario(DOMDocument $document, Syntax $syntax, Specification $specification, ?Profile $profile, string $identifier, bool $hybrid): Scenario|string
    {
        return Scenario::select($document, $syntax, $specification, $profile, $identifier, $hybrid, $this->frenchRules, [
            Scenario::PEPPOL => $this->peppolRelease ?? Scenario::releaseOn(Scenario::PEPPOL, Clock::today()),
            Scenario::NETHERLANDS => $this->nlciusRelease ?? Scenario::releaseOn(Scenario::NETHERLANDS, Clock::today()),
            Scenario::FERD => $this->facturXRelease ?? Scenario::releaseOn(Scenario::FERD, Clock::today()),
        ]);
    }

    /**
     * A file that is no well-formed XML, neither as its declaration names it nor as UTF-8 text: NOT_WELL_FORMED - for
     * RO e-Factura, whose validator reads the file as UTF-8 text, ENCODING where that is the first thing it meets: a
     * file that is not UTF-8, a byte order mark, a NUL before the error of the UTF-8 reading (on its line or before).
     * The scenario comes from the document as far as libxml reads it.
     *
     * @param int|null $errorLine the line of the first error of the UTF-8 reading
     */
    private function unreadable(string $xml, ?int $errorLine, Report $notWellFormed, ?Profile $profile, bool $hybrid, ?Scenario $forced): Report
    {
        $problem = self::encodingProblem($xml, $errorLine);
        if ($problem === null) {
            return $notWellFormed;
        }
        $document = Xml::recover($xml) ?? Xml::recover(Xml::declaredUtf8(mb_scrub($xml, 'UTF-8')));
        try {
            $syntax = $document === null ? null : Syntax::detect($document);
        } catch (UnsupportedDocument) {
            $syntax = null;
        }
        $identifier = $document === null || $syntax === null ? '' : self::identifier($document, $syntax);
        $specification = Specification::parse($identifier);
        $scenario = $forced ?? ($document === null || $syntax === null ? null : $this->scenario($document, $syntax, $specification, $profile, $identifier, $hybrid));
        if (! $scenario instanceof Scenario || ! $scenario->utf8WithoutBom) {
            return $notWellFormed;
        }

        return new Report($scenario->profile, $scenario->name, $syntax, $specification, null, [], [
            new Message(Severity::Error, Message::SOURCE_DOCUMENT, Message::ENCODING, $problem),
        ], $scenario->notes);
    }

    /**
     * The checks of a scenario, steps 3 and 4 of the class: for RO e-Factura first the file as UTF-8 text, then the
     * schema, then the rule sets - a rule set that waits for the others only when they find nothing, one applied as
     * ph-schematron applies it to the document without comments, one applied to the file read again as the identifier
     * check of RO e-Factura reads it.
     */
    private static function check(Scenario $scenario, string $xml, DOMDocument $document, Syntax $syntax, Specification $specification): Report
    {
        if ($scenario->utf8WithoutBom) {
            $read = self::asUtf8Text($xml, $document);
            if (is_string($read)) {
                return new Report($scenario->profile, $scenario->name, $syntax, $specification, null, [], [
                    new Message(Severity::Error, Message::SOURCE_DOCUMENT, Message::ENCODING, $read),
                ], $scenario->notes);
            }
            $document = $read;
        }

        $messages = self::schemaMessages($document, $scenario->schema);
        $ruleSets = [];
        if (array_filter($messages, static fn(Message $message): bool => $message->severity === Severity::Error) === []) {
            $found = false;
            $withoutComments = null;
            $reread = null;
            foreach ($scenario->ruleSets as $key) {
                if ($found && in_array($key, $scenario->onlyWithoutFindings, true)) {
                    continue;
                }
                $ruleSets[] = $key;
                $phSchematron = in_array($key, $scenario->phSchematron, true);
                $read = match (true) {
                    $phSchematron => $withoutComments ??= self::withoutComments($document),
                    in_array($key, $scenario->reread, true) => $reread ??= self::reread($xml, $document),
                    default => $document,
                };
                $findings = self::ruleMessages($read, $key, $scenario->levels, in_array($key, $scenario->findingsAreErrors, true), $phSchematron);
                $found = $found || $findings !== [];
                array_push($messages, ...$findings);
            }
        }

        return new Report($scenario->profile, $scenario->name, $syntax, $specification, basename($scenario->schema), $ruleSets, $messages, $scenario->notes);
    }

    private static function rejected(string $code, string $text, ?int $line = null): Report
    {
        return new Report(null, null, null, null, null, [], [new Message(Severity::Error, Message::SOURCE_DOCUMENT, $code, $text, null, $line)]);
    }

    /**
     * The document as the validator of RO e-Factura reads it - the file as UTF-8 text, whatever its XML declaration
     * names -, or why it cannot read it (encodingProblem()). Another encoding in the XML declaration makes a difference
     * only where the file has characters beyond ASCII: then the file is read again, as UTF-8 (a file that is no
     * well-formed XML as declared validateXml() has read so already).
     */
    private static function asUtf8Text(string $xml, DOMDocument $document): DOMDocument|string
    {
        $problem = self::encodingProblem($xml, null);
        if ($problem !== null) {
            return $problem;
        }
        $encoding = $document->encoding;
        if ($encoding === null || in_array(strtoupper($encoding), ['UTF-8', 'UTF8'], true) || preg_match('/[\x80-\xFF]/', $xml) !== 1) {
            return $document;
        }
        try {
            return Xml::load(Xml::declaredUtf8($xml), LIBXML_NOCDATA);
        } catch (InvalidXml|UnsupportedDocument $e) {
            return 'Read as UTF-8 text, as RO e-Factura reads it, the file is no well-formed XML: ' . $e->getMessage();
        }
    }

    /**
     * Why the validator of RO e-Factura cannot read the file as UTF-8 text: a file that is not UTF-8 it cannot read
     * ("Fisierul nu poate fi citit"), a byte order mark is content before the root element to it, a NUL (UTF-16
     * without a byte order mark) a character XML does not allow - if it meets it before another error, on the line of
     * that error or before.
     *
     * @param int|null $errorLine the line of the first error of the UTF-8 reading, null if it has none
     */
    private static function encodingProblem(string $xml, ?int $errorLine): ?string
    {
        if (! mb_check_encoding($xml, 'UTF-8')) {
            return 'The file is not UTF-8 - RO e-Factura reads an invoice as UTF-8 text and cannot read this one.';
        }
        if (str_starts_with($xml, "\u{FEFF}")) {
            return 'The file begins with a byte order mark - RO e-Factura reads it as content before the root element, which XML does not allow.';
        }
        $nul = strpos($xml, "\0");
        if ($nul !== false && ($errorLine === null || substr_count($xml, "\n", 0, $nul) + 1 <= $errorLine)) {
            return 'The file contains the character U+0000 (UTF-16 without a byte order mark?) - read as UTF-8 text, as RO e-Factura reads it, it is no XML.';
        }

        return null;
    }

    /**
     * The document as the validator of RO e-Factura reads it again for its check of the identifiers: the file as UTF-8
     * text without every XML declaration on one line (Java's "<\?xml.*?\?>", whose "." stops at a line end - also one in
     * a comment or a section of CDATA), parsed as XML, a declaration over two lines naming its encoding. Where it cannot
     * read the file so it checks nothing; the package checks the document as read before.
     */
    private static function reread(string $xml, DOMDocument $document): DOMDocument
    {
        $stripped = preg_replace('/<\?xml[^\n\r\x{85}\x{2028}\x{2029}]*?\?>/u', '', $xml);
        if ($stripped === null) {
            return $document;
        }
        try {
            return Xml::load($stripped, LIBXML_NOCDATA);
        } catch (InvalidXml|UnsupportedDocument) {
            return $document;
        }
    }

    /**
     * The document as the parser of ph-schematron reads it (the validator of RO e-Factura): without comments - the
     * text around a comment one text. The document itself if it has none.
     */
    private static function withoutComments(DOMDocument $document): DOMDocument
    {
        $comments = (new DOMXPath($document))->query('//comment()');
        if ($comments === false || $comments->length === 0) {
            return $document;
        }
        $copy = clone $document;
        $copyComments = (new DOMXPath($copy))->query('//comment()');
        foreach ($copyComments === false ? [] : iterator_to_array($copyComments) as $comment) {
            if ($comment instanceof DOMNode) {
                $comment->parentNode?->removeChild($comment);
            }
        }
        $copy->normalize();

        return $copy;
    }

    /**
     * The specification identifier (BT-24): UBL cbc:CustomizationID, CII the ID of the guideline parameter.
     */
    private static function identifier(DOMDocument $document, Syntax $syntax): string
    {
        $path = $syntax === Syntax::Cii
            ? [
                ['urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100', 'ExchangedDocumentContext'],
                ['urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100', 'GuidelineSpecifiedDocumentContextParameter'],
                ['urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100', 'ID'],
            ]
            : [['urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2', 'CustomizationID']];
        $element = $document->documentElement;
        foreach ($path as [$namespace, $name]) {
            if ($element === null) {
                break;
            }
            $next = null;
            foreach ($element->childNodes as $child) {
                if ($child instanceof DOMElement && $child->namespaceURI === $namespace && $child->localName === $name) {
                    $next = $child;
                    break;
                }
            }
            $element = $next;
        }

        return $element === null ? '' : $element->textContent;
    }

    /**
     * @param array<string, string> $locations a schema the schema imports from the web => its copy in the package
     * @return list<Message>
     *
     * @throws RuntimeException the schema cannot be used - an installation problem, not one of the document
     */
    private static function schemaMessages(DOMDocument $document, string $schema, array $locations = []): array
    {
        $path = self::root() . '/' . $schema;
        if (! is_file($path)) {
            throw new RuntimeException("Cannot use the schema $schema: the file is missing.");
        }

        // The schema loads its parts from the package - through libxml's own loader, not one the application set for
        // its documents (one that loads nothing, against XXE), a schema it imports from the web from its copy in the
        // package. The document is parsed already and loads nothing.
        $loader = libxml_get_external_entity_loader();
        libxml_set_external_entity_loader($locations === [] ? null : static fn(?string $public, string $system): string => isset($locations[$system]) ? self::root() . '/' . $locations[$system] : $system);
        $collapsed = self::collapseTypes($document);
        // @: PHP adds a warning "Invalid Schema" to the errors of libxml, which are handled here.
        $validate = static fn(DOMDocument $checked): array => Xml::collect(static fn(): bool => @$checked->schemaValidate($path));
        try {
            [$valid, $found] = $validate($document);
            // the length facets as Xerces counts (UTF-16 code units, not characters)
            $errors = Xerces::lengths($document, $found, static fn(DOMDocument $copy): array => $validate($copy)[1]);
        } finally {
            libxml_set_external_entity_loader($loader);
            foreach ($collapsed as [$attribute, $value]) {
                $attribute->value = $value;
            }
        }

        $messages = [];
        foreach ($errors as $error) {
            if (self::isSchemaFailure($error)) {
                throw new RuntimeException("Cannot use the schema $schema: " . trim($error->message));
            }
            if (self::acceptedByXerces($error)) {
                continue;
            }
            $messages[] = new Message(
                $error->level === LIBXML_ERR_WARNING ? Severity::Warning : Severity::Error,
                Message::SOURCE_SCHEMA,
                Message::SCHEMA,
                self::normalize($error->message),
                null,
                self::line($error),
            );
        }
        if (! $valid && $found === []) {
            throw new RuntimeException("Cannot use the schema $schema: libxml rejects the document without a reason.");
        }

        if (str_contains($schema, '/fatturapa/')) {
            $messages = [...$messages, ...self::datesBeforeTheEpoch($document, array_map(static fn(Message $message): ?int => $message->line, $messages))];
        }

        return [...$messages, ...self::rejectedByXerces($document, $schema)];
    }

    /**
     * The dates of a document of FatturaPA (DataFatturaType) before 1970-01-01 as Xerces orders them where libxml takes
     * them - a date with a time zone near the bound - and has reported nothing on their line.
     *
     * @param list<?int> $reported the lines libxml has reported an error on
     * @return list<Message>
     */
    private static function datesBeforeTheEpoch(DOMDocument $document, array $reported): array
    {
        $messages = [];
        $dates = (new DOMXPath($document))->query('//DatiGeneraliDocumento/Data | //DatiFatturaRettificata/DataFR');
        foreach ($dates === false ? [] : $dates as $date) {
            $value = (string) $date->nodeValue;
            if (! $date instanceof DOMElement || ! Xerces::date($value) || self::fromTheEpoch($value) || in_array($date->getLineNo(), $reported, true)) {
                continue;
            }
            $messages[] = new Message(Severity::Error, Message::SOURCE_SCHEMA, Message::SCHEMA, self::normalize("Element '" . self::name($date) . "': [facet 'minInclusive'] The value '" . trim($value) . "' is less than the minimum value allowed ('1970-01-01')."), null, $date->getLineNo() > 0 ? $date->getLineNo() : null);
        }

        return $messages;
    }

    /**
     * xsi:type as Xerces reads it, collapsed (" cbc:AmountType "), which libxml does not do: set so for the schema
     * check.
     *
     * @return list<array{DOMAttr, string}> the attributes changed, with their values
     */
    private static function collapseTypes(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('xsi', self::XSI);
        $attributes = $xpath->query('//@xsi:type');
        $changed = [];
        foreach ($attributes === false ? [] : $attributes as $attribute) {
            if (! $attribute instanceof DOMAttr) {
                continue;
            }
            $collapsed = self::collapsed($attribute->value);
            if ($collapsed !== $attribute->value) {
                $changed[] = [$attribute, $attribute->value];
                $attribute->value = $collapsed;
            }
        }

        return $changed;
    }

    /**
     * Whether Xerces - the schema validator of the official validators - accepts a value libxml rejects: a decimal or
     * integer of more than 24 digits (a limit of libxml, Xerces has none), an anyURI as Xerces reads it (after RFC
     * 2396, libxml after RFC 3986), a date, time or dateTime with whitespace around it (its facet whiteSpace="collapse"
     * removes it, libxml does not for these types) or a year libxml cannot read (a long of the platform, Xerces an int of
     * Java). No bundled schema restricts these types further by facets.
     */
    private static function acceptedByXerces(LibXMLError $error): bool
    {
        if ($error->code !== 1824 || ! preg_match("/^Element '[^']*'(?:, attribute '[^']*')?: '(.*)' is not a valid value of the atomic type '(xs:(?:decimal|integer|anyURI|date|time|dateTime)|\\{http:\\/\\/ivaservizi\\.agenziaentrate\\.gov\\.it\\/docs\\/xsd\\/fatture\\/v1\\.[02]\\}DataFatturaType)'\\.$/sD", trim($error->message), $match)) {
            return false;
        }
        $value = $match[1];

        return match (str_starts_with($match[2], 'xs:') ? substr($match[2], 3) : 'DataFatturaType') {
            'decimal' => preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/D', trim($value, " \t\r\n")) === 1,
            'integer' => preg_match('/^[+-]?\d+$/D', trim($value, " \t\r\n")) === 1,
            'anyURI' => Xerces::anyUri($value),
            'date' => Xerces::date($value),
            'time' => Xerces::time($value),
            'DataFatturaType' => Xerces::date($value) && self::fromTheEpoch($value),
            default => Xerces::dateTime($value),
        };
    }

    /**
     * Whether a date (xs:date, valid) is on 1970-01-01 or later, the lower bound of the date of a document of FatturaPA
     * (DataFatturaType), as Xerces orders dates: one with a time zone is its first instant, on or after the bound only
     * where it is after it in every time zone the bound may have (+14:00 to -14:00).
     */
    private static function fromTheEpoch(string $value): bool
    {
        if (preg_match('/^\s*(\d{4,})-(\d{2})-(\d{2})(Z|([+-])(\d{2}):(\d{2}))?\s*$/D', $value, $date) !== 1) {
            return false;
        }
        $year = (int) $date[1];
        if ($year !== 1969 && $year !== 1970) {
            return $year > 1970;
        }
        // the days from 1970-01-01 - neither year is a leap year
        $days = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334][(int) $date[2] - 1] + (int) $date[3] - 1 - ($year === 1969 ? 365 : 0);
        $zone = $date[4] ?? '';
        if ($zone === '') {
            return $days >= 0;
        }
        $offset = ($zone === 'Z' ? 0 : (int) ($date[6] ?? 0) * 60 + (int) ($date[7] ?? 0)) * (($date[5] ?? '+') === '-' ? -1 : 1);

        return $days * 1440 - $offset > 14 * 60;
    }

    /**
     * What Xerces rejects and libxml accepts: the locations of schemas (xsi:schemaLocation, a list of anyURI, and
     * xsi:noNamespaceSchemaLocation), which libxml does not check, and in the schemas of UBL and CII D16B the values of
     * type anyURI (the attributes uri, listURI, listSchemeURI, schemeURI and schemeDataURI), date, time and dateTime
     * (cbc:...Date, cbc:...Time, udt:Date, udt:DateTime) where libxml reads them otherwise. Not in the content of a UBL
     * extension, which the schema skips.
     *
     * @return list<Message>
     */
    private static function rejectedByXerces(DOMDocument $document, string $schema): array
    {
        $xpath = new DOMXPath($document);
        foreach (['xsi' => self::XSI, 'ext' => self::EXT, 'cbc' => self::CBC, 'udt' => self::UDT] as $prefix => $namespace) {
            $xpath->registerNamespace($prefix, $namespace);
        }
        $outside = '[not(ancestor::ext:ExtensionContent)]';
        // path => type, list of the type, checked by libxml
        $checks = [
            "//*$outside/@xsi:schemaLocation" => ['anyURI', true, false],
            "//*$outside/@xsi:noNamespaceSchemaLocation" => ['anyURI', false, false],
        ];
        $ubl = str_contains($schema, '/ubl/');
        $cii = str_contains($schema, '/cii/');
        if ($ubl || $cii) {
            $names = implode(' or ', array_map(static fn(string $name): string => "local-name() = '$name'", self::URI_ATTRIBUTES));
            $checks["//*$outside/@*[namespace-uri() = '' and ($names)]"] = ['anyURI', false, true];
        }
        if ($ubl) {
            $checks["//cbc:*[substring(local-name(), string-length(local-name()) - 3) = 'Date']$outside"] = ['date', false, true];
            $checks["//cbc:*[substring(local-name(), string-length(local-name()) - 3) = 'Time']$outside"] = ['time', false, true];
        }
        if ($cii) {
            $checks['//udt:Date'] = ['date', false, true];
            $checks['//udt:DateTime'] = ['dateTime', false, true];
        }

        $messages = [];
        foreach ($checks as $path => [$type, $list, $checkedByLibxml]) {
            $nodes = $xpath->query($path);
            foreach ($nodes === false ? [] : $nodes as $node) {
                if (! $node instanceof DOMNode) {
                    continue;
                }
                $value = (string) $node->nodeValue;
                foreach ($list ? (preg_split('/[ \t\r\n]+/', self::collapsed($value), -1, PREG_SPLIT_NO_EMPTY) ?: []) : [$value] as $item) {
                    $valid = match ($type) {
                        'anyURI' => Xerces::anyUri($item),
                        'date' => Xerces::date($item),
                        'time' => Xerces::time($item),
                        default => Xerces::dateTime($item),
                    };
                    // a value libxml rejects it has reported itself
                    if ($valid || ($checkedByLibxml && ! self::libxmlAccepts($type, $item))) {
                        continue;
                    }
                    $element = $node instanceof DOMAttr ? $node->ownerElement : $node;
                    $where = "Element '" . self::name($element) . "'" . ($node instanceof DOMAttr ? ", attribute '" . self::name($node) . "'" : '');
                    $messages[] = new Message(Severity::Error, Message::SOURCE_SCHEMA, Message::SCHEMA, self::normalize("$where: '$item' is not a valid value of the atomic type 'xs:$type'."), null, $node->getLineNo() > 0 ? $node->getLineNo() : null);
                }
            }
        }

        return $messages;
    }

    /**
     * The name of an element or attribute as libxml writes it in its messages: {namespace}name.
     */
    private static function name(?DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }

        return ($node->namespaceURI === null ? '' : '{' . $node->namespaceURI . '}') . $node->localName;
    }

    /**
     * A value as the facet whiteSpace="collapse" leaves it.
     */
    private static function collapsed(string $value): string
    {
        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', $value), ' ');
    }

    private static function libxmlAccepts(string $type, string $value): bool
    {
        $document = new DOMDocument();
        $document->appendChild($document->createElement('value'))->appendChild($document->createTextNode($value));
        $schema = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:element name="value" type="xs:' . $type . '"/></xs:schema>';
        [$valid] = Xml::collect(static fn(): bool => @$document->schemaValidateSource($schema));

        return $valid;
    }

    /**
     * Whether an error comes from reading the schema, not from validating the document: libxml's codes of input and
     * output (15xx) and of the schema parser (17xx, 30xx) - the document's are those of the schema validator (18xx).
     */
    private static function isSchemaFailure(LibXMLError $error): bool
    {
        return str_ends_with(strtolower($error->file), '.xsd')
            || ($error->code >= 1500 && $error->code < 1600)
            || ($error->code >= 1700 && $error->code < 1800)
            || ($error->code >= 3000 && $error->code < 3100);
    }

    /**
     * @param array<string, string> $levels custom levels of the scenario
     * @param bool $allErrors each finding is an error, whatever its flag
     *
     * @return list<Message>
     */
    private static function ruleMessages(DOMDocument $document, string $key, array $levels, bool $allErrors, bool $skipFailedChecks): array
    {
        try {
            $findings = self::engine($key)->run($document, $skipFailedChecks);
        } catch (DynamicError $e) {
            return [new Message(Severity::Error, $key, Message::PROCESSING_ERROR, "The rule set could not be applied to the document ({$e->getMessage()}) - its checks are missing.")];
        }

        $messages = [];
        foreach ($findings as $finding) {
            $code = $finding->id ?? Message::UNSPECIFIC;
            $severity = match (true) {
                $allErrors => Severity::Error,
                isset($levels[$code]) => Severity::from($levels[$code]),
                default => self::level($finding->flag, $finding->role),
            };
            $messages[] = new Message($severity, $key, $code, self::normalize($finding->text), $finding->location, null, $finding->test);
        }

        return $messages;
    }

    /**
     * The level of a finding as KoSIT's report derives it from flag and role.
     */
    private static function level(?string $flag, ?string $role): Severity
    {
        $values = array_values(array_filter([$flag, $role], static fn(?string $value): bool => $value !== null));

        return match (true) {
            array_intersect($values, ['fatal', 'error']) !== [] => Severity::Error,
            array_intersect($values, ['warning', 'warn']) !== [] => Severity::Warning,
            array_intersect($values, ['information', 'info']) !== [] => Severity::Information,
            default => Severity::Error,
        };
    }

    private static function engine(string $key): Engine
    {
        if (! isset(self::$engines[$key])) {
            self::$engines[$key] = new Engine(require self::root() . "/resources/compiled/validation/$key.php", self::root());
        }

        return self::$engines[$key];
    }

    /**
     * A message on one line: the whitespace of XML (space, tab, line break) joined to one space - other characters, as
     * a no-break space, stay as written.
     */
    private static function normalize(string $text): string
    {
        return self::collapsed(str_replace(["\t", "\r", "\n"], ' ', $text));
    }

    private static function line(LibXMLError $error): ?int
    {
        return $error->line > 0 ? $error->line : null;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
