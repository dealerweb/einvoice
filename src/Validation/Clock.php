<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation;

/**
 * The day of a check, in the time zone of PHP - it decides which release of Peppol BIS Billing 3.0, of the rules of
 * NLCIUS and of ZUGFeRD / Factur-X is in force (Scenario::releaseOn()), and in which release of ZUGFeRD / Factur-X
 * the generator writes. Tests fix the moment it is taken from, to check as on a day to come.
 *
 * @internal
 */
final class Clock
{
    /** The moment the day is taken from (Unix time), null for now. */
    private static ?int $moment = null;

    /**
     * The day of a check (YYYY-MM-DD) in the time zone of PHP.
     */
    public static function today(): string
    {
        return date('Y-m-d', self::$moment ?? time());
    }

    /**
     * Fixes the moment the day of a check is taken from (Unix time) - null: now again.
     */
    public static function fix(?int $moment): void
    {
        self::$moment = $moment;
    }
}
