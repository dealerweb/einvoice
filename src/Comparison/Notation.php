<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

use Dealerweb\EInvoice\Render\Decimal;

/**
 * The ways the pages of an invoice may write a value, as patterns that find it: an amount with the separators of any
 * country, a number or an account with or without signs between its parts. The days a text shows: DateNotation.
 *
 * For text that a text recognition read from a picture, a pattern takes as well the characters it mistakes for those of
 * the value (O for 0, l for 1) - never another digit, and no word: one digit at least has to be there.
 *
 * No pattern reads on without end from any place of the text: a text made for it would take hours.
 *
 * @internal
 */
final class Notation
{
    /** Characters a text recognition takes for one another. */
    private const ALIKE = [
        '0' => 'OQD', 'O' => '0QD', 'Q' => '0OD', 'D' => '0OQ', '1' => 'IL|!', 'I' => '1L|!', 'L' => '1I|!', '2' => 'Z', 'Z' => '2',
        '5' => 'S', 'S' => '5', '6' => 'G', 'G' => '6', '8' => 'B', 'B' => '8', '9' => 'G',
    ];

    /** The signs that stand between the thousands of an amount, besides a point, a comma and a space. */
    private const APOSTROPHES = "'`\x{B4}\x{2019}";

    /** An invoice number with fewer letters and digits than these is not to be told from other figures. */
    private const SHORT = 3;

    /** What may not stand around a figure, and what has to be in it, where letters count as digits. */
    private const NO_WORD_BEFORE = '(?<![\p{L}\p{N}])(?=[\p{L}\p{N}|!])(?=[^\d\s]{0,60}\d)';

    private const NO_WORD_AFTER = '(?![\p{L}\p{N}])';

    /**
     * A number such as that of the invoice: its letters and digits with any signs between its parts, with or without
     * zeros in front ("RE-2026/0815", "RE 2026 0815") - or in other parts ("RE20260815" for "RE 2026-0815"), where it is
     * not one of a row of figures such as a telephone number. Null for one too short to look for.
     *
     * @param bool $alone not where more of a number follows ("RE-2026-100-K1" for "RE-2026-100")
     */
    public static function number(string $number, bool $recognized = false, bool $alone = true): ?string
    {
        $rest = preg_replace('/^(?:0|[^\p{L}\p{N}])+/u', '', $number) ?? '';
        preg_match_all('/([^\p{L}\p{N}]*)([\p{L}\p{N}])/u', $rest, $characters, PREG_SET_ORDER);
        if (count($characters) < self::SHORT) {
            return null;
        }
        $sign = '[\p{Zs}.,\/\p{Pd}]';
        $parts = '';
        $others = '';
        foreach ($characters as $index => [, $between, $character]) {
            $character = self::character($character, $recognized);
            $parts .= ($index === 0 || $between === '' ? '' : '[^\p{L}\p{N}]{0,5}') . $character;
            $others .= ($index === 0 ? '' : $sign . '{0,2}') . $character;
        }
        // Not a part of a longer number, or of an amount: zeros in front as the number has them, or more of them.
        $zeros = preg_replace('/[^0]+/', '[^\p{L}\p{N}]{1,5}', substr($number, 0, strlen($number) - strlen($rest))) ?? '';
        $zeros = $zeros === '' ? '' : "$zeros|";
        $start = ctype_digit($characters[0][2]) ? "(?<!\d)(?<!\d[.,])(?:0{2,20}$sign{0,2}|{$zeros}0)?" : '(?<!\p{L})';
        $end = ctype_digit($characters[count($characters) - 1][2]) ? '(?!\d|[.,]\d)' : '(?!\p{L})';

        // "4711/11.12.2026" is the number and its date.
        $date = '\d{1,2}\.\d{1,2}\.\d{2}|\d{1,2}[\/\p{Pd}]\d{1,2}[\/\p{Pd}]20\d\d(?!\d)|20\d\d-\d\d-\d\d(?!\d)';
        $more = $alone ? "(?![\p{Pd}\/_](?!$date)\p{L}?\d)" : '';

        // In other parts it is no amount: two digits after a point or a comma at its end are cents.
        return self::pattern("$start(?:$parts|(?<!\d$sign)$others(?!$sign\d)(?<![.,]\d\d))$end$more", $recognized);
    }

    /**
     * An amount without its sign: "1234.56", "1.234,56", "1,234.56", "1 234,56", "1'234.56"; one without cents as well
     * as "1.200" and "1.200,-", one below 1 as ".80", one set wide as "1 . 1 9 0 , 0 0". Three digits after a separator are
     * thousands, not decimals. Null for zero and for what is no amount.
     *
     * @param bool $alone not where the figure before it may be its thousands ("1 234,56" for "234.56"), nor a percentage
     */
    public static function amount(string $amount, bool $recognized = false, bool $alone = true): ?string
    {
        $number = Decimal::parse($amount);
        if ($number === null || ($number['integer'] === '0' && $number['fraction'] === '')) {
            return null;
        }
        $digits = static fn(string $digits): string => self::digits($digits, $recognized);
        $apostrophes = self::APOSTROPHES;
        $blank = $recognized ? '\p{Zs}?' : '';
        $groups = array_reverse(array_map(strrev(...), str_split(strrev($number['integer']), 3)));
        // The first separator between the groups: the one before the decimals is another.
        $integer = $digits($groups[0]);
        foreach (array_slice($groups, 1) as $index => $group) {
            $integer .= ($index === 0 ? "([.,$apostrophes\p{Zs}])?" : "[.,$apostrophes\p{Zs}]?") . $blank . $digits($group);
        }
        $point = (count($groups) === 1 ? '' : '(?!\1)') . "[.,]$blank";
        $zero = self::character('0', $recognized);
        $fraction = match (strlen($number['fraction'])) {
            0 => "(?:$point(?:$zero{1,2}|$zero{4}|\p{Pd}{1,2}))?",
            1 => $point . $digits($number['fraction']) . "(?:$zero|$zero{3})?",
            default => $point . $digits($number['fraction']) . "(?:$zero{2})?",
        };

        $figure = $integer . $fraction;
        if ($number['integer'] === '0') {
            // ".80" - but neither "Nr.8" nor "12 ,80"
            $figure = "(?:$figure|(?<![\p{L}\p{N}])(?<!\d\p{Zs})[.,]" . $digits(str_pad($number['fraction'], 2, '0')) . ')';
        }
        $all = $number['integer'] . substr($number['fraction'] . '00', 0, max(2, strlen($number['fraction'])));
        if (strlen($all) > 3) {
            $point = strlen($number['integer']);
            $wide = '';
            foreach (str_split($all) as $index => $digit) {
                $mark = $index === $point ? '\s[.,]\s' : ($index > 0 && ($point - $index) % 3 === 0 && $index < $point ? "\s(?:[.,$apostrophes]\s)?" : '\s');
                $wide .= ($index === 0 ? '' : $mark) . $digits($digit);
            }
            $figure = "(?:$figure|$wide)";
        }
        $thousands = '';
        foreach ($alone && strlen($number['integer']) % 3 === 0 ? ['\d', '\d\d', '\d\d\d'] : [] as $figures) {
            $thousands .= "(?<!(?<![\d.,])$figures\p{Zs})";
        }

        // Not a part of a larger number.
        $percent = $alone ? '|\p{Zs}?%|\t%(?=\t|\n|$)' : '';

        return self::pattern("(?<!\d)(?<!\d[.,$apostrophes])$thousands$figure(?!\d|[.,]\d$percent)", $recognized);
    }

    /**
     * A VAT rate with its sign: "19 %", "19%", "19,00 %", "5.5 %". Null for what is no number.
     *
     * @param bool $included with a word before it that says the VAT is included: "inkl. 19 %"
     */
    public static function rate(string $rate, bool $included = false): ?string
    {
        $number = Decimal::parse($rate);
        if ($number === null) {
            return null;
        }
        $fraction = $number['fraction'] === '' ? '(?:[.,]0{1,4})?' : '[.,]' . $number['fraction'] . '0{0,4}';
        $word = $included ? '(?:inkl|incl|enth|darin|dont)[^\n%]{0,30}' : '';

        return "/$word(?<!\d)(?<!\d[.,]){$number['integer']}$fraction\s?%/iu";
    }

    /**
     * An IBAN, in groups or not.
     */
    public static function iban(string $iban, bool $recognized = false): string
    {
        return '/' . implode('[^\p{L}\p{N}]{0,3}', array_map(static fn(string $character): string => self::character($character, $recognized), str_split($iban))) . '/iu';
    }

    /**
     * A pattern for a figure - in recognized text one with a digit that is no part of a word.
     */
    public static function pattern(string $figure, bool $recognized): string
    {
        return '/' . ($recognized ? self::NO_WORD_BEFORE . $figure . self::NO_WORD_AFTER : $figure) . '/iu';
    }

    /**
     * Digits, in recognized text each with the letters it is mistaken for.
     */
    public static function digits(string $digits, bool $recognized): string
    {
        return implode('', array_map(static fn(string $digit): string => self::character($digit, $recognized), str_split($digits)));
    }

    /**
     * A letter or digit, in recognized text with those it is mistaken for.
     */
    private static function character(string $character, bool $recognized): string
    {
        $alike = $recognized ? self::ALIKE[mb_strtoupper($character, 'UTF-8')] ?? '' : '';

        return $alike === '' ? preg_quote($character, '/') : "[$character$alike]";
    }
}
