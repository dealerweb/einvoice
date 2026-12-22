<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice;

/**
 * The rules an invoice is checked against: the profiles of ZUGFeRD / Factur-X (rules of FeRD, CII only), XRechnung
 * (rules of CEN and KoSIT), EN 16931 itself (rules of CEN), Peppol BIS Billing 3.0 (rules of CEN in the version of a
 * release of Peppol and the rules of Peppol of that release as this package implements them), CIUS-RO of RO
 * e-Factura (rules of the Romanian Ministry of Finance, UBL only), NLCIUS of the Netherlands (rules of the
 * Nederlandse Peppol Autoriteit of a release, with those of CEN in its version) and EXTENDED-CTC-FR of the French
 * e-invoicing reform (rules of FNFE-MPE, with the French rules BR-FR).
 */
enum Profile: string
{
    /** ZUGFeRD / Factur-X MINIMUM: header data only - a booking aid, not an invoice in the sense of EN 16931. */
    case Minimum = 'MINIMUM';

    /** ZUGFeRD / Factur-X BASIC WL: without invoice lines - a booking aid, not an invoice in the sense of EN 16931. */
    case BasicWl = 'BASIC WL';

    /** ZUGFeRD / Factur-X BASIC: a subset of EN 16931 with invoice lines. */
    case Basic = 'BASIC';

    /** ZUGFeRD / Factur-X EN 16931 (formerly COMFORT): EN 16931 in CII, checked with the rules of FeRD. */
    case En16931 = 'EN16931';

    /** ZUGFeRD / Factur-X EXTENDED: EN 16931 with the extensions of FeRD. */
    case Extended = 'EXTENDED';

    /** XRechnung 3.0, UBL or CII: the German specification (CIUS) of EN 16931 with its extension and CVD. */
    case XRechnung = 'XRECHNUNG';

    /** EN 16931 itself, UBL or CII: the rules of CEN only (KoSIT's scenario "EN16931"). */
    case Core = 'CORE';

    /**
     * Peppol BIS Billing 3.0, UBL or CII: the specification of OpenPeppol based on EN 16931, checked against the rules
     * of a release of it - those of EN 16931 in the version the release brings with it and the rules of Peppol, the
     * package's own implementation with the identifiers and verdicts of the official rules, which are not part of the
     * package. The release is the one in force on the day of the check, or the one the validator is given.
     */
    case Peppol = 'PEPPOL';

    /**
     * CIUS-RO, UBL: the national specification of RO e-Factura, the system of electronic invoices of Romania, checked as
     * the validator of the Romanian Ministry of Finance checks it - with the rules of CIUS-RO and of EN 16931 in the
     * version of the ministry, and the identifiers of seller and buyer by their check digits. The ministry publishes no
     * rules for CII.
     */
    case CiusRo = 'CIUS-RO';

    /**
     * NLCIUS, UBL (SI-UBL 2.0) or CII (NLCIUS-CII): the Dutch specification (CIUS) of EN 16931, checked against the
     * rules of the Nederlandse Peppol Autoriteit of a release - those of NLCIUS and those of EN 16931 in the version
     * the release brings with it. The release is the one in effect on the day of the check, or the one the validator
     * is given.
     */
    case NlCius = 'NLCIUS';

    /**
     * EXTENDED-CTC-FR, UBL or CII: the profile of the French e-invoicing reform (standard XP Z12-012 of AFNOR) - the
     * fields of Factur-X EXTENDED it keeps, with what Annex A of the standard adds, in CII and where the annex places
     * them in UBL -, checked against the rules of FNFE-MPE for the profile and the French rules BR-FR, in CII with the
     * schema of Factur-X EXTENDED.
     */
    case ExtendedCtcFr = 'EXTENDED-CTC-FR';

    /**
     * Peppol BIS Billing 3.0 in Italy, UBL: the specification of AgID, the Peppol authority of Italy - Peppol BIS
     * Billing 3.0 with the Italian CIUS and AgID's extension for FatturaPA (withholding tax, the document type of
     * FatturaPA, the tax regime of the seller, transport data and more) -, checked as AgID's validation checks it:
     * AgID's versions of the rules of EN 16931 and of Peppol, the Italian CIUS and the extension. Its identifier names
     * a seller in Italy (#conformant#, the extension applies) or one elsewhere (#compliant#).
     */
    case PeppolIt = 'PEPPOL-IT';

    /**
     * Readable name, e.g. "ZUGFeRD / Factur-X EXTENDED", "XRechnung", "EN 16931", "CIUS-RO (RO e-Factura)", "NLCIUS",
     * "EXTENDED-CTC-FR (French e-invoicing reform)", "Peppol BIS Billing 3.0 Italy (AgID)".
     */
    public function label(): string
    {
        return match ($this) {
            self::XRechnung => 'XRechnung',
            self::Core => 'EN 16931',
            self::Peppol => 'Peppol BIS Billing 3.0',
            self::CiusRo => 'CIUS-RO (RO e-Factura)',
            self::NlCius => 'NLCIUS',
            self::ExtendedCtcFr => 'EXTENDED-CTC-FR (French e-invoicing reform)',
            self::PeppolIt => 'Peppol BIS Billing 3.0 Italy (AgID)',
            self::En16931 => 'ZUGFeRD / Factur-X EN 16931',
            default => 'ZUGFeRD / Factur-X ' . $this->value,
        };
    }

    /**
     * The specification identifier (BT-24) a document of this profile carries - for XRechnung the one of version 3.0,
     * for CIUS-RO the one of version 1.0.1, the only one its rules (BR-RO-001) accept, for Peppol in Italy the one of a
     * seller outside Italy (the generator writes the one of a seller in Italy, "#conformant#", by the seller's
     * country, where the invoice names no identifier of AgID).
     */
    public function identifier(): string
    {
        return match ($this) {
            self::Minimum => 'urn:factur-x.eu:1p0:minimum',
            self::BasicWl => 'urn:factur-x.eu:1p0:basicwl',
            self::Basic => 'urn:cen.eu:en16931:2017#compliant#urn:factur-x.eu:1p0:basic',
            self::En16931, self::Core => 'urn:cen.eu:en16931:2017',
            self::Extended => 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended',
            self::XRechnung => 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0',
            self::Peppol => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0',
            self::CiusRo => 'urn:cen.eu:en16931:2017#compliant#urn:efactura.mfinante.ro:CIUS-RO:1.0.1',
            self::NlCius => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:nen.nl:nlcius:v1.0',
            self::ExtendedCtcFr => 'urn:cen.eu:en16931:2017#conformant#urn.cpro.gouv.fr:1p0:extended-ctc-fr',
            self::PeppolIt => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0#compliant#urn:www.agid.gov.it:trns:fattura:3',
        };
    }

    /**
     * A profile of ZUGFeRD / Factur-X: its documents are CII, its rules come from FeRD. EXTENDED-CTC-FR is not: its
     * rules come from FNFE-MPE, and it is UBL as well.
     */
    public function isFacturX(): bool
    {
        return ! in_array($this, [self::XRechnung, self::Core, self::Peppol, self::CiusRo, self::NlCius, self::ExtendedCtcFr, self::PeppolIt], true);
    }

    /**
     * Documents of this profile are invoices in the sense of EN 16931 - in Germany the requirement for an electronic
     * invoice (§ 14 UStG). MINIMUM and BASIC WL are not: they carry too little.
     */
    public function isEInvoice(): bool
    {
        return ! in_array($this, [self::Minimum, self::BasicWl], true);
    }
}
