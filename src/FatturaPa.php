<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice;

use DOMDocument;

/**
 * FatturaPA, the format of the Sistema di Interscambio (SdI) of the Agenzia delle Entrate: every invoice between
 * companies in Italy and to consumers goes through the SdI in it. It is no syntax of EN 16931. The package checks it
 * against the schema of the Agenzia delle Entrate - not with the checks of the SdI - and does not write it. Its
 * releases go by the version of the schema of the ordinary invoice, each with the day the SdI takes it from and the
 * schema of the simplified invoice that comes with it (resources/fatturapa/SOURCE.md).
 *
 * @internal used by the validator and the reading
 */
final class FatturaPa
{
    /** Namespace of the ordinary invoice: FPA12 to a public administration, FPR12 to others. */
    public const ORDINARY = 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2';

    /** Namespace of the simplified invoice (FSM10), for small amounts. */
    public const SIMPLIFIED = 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.0';

    /**
     * Release => the day the SdI takes it from, the schema of the ordinary invoice, the version and schema of the
     * simplified one.
     *
     * @var array<string, array{from: string, ordinary: string, simplified: array{string, string}}>
     */
    public const RELEASES = [
        '1.2.3' => ['from' => '2025-04-01', 'ordinary' => 'resources/fatturapa/1.2.3/Schema_VFPR12_v1.2.3.xsd', 'simplified' => ['1.0.2', 'resources/fatturapa/1.2.3/Schema_VFSM10v_1.0.2.xsd']],
        '1.2.4' => ['from' => '2027-01-11', 'ordinary' => 'resources/fatturapa/1.2.4/Schema_VFPR12_v1.2.4.xsd', 'simplified' => ['1.0.3', 'resources/fatturapa/1.2.4/Schema_VFSM10_v1.0.3.xsd']],
    ];

    /**
     * The schemas import the schema of XML signatures from the W3C: the copy of UBL 2.1 in the package instead, which
     * has no external DOCTYPE.
     */
    public const SIGNATURE_SCHEMA = [
        'http://www.w3.org/TR/2002/REC-xmldsig-core-20020212/xmldsig-core-schema.xsd' => 'resources/kosit-validator/resources/ubl/2.1/xsd/common/UBL-xmldsig-core-schema-2.1.xsd',
    ];

    /**
     * The kind of FatturaPA a document is - "ordinary" or "simplified" -, null for another document.
     */
    public static function kind(DOMDocument $document): ?string
    {
        $root = $document->documentElement;
        if ($root === null) {
            return null;
        }

        return match ($root->namespaceURI . '|' . $root->localName) {
            self::ORDINARY . '|FatturaElettronica' => 'ordinary',
            self::SIMPLIFIED . '|FatturaElettronicaSemplificata' => 'simplified',
            default => null,
        };
    }

    /**
     * The release the SdI takes on a day (YYYY-MM-DD): the newest one whose day has come - the first one before.
     */
    public static function releaseOn(string $day): string
    {
        $taken = (string) array_key_first(self::RELEASES);
        foreach (self::RELEASES as $release => $data) {
            if ($data['from'] <= $day) {
                $taken = $release;
            }
        }

        return $taken;
    }
}
