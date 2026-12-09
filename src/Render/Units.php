<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Render;

/**
 * How a unit is written after a number (resources/compiled/units.php): the form of the plural category of the number
 * by the rules of CLDR ("1 Stunde", "3 Stunden"; Croatian "21 sat", "3 sata", "5 sati"), in the grammatical case a
 * sentence needs ("innerhalb von 3 Monaten"). The category is that of the number as the rendering shows it, without
 * trailing zeros: "1.0" is shown as "1" and takes the form of one.
 *
 * @internal
 *
 * @phpstan-type Relation array{0: string, 1: int|null, 2: bool, 3: list<array{0: int, 1: int}>}
 * @phpstan-type DecimalParts array{negative: bool, integer: string, fraction: string}
 */
final class Units
{
    /** @var array{rules: array<string, array<string, list<list<Relation>>>>, units: array<string, array<string, array<string, string>>>}|null */
    private static ?array $data = null;

    /**
     * The form of a unit after a quantity in a language, in a grammatical case or without one; null where the package
     * has no forms of the unit. Where a unit has no form for the plural category of the number, the form of "other"
     * serves, and where it has none for the case, the form without case - as CLDR specifies.
     */
    public static function form(string $language, string $code, string $quantity, string $case = ''): ?string
    {
        $forms = self::data()['units'][strtoupper(trim($code))][$language] ?? null;
        if ($forms === null) {
            return null;
        }

        $category = self::category($language, $quantity);
        if (! isset($forms[$category])) {
            $category = 'other';
        }

        return ($case === '' ? null : ($forms["$case-$category"] ?? null)) ?? $forms[$category];
    }

    /**
     * The plural category of a decimal number in a language by the rules of CLDR: "one", "few", "other" ...
     */
    public static function category(string $language, string $quantity): string
    {
        $number = Decimal::parse($quantity);
        if ($number === null) {
            return 'other';
        }

        foreach (self::data()['rules'][$language] ?? [] as $category => $alternatives) {
            foreach ($alternatives as $relations) {
                foreach ($relations as $relation) {
                    if (! self::holds($relation, $number)) {
                        continue 2;
                    }
                }

                return $category;
            }
        }

        return 'other';
    }

    /**
     * @param Relation $relation
     * @param DecimalParts $number
     */
    private static function holds(array $relation, array $number): bool
    {
        [$operand, $modulus, $equals, $ranges] = $relation;
        $value = self::operand($operand, $modulus, $number);

        $within = false;
        foreach ($ranges as [$from, $to]) {
            if ($value !== null && $value >= $from && $value <= $to) {
                $within = true;
            }
        }

        return $within === $equals;
    }

    /**
     * An operand of the plural rules (Unicode TR 35, "Plural Operand Meanings") of the number as shown: n its absolute
     * value - null if it has a fraction, it then lies in no range of whole numbers -, i its integer digits, v and w the
     * number of its fraction digits, f and t its fraction digits as a number, e and c the exponent of a compact number
     * (none). Where a rule takes the remainder of a power of ten, only the last digits count.
     *
     * @param DecimalParts $number
     */
    private static function operand(string $operand, ?int $modulus, array $number): ?int
    {
        $digits = match ($operand) {
            'n' => $number['fraction'] === '' ? $number['integer'] : null,
            'i' => $number['integer'],
            'v', 'w' => (string) strlen($number['fraction']),
            'f', 't' => $number['fraction'],
            default => '',
        };
        if ($digits === null) {
            return null;
        }
        if ($modulus !== null) {
            $digits = substr($digits, -(strlen((string) $modulus) - 1));
        }
        $digits = ltrim($digits, '0');

        return strlen($digits) > 18 ? PHP_INT_MAX : (int) $digits;
    }

    /**
     * @return array{rules: array<string, array<string, list<list<Relation>>>>, units: array<string, array<string, array<string, string>>>}
     */
    private static function data(): array
    {
        return self::$data ??= require dirname(__DIR__, 2) . '/resources/compiled/units.php';
    }
}
