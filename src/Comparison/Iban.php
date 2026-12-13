<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

/**
 * International bank account numbers (ISO 13616): told from any other number by the length and the kind of characters
 * their country gives them and by their check digits.
 *
 * @internal
 */
final class Iban
{
    /** The length of the numbers of the countries that have them: those of Europe, then the others. */
    private const LENGTHS = [
        'AD' => 24, 'AL' => 28, 'AT' => 20, 'BA' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24, 'DE' => 22,
        'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FR' => 27, 'GB' => 22, 'GI' => 23, 'GR' => 27, 'HR' => 21, 'HU' => 28,
        'IE' => 22, 'IS' => 26, 'IT' => 27, 'LI' => 21, 'LT' => 20, 'LU' => 20, 'LV' => 21, 'MC' => 27, 'MD' => 24, 'ME' => 22,
        'MK' => 19, 'MT' => 31, 'NL' => 18, 'NO' => 15, 'PL' => 28, 'PT' => 25, 'RO' => 24, 'RS' => 22, 'SE' => 24, 'SI' => 19,
        'SK' => 24, 'SM' => 27, 'TR' => 26, 'UA' => 29, 'VA' => 22, 'XK' => 20,
        'AE' => 23, 'AZ' => 28, 'BH' => 22, 'BI' => 27, 'BR' => 29, 'BY' => 28, 'CR' => 22, 'DJ' => 27, 'DO' => 28, 'EG' => 29,
        'FK' => 18, 'FO' => 18, 'GE' => 22, 'GL' => 18, 'GT' => 28, 'IL' => 23, 'IQ' => 23, 'JO' => 30, 'KW' => 30, 'KZ' => 20,
        'LB' => 28, 'LC' => 32, 'LY' => 25, 'MN' => 20, 'MR' => 27, 'MU' => 30, 'NI' => 28, 'OM' => 23, 'PK' => 24, 'PS' => 29,
        'QA' => 29, 'RU' => 33, 'SA' => 24, 'SC' => 31, 'SD' => 18, 'SO' => 23, 'ST' => 25, 'SV' => 28, 'TL' => 23, 'TN' => 24,
        'VG' => 24, 'YE' => 30,
    ];

    /** More numbers than these are not looked for in a text. */
    private const MOST = 100;

    /** The countries whose numbers have no letters but their own code. */
    private const DIGITS_ONLY = [
        'AT', 'BA', 'BE', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'HR', 'HU', 'IS', 'LT', 'ME', 'NO', 'PL', 'PT', 'RS', 'SE', 'SI',
        'SK', 'XK',
    ];

    /**
     * An account number without spaces in capital letters, null where it is no IBAN. The check digits tell that also of
     * one of a country that is not listed here.
     */
    public static function of(?string $account): ?string
    {
        $iban = strtoupper(preg_replace('/[\s\p{Zs}]+/u', '', $account ?? '') ?? '');

        return self::isIban($iban) ? $iban : null;
    }

    /**
     * The IBANs a text holds.
     *
     * @return list<string>
     */
    public static function in(string $text): array
    {
        $pattern = '/(?<![\p{L}\p{N}])(?:' . implode('|', array_keys(self::LENGTHS)) . ')(?:[\p{Zs}.\p{Pd}]{0,2}[A-Z0-9]){13,31}/u';
        $found = [];
        $place = 0;
        while (count($found) < self::MOST && preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE, $place) === 1) {
            // On from the next place: another number may follow in what this one took with it.
            $place = $match[0][1] + 2;
            $iban = preg_replace('/[^A-Z0-9]+/', '', $match[0][0]) ?? '';
            // What follows in the line may read on: the length of the country says where the number ends.
            $iban = substr($iban, 0, self::LENGTHS[substr($iban, 0, 2)] ?? 0);
            if (self::isIban($iban)) {
                $found[$iban] = $iban;
            }
        }

        return array_values($found);
    }

    /**
     * Whether a text is an IBAN: its length, its characters, and its check digits (02 to 98) - the number with its
     * first four characters moved to the end, its letters as 10 to 35, leaves 1 when divided by 97.
     */
    private static function isIban(string $iban): bool
    {
        $country = substr($iban, 0, 2);
        $characters = in_array($country, self::DIGITS_ONLY, true) ? '\d' : '[A-Z0-9]';
        $length = strlen($iban);
        if ($length !== (self::LENGTHS[$country] ?? $length) || $length < 15 || $length > 34 || preg_match("/^[A-Z]{2}(?!00|01|99)\d{2}$characters+$/D", $iban) !== 1) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $character) {
            $rest = (int) ($rest . (ctype_digit($character) ? $character : ord($character) - 55)) % 97;
        }

        return $rest === 1;
    }
}
