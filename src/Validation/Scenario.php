<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

use Dealerweb\EInvoice\Profile;
use Dealerweb\EInvoice\Specification;
use Dealerweb\EInvoice\Standard;
use Dealerweb\EInvoice\Syntax;
use DOMDocument;
use DOMElement;
use LogicException;

/**
 * What a document is checked against: the XML schema, the rule sets and the levels of their messages - one of the
 * scenarios of the KoSIT configuration, one of Peppol BIS Billing 3.0 with the rule sets of one of its releases, one of
 * RO e-Factura, one of NLCIUS with the rule sets of one of its releases or a ZUGFeRD / Factur-X profile with the schema
 * and rule set of one of its releases (resources/compiled/validation/scenarios.php), for an invoice of the French
 * e-invoicing reform with the French rules BR-FR added.
 *
 * @internal
 */
final readonly class Scenario
{
    /** The rules of Peppol BIS Billing 3.0, which come in releases, each mandatory from a day of its own. */
    public const PEPPOL = 'peppol';

    /** The rules of NLCIUS of the Nederlandse Peppol Autoriteit, which come in releases, each in effect from a day. */
    public const NETHERLANDS = 'netherlands';

    /**
     * The schemas and rules of ZUGFeRD / Factur-X of FeRD, which come in releases (named by their version of Factur-X),
     * each applying from a day of its own.
     */
    public const FERD = 'ferd';

    private const RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';

    private const RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';

    private const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    /**
     * @param string $schema path of the XML schema, relative to the package
     * @param list<string> $ruleSets the rule sets, in the order they are applied
     * @param array<string, string> $levels rule id => level that overrides the level of its messages
     * @param list<string> $notes what the caller should know about the choice
     * @param list<string> $findingsAreErrors rule sets each finding of which is an error, whatever its flag (RO
     *                                        e-Factura, whose validator rejects an invoice with any finding)
     * @param list<string> $onlyWithoutFindings rule sets applied only when the rule sets before them found nothing (the
     *                                          identifier check of RO e-Factura)
     * @param bool $utf8WithoutBom the file is read as UTF-8 text without a byte order mark, whatever its XML
     *                             declaration names (RO e-Factura)
     * @param list<string> $phSchematron rule sets applied as ph-schematron applies them in its pure mode (the validator
     *                                   of RO e-Factura), compiled so (each rule of a pattern checks its nodes, each
     *                                   context as it reads it): to the document without comments, which its parser
     *                                   leaves out, check by check - a check that cannot be evaluated is left out and
     *                                   the others go on, where Saxon stops the rule set
     * @param list<string> $reread rule sets applied to the file read again as the identifier check of RO e-Factura reads
     *                             it: without every XML declaration on one line, a declaration over two lines naming
     *                             the encoding
     * @param bool $colonInPiTargets the target of a processing instruction may have a colon: the validator of RO
     *                               e-Factura reads the file with the parser of Java alone, which allows it - Saxon,
     *                               which builds the tree of KoSIT's validator, refuses it, as namespaces forbid it
     */
    public function __construct(
        public string $name,
        public Profile $profile,
        public string $schema,
        public array $ruleSets,
        public array $levels = [],
        public array $notes = [],
        public array $findingsAreErrors = [],
        public array $onlyWithoutFindings = [],
        public bool $utf8WithoutBom = false,
        public array $phSchematron = [],
        public array $reread = [],
        public bool $colonInPiTargets = false,
    ) {}

    /**
     * The scenario of a document: for a given profile the one of that profile, otherwise the one its specification
     * identifier (BT-24) names - XRechnung by KoSIT's scenarios, which compare the identifier exactly, Peppol BIS
     * Billing 3.0 by its own for every identifier that begins with the one of Peppol (its rule PEPPOL-EN16931-R004
     * judges the rest: a version appended is an error, not a way past the rules of Peppol), ZUGFeRD / Factur-X by the
     * profile in the identifier, the plain EN 16931 identifier as EN 16931 (KoSIT's scenario) - but in the XML of a
     * ZUGFeRD / Factur-X PDF as the profile ZUGFeRD / Factur-X EN 16931, which has that identifier: Factur-X is the
     * PDF with its XML (BR-HYBRID-01 of the specification), an XML of its own that names EN 16931 is an invoice of
     * EN 16931. Other identifiers based on EN 16931 get EN 16931 itself, with a note - not one with whitespace around
     * it: the scenarios do not match it, and an identifier of XRechnung or Peppol it hides is not checked as EN 16931
     * alone. An invoice of the French e-invoicing reform - it names the profile EXTENDED-CTC-FR or gives its
     * processing in a note with the subject code BAR (BR-FR-20) - gets the French rules BR-FR of FNFE-MPE as well,
     * after those of its scenario, as the French validation applies them; the profile EXTENDED-CTC-FR itself is
     * checked with the rules of FNFE-MPE for it, in place of those of EN 16931 or Factur-X EXTENDED, and with the
     * French rules always - also where it is given and the document names another specification (with a note: the
     * rules of EXTENDED-CTC-FR check that the identifier is there, not which one it is). An invoice of RO
     * e-Factura in UBL - its identifier begins with the one of CIUS-RO, whose rule BR-RO-001 judges the rest - gets
     * the rules of the Romanian Ministry of Finance as its validator applies them (the profile CIUS-RO), the French
     * rules only with the option frenchRules: a note with the subject code BAR does not add them, the validator of the
     * ministry has none (a CII invoice of RO e-Factura gets EN 16931 with a note: the ministry publishes no rules for
     * CII). An invoice of NLCIUS gets the rules of the Nederlandse Peppol Autoriteit of a release, its identifier
     * read as they read it, with normalize-space() - whitespace around it does not matter: in UBL (SI-UBL 2.0) every
     * identifier that begins with the one of NLCIUS - its rules check no more of it -, with the rules of the G-account
     * extension where it begins with the identifier of that; in CII (NLCIUS-CII) the two identifiers only, the ones
     * its rules apply to. A note with the subject code BAR adds no French rules to it either - the rules of NLCIUS have
     * none -, only the option frenchRules does. An invoice of Peppol in Italy - its identifier begins with one of the
     * two of AgID, an extension of Peppol's - gets the rules AgID's validation applies, in UBL: its versions of the rules
     * of CEN and of OpenPeppol, the Italian CIUS and the extension for FatturaPA, whichever release of Peppol is in
     * force, and a note with the subject code BAR adds no French rules - AgID's validation has none; in CII those of
     * Peppol with a note, AgID publishes no rules for CII. With Profile::Peppol given it gets the rules of Peppol.
     *
     * @param string $identifier the specification identifier as the document writes it, whitespace included
     * @param bool $hybrid the XML comes from a ZUGFeRD / Factur-X PDF
     * @param bool $frenchRules the French rules BR-FR apply whatever the document declares (Validator's option)
     * @param array<string, string> $releases family of rules (PEPPOL, FERD, NETHERLANDS) => the release whose schemas
     *                                        and rule sets its scenarios apply (one of releases())
     *
     * @return self|string the scenario, or why there is none
     */
    public static function select(DOMDocument $document, Syntax $syntax, Specification $specification, ?Profile $profile, string $identifier, bool $hybrid, bool $frenchRules, array $releases): self|string
    {
        $french = $frenchRules || $profile === Profile::ExtendedCtcFr || self::isFrench($document, $syntax, $specification);
        $scenario = self::base($document, $syntax, $specification, $profile, $identifier, $hybrid, $french, $releases);
        if ($scenario instanceof self && ! $frenchRules && self::ignoresBar($scenario)) {
            return $scenario;
        }

        return $scenario instanceof self && $french ? $scenario->withFrance($syntax) : $scenario;
    }

    /**
     * The releases of a family of rules (PEPPOL, FERD, NETHERLANDS) the package has, oldest first: release => the day it
     * applies from (YYYY-MM-DD) - a release of Peppol BIS Billing 3.0 is mandatory from it, one of NLCIUS in effect.
     *
     * @return array<string, string>
     */
    public static function releases(string $family): array
    {
        $releases = match ($family) {
            self::PEPPOL => self::table()['peppol']['releases'],
            self::FERD => self::table()['ferd']['releases'],
            self::NETHERLANDS => self::table()['netherlands']['releases'],
            default => throw new LogicException("No rules in releases named $family."),
        };

        return array_map(static fn(array $release): string => $release['from'], $releases);
    }

    /**
     * The release of a family of rules in force on a day (YYYY-MM-DD): the newest one that applies from that day or
     * earlier - before the day of the first one, the first.
     */
    public static function releaseOn(string $family, string $day): string
    {
        $inForce = null;
        foreach (self::releases($family) as $release => $from) {
            if ($inForce === null || $from <= $day) {
                $inForce = (string) $release;
            }
        }

        return $inForce ?? throw new LogicException("No release of $family in scenarios.php.");
    }

    /**
     * The scenario of select() without the French rules - its note on another specification names them if they follow.
     *
     * @param array<string, string> $releases
     *
     * @return self|string
     */
    private static function base(DOMDocument $document, Syntax $syntax, Specification $specification, ?Profile $profile, string $identifier, bool $hybrid, bool $french, array $releases): self|string
    {
        if ($profile !== null) {
            return self::forProfile($document, $syntax, $specification, $profile, $releases);
        }
        // in CII whatever surrounds the identifier, as FeRD's rules, in UBL only without whitespace, as KoSIT compares
        if ($specification->profile === 'EXTENDED-CTC-FR' && ($syntax === Syntax::Cii || $identifier === $specification->identifier)) {
            return self::extendedCtcFr($syntax);
        }

        foreach (self::listed() as $scenario) {
            // in a ZUGFeRD / Factur-X PDF the plain EN 16931 identifier is the profile EN 16931 (FeRD's rules)
            if ($hybrid && $scenario['profile'] === Profile::Core->value && $syntax === Syntax::Cii) {
                continue;
            }
            if (self::matches($document, $scenario)) {
                $selected = self::fromTable($scenario, $releases);

                return $syntax === Syntax::Cii && $scenario['profile'] === Profile::Peppol->value && self::italian($identifier)
                    ? $selected->withNotes(['The Italian rules of AgID are for UBL only - checked with the rules of Peppol BIS Billing 3.0.'])
                    : $selected;
            }
        }

        if ($syntax === Syntax::Cii) {
            $ferd = self::ferdProfile($specification, $hybrid);
            if ($ferd !== null) {
                return self::ferd($ferd, $releases);
            }
        }

        if ($identifier === $specification->identifier && str_starts_with($identifier, Specification::EN16931)) {
            return self::core($syntax)->withNotes([self::partly($specification, 'EN 16931', $french)]);
        }

        if ($specification->identifier === '') {
            return 'The document has no specification identifier (BT-24) - no rules apply.';
        }
        // a long identifier is not repeated in full
        $shown = strlen($identifier) > 300 ? mb_strcut($identifier, 0, 300, 'UTF-8') . '...' : $identifier;

        return $identifier === $specification->identifier
            ? "No rules for the specification identifier \"$shown\" (BT-24)."
            : "No rules for the specification identifier \"$shown\" (BT-24) - it has whitespace around it, which the scenarios do not match.";
    }

    /**
     * @param array<string, string> $releases
     *
     * @return self|string
     */
    private static function forProfile(DOMDocument $document, Syntax $syntax, Specification $specification, Profile $profile, array $releases): self|string
    {
        if ($profile->isFacturX()) {
            return $syntax === Syntax::Cii ? self::ferd($profile, $releases) : "The profile {$profile->label()} needs a CII document, this one is UBL.";
        }
        if ($profile === Profile::Core) {
            return self::core($syntax);
        }
        if (in_array($profile, [Profile::CiusRo, Profile::PeppolIt], true) && $syntax === Syntax::Cii) {
            return "The profile {$profile->label()} needs a UBL document, this one is CII.";
        }
        if ($profile === Profile::ExtendedCtcFr) {
            // its rules check that the document has an identifier, not which one
            return $specification->profile === 'EXTENDED-CTC-FR'
                ? self::extendedCtcFr($syntax)
                : self::extendedCtcFr($syntax)->withNotes(['The specification identifier (BT-24) is not the one of EXTENDED-CTC-FR - checked with the rules of EXTENDED-CTC-FR as requested.']);
        }

        // XRechnung, Peppol, Peppol in Italy, CIUS-RO and NLCIUS: the scenario of the profile its identifier names,
        // else the one for the root element that the profile's own identifier selects (not that of an extension of
        // it) - for Peppol its own rules, AgID's are those of Peppol in Italy
        $first = null;
        foreach (self::listed() as $scenario) {
            if ($scenario['profile'] !== $profile->value || $scenario['root'] !== self::name($document->documentElement)) {
                continue;
            }
            if (self::matches($document, $scenario)) {
                return self::fromTable($scenario, $releases);
            }
            if (self::identifies($scenario, $profile->identifier())) {
                $first ??= $scenario;
            }
        }
        if ($first === null) {
            return "No {$profile->label()} rules for {$syntax->value}.";
        }
        if ($profile === Profile::NlCius && $syntax === Syntax::Cii) {
            // to another identifier, the rules of NLCIUS-CII apply only those of EN 16931 in them - Profile::Core
            // checks with these
            return 'The rules of NLCIUS check a CII document only if its specification identifier (BT-24) is the one of NLCIUS or of its extension G-account.';
        }
        $version = $profile === Profile::XRechnung ? 'XRechnung 3.0' : $profile->label();

        return self::fromTable($first, $releases)->withNotes([
            "The specification identifier (BT-24) is not the one of $version - checked with the rules of {$profile->label()} as requested.",
        ]);
    }

    /**
     * The KoSIT scenario "EN16931" of the syntax.
     */
    private static function core(Syntax $syntax): self
    {
        $root = match ($syntax) {
            Syntax::UblInvoice => '{urn:oasis:names:specification:ubl:schema:xsd:Invoice-2}Invoice',
            Syntax::UblCreditNote => '{urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2}CreditNote',
            Syntax::Cii => '{urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100}CrossIndustryInvoice',
        };
        foreach (self::table()['kosit'] as $scenario) {
            if ($scenario['profile'] === Profile::Core->value && $scenario['root'] === $root) {
                return self::fromTable($scenario);
            }
        }

        throw new LogicException("No EN 16931 scenario for {$syntax->value} in scenarios.php.");
    }

    /**
     * The ZUGFeRD / Factur-X profile named by the identifier - the plain EN 16931 identifier only in the XML of a PDF.
     */
    private static function ferdProfile(Specification $specification, bool $hybrid): ?Profile
    {
        if ($specification->standard === Standard::En16931) {
            return $hybrid ? Profile::En16931 : null;
        }
        if ($specification->standard !== Standard::FacturX) {
            return null;
        }

        $profile = Profile::tryFrom((string) $specification->profile);

        return $profile?->isFacturX() === true ? $profile : null;
    }

    /**
     * The scenario of a profile of ZUGFeRD / Factur-X: its schema and rule set in the release of FERD.
     *
     * @param array<string, string> $releases
     */
    private static function ferd(Profile $profile, array $releases): self
    {
        $release = $releases[self::FERD] ?? throw new LogicException("No release of ZUGFeRD / Factur-X for the profile {$profile->value}.");
        $ferd = self::table()['ferd']['releases'][$release]['profiles'][$profile->value]
            ?? throw new LogicException("No scenario of the profile {$profile->value} in release $release of ZUGFeRD / Factur-X in scenarios.php.");

        return new self("{$profile->label()} (Factur-X $release)", $profile, $ferd['schema'], $ferd['rules']);
    }

    /**
     * The profile EXTENDED-CTC-FR of the French e-invoicing reform: the XML schema of UBL 2.1, in CII that of ZUGFeRD /
     * Factur-X EXTENDED (FNFE-MPE names it for CII, EXTENDED-CTC-FR being a subset of it), and the rules of FNFE-MPE
     * for the profile in place of those of EN 16931 or Factur-X EXTENDED. The schema of EXTENDED is the one of the
     * release of Factur-X that the release of FNFE-MPE ships ("facturx" of the French rules in scenarios.php, Factur-X
     * 1.09.2) - whatever release of FeRD applies on the day or is asked for: the profile is the reform's, a newer
     * schema of FeRD is not its schema before FNFE-MPE names it (Factur-X 1.10.0 no longer requires the delivery of an
     * invoice and the settlement of a line, the schema FNFE-MPE ships does).
     */
    private static function extendedCtcFr(Syntax $syntax): self
    {
        $base = $syntax === Syntax::Cii ? self::ferd(Profile::Extended, [self::FERD => self::table()['france']['facturx']]) : self::core($syntax);
        $label = match ($syntax) {
            Syntax::UblInvoice => 'UBL Invoice',
            Syntax::UblCreditNote => 'UBL CreditNote',
            Syntax::Cii => 'CII',
        };

        return new self("EXTENDED-CTC-FR ($label)", Profile::ExtendedCtcFr, $base->schema, [self::table()['france']['extended'][$syntax === Syntax::Cii ? 'cii' : 'ubl']]);
    }

    /**
     * This scenario with the French rules BR-FR of the syntax after its own rules - the third step of the French
     * validation, after the schema and the rules of the profile (FNFE-MPE).
     */
    private function withFrance(Syntax $syntax): self
    {
        $france = self::table()['france'];

        return new self("{$this->name} + French rules BR-FR (FNFE-MPE {$france['version']})", $this->profile, $this->schema, [...$this->ruleSets, $france[$syntax === Syntax::Cii ? 'cii' : 'ubl']], $this->levels, $this->notes, $this->findingsAreErrors, $this->onlyWithoutFindings, $this->utf8WithoutBom, $this->phSchematron, $this->reread, $this->colonInPiTargets);
    }

    /**
     * This scenario with other notes.
     *
     * @param list<string> $notes
     */
    private function withNotes(array $notes): self
    {
        return new self($this->name, $this->profile, $this->schema, $this->ruleSets, $this->levels, $notes, $this->findingsAreErrors, $this->onlyWithoutFindings, $this->utf8WithoutBom, $this->phSchematron, $this->reread, $this->colonInPiTargets);
    }

    /**
     * Whether a note with the subject code BAR leaves out the French rules: in the scenarios of RO e-Factura and of
     * NLCIUS (their profiles) and of Peppol in Italy (AgID's rule sets) - the validator of the Romanian ministry, the
     * rules of the Nederlandse Peppol Autoriteit and AgID's validation have none -, the option frenchRules adds them.
     */
    private static function ignoresBar(self $scenario): bool
    {
        return in_array($scenario->profile, [Profile::CiusRo, Profile::NlCius], true)
            || in_array($scenario->ruleSets, array_column(self::table()['italy']['scenarios'], 'rules'), true);
    }

    /**
     * Whether the document is an invoice of the French e-invoicing reform: it names the profile EXTENDED-CTC-FR (BT-24)
     * or gives its processing in a note with the subject code BAR (BT-21, BR-FR-20). The note is found as the rules BR-FR
     * find it: in CII a note of the document with that subject code, in UBL "#BAR#" in the notes of the invoice joined
     * by "#".
     */
    private static function isFrench(DOMDocument $document, Syntax $syntax, Specification $specification): bool
    {
        $root = $document->documentElement;
        if ($specification->profile === 'EXTENDED-CTC-FR') {
            return true;
        }
        if ($root === null) {
            return false;
        }
        if ($syntax !== Syntax::Cii) {
            $notes = array_map(static fn(DOMElement $note): string => $note->textContent, self::children($root, self::CBC, 'Note'));

            return str_contains(implode('#', $notes), '#BAR#');
        }
        foreach (self::children($root, self::RSM, 'ExchangedDocument') as $exchanged) {
            foreach (self::children($exchanged, self::RAM, 'IncludedNote') as $note) {
                foreach (self::children($note, self::RAM, 'SubjectCode') as $code) {
                    if ($code->textContent === 'BAR') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @return list<DOMElement>
     */
    private static function children(DOMElement $element, string $namespace, string $name): array
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $namespace && $child->localName === $name) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * A scenario of the table - one of a family of rules in releases (Peppol, NLCIUS) with the rule sets of the release
     * for its set ("syntax") and the release ("{release}") or the version of the set ("{version}") in its name, one of
     * RO e-Factura with the way its validator applies the rule sets.
     *
     * @param array<string, mixed> $scenario
     * @param array<string, string> $releases family of rules => release
     */
    private static function fromTable(array $scenario, array $releases = []): self
    {
        if (! isset($scenario['family'])) {
            return new self($scenario['name'], Profile::from($scenario['profile']), $scenario['schema'], $scenario['rules'], $scenario['levels'], [], $scenario['findingsAreErrors'] ?? [], $scenario['onlyWithoutFindings'] ?? [], $scenario['utf8WithoutBom'] ?? false, $scenario['phSchematron'] ?? [], $scenario['reread'] ?? [], $scenario['colonInPiTargets'] ?? false);
        }
        $family = (string) $scenario['family'];
        $set = (string) $scenario['syntax'];
        $release = $releases[$family] ?? throw new LogicException("No release of $family for the scenario {$scenario['name']}.");
        $rules = match ($family) {
            self::PEPPOL => self::table()['peppol']['releases'][$release] ?? null,
            self::NETHERLANDS => self::table()['netherlands']['releases'][$release] ?? null,
            default => null,
        } ?? throw new LogicException("No release $release of $family in scenarios.php.");
        $ruleSets = match ($set) {
            'ubl' => $rules['ubl'],
            'cii' => $rules['cii'],
            'gaccount' => $rules['gaccount'] ?? null,
            default => null,
        } ?? throw new LogicException("No set $set in release $release of $family in scenarios.php.");
        $version = isset($rules['versions']) ? $rules['versions'][$set] ?? '' : '';

        return new self(strtr($scenario['name'], ['{release}' => $release, '{version}' => $version]), Profile::from($scenario['profile']), $scenario['schema'], $ruleSets, $scenario['levels']);
    }

    /**
     * Whether an identifier, as the document writes it, begins with one of the Italian identifiers of AgID - the
     * validator checks such an invoice in UBL with the rules of AgID (Generator::check() as well).
     */
    public static function italian(string $identifier): bool
    {
        foreach (self::table()['italy']['identifiers'] as $italian) {
            if (str_starts_with($identifier, $italian)) {
                return true;
            }
        }

        return false;
    }

    private static function partly(Specification $specification, string $checked, bool $french): string
    {
        $checked .= $french ? ' and the French rules BR-FR' : '';

        return "The document follows {$specification->name()} - checked against $checked, the additional rules of that specification are not included.";
    }

    /**
     * Whether a scenario selects a document that names this identifier as its comparison reads it - for a given
     * profile, the scenario its own identifier selects (not the one of an extension of it).
     *
     * @param array<string, mixed> $scenario
     */
    private static function identifies(array $scenario, string $identifier): bool
    {
        return in_array($scenario['compare'], ['prefix', 'normalized-prefix'], true) ? str_starts_with($identifier, (string) $scenario['identifier']) : $identifier === $scenario['identifier'];
    }

    /**
     * The match of KoSIT's scenarios, the same for those of Peppol, RO e-Factura and NLCIUS: the root element, the
     * element path below it and the identifier compared with the string value of an element or with one of its text
     * nodes - for Peppol and RO e-Factura with the beginning of the string value, which has no whitespace around it,
     * for NLCIUS as its rules read the identifier: with normalize-space() of the string value, in UBL its beginning,
     * in CII itself.
     *
     * @param array<string, mixed> $scenario
     */
    private static function matches(DOMDocument $document, array $scenario): bool
    {
        $root = $document->documentElement;
        if ($root === null || self::name($root) !== $scenario['root']) {
            return false;
        }
        $elements = [$root];
        foreach ($scenario['path'] as $step) {
            $next = [];
            foreach ($elements as $element) {
                foreach ($element->childNodes as $child) {
                    if ($child instanceof DOMElement && self::name($child) === $step) {
                        $next[] = $child;
                    }
                }
            }
            $elements = $next;
        }
        foreach ($elements as $element) {
            if ($scenario['compare'] === 'normalized-prefix' || $scenario['compare'] === 'normalized') {
                $value = self::normalizeSpace($element->textContent);
                if ($scenario['compare'] === 'normalized' ? $value === $scenario['identifier'] : str_starts_with($value, $scenario['identifier'])) {
                    return true;
                }
                continue;
            }
            if ($scenario['compare'] === 'prefix') {
                $value = $element->textContent;
                if ($value === trim($value) && str_starts_with($value, $scenario['identifier'])) {
                    return true;
                }
                continue;
            }
            if ($scenario['compare'] === 'string') {
                if ($element->textContent === $scenario['identifier']) {
                    return true;
                }
                continue;
            }
            foreach ($element->childNodes as $child) {
                if (($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) && $child->nodeValue === $scenario['identifier']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * normalize-space() of XPath: no whitespace (space, tab, CR, LF) at either end, one space for every run of it.
     */
    private static function normalizeSpace(string $value): string
    {
        return trim(preg_replace('/[ \t\r\n]+/', ' ', $value) ?? $value, ' ');
    }

    private static function name(?DOMElement $element): string
    {
        return $element === null ? '' : '{' . ($element->namespaceURI ?? '') . '}' . $element->localName;
    }

    /**
     * The scenarios selected by the specification identifier: KoSIT's in their order, then those of Peppol in Italy -
     * their identifiers begin with the one of Peppol -, of Peppol, of RO e-Factura and of NLCIUS.
     *
     * @return list<array<string, mixed>>
     */
    private static function listed(): array
    {
        return [...self::table()['kosit'], ...self::table()['italy']['scenarios'], ...self::table()['peppol']['scenarios'], ...self::table()['romania']['scenarios'], ...self::table()['netherlands']['scenarios']];
    }

    /**
     * @return array{kosit: list<array<string, mixed>>, peppol: array{releases: array<string, array{from: string, ubl: list<string>, cii: list<string>}>, scenarios: list<array<string, mixed>>}, italy: array{version: string, identifiers: list<string>, scenarios: list<array<string, mixed>>}, ferd: array{releases: array<string, array{from: string, zugferd: string, profiles: array<string, array{schema: string, rules: list<string>}>}>}, france: array{version: string, facturx: string, ubl: string, cii: string, extended: array{ubl: string, cii: string}}, romania: array{version: string, scenarios: list<array<string, mixed>>}, netherlands: array{releases: array<string, array{from: string, versions: array{ubl: string, gaccount: string, cii: string}, ubl: list<string>, gaccount: list<string>, cii: list<string>}>, scenarios: list<array<string, mixed>>}}
     */
    private static function table(): array
    {
        static $table = null;

        return $table ??= require dirname(__DIR__, 2) . '/resources/compiled/validation/scenarios.php';
    }
}
