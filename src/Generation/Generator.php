<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Generation;

use DateTimeImmutable;
use Dealerweb\EInvoice\CodeList;
use Dealerweb\EInvoice\CodeLists;
use Dealerweb\EInvoice\Document;
use Dealerweb\EInvoice\Exception\InvalidInvoice;
use Dealerweb\EInvoice\Exception\InvalidPdf;
use Dealerweb\EInvoice\Exception\InvalidXml;
use Dealerweb\EInvoice\Exception\UnsupportedDocument;
use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Labels;
use Dealerweb\EInvoice\Model\Element;
use Dealerweb\EInvoice\Model\FieldWriter;
use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Render\PdfRenderer;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\Syntax;
use Dealerweb\EInvoice\Validation\Scenario;
use Dealerweb\EInvoice\Validation\Validator;
use InvalidArgumentException;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Generates an electronic invoice: in CII ZUGFeRD / Factur-X in the profiles MINIMUM to EXTENDED, XRechnung, Peppol
 * BIS Billing 3.0 or NLCIUS, in UBL EN 16931, XRechnung with its extension, Peppol BIS Billing 3.0, Peppol in Italy
 * with AgID's extension for FatturaPA, CIUS-RO of RO e-Factura or NLCIUS - as XML, and in CII also as ZUGFeRD /
 * Factur-X PDF (PDF/A-3 with the XML embedded).
 * Invoice::toXml() and Invoice::toPdf() use it; here the invoice may also be given by the ids of the fields, and the
 * validator may be left out.
 *
 * The invoice is given as model (Invoice, or an array with the names of the model) or by the ids of the fields - the
 * business terms and groups of EN 16931 and the extensions of Factur-X, nested in their groups or not (Fields). The
 * document is written in the order of the schema, with what the specification fixes (ChargeIndicator, schemeID,
 * TypeCode, the format of dates, BT-24) and checked by the validator - an invoice that does not meet its profile is not
 * returned (InvalidInvoice). ZUGFeRD / Factur-X EN 16931 has to meet as well what the KoSIT validator checks its XML
 * with (check()).
 */
final class Generator
{
    /**
     * The part of the CII tree each profile may use - XRechnung, Peppol and NLCIUS have the fields of EN 16931 in the
     * CII schema D16B, EXTENDED-CTC-FR its part of EXTENDED.
     */
    private const CII = [
        'MINIMUM' => 'MINIMUM',
        'BASIC WL' => 'BASIC WL',
        'BASIC' => 'BASIC',
        'EN16931' => 'EN16931',
        'EXTENDED' => 'EXTENDED',
        'XRECHNUNG' => 'XRECHNUNG',
        'PEPPOL' => 'PEPPOL',
        'NLCIUS' => 'PEPPOL',
        'EXTENDED-CTC-FR' => 'EXTENDED-CTC-FR',
    ];

    /**
     * The part of the UBL trees each profile may use - the extension of XRechnung belongs to XRechnung only, CIUS-RO
     * and NLCIUS have the fields of EN 16931, EXTENDED-CTC-FR those of EXTENDED that Annex A of XP Z12-012 places in
     * UBL, Peppol in Italy those of AgID's extension for FatturaPA.
     */
    private const UBL = [
        'CORE' => 'CORE',
        'XRECHNUNG' => 'XRECHNUNG',
        'PEPPOL' => 'PEPPOL',
        'CIUS-RO' => 'CORE',
        'NLCIUS' => 'CORE',
        'EXTENDED-CTC-FR' => 'EXTENDED-CTC-FR',
        'PEPPOL-IT' => 'PEPPOL-IT',
    ];

    /** How many values the preview leaves out at most in one syntax (shown()) - beyond, it fails as the writer does. */
    private const OMISSIONS = 30;

    /**
     * The profile whose own places of UBL a preview in UBL can have (shown()): it names none by an identifier.
     *
     * @internal used by Document::of()
     */
    public const PREVIEW_PLACES = 'PEPPOL-IT';

    /** The specification identifier of Peppol in Italy for a seller in Italy: AgID's extension applies. */
    private const AGID_DOMESTIC = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0#conformant#urn:www.agid.gov.it:trns:fattura:3';

    /** The specification identifier of an XRechnung that uses the extension (sub lines, third party payments). */
    private const XRECHNUNG_EXTENSION = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0#conformant#urn:xeinkauf.de:kosit:extension:xrechnung_3.0';

    /** The business process (BT-23) of Peppol BIS Billing 3.0 unless the invoice gives one: billing, profile 01. */
    private const PEPPOL_PROCESS = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    /** Why an invoice of ZUGFeRD / Factur-X EN 16931 that meets the rules of FeRD is refused all the same (check()). */
    private const AS_RECIPIENTS_CHECK = 'The XML of ZUGFeRD / Factur-X EN 16931 names EN 16931 alone: a recipient who checks it on its own does so with the scenario EN16931 (CII) of the KoSIT validator - the CII schema D16B and the rules of CEN -, which this invoice does not meet.';

    /** The profile the invoice is written and checked in. */
    private readonly Profile $profile;

    /** The profile of the tree the invoice is written in. */
    private readonly string $tree;

    /** Whether the invoice is written as UBL - as Invoice or CreditNote by its type. */
    private readonly bool $ubl;

    /** The XML the validator accepted last - pdf() does not check it again. */
    private ?string $checked = null;

    /** The validator the invoice is checked with: in the release of ZUGFeRD / Factur-X written. */
    private readonly Validator $validator;

    /**
     * @param bool $validate check the invoice with the validator before returning it
     * @param Syntax|null $syntax the syntax to write: CII for the profiles of ZUGFeRD / Factur-X, for XRechnung and for
     *                            Profile::ExtendedCtcFr unless given, UBL for Profile::Core, Profile::Peppol and
     *                            Profile::NlCius (both syntaxes) and for Profile::CiusRo and Profile::PeppolIt (UBL
     *                            only). Either UBL syntax
     *                            means UBL - a credit note (type code 381 ...) is written as UBL CreditNote, any other
     *                            invoice as UBL Invoice. EN 16931 itself is the same in both: Profile::En16931 in UBL
     *                            is Profile::Core, Profile::Core in CII is Profile::En16931 (the profile of ZUGFeRD /
     *                            Factur-X of that name).
     * @param bool $frenchRules check with the French rules BR-FR of the e-invoicing reform as well, whatever the
     *                          invoice declares (Validator's option) - an invoice of Profile::ExtendedCtcFr or with a
     *                          note of the subject code BAR is checked with them anyway
     * @param string|null $facturXRelease the release of ZUGFeRD / Factur-X, by its version of Factur-X, to write and
     *                                    check its profiles in, e.g. "1.10.0" (ZUGFeRD 2.6.0) to try a coming release
     *                                    and its fields before it applies - by default the one that applies on the day
     *                                    (in the time zone of PHP), as the validator's option. EXTENDED-CTC-FR stays
     *                                    in the release the rules of FNFE-MPE come with.
     * @throws InvalidArgumentException a profile of ZUGFeRD / Factur-X other than EN 16931 in UBL, CIUS-RO or Peppol in
     *                                  Italy in CII, a release of ZUGFeRD / Factur-X the package does not have
     */
    public function __construct(Profile $profile, private readonly bool $validate = true, ?Syntax $syntax = null, bool $frenchRules = false, private readonly ?string $facturXRelease = null)
    {
        $this->validator = new Validator(frenchRules: $frenchRules, facturXRelease: $facturXRelease);
        $this->ubl = $syntax === null ? in_array($profile, [Profile::Core, Profile::Peppol, Profile::CiusRo, Profile::NlCius, Profile::PeppolIt], true) : $syntax !== Syntax::Cii;
        $this->profile = match (true) {
            $this->ubl && $profile === Profile::En16931 => Profile::Core,
            ! $this->ubl && $profile === Profile::Core => Profile::En16931,
            default => $profile,
        };
        $this->tree = match (true) {
            $this->ubl => self::UBL[$this->profile->value] ?? throw new InvalidArgumentException("{$profile->label()} is written in CII only."),
            default => self::CII[$this->profile->value] ?? throw new InvalidArgumentException("{$profile->label()} is written in UBL only."),
        };
    }

    /**
     * The invoice written to be shown (Render\HtmlRenderer, Render\PdfRenderer) as the model holds it: in CII of
     * ZUGFeRD / Factur-X EXTENDED - where it uses the XRechnung extension (sub lines, the type of a third party payment)
     * in UBL of XRechnung, where it uses AgID's extension for FatturaPA in UBL of Peppol in Italy -, not checked, with
     * no specification identifier (BT-24) other than its own. Where none of them takes every value together, it is
     * written in the one that leaves out the fewest, without them (shown()).
     *
     * @internal used by Document::of() for an invoice not read from a document
     * @throws InvalidArgumentException a value none of them takes that no message names by its path
     */
    public static function preview(Invoice $invoice): string
    {
        try {
            return (new self(Profile::Extended, false))->modelXml($invoice, false);
        } catch (InvalidArgumentException $cii) {
            try {
                return (new self(Profile::XRechnung, false, Syntax::UblInvoice))->modelXml($invoice, false);
            } catch (InvalidArgumentException) {
                try {
                    return (new self(Profile::PeppolIt, false, Syntax::UblInvoice))->modelXml($invoice, false);
                } catch (InvalidArgumentException) {
                    return self::shown($invoice) ?? throw $cii;
                }
            }
        }
    }

    /**
     * The invoice to be shown where no syntax of the preview takes every value together - values for different
     * syntaxes, a value at a place, of a document type or of a profile the syntax has no field for, a value of the
     * wrong kind: in the syntax of the preview that leaves out the fewest values, without them (each by the path the
     * message of the writer names, at most OMISSIONS); null where a message names none. The reader of FatturaPA, whose
     * invoices are always shown so, reads no value of the wrong kind: unread() names it, the renderers show it under
     * "Further information".
     */
    private static function shown(Invoice $invoice): ?string
    {
        $shown = null;
        foreach ([[Profile::Extended, null], [Profile::XRechnung, Syntax::UblInvoice], [Profile::PeppolIt, Syntax::UblInvoice]] as [$profile, $syntax]) {
            $generator = new self($profile, false, $syntax);
            $copy = clone $invoice;
            for ($left = 0; $shown === null || $left < $shown[0]; $left++) {
                try {
                    $shown = [$left, $generator->modelXml($copy, false)];
                    break;
                } catch (InvalidArgumentException $e) {
                    if ($left === self::OMISSIONS || preg_match('/^[a-z]\w*(?:\.\w+)*(?=[ :(])/', $e->getMessage(), $path) !== 1 || ! self::omit($copy, explode('.', $path[0]))) {
                        break;
                    }
                }
            }
        }

        return $shown[1] ?? null;
    }

    /**
     * Leaves out the value at a path of the model ("lines.0.quantity") - a list by its items, an object as an empty one
     * where its property takes no null; false where the path names no value.
     *
     * @param list<string> $steps
     */
    private static function omit(Element $owner, array $steps): bool
    {
        $name = array_shift($steps);
        if ($name === null || ! array_key_exists($name, get_object_vars($owner))) {
            return false;
        }
        $value = $owner->$name;
        if (is_array($value)) {
            $index = array_shift($steps);
            if ($index === null) {
                $owner->$name = [];

                return $value !== [];
            }
            if (! ctype_digit($index) || ! isset($value[(int) $index])) {
                return false;
            }
            if ($steps === []) {
                unset($value[(int) $index]);
                $owner->$name = array_values($value);

                return true;
            }
            $item = $value[(int) $index];

            return $item instanceof Element && self::omit($item, $steps);
        }
        if ($steps !== []) {
            return $value instanceof Element && self::omit($value, $steps);
        }
        if ($value === null || ($value instanceof Element && $value->isEmpty())) {
            return false;
        }
        $type = (new ReflectionProperty($owner, $name))->getType();
        if ($type !== null && $type->allowsNull()) {
            $owner->$name = null;

            return true;
        }
        if ($value instanceof Element && $type instanceof ReflectionNamedType) {
            $owner->$name = new ($value::class)();

            return true;
        }

        return false;
    }

    /**
     * The invoice as XML (UTF-8). From the model the totals and the VAT breakdown are completed where they are not
     * given (Invoice::calculate()), and a message names the path of a value ("lines.2.unit").
     *
     * BT-24 is set from the profile unless the invoice gives it - an XRechnung may name an extension of XRechnung, no
     * other specification, an invoice of Peppol a specification of Peppol, one of Peppol in Italy an identifier of
     * AgID, one of CIUS-RO, NLCIUS or EXTENDED-CTC-FR the one of its profile only; an XRechnung in UBL that uses the
     * extension (sub lines, third party payments) names it, an invoice of Peppol in Italy that names none a seller in
     * Italy or one elsewhere by the seller's country (BT-40). The identifier of another profile (of a read invoice) is
     * replaced by the one of this, an identifier of AgID for every profile but Peppol in Italy.
     *
     * @param Invoice|array<string, mixed> $invoice the model, an array with its names or the fields by their ids
     * @throws InvalidArgumentException a field is unknown, not part of the profile or in the wrong place, occurs too
     *                                  often or has a value of the wrong kind
     * @throws InvalidInvoice the validator rejects the invoice (report())
     */
    public function xml(Invoice|array $invoice): string
    {
        if (is_array($invoice) && ! self::isFieldList($invoice)) {
            $invoice = Invoice::fromArray($invoice);
        }
        if (! $invoice instanceof Invoice) {
            $typeCode = self::given($invoice, 'BT-3');

            return $this->fieldsXml($invoice, $this->treeFor(is_scalar($typeCode) ? (string) $typeCode : null));
        }

        return $this->modelXml($invoice, true);
    }

    /**
     * Writes a read document - UBL or CII, any specification - as CII in this generator's profile: its content after
     * EN 16931 (Document::toArray()). What lies beyond EN 16931 (Document::unmapped()) is not carried over. The
     * specification identifier (BT-24) becomes the one of the profile - for XRechnung one that specifies it further
     * (XRechnung CVD) is kept.
     *
     * @internal the proof of writing by the ids of the fields against the model of KoSIT (GeneratorRoundTripTest)
     * @throws InvalidArgumentException the document holds a value CII or the profile has no place for
     * @throws InvalidInvoice the validator rejects the result (report())
     */
    public function xmlFromDocument(Document $document): string
    {
        if ($this->ubl) {
            throw new InvalidArgumentException('xmlFromDocument() writes CII - write the model of the invoice to write it as UBL.');
        }
        $fields = Fields::ofDocument($document);
        $identifier = $fields['BG-2']['BT-24'] ?? null;
        if ($this->profile !== Profile::XRechnung || ! is_string($identifier) || ! str_starts_with($identifier, $this->profile->identifier() . '#')) {
            unset($fields['BG-2']['BT-24']);
        }

        return $this->fieldsXml($fields, Tree::cii());
    }

    /**
     * The invoice as ZUGFeRD / Factur-X PDF (PDF/A-3): the XML embedded in the PDF given or, without one, in the
     * invoice rendered by PdfRenderer in the language given. The invoice may be given as its XML or as model (written
     * by xml() first). The PDF given has to meet PDF/A-3 itself - its fonts embedded, no JavaScript -, the rest PDF/A
     * asks of the file is done here (HybridPdf). The XML is checked as by xml() - one this generator has just returned
     * is not checked again. A ZUGFeRD / Factur-X PDF holds CII of ZUGFeRD / Factur-X or XRechnung: a generator of UBL,
     * of Peppol, of NLCIUS or of EXTENDED-CTC-FR writes none.
     *
     * @param string|Invoice $xml the XML of the invoice, or the invoice as model
     * @param string $language de, en, fr, nl, hr, ro or it - of the rendered invoice and of the document title where the
     *                         PDF has none
     * @throws InvalidInvoice the validator rejects the XML (report())
     * @throws InvalidPdf the PDF cannot be read, is encrypted or signed
     * @throws InvalidXml|UnsupportedDocument the XML cannot be read as an invoice
     * @throws InvalidArgumentException an unknown language, a value of the model that has no place, UBL, Peppol, NLCIUS,
     *                                  EXTENDED-CTC-FR
     */
    public function pdf(string|Invoice $xml, ?string $pdf = null, string $language = 'en'): string
    {
        if (! in_array($language, Labels::LANGUAGES, true)) {
            throw new InvalidArgumentException("Unsupported language \"$language\", use one of " . implode(', ', Labels::LANGUAGES) . '.');
        }
        if ($this->ubl) {
            throw new InvalidArgumentException('A ZUGFeRD / Factur-X PDF holds CII - this generator writes UBL.');
        }
        if (in_array($this->profile, [Profile::Peppol, Profile::NlCius, Profile::ExtendedCtcFr], true)) {
            throw new InvalidArgumentException("A ZUGFeRD / Factur-X PDF holds ZUGFeRD / Factur-X or XRechnung - {$this->profile->label()} is XML only.");
        }
        if ($xml instanceof Invoice) {
            $xml = $this->xml($xml);
        }
        if ($this->validate && $xml !== $this->checked) {
            $this->check($xml);
        }

        $document = Document::fromXml($xml);
        if ($document->syntax() !== Syntax::Cii) {
            throw new InvalidArgumentException('A ZUGFeRD / Factur-X PDF holds CII - the XML given is UBL.');
        }
        $type = CodeLists::name(CodeList::DocumentType, (string) $document->value('BT-3'), $language) ?? '';
        $title = trim($type . ' ' . $document->value('BT-1'));

        return $pdf === null
            // The rendered invoice maps every character to Unicode: PDF/A-3u.
            ? HybridPdf::create((new PdfRenderer($language))->renderDocument($document), $xml, $this->profile, $title, new DateTimeImmutable(), 'U')
            : HybridPdf::create($pdf, $xml, $this->profile, $title, new DateTimeImmutable());
    }

    /**
     * The invoice of the model as XML - with $identify, BT-24 as xml() describes it; without, the invoice keeps the
     * one it gives and gets none else (preview()).
     *
     * @throws InvalidArgumentException a value that has no place, with its path
     * @throws InvalidInvoice the validator rejects the invoice (report())
     */
    private function modelXml(Invoice $invoice, bool $identify): string
    {
        $specification = $invoice->specification;
        // an identifier of AgID stays for Peppol in Italy - the one of a seller in Italy or of one elsewhere -, for
        // every other profile it is the identifier of another profile
        if ($identify && is_string($specification) && ! ($this->profile === Profile::PeppolIt && Scenario::italian($specification))
            && (in_array($specification, array_map(static fn(Profile $profile): string => $profile->identifier(), Profile::cases()), true) || Scenario::italian($specification))) {
            $invoice = clone $invoice;
            $invoice->specification = null;
        }
        $tree = $this->treeFor(is_scalar($invoice->typeCode) ? (string) $invoice->typeCode : null);
        // the preview shows what the model holds: in the part of the newest release
        $part = $identify ? $this->part() : $this->tree;
        $writer = new FieldWriter($tree, $part, $this->profile->value, ! $identify, $this->facturXRelease);
        $fields = $writer->write($invoice);
        try {
            return $this->fieldsXml($fields, $tree, $identify, $part);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException($writer->explain($e->getMessage()), 0, $e);
        }
    }

    /**
     * The part of the tree the invoice is written in: in CII the part of the release of ZUGFeRD / Factur-X given, or
     * of the one that applies on the day, where the tree has one of an older release ("EXTENDED@1.09.2" until Factur-X
     * 1.10.0 applies) - the validator checks with that release. EXTENDED-CTC-FR has one part whatever the day and the
     * release (Tree::partOfTheDay()).
     */
    private function part(): string
    {
        return $this->ubl ? $this->tree : Tree::cii()->partOfTheDay($this->tree, $this->facturXRelease);
    }

    /**
     * The tree the invoice is written in: CII, or in UBL the CreditNote for a credit note (by its type code), the Invoice
     * for any other.
     */
    private function treeFor(?string $typeCode): Tree
    {
        if (! $this->ubl) {
            return Tree::cii();
        }

        return Tree::of(in_array(trim((string) $typeCode), Rules::CREDIT_NOTE_CODES, true) ? Syntax::UblCreditNote : Syntax::UblInvoice);
    }

    /**
     * The invoice given by the ids of the fields as XML of the tree - with $identify, BT-24 of the profile where the
     * fields give none (and BT-23 of Peppol).
     *
     * @param array<string, mixed> $fields
     * @param string|null $part the part of the tree, by default the one of the day (part())
     */
    private function fieldsXml(array $fields, Tree $tree, bool $identify = true, ?string $part = null): string
    {
        $part ??= $this->part();
        if ($identify) {
            $identifier = self::given($fields, 'BT-24');
            $country = self::given($fields, 'BT-40');
            $own = $this->profile === Profile::PeppolIt && is_string($country) && strtoupper(trim($country)) === 'IT' ? self::AGID_DOMESTIC : $this->profile->identifier();
            if ($identifier === null) {
                $fields['BT-24'] = $this->ubl && $this->profile === Profile::XRechnung && self::usesExtension($fields) ? self::XRECHNUNG_EXTENSION : $own;
            } elseif ($this->profile === Profile::PeppolIt
                ? ! is_string($identifier) || ! Scenario::italian($identifier)
                : in_array($this->profile, [Profile::XRechnung, Profile::Peppol, Profile::CiusRo, Profile::NlCius, Profile::ExtendedCtcFr], true) && (! is_string($identifier) || ($identifier !== $own && (in_array($this->profile, [Profile::CiusRo, Profile::NlCius, Profile::ExtendedCtcFr], true) || ! str_starts_with($identifier, $own . '#'))))) {
                // The rules of FeRD check the identifier of their profiles, those of XRechnung only warn (BR-DE-21);
                // those of CIUS-RO accept their own only (BR-RO-001), those of NLCIUS-CII apply to their own and the
                // one of the G-account extension only, whose fields the model does not have; the French reform tells
                // its profiles by their identifier, Peppol in Italy by AgID's. The identifier given is quoted whole:
                // where it differs, often only its version does, at its end.
                throw new InvalidArgumentException(match ($this->profile) {
                    Profile::XRechnung => "BT-24: an XRechnung names XRechnung ($own) or an extension of it, not ",
                    Profile::Peppol => "BT-24: a Peppol invoice names Peppol BIS Billing 3.0 ($own) or a specification of it, not ",
                    Profile::NlCius => "BT-24: an invoice of NLCIUS names NLCIUS ($own), not ",
                    Profile::ExtendedCtcFr => "BT-24: an invoice of EXTENDED-CTC-FR names EXTENDED-CTC-FR ($own), not ",
                    Profile::PeppolIt => "BT-24: an invoice of Peppol in Italy names an identifier of AgID ($own), not ",
                    default => "BT-24: an invoice of RO e-Factura names CIUS-RO ($own), not ",
                } . var_export(is_string($identifier) ? Rules::excerpt($identifier, 200) : $identifier, true) . " - leave it out and the generator writes the profile's own.");
            }
            if (in_array($this->profile, [Profile::Peppol, Profile::PeppolIt], true) && self::given($fields, 'BT-23') === null) {
                $fields['BT-23'] = self::PEPPOL_PROCESS;
            }
        }

        $document = (new TreeWriter($tree, $part, $this->profile->value, ! $identify, $this->facturXRelease))->write(Fields::nodes($tree, $fields));
        $xml = (string) $document->saveXML();

        if ($this->validate) {
            $identifier = self::given($fields, 'BT-24');
            $this->check($xml, $this->ubl && $this->profile === Profile::Peppol && is_string($identifier) && Scenario::italian($identifier));
        }

        return $xml;
    }

    /**
     * Checks the XML in the profile, with the French rules where the generator is given them. ZUGFeRD / Factur-X
     * EN 16931 is checked a second time, with the scenario EN16931 (CII) of the KoSIT validator: its XML names EN 16931
     * alone, and a recipient who checks the XML on its own gets that scenario - the CII schema D16B and the rules of CEN
     * as KoSIT ships them, which may refuse what the rules of FeRD accept. An invoice of Peppol in Italy - UBL with an
     * identifier of AgID - is checked as the validator checks it without a profile: with the rules of AgID's
     * validation, which its recipients apply (Profile::Peppol given would check with the rules of Peppol).
     *
     * @throws InvalidInvoice the validator rejects the XML (report())
     */
    private function check(string $xml, bool $italian = false): void
    {
        $validator = $this->validator;
        $report = $italian ? $validator->validate($xml) : $validator->validate($xml, $this->profile);
        if (! $report->isValid()) {
            throw new InvalidInvoice($report);
        }
        if ($this->profile === Profile::En16931) {
            $report = $validator->validate($xml, Profile::Core);
            if (! $report->isValid()) {
                throw new InvalidInvoice($report->withNote(self::AS_RECIPIENTS_CHECK));
            }
        }
        $this->checked = $xml;
    }

    /**
     * Whether the fields use the extension of XRechnung: the sub lines of a line or third party payments (UBL).
     *
     * @param array<mixed> $fields
     */
    private static function usesExtension(array $fields): bool
    {
        foreach ($fields as $key => $value) {
            if (is_string($key) && (str_starts_with($key, 'BG-DEX-') || str_starts_with($key, 'BT-DEX-'))) {
                return true;
            }
            if (is_array($value) && self::usesExtension($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an array gives the fields by the ids of the field list (BT-1, BG-4) - not by the names of the model.
     *
     * @param array<mixed> $invoice
     */
    private static function isFieldList(array $invoice): bool
    {
        if ($invoice === []) {
            return true;
        }
        foreach (array_keys($invoice) as $key) {
            if (is_string($key) && preg_match('/^(B[GT]|IT)-/', $key) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The value the fields give a field anywhere, in whatever group - null if they give it nowhere or give no value
     * (null, '', []).
     *
     * @param array<mixed> $fields
     */
    private static function given(array $fields, string $id): mixed
    {
        foreach ($fields as $key => $value) {
            if ($key === $id && $value !== null && $value !== '' && $value !== []) {
                return $value;
            }
            if (is_array($value) && ($found = self::given($value, $id)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
