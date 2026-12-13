<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

/**
 * The days a text shows. Invoices write a day in more ways than any list has: in figures or with the name of its month, in
 * any order, divided by the end of a line or the cells of a table. So a day is missing only where nothing is there that
 * could be it.
 *
 * What stands in one line as a date is read first. Only what is left then may be a date in parts - parts of two dates side
 * by side are none.
 *
 * @internal
 */
final class DateNotation
{
    /**
     * The names of the months in the languages of the package, Italian, Spanish, Portuguese and those of Scandinavia.
     * Their beginnings of three letters or more count as well, and the names without their accents.
     */
    private const MONTHS = [
        1 => 'januar january janvier januari ianuarie gennaio enero janeiro siječanj siječnja jänner jaenner',
        2 => 'februar february février februari februarie febbraio febrero fevereiro veljača veljače feber',
        3 => 'märz maerz mrz march mars maart mrt martie marzo março marts ožujak ožujka',
        4 => 'april avril aprilie aprile abril travanj travnja',
        5 => 'mai may mei maggio mayo maio maj svibanj svibnja',
        6 => 'juni june juin iunie giugno junio junho lipanj lipnja',
        7 => 'juli july juillet iulie luglio julio julho srpanj srpnja',
        8 => 'august août aout augustus agosto augusti kolovoz kolovoza',
        9 => 'september septembre septembrie settembre septiembre setembro rujan rujna',
        10 => 'oktober october octobre octombrie ottobre octubre outubro listopad listopada',
        11 => 'november novembre noiembrie noviembre novembro studeni studenoga studenog',
        12 => 'dezember december décembre decembrie dicembre diciembre dezembro desember prosinac prosinca',
    ];

    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

    /** Croatian names that stand for another month in Polish or Czech (lipiec, srpen, listopad). */
    private const AMBIGUOUS = '/^(?:lip|srp|lis)/';

    /** What may stand right after the figure of a day: "1er", "11th", "1°", "11-te". */
    private const ORDINAL = '(?:\p{Pd}?(?:er|re|e|ème|eme|ste|de|st|nd|rd|th|ten|te|ter|go|[°ºª])(?!\p{L}))?';

    /** What may stand between a day, the name of a month and a year in one line. */
    private const GAP = '[\p{Zs}.,\/\p{Pd}]{0,3}';

    private const OF = "(?:(?:de|del|des|den|of|the|do)\p{Zs}|d['\x{2019}]\p{Zs}?)?";

    /** The words before a day whose month stands in the next line. */
    private const ON = '(?:vom|den|dem|am|der|dated|on|of|le|du|el|del|il|op|van|din|dana|dne|de|,)';

    /** What names a date right before it: "Rechnungsdatum", "Fakturadato:", "Date of invoice:", "Fecha de factura:". */
    private const DATED = '(?:datum|fakturadato|(?<!\p{L})(?:date|data|dato|fecha))(?:(?:\p{Zs}(?:of|de|del|della|da|van)\p{Zs}|\p{Zs}d[\'\x{2019}])[\p{L}\p{Zs}]{2,25}:|\p{Zs}?:)?\p{Zs}?';

    private const SIGNS = ['\.', '\/', '\p{Pd}'];

    /** How far the day, the month and the year may stand apart to be a date in an unknown notation, in characters. */
    private const APART = 12;

    /** @var array<string, list<int>> the months by their names and the beginnings of these */
    private static array $names = [];

    /** The text without the dates that can be read in it, and these, one in each line. */
    private ?string $rest = null;

    private string $read = '';

    public function __construct(private readonly string $text) {}

    /**
     * Whether the text shows a day (YYYY-MM-DD): "11.12.2026", "11.12.26", "11/12/2026", "12/11/2026" (month first),
     * "2026-12-11", "20261211", "11. Dezember 2026", "11-Dec-2026", "December 11, 2026", "1er décembre 2026",
     * "2026. december 11.", "11.XII.2026" - in one line, or going on in the next one.
     *
     * @param bool $recognized also with the characters a text recognition mistakes for those of the date
     */
    public function shows(string $date, bool $recognized = false): bool
    {
        $parts = self::parts($date);
        if ($parts === null) {
            return false;
        }
        [$year, $month, $day] = $parts;
        $digits = static fn(string $digits): string => Notation::digits($digits, $recognized);
        $figure = static fn(string $part): string => ($part[0] === '0' ? $digits('0') . '?' : '') . $digits(ltrim($part, '0'));
        [$d, $m, $y] = [$figure($day), $figure($month), $digits($year)];
        // Two digits are no year in an amount ("5 Set 26,50").
        $two = $digits(substr($year, 2)) . '(?![.,]\d)';
        $short = "(?:$y|'?$two)";
        // Nor where the year follows a day ("2 February 27, 2026", "2026, January 5th, 2027").
        $alone = '(?!' . self::ORDINAL . ',?\p{Zs}?(?:19|20)\d\d(?!\d|[.,]\d))';
        $name = self::name((int) $month, $recognized);
        $roman = self::ROMAN[(int) $month] ?? '(?!)';
        [$ordinal, $gap, $of] = [self::ORDINAL, self::GAP, self::OF];

        $forms = [
            "$d\p{Zs}{1,2}$m\p{Zs}{1,2}$y(?!,\d)",
            // "11/12-2026", "11/12 2026" in Scandinavia
            "(?<!\d\/)$d\/$m\p{Zs}?(?:\p{Pd}\p{Zs}?$short|\p{Zs}$y(?!\p{Pd}\d))",
            $y . $digits($month . $day),
            $digits($day . $month) . $y,
            "$d$ordinal$gap$of$name$gap$of(?:$y|'?$two$alone)",
            "$name$gap(?:the\p{Zs})?$d$ordinal(?:$gap$y|,\p{Zs}$short)",
            // Not the year of one date and the day of the next one ("December 5, 2026 - January 5, 2027").
            "$y(?:[\p{Zs}.,\/]{0,3}|\p{Pd})$name$gap$d$alone",
        ];
        $line = '\p{Zs}?\n';
        $before = '(?:de|del|des|of)';
        $next = [
            // "vom 11." and "Dezember 2026" in the next line, "Datum: 11." likewise - but not "Seite: 2" and "Dezember 2026"
            '(?:(?<![\p{L}\p{N}])' . self::ON . '\p{Zs}|' . self::DATED . ")$d\.?$ordinal$line$of$name$gap$of$y",
            // "11 de" and "diciembre de 2026", "11" and "de diciembre de 2026"
            "$d\.?$ordinal(?:\p{Zs}$before$line|$line$before\p{Zs})$name$gap$of$y",
            // "11. Dezember" and "2026", "11 de diciembre de" and "2026"
            "$d$ordinal$gap$of$name$gap(?:$before)?$line$of$y",
            // "December 11," and "2026", "December" and "11, 2026"
            "$name$gap$d$ordinal,$line$y",
            "$name$line$d$ordinal,\p{Zs}$y",
            // "1", "er" above it, and "décembre 2026"
            "$d\n(?:er|re|e|st|nd|rd|th|o|[°ºª])\n$of$name$gap$of$y",
        ];
        foreach (self::SIGNS as $sign) {
            $between = "\p{Zs}?$sign\p{Zs}?";
            [$start, $end] = ["(?<!\d$sign)", "(?!$sign\d)"];
            $forms[] = "$start$d$between$m$between$short$end";
            $forms[] = "$start$y$between$m$between$d$end";
            $forms[] = "$start$d$between$roman$between$short$end";
            // "1 1 . 1 2 . 2 0 2 6": letters set wide
            $forms[] = self::apart($digits, $day) . "\p{Zs}$sign\p{Zs}" . self::apart($digits, $month) . "\p{Zs}$sign\p{Zs}" . self::apart($digits, $year);
            $next[] = "$start$d$sign(?:$line$m$sign|$m$sign$line)$y$end";
            $next[] = "$start$y$sign(?:$line$m$sign|$m$sign$line)$d$end";
            if ($sign !== '\.') {
                $forms[] = "$start$m$between$d$between$short$end";
                $next[] = "$start$m$sign(?:$line$d$sign|$d$sign$line)$y$end";
            }
        }
        $forms[] = '(?<!\d[\/\p{Pd}])' . $digits(substr($year, 2)) . '\p{Pd}' . $digits($month) . '\p{Pd}' . $digits($day) . '(?!\p{Pd}\d)';

        return preg_match(Notation::pattern('(?<!\d)(?:' . implode('|', $forms) . ')(?!\d)', $recognized), $this->text) === 1
            || preg_match('/(?<!\d)(?:' . implode('|', $next) . ')(?!\d)/iu', $this->rest()) === 1;
    }

    /**
     * Whether the text shows something that could be a day, though not in a known notation: its day, its month and its year
     * close together, in any order, or its day and its year with a word beside them that may be the month in another language
     * ("11 grudnia 2026"), or its figures in one ("111226"). Dates that can be read are other ones.
     */
    public function resembles(string $date): bool
    {
        $parts = self::parts($date);
        if ($parts === null) {
            return false;
        }
        [$year, $month, $day] = [$parts[0], '0?' . ltrim($parts[1], '0'), '0?' . ltrim($parts[2], '0')];
        $short = substr($year, 2);
        $rest = $this->rest();

        // It was read as a date, but stands in doubt ("2 February 27, 2026").
        $name = self::name((int) $parts[1], false);
        $sign = '[\p{Zs}.,\/\p{Pd}]{1,3}';
        $read = [
            "$day$sign$month$sign(?:$year|$short)",
            // The month first only with one sign: "12/11-2026" is a day in November.
            "$month(?<sign>\p{Zs}?[\/\p{Pd}]\p{Zs}?)$day\k<sign>(?:$year|$short)",
            "$year$sign$month$sign$day",
            "$short\p{Pd}$month\p{Pd}$day",
            "{$day}[^\d\n]*{$name}[^\d\n]*(?:$year|$short)",
            "{$name}[^\d\n]*{$day}[^\d\n]*$year",
        ];
        $gap = '(?:[\p{Zs}.,\/]{0,3}|\p{Pd})';
        [$ordinal, $of] = [self::ORDINAL, self::OF];
        $doubtful = "/(?<!\d)(?:$year$gap$name$gap$day|$day$ordinal$gap$of$name$gap$of'?$short(?![.,]\d))(?!\d)/iu";
        if (preg_match('/^(?:' . implode('|', $read) . ')$/imu', $this->read) !== 0 || preg_match($doubtful, $this->text) !== 0) {
            return true;
        }

        // An accent may stand beside its letter.
        $word = '[\p{L}\p{Sk}]{3,20}';
        $gap = '[\p{Zs}.\p{Pd}]{0,3}';
        $forms = [
            "$day$ordinal$gap$of$word$gap\n?$of$year",
            "$word\p{Zs}$day,\p{Zs}$year",
            // "2026 m. gruodžio 11 d.", "2026. gada 11. decembris" - but not "2026 bis 11.12."
            "$year\.?\p{Zs}(?:\p{L}{1,4}\.?\p{Zs})?$word\.?\p{Zs}$day(?=\.(?!\d)|\p{Zs}d\b)",
            $parts[2] . $parts[1] . $short,
            $short . $parts[1] . $parts[2],
            "$day\t$month\t$short",
            // "11.12/26", "11.12." and "26" in the next line
            "$day\s?[.\/\p{Pd}]\s?$month\s?[.\/\p{Pd}]\s?$short(?![.,]\d)",
            // One digit in each cell of a form.
            self::apart(strval(...), $parts[2] . $parts[1]) . '\s(?:' . self::apart(strval(...), $year) . '|' . self::apart(strval(...), $short) . ')',
        ];
        if (preg_match('/(?<!\d)(?:' . implode('|', $forms) . ')(?!\d)/iu', self::withoutOthers((int) $parts[1], $rest)) !== 0) {
            return true;
        }

        $figures = ['d' => "(?<!\d)$day(?!\d)", 'm' => "(?:(?<!\d)$month(?!\d)|(?<!\p{L})$name)", 'y' => "(?<!\d)$year(?!\d|[.,]\d\d(?![\d:]))"];
        $orders = [];
        foreach (['dmy', 'dym', 'mdy', 'myd', 'ydm', 'ymd'] as $order) {
            $orders[] = implode('(?:.{1,' . self::APART . '}?|[.,\/\p{Pd}]?\s{1,3}(?:(?:de|del|of)\s)?|\s(?:de|del|of)\s{1,2})', array_map(static fn(string $part): string => $figures[$part], str_split($order)));
        }

        return preg_match('/' . implode('|', $orders) . '/iu', $rest) !== 0;
    }

    /**
     * The text without the dates that stand in one line - those with the name of a month that stands for another one in the
     * next language aside.
     */
    private function rest(): string
    {
        if ($this->rest !== null) {
            return $this->rest;
        }
        [$ordinal, $gap, $of] = [self::ORDINAL, self::GAP, self::OF];
        $dates = ['(?<!\d\/)\d{1,2}\/\d{1,2}\p{Zs}?(?:\p{Pd}\p{Zs}?(?:\d{4}|\d{2})|\p{Zs}\d{4})'];
        foreach (self::SIGNS as $sign) {
            $between = "\p{Zs}?$sign\p{Zs}?";
            $dates[] = "(?<!\d$sign)(?:\d{1,2}$between\d{1,2}$between(?:\d{4}|\d{2})|\d{4}$between\d{1,2}$between\d{1,2})(?!$sign\d)";
        }
        $take = function (array $match): string {
            $this->read .= $match[0] . "\n";

            return '#';
        };
        $text = preg_replace_callback('/(?<!\d)(?:' . implode('|', $dates) . ')(?!\d)/u', $take, $this->text) ?? $this->text;
        $isKnown = static fn(string $word): bool => isset(self::names()[$word]) && preg_match(self::AMBIGUOUS, $word) !== 1;
        $without = static fn(array $match): string => $isKnown(mb_strtolower($match[1], 'UTF-8')) ? $take($match) : $match[0];
        // Two digits are no year where one follows: "Page 1 December 11," and "2026" in the next line.
        $two = '\d{2}(?![.,]\d|,?\s{1,2}(?:19|20)\d\d(?!\d|[.,]\d))';
        $text = preg_replace_callback("/(?<!\d)\d{1,2}$ordinal$gap$of(\p{L}{3,12})(?!\p{L})$gap$of(?:\d{4}|$two)(?!\d)/iu", $without, $text) ?? $text;

        return $this->rest = preg_replace_callback("/(?<!\p{L})(\p{L}{3,12})(?!\p{L})$gap(?:the\p{Zs})?\d{1,2}$ordinal$gap\d{4}(?!\d)/iu", $without, $text) ?? $text;
    }

    /**
     * A text without the names of other months: none of them is this one in another language.
     */
    private static function withoutOthers(int $month, string $text): string
    {
        $other = static function (array $match) use ($month): string {
            $word = mb_strtolower($match[0], 'UTF-8');

            return in_array($month, self::names()[$word] ?? [$month], true) || preg_match(self::AMBIGUOUS, $word) === 1 ? $match[0] : '#';
        };

        return preg_replace_callback('/(?<![\p{L}\p{Sk}])\p{L}{3,12}(?![\p{L}\p{Sk}])/u', $other, $text) ?? $text;
    }

    /**
     * Digits with a blank between them.
     *
     * @param callable(string): string $digits
     */
    private static function apart(callable $digits, string $part): string
    {
        return implode('\s', array_map($digits, str_split($part)));
    }

    /**
     * The name of a month in any language, or what a text recognition leaves of it.
     */
    private static function name(int $month, bool $recognized): string
    {
        $names = array_keys(array_filter(self::names(), static fn(array $months): bool => in_array($month, $months, true)));
        if ($recognized) {
            $names = array_unique(array_map(static fn(string $name): string => mb_substr($name, 0, 3, 'UTF-8'), $names));
        }

        return $names === [] ? '(?!)' : '(?:' . implode('|', $names) . ')' . ($recognized ? '\p{L}{0,12}' : '') . '(?!\p{L})';
    }

    /**
     * @return array<string, list<int>>
     */
    private static function names(): array
    {
        if (self::$names === []) {
            $accents = ['ä' => 'a', 'é' => 'e', 'û' => 'u', 'ç' => 'c', 'č' => 'c', 'ž' => 'z'];
            foreach (self::MONTHS as $month => $names) {
                foreach (explode(' ', $names . ' ' . strtr($names, $accents)) as $name) {
                    for ($length = 3; $length <= mb_strlen($name, 'UTF-8'); $length++) {
                        $beginning = mb_substr($name, 0, $length, 'UTF-8');
                        self::$names[$beginning] = array_values(array_unique([...self::$names[$beginning] ?? [], $month]));
                    }
                }
            }
        }

        return self::$names;
    }

    /**
     * @return array{string, string, string}|null the year, the month and the day
     */
    private static function parts(string $date): ?array
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $match) === 1 && (int) $match[2] > 0 && (int) $match[3] > 0
            ? [$match[1], $match[2], $match[3]]
            : null;
    }
}
